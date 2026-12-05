import hmac
import ipaddress
import json
import os
import re
import threading
import time
import uuid
from http.server import BaseHTTPRequestHandler, ThreadingHTTPServer
from pathlib import Path
from urllib.parse import urlsplit

from guard import DestinationDenied, public_ip


MAX_REQUEST_BYTES = 4096
MAX_IMAGE_BYTES = 5 * 1024 * 1024
MAX_PENDING_JOBS = 16
MAX_RETAINED_JOBS = 80
MAX_RETAINED_IMAGE_BYTES = 256 * 1024 * 1024
JOB_TTL_SECONDS = 3600
QUEUE_LOCK = threading.Lock()
JOB_ID = re.compile(r"^[0-9a-f]{8}-[0-9a-f]{4}-[0-9a-f]{4}-[0-9a-f]{4}-[0-9a-f]{12}$")


def valid_page_url(value: object) -> str | None:
    if not isinstance(value, str) or not value or len(value) > 2048:
        return None

    try:
        parsed = urlsplit(value)
        port = parsed.port
    except ValueError:
        return None

    if parsed.scheme not in {"http", "https"} or not parsed.hostname or parsed.username is not None or parsed.password is not None:
        return None

    if port is not None and port != (80 if parsed.scheme == "http" else 443):
        return None

    try:
        address = ipaddress.ip_address(parsed.hostname)
    except ValueError:
        address = None

    if address is not None:
        try:
            public_ip(str(address))
        except DestinationDenied:
            return None

    if any(ord(character) < 0x20 or ord(character) == 0x7f for character in value):
        return None

    return value


class RendererHandler(BaseHTTPRequestHandler):
    server_version = "DocketRenderer"
    sys_version = ""

    def log_message(self, _format: str, *_args: object) -> None:
        return

    @property
    def queue(self) -> Path:
        return Path(os.environ.get("QUEUE_DIR", "/var/lib/docket-renderer/queue"))

    @property
    def token(self) -> str:
        return os.environ.get("API_TOKEN", "")

    def do_GET(self) -> None:
        if self.path == "/healthz":
            self._json(200, {"status": "ok"})
            return

        if not self._authorised():
            self._json(401, {"error": "unauthorised"})
            return

        parts = self.path.split("/")
        if len(parts) == 5 and parts[:3] == ["", "v1", "captures"] and JOB_ID.fullmatch(parts[3]) and parts[4] == "image":
            self._image(parts[3])
            return

        if len(parts) == 4 and parts[:3] == ["", "v1", "captures"] and JOB_ID.fullmatch(parts[3]):
            self._status(parts[3])
            return

        self._json(404, {"error": "not_found"})

    def do_POST(self) -> None:
        if self.path != "/v1/captures":
            self._json(404, {"error": "not_found"})
            return

        if not self._authorised():
            self._json(401, {"error": "unauthorised"})
            return

        try:
            length = int(self.headers.get("Content-Length", "-1"))
        except ValueError:
            self._json(400, {"error": "invalid_request"})
            return

        if length < 0 or length > MAX_REQUEST_BYTES:
            self._json(413, {"error": "request_too_large"})
            return

        try:
            payload = json.loads(self.rfile.read(length))
        except (json.JSONDecodeError, UnicodeDecodeError):
            self._json(400, {"error": "invalid_request"})
            return

        if not isinstance(payload, dict) or set(payload) != {"url"}:
            self._json(400, {"error": "invalid_request"})
            return

        url = valid_page_url(payload.get("url"))
        if url is None:
            self._json(422, {"error": "invalid_url"})
            return

        with QUEUE_LOCK:
            self._remove_expired()
            pending = self.queue / "pending"
            if sum(1 for _ in pending.glob("*.json")) >= MAX_PENDING_JOBS:
                self._json(429, {"error": "queue_full"})
                return

            retained_jobs = sum(1 for status in ("pending", "active", "complete", "failed") for _ in (self.queue / status).glob("*.json"))
            retained_bytes = 0
            for path in (self.queue / "complete").glob("*.jpg"):
                try:
                    retained_bytes += path.stat().st_size
                except OSError:
                    continue

            if retained_jobs >= MAX_RETAINED_JOBS or retained_bytes + MAX_IMAGE_BYTES > MAX_RETAINED_IMAGE_BYTES:
                self._json(429, {"error": "retention_limit"})
                return

            job_id = str(uuid.uuid4())
            job = {"id": job_id, "url": url, "created_at": int(time.time())}
            temp = pending / f".{job_id}.tmp"
            try:
                temp.write_text(json.dumps(job, separators=(",", ":")), encoding="utf-8")
                os.chmod(temp, 0o660)
                temp.replace(pending / f"{job_id}.json")
            except OSError:
                temp.unlink(missing_ok=True)
                self._json(503, {"error": "renderer_unavailable"})
                return

        self._json(202, {"id": job_id, "status": "queued"})

    def _authorised(self) -> bool:
        expected = self.token
        supplied = self.headers.get("Authorization", "")
        return len(expected) >= 32 and hmac.compare_digest(supplied, f"Bearer {expected}")

    def _status(self, job_id: str) -> None:
        for status in ("pending", "active", "complete", "failed"):
            path = self.queue / status / f"{job_id}.json"
            try:
                data = json.loads(path.read_text(encoding="utf-8"))
            except (OSError, json.JSONDecodeError):
                continue

            result = {"id": job_id, "status": status}
            if status == "failed":
                result["error"] = "capture_failed"
            if status == "complete":
                result["image_url"] = f"/v1/captures/{job_id}/image"
            self._json(200, result)
            return

        self._json(404, {"error": "not_found"})

    def _image(self, job_id: str) -> None:
        path = self.queue / "complete" / f"{job_id}.jpg"
        try:
            size = path.stat().st_size
        except OSError:
            self._json(404, {"error": "not_found"})
            return

        if size <= 0 or size > MAX_IMAGE_BYTES:
            self._json(404, {"error": "not_found"})
            return

        with path.open("rb") as image_file:
            body = image_file.read(MAX_IMAGE_BYTES + 1)
        if len(body) < 4 or not body.startswith(b"\xff\xd8\xff") or not body.endswith(b"\xff\xd9"):
            self._json(404, {"error": "not_found"})
            return

        self.send_response(200)
        self.send_header("Content-Type", "image/jpeg")
        self.send_header("Content-Length", str(len(body)))
        self.send_header("Cache-Control", "no-store")
        self.send_header("X-Content-Type-Options", "nosniff")
        self.end_headers()
        self.wfile.write(body)

    def _remove_expired(self) -> None:
        cutoff = time.time() - JOB_TTL_SECONDS
        for status in ("pending", "active", "complete", "failed"):
            directory = self.queue / status
            try:
                paths = directory.iterdir()
                for path in paths:
                    if path.stat().st_mtime < cutoff:
                        path.unlink(missing_ok=True)
            except OSError:
                continue

    def _json(self, status: int, payload: dict[str, str]) -> None:
        body = json.dumps(payload, separators=(",", ":")).encode("utf-8")
        self.send_response(status)
        self.send_header("Content-Type", "application/json")
        self.send_header("Content-Length", str(len(body)))
        self.send_header("Cache-Control", "no-store")
        self.send_header("X-Content-Type-Options", "nosniff")
        self.end_headers()
        self.wfile.write(body)


def main() -> None:
    token = os.environ.get("API_TOKEN", "")
    if re.fullmatch(r"[A-Za-z0-9_-]{32,128}", token) is None:
        raise SystemExit("API_TOKEN must contain 32–128 ASCII letters, digits, underscores or hyphens")

    os.umask(0o007)

    queue = Path(os.environ.get("QUEUE_DIR", "/var/lib/docket-renderer/queue"))
    for directory in ("pending", "active", "complete", "failed"):
        (queue / directory).mkdir(parents=True, exist_ok=True, mode=0o2770)

    server = ThreadingHTTPServer(("0.0.0.0", 8787), RendererHandler)
    server.daemon_threads = True
    server.serve_forever()


if __name__ == "__main__":
    main()
