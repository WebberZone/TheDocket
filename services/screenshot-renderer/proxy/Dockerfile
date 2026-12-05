FROM python:3.12-slim-bookworm

ENV PYTHONDONTWRITEBYTECODE=1 PYTHONUNBUFFERED=1 PROXY_HOST=0.0.0.0

RUN groupadd --gid 10000 docket && useradd --uid 10000 --gid docket --no-create-home --shell /usr/sbin/nologin docket
WORKDIR /app
COPY proxy/guard.py proxy/server.py ./
USER 10000:10000
CMD ["python", "server.py"]
