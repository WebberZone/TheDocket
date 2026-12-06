#!/usr/bin/env bash
set -euo pipefail

script_dir="$(cd "$(dirname "${BASH_SOURCE[0]}")" && pwd)"
output_dir="$script_dir/dist"
staging_dir="$(mktemp -d)"
trap 'rm -rf "$staging_dir"' EXIT

mkdir -p "$output_dir"
rm -f "$output_dir/docket-chrome.zip" "$output_dir/docket-firefox.zip"

for browser in chrome firefox; do
    package_dir="$staging_dir/docket-$browser"
    mkdir -p "$package_dir/icons"
    cp "$script_dir/manifest.$browser.json" "$package_dir/manifest.json"
    cp "$script_dir/popup.html" "$script_dir/popup.js" "$script_dir/options.html" \
        "$script_dir/options.js" "$script_dir/logic.js" "$script_dir/styles.css" \
        "$script_dir/PRIVACY.md" "$package_dir/"
    cp "$script_dir/icons/icon-128.png" "$package_dir/icons/"
    (cd "$package_dir" && zip -qr "$output_dir/docket-$browser.zip" .)
done

echo "Built packages in $output_dir"
