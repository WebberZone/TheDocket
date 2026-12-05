import asyncio
import sys

sys.path.insert(0, "/app")
sys.path.insert(0, "/tests/proxy")

from playwright.async_api import async_playwright

from server import EgressProxy
from worker import browser_proxy_options, capture


async def main() -> None:
    blocked_requests: list[str] = []

    async def origin(reader: asyncio.StreamReader, writer: asyncio.StreamWriter) -> None:
        try:
            request = await asyncio.wait_for(reader.readuntil(b"\r\n\r\n"), 2)
            path = request.split(b" ", 2)[1].decode("ascii")
            if path == "/secret":
                blocked_requests.append(path)
                body = b"reached loopback"
                status = b"200 OK"
            elif path == "/redirect":
                writer.write(b"HTTP/1.1 302 Found\r\nLocation: http://127.0.0.1/secret\r\nContent-Length: 0\r\nConnection: close\r\n\r\n")
                await writer.drain()
                return
            elif path == "/subresource":
                body = b"<!doctype html><html><body><h1>Preview</h1><img src='http://127.0.0.1/secret'></body></html>"
                status = b"200 OK"
            else:
                body = b"safe page"
                status = b"200 OK"

            writer.write(
                b"HTTP/1.1 " + status + b"\r\nContent-Type: text/html\r\nContent-Length: "
                + str(len(body)).encode("ascii") + b"\r\nConnection: close\r\n\r\n" + body
            )
            await writer.drain()
        except (asyncio.IncompleteReadError, asyncio.TimeoutError, ConnectionError):
            pass
        finally:
            writer.close()
            await writer.wait_closed()

    origin_server = await asyncio.start_server(origin, "127.0.0.1", 80)

    async def resolver(host: str, _port: int) -> list[str]:
        if host == "safe-origin.test":
            return ["1.1.1.1"]
        if host == "127.0.0.1":
            return ["127.0.0.1"]
        return []

    async def connector(address: str, port: int):
        if address != "1.1.1.1" or port != 80:
            raise AssertionError("the egress proxy tried to connect to an unapproved destination")
        return await asyncio.open_connection("127.0.0.1", 80)

    proxy = EgressProxy(resolver, connector)
    proxy_server = await asyncio.start_server(proxy.handle, "127.0.0.1", 0)
    proxy_port = proxy_server.sockets[0].getsockname()[1]

    try:
        async with async_playwright() as playwright:
            browser = await playwright.chromium.launch(
                chromium_sandbox=False,
                **browser_proxy_options(f"http://127.0.0.1:{proxy_port}"),
            )
            try:
                await capture(browser, "http://safe-origin.test/subresource")
                try:
                    await capture(browser, "http://safe-origin.test/redirect")
                except ValueError:
                    pass
                else:
                    raise AssertionError("a redirect to loopback should fail")
            finally:
                await browser.close()
    finally:
        proxy_server.close()
        origin_server.close()
        await proxy_server.wait_closed()
        await origin_server.wait_closed()

    if blocked_requests:
        raise AssertionError(f"The browser reached loopback: {blocked_requests}")


if __name__ == "__main__":
    asyncio.run(main())
