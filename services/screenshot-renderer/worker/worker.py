import asyncio
import json
import logging
import os
import re
import time
from pathlib import Path
from urllib.parse import urlsplit

JOB_ID = re.compile(r"^[0-9a-f]{8}-[0-9a-f]{4}-[0-9a-f]{4}-[0-9a-f]{4}-[0-9a-f]{12}$")
MAX_IMAGE_BYTES = 5 * 1024 * 1024
MAX_REQUESTS = 120
CAPTURE_TIMEOUT_SECONDS = 25
logger = logging.getLogger("docket-renderer")


def valid_job(job: object, name: str) -> tuple[str, str] | None:
    if not isinstance(job, dict) or set(job) != {"id", "url", "created_at"}:
        return None

    job_id = job.get("id")
    url = job.get("url")
    if not isinstance(job_id, str) or JOB_ID.fullmatch(job_id) is None or name != f"{job_id}.json":
        return None

    if not isinstance(url, str) or len(url) > 2048:
        return None

    try:
        parsed = urlsplit(url)
        port = parsed.port
    except ValueError:
        return None

    if parsed.scheme not in {"http", "https"} or not parsed.hostname or parsed.username is not None or parsed.password is not None:
        return None

    if port is not None and port != (80 if parsed.scheme == "http" else 443):
        return None

    if any(ord(character) < 0x20 or ord(character) == 0x7f for character in url):
        return None

    return job_id, url


def browser_proxy_options(proxy: str) -> dict[str, object]:
    return {
        "headless": True,
        "proxy": {"server": proxy, "bypass": ""},
        "args": [
            "--proxy-bypass-list=<-loopback>",
            "--disable-quic",
            "--force-webrtc-ip-handling-policy=disable_non_proxied_udp",
        ],
    }


async def capture(browser, url: str) -> bytes:
    context = await browser.new_context(
        accept_downloads=False,
        color_scheme="light",
        java_script_enabled=True,
        locale="en-GB",
        service_workers="block",
        viewport={"width": 1280, "height": 1600},
        user_agent="DocketScreenshot/1.0 (+https://thedocket.uk/docs/)"
    )
    page = await context.new_page()
    request_count = 0

    async def restrict_request(route) -> None:
        nonlocal request_count
        request_count += 1
        scheme = urlsplit(route.request.url).scheme.lower()
        if request_count > MAX_REQUESTS or scheme not in {"http", "https", "data", "blob"}:
            await route.abort()
            return

        await route.continue_()

    try:
        await context.route("**/*", restrict_request)
        page.on("popup", lambda popup: asyncio.create_task(popup.close()))
        async with asyncio.timeout(CAPTURE_TIMEOUT_SECONDS):
            response = await page.goto(url, wait_until="domcontentloaded", timeout=18_000)
            if response is None or response.status >= 400:
                raise ValueError("page request failed")
            await page.wait_for_timeout(1200)
            image = await page.screenshot(
                type="jpeg",
                quality=80,
                full_page=False,
                animations="disabled",
                timeout=4000,
            )
    finally:
        await context.close()

    if len(image) > MAX_IMAGE_BYTES or len(image) < 4 or not image.startswith(b"\xff\xd8\xff") or not image.endswith(b"\xff\xd9"):
        raise ValueError("invalid screenshot image")

    return image


def atomic_json(path: Path, payload: dict[str, object]) -> None:
    temp = path.with_name(f".{path.name}.tmp")
    temp.write_text(json.dumps(payload, separators=(",", ":")), encoding="utf-8")
    os.chmod(temp, 0o660)
    temp.replace(path)


async def process_pending(browser, queue: Path) -> bool:
    pending = queue / "pending"
    active = queue / "active"
    complete = queue / "complete"
    failed = queue / "failed"

    for path in sorted(pending.glob("*.json")):
        try:
            active_path = active / path.name
            path.replace(active_path)
        except FileNotFoundError:
            continue

        try:
            if active_path.stat().st_size > 4096:
                raise ValueError("job file exceeds limit")
            job = json.loads(active_path.read_text(encoding="utf-8"))
            validated = valid_job(job, active_path.name)
            if validated is None:
                raise ValueError("invalid job")

            job_id, url = validated
            image = await capture(browser, url)
            image_path = complete / f"{job_id}.jpg"
            temp_image = complete / f".{job_id}.jpg.tmp"
            temp_image.write_bytes(image)
            os.chmod(temp_image, 0o660)
            temp_image.replace(image_path)
            atomic_json(complete / f"{job_id}.json", {"completed_at": int(time.time())})
        except Exception as error:
            job_id = path.stem if JOB_ID.fullmatch(path.stem) else "invalid"
            atomic_json(failed / f"{job_id}.json", {"error": "capture_failed", "failed_at": int(time.time())})
            logger.warning("Screenshot job failed (%s)", type(error).__name__)
        finally:
            active_path.unlink(missing_ok=True)

        return True

    return False


async def main() -> None:
    os.umask(0o007)
    queue = Path(os.environ.get("QUEUE_DIR", "/var/lib/docket-renderer/queue"))
    proxy = os.environ.get("HTTP_PROXY", "http://egress-proxy:3128")
    from playwright.async_api import async_playwright

    async with async_playwright() as playwright:
        browser = await playwright.chromium.launch(chromium_sandbox=False, **browser_proxy_options(proxy))

        try:
            while True:
                processed = await process_pending(browser, queue)
                if not processed:
                    await asyncio.sleep(0.5)
        finally:
            await browser.close()


if __name__ == "__main__":
    logging.basicConfig(level=logging.INFO, format="%(asctime)s %(levelname)s %(message)s")
    asyncio.run(main())
