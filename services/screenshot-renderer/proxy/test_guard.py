import asyncio
import unittest

from guard import DestinationDenied, connect_pinned, public_ip, resolve_public_ip
from server import (
    EgressProxy,
    ProxyRequestDenied,
    destination_for_connect,
    destination_for_http,
    read_chunked_body,
    read_headers,
)


class PublicAddressTest(unittest.TestCase):
    def test_non_public_ranges_are_denied(self) -> None:
        for address in [
            "0.0.0.0",
            "10.1.2.3",
            "100.64.0.1",
            "127.0.0.1",
            "169.254.169.254",
            "172.16.0.1",
            "192.0.2.1",
            "192.168.1.1",
            "198.18.0.1",
            "198.51.100.1",
            "203.0.113.1",
            "224.0.0.1",
            "240.0.0.1",
            "::",
            "::1",
            "::ffff:127.0.0.1",
            "64:ff9b::a9fe:a9fe",
            "100::1",
            "2001:db8::1",
            "fc00::1",
            "fe80::1",
            "ff02::1",
        ]:
            with self.subTest(address=address), self.assertRaises(DestinationDenied):
                public_ip(address)

    def test_public_ipv4_and_ipv6_are_allowed(self) -> None:
        self.assertEqual("1.1.1.1", str(public_ip("1.1.1.1")))
        self.assertEqual("2606:4700:4700::1111", str(public_ip("2606:4700:4700::1111")))


class ResolutionTest(unittest.IsolatedAsyncioTestCase):
    async def test_mixed_public_and_private_answers_fail_closed(self) -> None:
        async def resolver(_host: str, _port: int) -> list[str]:
            return ["1.1.1.1", "10.0.0.1"]

        with self.assertRaises(DestinationDenied):
            await resolve_public_ip("rebind.example", 443, resolver)

    async def test_dns_failure_and_empty_answers_are_denied(self) -> None:
        async def failed(_host: str, _port: int) -> list[str]:
            raise OSError("resolver unavailable")

        async def empty(_host: str, _port: int) -> list[str]:
            return []

        with self.assertRaises(DestinationDenied):
            await resolve_public_ip("example.test", 443, failed)

        with self.assertRaises(DestinationDenied):
            await resolve_public_ip("example.test", 443, empty)

    async def test_rebinding_to_private_address_is_denied_on_the_next_request(self) -> None:
        answers = iter([["1.1.1.1"], ["127.0.0.1"]])

        async def resolver(_host: str, _port: int) -> list[str]:
            return next(answers)

        self.assertEqual("1.1.1.1", await resolve_public_ip("rebind.example", 443, resolver))

        with self.assertRaises(DestinationDenied):
            await resolve_public_ip("rebind.example", 443, resolver)

    async def test_connection_uses_the_validated_address_without_a_second_lookup(self) -> None:
        dialed: list[tuple[str, int]] = []
        resolved: list[str] = []

        async def resolver(_host: str, _port: int) -> list[str]:
            resolved.append("lookup")
            return ["1.1.1.1"]

        async def connector(address: str, port: int) -> object:
            dialed.append((address, port))
            return object()

        _, address = await connect_pinned("public.example", 443, resolver, connector)

        self.assertEqual("1.1.1.1", address)
        self.assertEqual([("1.1.1.1", 443)], dialed)
        self.assertEqual(["lookup"], resolved)


class ProxyAuthorityTest(unittest.TestCase):
    def test_https_connect_accepts_only_port_443(self) -> None:
        self.assertEqual(("example.com", 443), destination_for_connect("example.com:443"))

        for authority in [
            "example.com:80",
            "example.com:8443",
            "user@example.com:443",
            "example.com:443?x=1",
            "[::1]:443",
        ]:
            with self.subTest(authority=authority), self.assertRaises((DestinationDenied, ProxyRequestDenied)):
                destination_for_connect(authority)

    def test_http_target_rejects_unsafe_schemes_authorities_and_ports(self) -> None:
        self.assertEqual(("example.com", 80, "/path?q=1"), destination_for_http("http://example.com/path?q=1"))

        for target in [
            "https://example.com/",
            "http://user:pass@example.com/",
            "http://example.com:8080/",
            "//example.com/path",
        ]:
            with self.subTest(target=target), self.assertRaises(ProxyRequestDenied):
                destination_for_http(target)


class RequestBodyTest(unittest.IsolatedAsyncioTestCase):
    async def test_request_headers_reject_controls_but_accept_horizontal_tab(self) -> None:
        reader = asyncio.StreamReader()
        reader.feed_data(b"GET http://example.com/ HTTP/1.1\r\nX-Label: safe\tvalue\r\n\r\n")

        request, headers = await read_headers(reader)

        self.assertEqual(b"GET http://example.com/ HTTP/1.1", request)
        self.assertEqual([(b"x-label", b"safe\tvalue")], headers)

        for payload in [
            b"GET http://example.com/\x00 HTTP/1.1\r\n\r\n",
            b"GET http://example.com/ HTTP/1.1\r\nX-Label: bad\x00value\r\n\r\n",
        ]:
            with self.subTest(payload=payload):
                reader = asyncio.StreamReader()
                reader.feed_data(payload)

                with self.assertRaises(ProxyRequestDenied):
                    await read_headers(reader)

    async def test_chunked_request_body_is_decoded_before_forwarding(self) -> None:
        reader = asyncio.StreamReader()
        reader.feed_data(b"4;safe=yes\r\ntest\r\n3\r\n123\r\n0\r\nX-Trace: ok\r\n\r\n")
        reader.feed_eof()

        self.assertEqual(b"test123", await read_chunked_body(reader))

    async def test_chunked_request_rejects_invalid_size_and_unbounded_trailers(self) -> None:
        for payload in [
            b"+1\nx\r\n0\r\n\r\n",
            b"0\r\nContent-Length: 5\r\n\r\n",
            b"0\r\nX-Trailer: missing-final-newline",
        ]:
            with self.subTest(payload=payload):
                reader = asyncio.StreamReader()
                reader.feed_data(payload)
                reader.feed_eof()

                with self.assertRaises(ProxyRequestDenied):
                    await read_chunked_body(reader)


class ProxyIntegrationTest(unittest.IsolatedAsyncioTestCase):
    async def asyncSetUp(self) -> None:
        self.proxy = await asyncio.start_server(EgressProxy().handle, "127.0.0.1", 0)
        self.port = self.proxy.sockets[0].getsockname()[1]

    async def asyncTearDown(self) -> None:
        self.proxy.close()
        await self.proxy.wait_closed()

    async def test_proxy_blocks_private_http_and_connect_destinations(self) -> None:
        for request in [
            b"GET http://127.0.0.1/ HTTP/1.1\r\nHost: 127.0.0.1\r\n\r\n",
            b"CONNECT 169.254.169.254:443 HTTP/1.1\r\nHost: 169.254.169.254:443\r\n\r\n",
        ]:
            with self.subTest(request=request.split(b" ", 1)[0]):
                reader, writer = await asyncio.open_connection("127.0.0.1", self.port)
                writer.write(request)
                await writer.drain()
                response = await asyncio.wait_for(reader.read(), 1)
                writer.close()
                await writer.wait_closed()

                self.assertTrue(response.startswith(b"HTTP/1.1 502 Bad Gateway"))

    async def test_chunked_http_body_is_reframed_before_forwarding(self) -> None:
        received: list[bytes] = []

        async def upstream(reader: asyncio.StreamReader, writer: asyncio.StreamWriter) -> None:
            head = await reader.readuntil(b"\r\n\r\n")
            content_length = next(
                int(line.split(b":", 1)[1])
                for line in head.split(b"\r\n")
                if line.lower().startswith(b"content-length:")
            )
            body = await reader.readexactly(content_length)
            received.append(head + body)
            writer.write(b"HTTP/1.1 200 OK\r\nContent-Length: 2\r\nConnection: close\r\n\r\nok")
            await writer.drain()
            writer.close()
            await writer.wait_closed()

        upstream_server = await asyncio.start_server(upstream, "127.0.0.1", 0)
        upstream_port = upstream_server.sockets[0].getsockname()[1]

        async def resolver(_host: str, _port: int) -> list[str]:
            return ["1.1.1.1"]

        async def connector(_address: str, _port: int) -> tuple[asyncio.StreamReader, asyncio.StreamWriter]:
            return await asyncio.open_connection("127.0.0.1", upstream_port)

        proxy = await asyncio.start_server(EgressProxy(resolver, connector).handle, "127.0.0.1", 0)
        proxy_port = proxy.sockets[0].getsockname()[1]

        try:
            reader, writer = await asyncio.open_connection("127.0.0.1", proxy_port)
            writer.write(
                b"POST http://example.com/submit HTTP/1.1\r\n"
                b"Host: attacker.example\r\n"
                b"Transfer-Encoding: chunked\r\n\r\n"
                b"4;safe=yes\r\ntest\r\n3\r\n123\r\n0\r\n\r\n"
            )
            await writer.drain()
            response = await asyncio.wait_for(reader.read(), 2)
            writer.close()
            await writer.wait_closed()
        finally:
            proxy.close()
            upstream_server.close()
            await proxy.wait_closed()
            await upstream_server.wait_closed()

        self.assertTrue(response.startswith(b"HTTP/1.1 200 OK"))
        self.assertEqual(1, len(received))
        self.assertIn(b"Host: example.com\r\n", received[0])
        self.assertIn(b"Content-Length: 7\r\n", received[0])
        self.assertTrue(received[0].endswith(b"test123"))
        self.assertNotIn(b"Transfer-Encoding", received[0])


if __name__ == "__main__":
    unittest.main()
