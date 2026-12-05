import json
import os
import subprocess
import time
import urllib.error
import urllib.request


TOKEN = os.environ["DOCKET_SCREENSHOT_API_TOKEN"]
BASE_URL = "http://127.0.0.1:8787"


def request(path: str, method: str = "GET", payload: dict[str, str] | None = None) -> tuple[int, dict[str, str]]:
    body = json.dumps(payload).encode() if payload is not None else None
    headers = {"Authorization": f"Bearer {TOKEN}"}
    if body is not None:
        headers["Content-Type"] = "application/json"
    http_request = urllib.request.Request(BASE_URL + path, data=body, headers=headers, method=method)

    try:
        response = urllib.request.urlopen(http_request, timeout=5)
    except urllib.error.HTTPError as error:
        response = error

    try:
        return response.code, json.loads(response.read())
    finally:
        response.close()


def main() -> None:
    code, accepted = request("/v1/captures", "POST", {"url": "http://private-sink/"})
    if code != 202:
        raise SystemExit(f"Renderer rejected the private-network test request unexpectedly: HTTP {code}")

    deadline = time.monotonic() + 40
    status = "queued"
    while time.monotonic() < deadline:
        time.sleep(0.5)
        code, result = request(f"/v1/captures/{accepted['id']}")
        if code == 200:
            status = result["status"]
            if status in {"failed", "complete"}:
                break

    if status != "failed":
        raise SystemExit(f"Expected private destination capture to fail, got {status}.")

    logs = subprocess.run(
        ["docker", "compose", "-f", "compose.yaml", "-f", "compose.test.yaml", "logs", "--no-color", "private-sink"],
        check=True,
        capture_output=True,
        text=True,
    ).stdout
    if "REQUEST /" in logs:
        raise SystemExit("The browser reached the private-network sink directly.")


if __name__ == "__main__":
    main()
