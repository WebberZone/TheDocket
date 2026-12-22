#!/usr/bin/env bash
set -euo pipefail

version="${1:-}"
archive="${2:-}"

[[ "$version" =~ ^[0-9]+\.[0-9]+\.[0-9]+([.-][0-9A-Za-z.-]+)?$ ]] || { echo "Usage: $0 <version> <zip>" >&2; exit 2; }
[ -f "$archive" ] || { echo "Release zip not found: $archive" >&2; exit 1; }

root="docket-${version}"
listing="$(mktemp)"
trap 'rm -f "$listing"' EXIT
unzip -Z1 "$archive" > "$listing"

while IFS= read -r entry; do
    case "$entry" in
        "$root/tests"|"$root/tests/"*|"$root/.github"|"$root/.github/"*|"$root/node_modules"|"$root/node_modules/"*|"$root/tools"|"$root/tools/"*|"$root/services"|"$root/services/"*|"$root/browser-extension"|"$root/browser-extension/"*)
            echo "Dev content must not ship: $entry" >&2
            exit 1
            ;;
        "$root/brand-assets"|"$root/brand-assets/"*)
            echo "Brand source assets must not ship: $entry" >&2
            exit 1
            ;;
        "$root/phpstan.neon"|"$root/pint.json"|"$root/phpunit.xml"|"$root/composer.lock"|"$root/package.json"|"$root/pnpm-lock.yaml"|"$root/pnpm-workspace.yaml"|"$root/vite.config.js"|"$root/AGENTS.md"|"$root/CLAUDE.md"|"$root/CHANGELOG.md")
            echo "Dev file must not ship: $entry" >&2
            exit 1
            ;;
        "$root/.env"|"$root/.env.backup"|"$root/.env.production"|"$root/.env.local"|"$root/.git"|"$root/.git/"*|"$root/database/"*.sqlite|"$root/database/"*.sqlite-*)
            echo "Local state must not ship: $entry" >&2
            exit 1
            ;;
        "$root/storage/logs/"*)
            if [ "$entry" != "$root/storage/logs/" ] && [ "$entry" != "$root/storage/logs/.gitignore" ]; then
                echo "Local state must not ship: $entry" >&2
                exit 1
            fi
            ;;
    esac
done < "$listing"

aws_data_prefix="$root/vendor/aws/aws-sdk-php/src/data/"
aws_s3_model="${aws_data_prefix}s3/2006-03-01/api-2.json.php"
aws_src_prefix="$root/vendor/aws/aws-sdk-php/src/"
aws_s3_client="${aws_src_prefix}S3/S3Client.php"
aws_ses_model="${aws_data_prefix}sesv2/2019-09-27/api-2.json.php"
aws_ses_client="${aws_src_prefix}SesV2/SesV2Client.php"
if ! grep -F -x -q -- "$aws_s3_model" "$listing"; then
    echo "Required S3 API model is missing: $aws_s3_model" >&2
    exit 1
fi
if ! grep -F -x -q -- "$aws_s3_client" "$listing"; then
    echo "Required S3 client is missing: $aws_s3_client" >&2
    exit 1
fi

for required in "$aws_ses_model" "$aws_ses_client"; do
    if ! grep -F -x -q -- "$required" "$listing"; then
        echo "Required SES file is missing: $required" >&2
        exit 1
    fi
done

while IFS= read -r entry; do
    case "$entry" in
        "$aws_data_prefix"*/*)
            service="${entry#"$aws_data_prefix"}"
            service="${service%%/*}"
            if [ "$service" != s3 ] && [ "$service" != sesv2 ]; then
                echo "Unused AWS service models must not ship: $entry" >&2
                exit 1
            fi
            ;;
    esac
done < "$listing"

while IFS= read -r entry; do
    case "$entry" in
        "$aws_src_prefix"*/*Client.php)
            service="${entry#"$aws_src_prefix"}"
            service="${service%%/*}"
            if [ "$service" != S3 ] && [ "$service" != SesV2 ]; then
                echo "Unused AWS service client must not ship: $entry" >&2
                exit 1
            fi
            ;;
    esac
done < "$listing"

for required in artisan vendor/autoload.php public/index.php public/build/manifest.json app/Support/Docket.php .env.example config/app.php database/migrations/; do
    if ! grep -F -x -q -- "$root/$required" "$listing"; then
        echo "Required release file is missing: $root/$required" >&2
        exit 1
    fi
done

shortcut="$root/resources/downloads/Share to Docket.shortcut"
if ! grep -F -x -q -- "$shortcut" "$listing"; then
    echo "Required release file is missing: $shortcut" >&2
    exit 1
fi

for stale in resources/downloads/save-to-docket.shortcut resources/downloads/Share-to-Docket.shortcut; do
    if grep -F -x -q -- "$root/$stale" "$listing"; then
        echo "Stale Shortcut filename must not ship: $root/$stale" >&2
        exit 1
    fi
done

echo "Release zip verified: $archive"
