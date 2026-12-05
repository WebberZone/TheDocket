import json
import os
import tempfile
import threading
import unittest
import urllib.error
import urllib.request
from http.server import ThreadingHTTPServer
from pathlib import Path
from unittest.mock import patch

from server import RendererHandler, valid_page_url


class LocalTestServer(ThreadingHTTPServer):
    def server_bind(self) -> None:
        self.socket.bind(self.server_address)
        self.server_address = self.socket.getsockname()
        self.server_name = "127.0.0.1"
        self.server_port = self.server_address[1]


class PageUrlTest(unittest.TestCase):
    def test_http_and_https_urls_are_accepted(self) -> None:
        self.assertEqual("https://example.com/a?b=1", valid_page_url("https://example.com/a?b=1"))
        self.assertEqual("http://example.com/", valid_page_url("http://example.com/"))

    def test_non_web_schemes_credentials_and_nonstandard_ports_are_rejected(self) -> None:
        for url in [
            "file:///etc/passwd",
            "javascript:alert(1)",
            "https://user:pass@example.com/",
            "http://example.com:8080/",
            "https://example.com:8443/",
            "https://[::1]/",
            "https://example.com/\nheader:value",
            "x" * 2049,
        ]:
            with self.subTest(url=url[:80]):
                self.assertIsNone(valid_page_url(url))


class RendererApiTest(unittest.TestCase):
    def setUp(self) -> None:
        self.temp = tempfile.TemporaryDirectory()
        self.queue = Path(self.temp.name) / "queue"
        for status in ("pending", "active", "complete", "failed"):
            (self.queue / status).mkdir(parents=True)

        self.environment = patch.dict(os.environ, {"API_TOKEN": "a" * 64, "QUEUE_DIR": str(self.queue)})
        self.environment.start()
        self.server = LocalTestServer(("127.0.0.1", 0), RendererHandler)
        self.thread = threading.Thread(target=self.server.serve_forever, daemon=True)
        self.thread.start()
        self.base_url = f"http://127.0.0.1:{self.server.server_address[1]}"

    def tearDown(self) -> None:
        self.server.shutdown()
        self.server.server_close()
        self.thread.join(timeout=2)
        self.environment.stop()
        self.temp.cleanup()

    def request(self, path: str, method: str = "GET", body: bytes | None = None, token: str | None = None):
        headers = {"Authorization": f"Bearer {token}"} if token else {}
        if body is not None:
            headers["Content-Type"] = "application/json"
        request = urllib.request.Request(self.base_url + path, data=body, headers=headers, method=method)
        try:
            response = urllib.request.urlopen(request, timeout=2)
        except urllib.error.HTTPError as error:
            status = error.code
            error.close()
            return status

        return response

    def test_capture_requires_a_valid_bearer_token_and_web_url(self) -> None:
        body = json.dumps({"url": "https://example.com/"}).encode()
        self.assertEqual(401, self.request("/v1/captures", "POST", body))

        invalid = json.dumps({"url": "file:///etc/passwd"}).encode()
        self.assertEqual(422, self.request("/v1/captures", "POST", invalid, "a" * 64))

        response = self.request("/v1/captures", "POST", body, "a" * 64)
        result = json.loads(response.read())
        job = json.loads((self.queue / "pending" / f"{result['id']}.json").read_text())

        self.assertEqual(202, response.status)
        response.close()
        self.assertEqual({"id": result["id"], "status": "queued"}, result)
        self.assertEqual("https://example.com/", job["url"])

    def test_unauthed_health_check_does_not_expose_queue_information(self) -> None:
        response = self.request("/healthz")

        self.assertEqual({"status": "ok"}, json.loads(response.read()))
        self.assertEqual(401, self.request("/v1/captures/4b85d448-2d1d-4ca9-a72c-5e340289a243"))
        response.close()


if __name__ == "__main__":
    unittest.main()
