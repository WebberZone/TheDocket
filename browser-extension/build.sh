#!/usr/bin/env bash
set -euo pipefail

script_dir="$(cd "$(dirname "${BASH_SOURCE[0]}")" && pwd)"
output_dir="$script_dir/dist"
staging_dir="$(mktemp -d)"
trap 'rm -rf "$staging_dir"' EXIT

mkdir -p "$output_dir"
rm -rf "$output_dir/docket-safari-extension"
rm -f "$output_dir/docket-chrome.zip" "$output_dir/docket-firefox.zip" \
    "$output_dir/docket-safari-extension.zip"

for browser in chrome firefox safari; do
    package_dir="$staging_dir/docket-$browser"
    mkdir -p "$package_dir/icons"
    cp "$script_dir/manifest.$browser.json" "$package_dir/manifest.json"
    cp "$script_dir/popup.html" "$script_dir/popup.js" "$script_dir/options.html" \
        "$script_dir/options.js" "$script_dir/logic.js" "$script_dir/pairing.js" "$script_dir/styles.css" \
        "$script_dir/PRIVACY.md" "$package_dir/"
    cp "$script_dir/icons/icon-128.png" "$package_dir/icons/"
    if [ "$browser" = safari ]; then
        cp -R "$package_dir" "$output_dir/docket-safari-extension"
        (cd "$package_dir" && zip -qr "$output_dir/docket-safari-extension.zip" .)
    else
        (cd "$package_dir" && zip -qr "$output_dir/docket-$browser.zip" .)
    fi
done

echo "Built packages in $output_dir"
