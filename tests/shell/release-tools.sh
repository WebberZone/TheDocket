#!/usr/bin/env bash
set -euo pipefail

repo="$(cd "$(dirname "${BASH_SOURCE[0]}")/../.." && pwd)"
work="$(mktemp -d)"
trap 'rm -rf "$work"' EXIT
mkdir -p "$work/tools" "$work/docket-1.2.3/vendor" "$work/docket-1.2.3/public/build" \
    "$work/docket-1.2.3/resources/downloads" \
    "$work/docket-1.2.3/app/Support" "$work/docket-1.2.3/config" "$work/docket-1.2.3/database/migrations"
cp "$repo/tools/release-notes.sh" "$repo/tools/verify-release.sh" "$work/tools/"
cp "$repo/tools/build-release.sh" "$work/tools/"

mkdir -p "$work/dist-payload/public" "$work/dist-payload/database" "$work/dist-payload/storage/framework" "$work/dist-payload/bootstrap/cache"
cp "$repo/tools/dist.gitignore" "$work/dist-payload/.gitignore"
touch "$work/dist-payload/.env.example" "$work/dist-payload/.env" "$work/dist-payload/public/.htaccess" \
    "$work/dist-payload/database/.gitignore" "$work/dist-payload/database/database.sqlite" \
    "$work/dist-payload/storage/framework/.gitignore" "$work/dist-payload/bootstrap/cache/.gitignore"
(cd "$work/dist-payload" && git init -q && git add -A)
for required in .gitignore .env.example public/.htaccess database/.gitignore storage/framework/.gitignore bootstrap/cache/.gitignore; do
    if ! (cd "$work/dist-payload" && git cat-file -e ":$required"); then
        echo "dist ignore rules excluded a required runtime file: $required" >&2
        exit 1
    fi
done
if (cd "$work/dist-payload" && git cat-file -e :database/database.sqlite 2>/dev/null); then
    echo 'dist ignore rules staged the local database.' >&2
    exit 1
fi

cat > "$work/CHANGELOG.md" <<'EOF'
## [Unreleased]

## [1.2.3] - 2026-12-05

### Fixed

- The test section is extracted.

## [1.2.2] - 2026-11-01

- Older content is excluded.
EOF

(cd "$work" && tools/release-notes.sh 1.2.3 > notes.md)
grep -F -q 'The test section is extracted.' "$work/notes.md"
if grep -F -q 'Older content is excluded.' "$work/notes.md"; then
    echo 'Release notes included a previous version.' >&2
    exit 1
fi

root="$work/docket-1.2.3"
rebuild_release_zip() {
    rm -f "$work/release.zip"
    (cd "$work" && zip -qr release.zip docket-1.2.3)
}
touch "$root/artisan" "$root/vendor/autoload.php" "$root/public/index.php" \
    "$root/public/build/manifest.json" "$root/app/Support/Docket.php" \
    "$root/.env.example" "$root/config/app.php" "$root/database/migrations/001.php"
cp "$repo/resources/downloads/Share to Docket.shortcut" "$root/resources/downloads/Share to Docket.shortcut"
mkdir -p "$root/storage/logs"
touch "$root/storage/logs/.gitignore"
mkdir -p "$root/vendor/aws/aws-sdk-php/src/data/s3/2006-03-01"
mkdir -p "$root/vendor/aws/aws-sdk-php/src/S3"
touch "$root/vendor/aws/aws-sdk-php/src/data/s3/2006-03-01/api-2.json.php" \
    "$root/vendor/aws/aws-sdk-php/src/S3/S3Client.php"
mkdir -p "$root/vendor/aws/aws-sdk-php/src/data/sesv2/2019-09-27" "$root/vendor/aws/aws-sdk-php/src/SesV2"
touch "$root/vendor/aws/aws-sdk-php/src/data/sesv2/2019-09-27/api-2.json.php" \
    "$root/vendor/aws/aws-sdk-php/src/SesV2/SesV2Client.php"
rebuild_release_zip
(cd "$work" && tools/verify-release.sh 1.2.3 release.zip)
unzip -p "$work/release.zip" "docket-1.2.3/resources/downloads/Share to Docket.shortcut" \
    | cmp - "$repo/resources/downloads/Share to Docket.shortcut"

for stale in save-to-docket.shortcut Share-to-Docket.shortcut; do
    cp "$repo/resources/downloads/Share to Docket.shortcut" "$root/resources/downloads/$stale"
    rebuild_release_zip
    if (cd "$work" && tools/verify-release.sh 1.2.3 release.zip); then
        echo "Release verifier accepted the stale Shortcut filename: $stale" >&2
        exit 1
    fi
    rm "$root/resources/downloads/$stale"
done

rm "$root/resources/downloads/Share to Docket.shortcut"
rebuild_release_zip
if (cd "$work" && tools/verify-release.sh 1.2.3 release.zip); then
    echo 'Release verifier accepted an archive without the iPhone Shortcut.' >&2
    exit 1
fi
cp "$repo/resources/downloads/Share to Docket.shortcut" "$root/resources/downloads/Share to Docket.shortcut"

mkdir -p "$root/vendor/aws/aws-sdk-php/src/data/unneeded"
touch "$root/vendor/aws/aws-sdk-php/src/data/unneeded/api-2.json.php"
rebuild_release_zip
if (cd "$work" && tools/verify-release.sh 1.2.3 release.zip); then
    echo 'Release verifier accepted unused AWS service models.' >&2
    exit 1
fi
rm -rf "$root/vendor/aws/aws-sdk-php/src/data/unneeded"

mkdir -p "$root/vendor/aws/aws-sdk-php/src/SageMaker"
touch "$root/vendor/aws/aws-sdk-php/src/SageMaker/SageMakerClient.php"
rebuild_release_zip
if (cd "$work" && tools/verify-release.sh 1.2.3 release.zip); then
    echo 'Release verifier accepted unused AWS service clients.' >&2
    exit 1
fi
rm -rf "$root/vendor/aws/aws-sdk-php/src/SageMaker"

touch "$root/storage/logs/laravel.log"
rebuild_release_zip
if (cd "$work" && tools/verify-release.sh 1.2.3 release.zip); then
    echo 'Release verifier accepted a log file.' >&2
    exit 1
fi
rm "$root/storage/logs/laravel.log"

mkdir -p "$root/tools"
touch "$root/tools/dev.sh"
rebuild_release_zip
if (cd "$work" && tools/verify-release.sh 1.2.3 release.zip); then
    echo 'Release verifier accepted the dev tools directory.' >&2
    exit 1
fi
rm -rf "$root/tools"

mkdir -p "$root/browser-extension"
touch "$root/browser-extension/manifest.json"
rebuild_release_zip
if (cd "$work" && tools/verify-release.sh 1.2.3 release.zip); then
    echo 'Release verifier accepted browser add-on files.' >&2
    exit 1
fi
rm -rf "$root/browser-extension"

mkdir -p "$root/brand-assets"
touch "$root/brand-assets/wordmark.svg"
rebuild_release_zip
if (cd "$work" && tools/verify-release.sh 1.2.3 release.zip); then
    echo 'Release verifier accepted brand source assets.' >&2
    exit 1
fi
rm -rf "$root/brand-assets"

if "$repo/tools/build-release.sh" '../../unsafe'; then
    echo 'Release builder accepted an unsafe version string.' >&2
    exit 1
fi
