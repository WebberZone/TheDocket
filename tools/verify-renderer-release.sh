#!/usr/bin/env bash
set -euo pipefail

version="${1:-}"
archive="${2:-}"

[[ "$version" =~ ^[0-9]+\.[0-9]+\.[0-9]+([.-][0-9A-Za-z.-]+)?$ ]] || { echo "Usage: $0 <version> <zip>" >&2; exit 2; }
[ -f "$archive" ] || { echo "Renderer release zip not found: $archive" >&2; exit 1; }

root="docket-renderer-${version}"
listing="$(mktemp)"
trap 'rm -f "$listing"' EXIT
unzip -Z1 "$archive" > "$listing"

while IFS= read -r entry; do
    case "$entry" in
        "$root/tests"|"$root/tests/"*|"$root/compose.test.yaml"|"$root/.env"|"$root"/*/test_*.py|"$root"/*/*/test_*.py|"$root"/*/__pycache__/*|"$root"/*.pyc|"$root"/*/*.pyc|"$root"/*/*/*.pyc|"$root/.git"|"$root/.git/"*)
            echo "Test or local content must not ship: $entry" >&2
            exit 1
            ;;
    esac
done < "$listing"

for required in VERSION .env.example compose.yaml controller/Dockerfile controller/server.py proxy/Dockerfile proxy/guard.py proxy/server.py worker/Dockerfile worker/worker.py; do
    if ! grep -F -x -q -- "$root/$required" "$listing"; then
        echo "Required renderer file is missing: $root/$required" >&2
        exit 1
    fi
done

if [ "$(unzip -p "$archive" "$root/VERSION")" != "$version" ]; then
    echo "Renderer VERSION does not match the archive name." >&2
    exit 1
fi

echo "Renderer release zip verified: $archive"
