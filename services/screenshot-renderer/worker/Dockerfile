FROM python:3.12-bookworm

ENV PYTHONDONTWRITEBYTECODE=1 PYTHONUNBUFFERED=1 PLAYWRIGHT_BROWSERS_PATH=/ms-playwright

RUN groupadd --gid 10000 docket \
    && useradd --uid 10001 --gid docket --create-home --shell /usr/sbin/nologin docket \
    && pip install --no-cache-dir playwright==1.64.1 \
    && playwright install --with-deps chromium \
    && chown -R 10001:10000 /ms-playwright /home/docket
WORKDIR /app
COPY worker/worker.py ./
USER 10001:10000
CMD ["python", "worker.py"]
