#!/usr/bin/env bash
set -euo pipefail

version="${1:-}"
[[ "$version" =~ ^[0-9]+\.[0-9]+\.[0-9]+([.-][0-9A-Za-z.-]+)?$ ]] || { echo "Usage: $0 <version>" >&2; exit 2; }

script_dir="$(cd "$(dirname "${BASH_SOURCE[0]}")" && pwd)"
repo_dir="$(dirname "$script_dir")"

cd "$repo_dir"
[ -d .git ] || { echo "must run inside the git repository" >&2; exit 1; }

out_dir="build/docket-renderer-${version}"
archive="build/docket-renderer-${version}.zip"

rm -rf "$out_dir" "$archive"
mkdir -p "$out_dir"
git archive HEAD services/screenshot-renderer | tar -x -C "$out_dir"
mv "$out_dir/services/screenshot-renderer"/* "$out_dir/"
mv "$out_dir/services/screenshot-renderer/.env.example" "$out_dir/.env.example"
rm -rf "$out_dir/services"
rm -rf "$out_dir/controller/__pycache__" "$out_dir/proxy/__pycache__" "$out_dir/worker/__pycache__" "$out_dir/tests"
rm -f "$out_dir/compose.test.yaml" "$out_dir"/*.pyc "$out_dir"/.env
find "$out_dir" -type f -name 'test_*.py' -delete
printf '%s\n' "$version" > "$out_dir/VERSION"

(cd build && zip -qr "docket-renderer-${version}.zip" "docket-renderer-${version}")

echo "Built $out_dir and $archive"
