#!/usr/bin/env bash
set -euo pipefail

repo="$(cd "$(dirname "${BASH_SOURCE[0]}")/../.." && pwd)"
work="$(mktemp -d)"
trap 'rm -rf "$work"' EXIT
mkdir -p "$work/tools" "$work/docket-1.2.3/vendor" "$work/docket-1.2.3/public/build" \
    "$work/docket-1.2.3/app/Support" "$work/docket-1.2.3/config" "$work/docket-1.2.3/database/migrations"
cp "$repo/tools/release-notes.sh" "$repo/tools/verify-release.sh" "$repo/tools/verify-renderer-release.sh" "$work/tools/"
cp "$repo/tools/build-release.sh" "$work/tools/"
cp "$repo/tools/build-renderer-release.sh" "$work/tools/"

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
touch "$root/artisan" "$root/vendor/autoload.php" "$root/public/index.php" \
    "$root/public/build/manifest.json" "$root/app/Support/Docket.php" \
    "$root/.env.example" "$root/config/app.php" "$root/database/migrations/001.php"
mkdir -p "$root/storage/logs"
touch "$root/storage/logs/.gitignore"
(cd "$work" && zip -qr release.zip docket-1.2.3)
(cd "$work" && tools/verify-release.sh 1.2.3 release.zip)

touch "$root/storage/logs/laravel.log"
(cd "$work" && zip -qr release.zip docket-1.2.3)
if (cd "$work" && tools/verify-release.sh 1.2.3 release.zip); then
    echo 'Release verifier accepted a log file.' >&2
    exit 1
fi
rm "$root/storage/logs/laravel.log"

mkdir -p "$root/tools"
touch "$root/tools/dev.sh"
(cd "$work" && zip -qr release.zip docket-1.2.3)
if (cd "$work" && tools/verify-release.sh 1.2.3 release.zip); then
    echo 'Release verifier accepted the dev tools directory.' >&2
    exit 1
fi
rm -rf "$root/tools"
mkdir -p "$root/services/screenshot-renderer"
touch "$root/services/screenshot-renderer/server.py"
(cd "$work" && zip -qr release.zip docket-1.2.3)
if (cd "$work" && tools/verify-release.sh 1.2.3 release.zip); then
    echo 'Release verifier accepted the optional renderer source.' >&2
    exit 1
fi

renderer="$work/docket-renderer-1.2.3"
mkdir -p "$renderer/controller" "$renderer/proxy" "$renderer/worker"
touch "$renderer/VERSION" "$renderer/.env.example" "$renderer/compose.yaml" \
    "$renderer/controller/Dockerfile" "$renderer/controller/server.py" "$renderer/proxy/Dockerfile" \
    "$renderer/proxy/guard.py" "$renderer/proxy/server.py" "$renderer/worker/Dockerfile" "$renderer/worker/worker.py"
printf '1.2.3\n' > "$renderer/VERSION"
(cd "$work" && zip -qr renderer-release.zip docket-renderer-1.2.3)
(cd "$work" && tools/verify-renderer-release.sh 1.2.3 renderer-release.zip)

mkdir -p "$renderer/tests"
touch "$renderer/tests/test_renderer.py"
(cd "$work" && zip -qr renderer-release.zip docket-renderer-1.2.3)
if (cd "$work" && tools/verify-renderer-release.sh 1.2.3 renderer-release.zip); then
    echo 'Renderer release verifier accepted tests.' >&2
    exit 1
fi
rm -rf "$renderer/tests"

renderer_repo="$work/renderer-repo"
mkdir -p "$renderer_repo/services/screenshot-renderer/controller" "$renderer_repo/services/screenshot-renderer/proxy" \
    "$renderer_repo/services/screenshot-renderer/worker" "$renderer_repo/tools"
cp "$repo/tools/build-renderer-release.sh" "$repo/tools/verify-renderer-release.sh" "$renderer_repo/tools/"
touch "$renderer_repo/services/screenshot-renderer/.env.example" "$renderer_repo/services/screenshot-renderer/compose.yaml" \
    "$renderer_repo/services/screenshot-renderer/controller/Dockerfile" "$renderer_repo/services/screenshot-renderer/controller/server.py" \
    "$renderer_repo/services/screenshot-renderer/proxy/Dockerfile" "$renderer_repo/services/screenshot-renderer/proxy/guard.py" \
    "$renderer_repo/services/screenshot-renderer/proxy/server.py" "$renderer_repo/services/screenshot-renderer/worker/Dockerfile" \
    "$renderer_repo/services/screenshot-renderer/worker/worker.py" \
    "$renderer_repo/services/screenshot-renderer/controller/test_server.py" \
    "$renderer_repo/services/screenshot-renderer/compose.test.yaml"
(cd "$renderer_repo" && git init -q && git add -A && git -c user.name=Test -c user.email=test@example.com commit -qm fixture)
(cd "$renderer_repo" && tools/build-renderer-release.sh 1.2.3)
(cd "$renderer_repo" && tools/verify-renderer-release.sh 1.2.3 build/docket-renderer-1.2.3.zip)
if unzip -Z1 "$renderer_repo/build/docket-renderer-1.2.3.zip" | rg -q 'test_server|compose.test|__pycache__|\.env$'; then
    echo 'Renderer build included test or private environment content.' >&2
    exit 1
fi
unzip -Z1 "$renderer_repo/build/docket-renderer-1.2.3.zip" | grep -F -q 'docket-renderer-1.2.3/.env.example'

if "$repo/tools/build-release.sh" '../../unsafe'; then
    echo 'Release builder accepted an unsafe version string.' >&2
    exit 1
fi
