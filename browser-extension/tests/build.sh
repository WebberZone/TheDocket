#!/usr/bin/env bash
set -euo pipefail

script_dir="$(cd "$(dirname "${BASH_SOURCE[0]}")/.." && pwd)"
packages="$script_dir/dist"
work="$(mktemp -d)"
trap 'rm -rf "$work"' EXIT

"$script_dir/build.sh"

for browser in chrome firefox safari; do
    archive="$packages/docket-$browser.zip"
    if [ "$browser" = safari ]; then
        archive="$packages/docket-safari-extension.zip"
    fi
    listing="$work/$browser.txt"
    [ -f "$archive" ] || { echo "Missing $browser package." >&2; exit 1; }
    unzip -Z1 "$archive" > "$listing"

    for required in "manifest.json" "popup.html" "popup.js" "options.html" \
        "options.js" "logic.js" "pairing.js" "PRIVACY.md" "icons/icon-128.png"; do
        grep -F -x -q -- "$required" "$listing" || { echo "$browser package is missing $required." >&2; exit 1; }
    done

    if grep -E -q '/(tests|dist)/|manifest\.(chrome|firefox|safari)\.json|build\.sh' "$listing"; then
        echo "$browser package contains development files." >&2
        exit 1
    fi
done

for required in manifest.json popup.html popup.js options.html options.js logic.js pairing.js PRIVACY.md icons/icon-128.png; do
    [ -f "$packages/docket-safari-extension/$required" ] || { echo "Safari extension folder is missing $required." >&2; exit 1; }
done

node --input-type=module - "$packages/docket-safari-extension/manifest.json" <<'NODE'
import assert from 'node:assert/strict';
import { readFile } from 'node:fs/promises';

const manifest = JSON.parse(await readFile(process.argv[2], 'utf8'));
assert.equal(manifest.manifest_version, 3);
assert.deepEqual(manifest.permissions, ['activeTab', 'storage']);
assert.ok(manifest.optional_host_permissions.includes('https://*/*'));
assert.equal('host_permissions' in manifest, false);
assert.equal('content_scripts' in manifest, false);
NODE
