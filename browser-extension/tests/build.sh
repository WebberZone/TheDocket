#!/usr/bin/env bash
set -euo pipefail

script_dir="$(cd "$(dirname "${BASH_SOURCE[0]}")/.." && pwd)"
packages="$script_dir/dist"
work="$(mktemp -d)"
trap 'rm -rf "$work"' EXIT

"$script_dir/build.sh"

for browser in chrome firefox; do
    archive="$packages/docket-$browser.zip"
    listing="$work/$browser.txt"
    [ -f "$archive" ] || { echo "Missing $browser package." >&2; exit 1; }
    unzip -Z1 "$archive" > "$listing"

    for required in "manifest.json" "popup.html" "popup.js" "options.html" \
        "options.js" "logic.js" "PRIVACY.md" "icons/icon-128.png"; do
        grep -F -x -q -- "$required" "$listing" || { echo "$browser package is missing $required." >&2; exit 1; }
    done

    if grep -E -q '/(tests|dist)/|manifest\.(chrome|firefox)\.json|build\.sh' "$listing"; then
        echo "$browser package contains development files." >&2
        exit 1
    fi
done
