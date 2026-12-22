#!/usr/bin/env bash
#
# One-command Docket release. Checks everything, stamps the version and
# changelog, runs the CI gates locally, commits, pushes, tags and watches
# the Release workflow. Safe to re-run after a failure: each step is
# skipped when it is already done.
#
# Usage:
#   tools/release.sh <version> [--dry-run] [--yes] [--no-watch] [--no-site]
#
#   --dry-run   Run every check and show what would change; write nothing.
#   --yes       Skip the confirmation before tagging and pushing.
#   --no-watch  Do not wait for the GitHub Actions run.
#   --no-site   Do not deploy the docs site (tools/deploy-site.sh) afterwards.
#
set -euo pipefail

SCRIPT_DIR="$(cd "$(dirname "${BASH_SOURCE[0]}")" && pwd)"
cd "$(dirname "$SCRIPT_DIR")"

VERSION=""
DRY_RUN=false
YES=false
WATCH=true
SITE=true

for arg in "$@"; do
    case "$arg" in
        --dry-run) DRY_RUN=true ;;
        --yes) YES=true ;;
        --no-watch) WATCH=false ;;
        --no-site) SITE=false ;;
        -h|--help) sed -n '2,15p' "$0" | sed 's/^# \{0,1\}//'; exit 0 ;;
        -*) echo "Unknown option: $arg" >&2; exit 2 ;;
        *) VERSION="$arg" ;;
    esac
done

die() { echo "ERROR: $*" >&2; exit 1; }
step() { printf '\n── %s\n' "$*"; }
note() { echo "  $*"; }
would() { echo "  [dry-run] $*"; }

[[ "$VERSION" =~ ^[0-9]+\.[0-9]+\.[0-9]+$ ]] || die "Usage: tools/release.sh <X.Y.Z> [--dry-run] [--yes] [--no-watch]"
TAG="v$VERSION"
CONST_FILE="app/Support/Docket.php"
TODAY="$(date +%Y-%m-%d)"

for tool in git composer gh php awk; do
    command -v "$tool" >/dev/null || die "$tool is required"
done

echo "Release $TAG$([[ "$DRY_RUN" == true ]] && echo ' (dry run)')"

step "Preflight"
[ -d .git ] || die "run inside the git repository"
[[ "$(git branch --show-current)" == "master" ]] || die "release from master (currently on $(git branch --show-current))"
git fetch -q origin master --tags || die "could not fetch origin"
[[ -z "$(git status --porcelain)" ]] || die "working tree is not clean; commit or stash first"

local_sha="$(git rev-parse HEAD)"
remote_sha="$(git rev-parse origin/master)"
if [[ "$local_sha" != "$remote_sha" ]]; then
    git merge-base --is-ancestor origin/master HEAD \
        || die "master is behind or diverged from origin/master; pull first"
    note "master is ahead of origin by $(git rev-list --count origin/master..HEAD) commit(s); they will be pushed"
fi

if git rev-parse -q --verify "refs/tags/$TAG" >/dev/null || git ls-remote --exit-code --tags origin "refs/tags/$TAG" >/dev/null 2>&1; then
    die "$TAG already exists; a released version is frozen"
fi

latest="$(git tag -l 'v[0-9]*.[0-9]*.[0-9]*' | sed 's/^v//' | sort -V | tail -1)"
if [[ -n "$latest" && "$(printf '%s\n%s\n' "$latest" "$VERSION" | sort -V | tail -1)" != "$VERSION" ]]; then
    die "$VERSION is not newer than the latest tag v$latest"
fi
note "latest release: v${latest:-none}; releasing: $TAG"

gh auth status >/dev/null 2>&1 || die "gh is not authenticated"

step "Version constant and changelog"
current="$(sed -n "s/.*public const VERSION = '\([^']*\)';.*/\1/p" "$CONST_FILE")"
[[ -n "$current" ]] || die "could not read VERSION from $CONST_FILE"
if [[ "$(printf '%s\n%s\n' "$current" "$VERSION" | sort -V | tail -1)" != "$VERSION" ]]; then
    die "$CONST_FILE has VERSION $current, newer than $VERSION"
fi

has_unreleased=false; grep -q '^## \[Unreleased\]' CHANGELOG.md && has_unreleased=true
has_version=false; grep -q "^## \[$VERSION\]" CHANGELOG.md && has_version=true

if [[ "$has_unreleased" == true && "$has_version" == true ]]; then
    die "CHANGELOG.md has both [Unreleased] and [$VERSION]; merge them first"
fi
if [[ "$has_unreleased" == true ]]; then
    body="$(awk '/^## \[Unreleased\]/{f=1;next} /^## \[/{f=0} f' CHANGELOG.md | grep -E '^\s*[-*] ' || true)"
    [[ -n "$body" ]] || die "[Unreleased] has no entries"
elif [[ "$has_version" == false ]]; then
    die "CHANGELOG.md has neither [Unreleased] nor [$VERSION]"
fi

changed=false
if [[ "$current" != "$VERSION" ]]; then
    changed=true
    if [[ "$DRY_RUN" == true ]]; then would "set VERSION $current → $VERSION"; else
        perl -pi -e "s/(public const VERSION = ')[^']*(';)/\${1}$VERSION\${2}/" "$CONST_FILE"
        note "VERSION $current → $VERSION"
    fi
else
    note "VERSION already $VERSION"
fi
if [[ "$has_unreleased" == true ]]; then
    changed=true
    if [[ "$DRY_RUN" == true ]]; then would "rename [Unreleased] → [$VERSION] - $TODAY"; else
        perl -pi -e "s/^## \[Unreleased\]/## [$VERSION] - $TODAY/" CHANGELOG.md
        note "changelog heading → [$VERSION] - $TODAY"
    fi
else
    note "changelog already has [$VERSION]"
fi

step "Release notes"
if [[ "$DRY_RUN" == true && "$has_unreleased" == true ]]; then
    would "notes will come from the [Unreleased] entries above"
else
    tools/release-notes.sh "$VERSION" | sed 's/^/  | /'
fi

step "Local gates (same as CI)"
if [[ "$DRY_RUN" == true && "$changed" == true ]]; then
    would "composer lint:test, composer stan, composer test (skipped: files not yet stamped)"
else
    if [[ ! -f .env ]]; then
        cp .env.example .env
    fi
    if ! grep -Eq '^APP_KEY=base64:.+' .env; then
        php artisan key:generate --ansi
    fi
    pnpm run build
    composer lint:test
    composer stan
    composer test
fi

step "Commit and push"
if [[ "$DRY_RUN" == true ]]; then
    would "commit \"Prepare Docket $TAG release\" (if files changed) and push master"
else
    if [[ -n "$(git status --porcelain)" ]]; then
        git add "$CONST_FILE" CHANGELOG.md
        [[ -z "$(git status --porcelain | grep -v -E "^(M|A) +($CONST_FILE|CHANGELOG.md)$" || true)" ]] \
            || die "unexpected changes appeared while releasing; review git status"
        git commit -q -m "Prepare Docket $TAG release"
        note "committed"
    fi
    if [[ "$(git rev-parse HEAD)" != "$(git rev-parse origin/master)" ]]; then
        git push origin master
    else
        note "master already pushed"
    fi
fi

step "CI on master"
if [[ "$DRY_RUN" == true ]]; then
    would "wait for the CI run on $(git rev-parse --short HEAD) to pass before tagging"
else
    head_sha="$(git rev-parse HEAD)"
    ci_id=""
    for _ in $(seq 1 30); do
        ci_id="$(gh run list --workflow=ci.yml --commit "$head_sha" --limit 1 --json databaseId --jq '.[0].databaseId // empty' 2>/dev/null || true)"
        [[ -n "$ci_id" ]] && break
        sleep 2
    done
    [[ -n "$ci_id" ]] || die "no CI run found for $head_sha; check: gh run list --workflow=ci.yml"
    gh run watch "$ci_id" --exit-status >/dev/null || die "CI failed on master, so nothing was tagged: gh run view $ci_id --log-failed"
    note "CI passed on $(git rev-parse --short HEAD)"
fi

step "Build and verify the release zip"
if [[ "$DRY_RUN" == true ]]; then
    would "tools/build-release.sh $VERSION && tools/verify-release.sh"
else
    tools/build-release.sh "$VERSION" >/dev/null
    tools/verify-release.sh "$VERSION" "build/docket-$VERSION.zip"
fi

step "Tag and release"
if [[ "$DRY_RUN" == true ]]; then
    would "tag $TAG on $(git rev-parse --short HEAD) and push it; the Release workflow then publishes"
    [[ "$SITE" == true ]] && tools/deploy-site.sh --dry-run
    echo; echo "Dry run complete. Nothing was changed."
    exit 0
fi

if [[ "$YES" != true ]]; then
    printf '  Tag %s at %s and push (starts the public release)? [y/N] ' "$TAG" "$(git rev-parse --short HEAD)"
    read -r reply
    [[ "$reply" == "y" || "$reply" == "Y" ]] || { echo "Stopped before tagging. Re-run to continue."; exit 1; }
fi

git tag -a "$TAG" -m "Docket $VERSION"
git push origin "$TAG"
note "pushed $TAG"

[[ "$WATCH" == true ]] || { echo; echo "Tag pushed. Track it: gh run list --workflow=release.yml"; exit 0; }

step "Release workflow"
run_id=""
for _ in $(seq 1 30); do
    run_id="$(gh run list --workflow=release.yml --commit "$(git rev-parse "$TAG^{commit}")" --limit 1 --json databaseId --jq '.[0].databaseId // empty' 2>/dev/null || true)"
    [[ -n "$run_id" ]] && break
    sleep 2
done
[[ -n "$run_id" ]] || die "workflow run did not start; check: gh run list --workflow=release.yml"
note "run $run_id"
gh run watch "$run_id" --exit-status || die "Release workflow failed: gh run view $run_id --log-failed"

step "Verify"
assets="$(gh release view "$TAG" --json assets --jq '.assets[].name')"
echo "$assets" | grep -qx "docket-$VERSION.zip" || die "release $TAG is missing docket-$VERSION.zip"
echo "$assets" | grep -qx "docket-$VERSION.zip.sha256" || die "release $TAG is missing the checksum"
git fetch -q origin dist
git log -1 --format=%s origin/dist | grep -q "dist: build $TAG" || die "dist branch was not updated for $TAG"

echo
echo "Released $TAG: $(gh release view "$TAG" --json url --jq .url)"

step "Docs site"
if [[ "$SITE" == true ]]; then
    if tools/deploy-site.sh; then
        :
    else
        echo "WARNING: the release is out, but the docs site deploy failed. Fix it, then run tools/deploy-site.sh." >&2
        exit 1
    fi
else
    note "skipped (--no-site); run tools/deploy-site.sh when ready"
fi
