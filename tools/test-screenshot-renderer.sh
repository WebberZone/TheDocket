#!/usr/bin/env bash
set -euo pipefail

repo_dir="$(cd "$(dirname "${BASH_SOURCE[0]}")/.." && pwd)"
renderer_dir="$repo_dir/services/screenshot-renderer"
export COMPOSE_PROJECT_NAME="docket-renderer-test-$$"
export DOCKET_SCREENSHOT_API_TOKEN="$(openssl rand -hex 32)"

cd "$renderer_dir"
trap 'docker compose -f compose.yaml -f compose.test.yaml down --volumes --remove-orphans' EXIT

docker compose -f compose.yaml -f compose.test.yaml config --quiet
if ! docker compose -f compose.yaml -f compose.test.yaml up --build --detach --wait api worker proxy private-sink; then
    docker compose -f compose.yaml -f compose.test.yaml logs --no-color api queue-init worker proxy
    exit 1
fi
if ! docker compose -f compose.yaml -f compose.test.yaml run --build --rm api-smoke; then
    docker compose -f compose.yaml -f compose.test.yaml logs --no-color api queue-init worker proxy private-sink
    exit 1
fi
sink_logs="$(docker compose -f compose.yaml -f compose.test.yaml logs --no-color private-sink)"
if [[ "$sink_logs" == *"REQUEST /"* ]]; then
    echo "The browser reached the private-network sink directly." >&2
    exit 1
fi
docker compose -f compose.yaml -f compose.test.yaml run --build --rm browser-test
