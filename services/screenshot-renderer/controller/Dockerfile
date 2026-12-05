FROM python:3.12-slim-bookworm

ENV PYTHONDONTWRITEBYTECODE=1 PYTHONUNBUFFERED=1

RUN groupadd --gid 10000 docket && useradd --uid 10002 --gid docket --no-create-home --shell /usr/sbin/nologin docket
WORKDIR /app
COPY proxy/guard.py ./
COPY controller/server.py ./
USER 10002:10000
CMD ["python", "server.py"]
