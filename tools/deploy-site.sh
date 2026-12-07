#!/usr/bin/env bash
#
# Build and deploy the marketing and docs site (site/) to Cloudflare
# Workers using the local Wrangler login, then check the live site.
#
# Usage:
#   tools/deploy-site.sh [--dry-run]
#
set -euo pipefail

SCRIPT_DIR="$(cd "$(dirname "${BASH_SOURCE[0]}")" && pwd)"
cd "$(dirname "$SCRIPT_DIR")/site"

DRY_RUN=false
[[ "${1:-}" == "--dry-run" ]] && DRY_RUN=true

SITE_URL="https://thedocket.uk"

command -v npm >/dev/null || { echo "npm is required" >&2; exit 1; }
[ -d node_modules ] || { echo "run 'npm ci' in site/ first" >&2; exit 1; }

if [[ "$DRY_RUN" == true ]]; then
    npm run build >/dev/null
    echo "  [dry-run] site builds; would run wrangler deploy"
    exit 0
fi

npx wrangler whoami >/dev/null 2>&1 || { echo "Wrangler is not logged in: run 'npx wrangler login' in site/" >&2; exit 1; }

npm run deploy

status="$(curl -s -o /dev/null -w '%{http_code}' "$SITE_URL/")"
[[ "$status" == "200" ]] || { echo "Deployed, but $SITE_URL returned HTTP $status" >&2; exit 1; }
echo "Docs site deployed: $SITE_URL"
