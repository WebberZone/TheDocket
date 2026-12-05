import asyncio
import ipaddress
import os
import re
from urllib.parse import urlsplit

from guard import Connector, DestinationDenied, Resolver, connect_pinned, public_ip, system_resolver


MAX_HEADER_BYTES = 64 * 1024
MAX_REQUEST_BYTES = 1024 * 1024
MAX_RESPONSE_BYTES = 10 * 1024 * 1024
MAX_WINDOW_RESPONSE_BYTES = 64 * 1024 * 1024
RESPONSE_WINDOW_SECONDS = 60
MAX_CONNECTIONS = 16
CONNECT_TIMEOUT_SECONDS = 5
TUNNEL_TIMEOUT_SECONDS = 30
ALLOWED_METHODS = {b"GET", b"HEAD", b"OPTIONS", b"POST"}
HEADER_NAME = re.compile(rb"^[!#$%&'*+.^_`|~0-9A-Za-z-]+$")
CHUNK_SIZE = re.compile(rb"^[0-9A-Fa-f]+(?:;[^\r\n]*)?$")


class ProxyRequestDenied(Exception):
    pass


def destination_for_connect(authority: str) -> tuple[str, int]:
    try:
        parsed = urlsplit("//" + authority)
        host = parsed.hostname
        port = parsed.port
    except ValueError as error:
        raise ProxyRequestDenied("invalid CONNECT authority") from error

    if not host or parsed.username is not None or parsed.password is not None or parsed.path or parsed.query or parsed.fragment:
        raise ProxyRequestDenied("invalid CONNECT authority")

    if port != 443:
        raise ProxyRequestDenied("only port 443 is allowed for CONNECT")

    try:
        public_ip(host)
    except DestinationDenied:
        try:
            ipaddress.ip_address(host)
        except ValueError:
            pass
        else:
            raise

    return host, port


def destination_for_http(target: str) -> tuple[str, int, str]:
    try:
        parsed = urlsplit(target)
        host = parsed.hostname
        port = parsed.port or 80
    except ValueError as error:
        raise ProxyRequestDenied("invalid HTTP target") from error

    if parsed.scheme.lower() != "http" or not parsed.netloc or not host:
        raise ProxyRequestDenied("only absolute HTTP requests are allowed")

    if parsed.username is not None or parsed.password is not None or port != 80:
        raise ProxyRequestDenied("invalid HTTP authority")

    try:
        public_ip(host)
    except DestinationDenied:
        try:
            ipaddress.ip_address(host)
        except ValueError:
            pass
        else:
            raise

    path = parsed.path or "/"

    if parsed.query:
        path += "?" + parsed.query

    return host, port, path


async def read_headers(reader: asyncio.StreamReader) -> tuple[bytes, list[tuple[bytes, bytes]]]:
    try:
        block = await reader.readuntil(b"\r\n\r\n")
    except (asyncio.LimitOverrunError, asyncio.IncompleteReadError) as error:
        raise ProxyRequestDenied("incomplete or oversized headers") from error

    if len(block) > MAX_HEADER_BYTES:
        raise ProxyRequestDenied("oversized headers")

    lines = block[:-4].split(b"\r\n")

    if not lines or len(lines[0]) > 8192 or any(byte < 0x20 or byte > 0x7e for byte in lines[0]):
        raise ProxyRequestDenied("invalid request line")

    parsed_headers: list[tuple[bytes, bytes]] = []

    for line in lines[1:]:
        if not line or line[:1] in (b" ", b"\t") or b":" not in line:
            raise ProxyRequestDenied("invalid header")

        name, value = line.split(b":", 1)
        if HEADER_NAME.fullmatch(name) is None:
            raise ProxyRequestDenied("invalid header name")

        value = value.strip(b" \t")

        if any(byte < 0x20 and byte != 0x09 or byte == 0x7f for byte in value):
            raise ProxyRequestDenied("invalid header value")

        parsed_headers.append((name.lower(), value))

    return lines[0], parsed_headers


async def read_request_body(reader: asyncio.StreamReader, headers: list[tuple[bytes, bytes]]) -> bytes:
    transfer_encoding = [value.lower() for name, value in headers if name == b"transfer-encoding"]
    content_lengths = [value for name, value in headers if name == b"content-length"]

    if len(transfer_encoding) > 1 or len(content_lengths) > 1 or (transfer_encoding and content_lengths):
        raise ProxyRequestDenied("ambiguous request body framing")

    if transfer_encoding:
        if transfer_encoding[0] != b"chunked":
            raise ProxyRequestDenied("unsupported request body framing")

        return await read_chunked_body(reader)

    if not content_lengths:
        return b""

    try:
        length = int(content_lengths[0])
    except ValueError as error:
        raise ProxyRequestDenied("invalid content length") from error

    if length < 0 or length > MAX_REQUEST_BYTES:
        raise ProxyRequestDenied("request body exceeds limit")

    return await reader.readexactly(length)


async def read_chunked_body(reader: asyncio.StreamReader) -> bytes:
    body = bytearray()

    while True:
        line = await reader.readline()

        if len(line) > 1024 or not line.endswith(b"\r\n") or CHUNK_SIZE.fullmatch(line[:-2]) is None:
            raise ProxyRequestDenied("invalid chunk framing")

        try:
            size = int(line[:-2].split(b";", 1)[0], 16)
        except ValueError as error:
            raise ProxyRequestDenied("invalid chunk size") from error

        if size < 0 or len(body) + size > MAX_REQUEST_BYTES:
            raise ProxyRequestDenied("request body exceeds limit")

        if size == 0:
            trailer_bytes = 0
            while True:
                trailer = await reader.readline()
                trailer_bytes += len(trailer)
                if trailer_bytes > MAX_HEADER_BYTES or not trailer.endswith(b"\r\n"):
                    raise ProxyRequestDenied("invalid or oversized chunk trailers")
                if trailer == b"\r\n":
                    break

                if trailer[:1] in (b" ", b"\t") or b":" not in trailer:
                    raise ProxyRequestDenied("invalid chunk trailer")

                name, _value = trailer[:-2].split(b":", 1)
                if HEADER_NAME.fullmatch(name) is None or name.lower() in {b"content-length", b"transfer-encoding", b"host"}:
                    raise ProxyRequestDenied("unsafe chunk trailer")
            break

        chunk = await reader.readexactly(size + 2)

        if not chunk.endswith(b"\r\n"):
            raise ProxyRequestDenied("invalid chunk terminator")

        body.extend(chunk[:-2])

    return bytes(body)


async def relay(reader: asyncio.StreamReader, writer: asyncio.StreamWriter, limit: int, budget=None) -> int:
    total = 0

    while True:
        chunk = await reader.read(65536)

        if not chunk:
            break

        total += len(chunk)

        if total > limit:
            raise ProxyRequestDenied("connection byte limit exceeded")

        if budget is not None and not budget(len(chunk)):
            raise ProxyRequestDenied("renderer response budget exceeded")

        writer.write(chunk)
        await writer.drain()

    return total


class EgressProxy:
    def __init__(self, resolver: Resolver = system_resolver, connector: Connector | None = None) -> None:
        self.connections = asyncio.Semaphore(MAX_CONNECTIONS)
        self.resolver = resolver
        self.connector = connector
        self.response_window_started = asyncio.get_running_loop().time()
        self.response_window_bytes = 0

    async def handle(self, client_reader: asyncio.StreamReader, client_writer: asyncio.StreamWriter) -> None:
        async with self.connections:
            upstream_writer: asyncio.StreamWriter | None = None
            try:
                request_line, headers = await asyncio.wait_for(read_headers(client_reader), CONNECT_TIMEOUT_SECONDS)
                parts = request_line.split(b" ")

                if len(parts) != 3:
                    raise ProxyRequestDenied("invalid request line")

                method, target, version = parts

                if version not in {b"HTTP/1.0", b"HTTP/1.1"}:
                    raise ProxyRequestDenied("unsupported HTTP version")

                if method == b"CONNECT":
                    host, port = destination_for_connect(target.decode("ascii"))
                    connection = await asyncio.wait_for(self._open_public(host, port), CONNECT_TIMEOUT_SECONDS)
                    upstream_reader, upstream_writer = connection
                    client_writer.write(b"HTTP/1.1 200 Connection Established\r\n\r\n")
                    await client_writer.drain()
                    await self._tunnel(client_reader, client_writer, upstream_reader, upstream_writer)
                    return

                if method not in ALLOWED_METHODS:
                    raise ProxyRequestDenied("HTTP method is not allowed")

                if sum(name == b"host" for name, _value in headers) > 1:
                    raise ProxyRequestDenied("multiple Host headers")

                host, port, path = destination_for_http(target.decode("ascii"))
                body = await asyncio.wait_for(read_request_body(client_reader, headers), CONNECT_TIMEOUT_SECONDS)
                upstream_reader, upstream_writer = await asyncio.wait_for(self._open_public(host, port), CONNECT_TIMEOUT_SECONDS)
                upstream_writer.write(method + b" " + path.encode("ascii") + b" " + version + b"\r\n")

                host_header = host.encode("idna")
                host_header = b"[" + host_header + b"]" if b":" in host_header else host_header
                if port != 80:
                    host_header += b":" + str(port).encode("ascii")

                upstream_writer.write(b"Host: " + host_header + b"\r\n")

                is_chunked = any(name == b"transfer-encoding" for name, _value in headers)

                for name, value in headers:
                    if name in {
                        b"host", b"proxy-authorization", b"proxy-connection", b"connection", b"keep-alive",
                        b"transfer-encoding", b"trailer", b"expect", b"upgrade",
                    }:
                        continue

                    upstream_writer.write(name + b": " + value + b"\r\n")

                if is_chunked or body:
                    upstream_writer.write(b"Content-Length: " + str(len(body)).encode("ascii") + b"\r\n")

                upstream_writer.write(b"Connection: close\r\n\r\n")
                if body:
                    upstream_writer.write(body)
                await upstream_writer.drain()
                async with asyncio.timeout(TUNNEL_TIMEOUT_SECONDS):
                    await relay(upstream_reader, client_writer, MAX_RESPONSE_BYTES, self._consume_response_bytes)
            except (ProxyRequestDenied, DestinationDenied, UnicodeError, ValueError, OSError, asyncio.TimeoutError, TimeoutError):
                await self._reject(client_writer)
            except Exception:
                await self._reject(client_writer)
            finally:
                if upstream_writer is not None and not upstream_writer.is_closing():
                    upstream_writer.close()
                    try:
                        await upstream_writer.wait_closed()
                    except OSError:
                        pass

                client_writer.close()
                try:
                    await client_writer.wait_closed()
                except OSError:
                    pass

    async def _open_public(self, host: str, port: int) -> tuple[asyncio.StreamReader, asyncio.StreamWriter]:
        connection, _address = await connect_pinned(host, port, self.resolver, self.connector)

        return connection

    async def _tunnel(
        self,
        client_reader: asyncio.StreamReader,
        client_writer: asyncio.StreamWriter,
        upstream_reader: asyncio.StreamReader,
        upstream_writer: asyncio.StreamWriter,
    ) -> None:
        tasks = [
            asyncio.create_task(relay(client_reader, upstream_writer, MAX_REQUEST_BYTES)),
            asyncio.create_task(relay(upstream_reader, client_writer, MAX_RESPONSE_BYTES, self._consume_response_bytes)),
        ]

        try:
            async with asyncio.timeout(TUNNEL_TIMEOUT_SECONDS):
                await asyncio.gather(*tasks)
        finally:
            for task in tasks:
                if not task.done():
                    task.cancel()

            upstream_writer.close()
            try:
                await upstream_writer.wait_closed()
            except OSError:
                pass

    def _consume_response_bytes(self, byte_count: int) -> bool:
        now = asyncio.get_running_loop().time()
        if now - self.response_window_started >= RESPONSE_WINDOW_SECONDS:
            self.response_window_started = now
            self.response_window_bytes = 0

        self.response_window_bytes += byte_count
        return self.response_window_bytes <= MAX_WINDOW_RESPONSE_BYTES

    async def _reject(self, writer: asyncio.StreamWriter) -> None:
        if writer.is_closing():
            return

        writer.write(b"HTTP/1.1 502 Bad Gateway\r\nConnection: close\r\nContent-Length: 0\r\n\r\n")
        try:
            await writer.drain()
        except OSError:
            pass


async def main() -> None:
    proxy = EgressProxy()
    host = os.environ.get("PROXY_HOST", "127.0.0.1")
    port = int(os.environ.get("PROXY_PORT", "3128"))
    server = await asyncio.start_server(proxy.handle, host, port, limit=MAX_HEADER_BYTES)

    async with server:
        await server.serve_forever()


if __name__ == "__main__":
    asyncio.run(main())
