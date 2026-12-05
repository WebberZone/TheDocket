#!/usr/bin/env bash
#
# Print the changelog section for a version, to use as the GitHub
# release notes. Fails when the version has no section, so a release
# cannot go out with an unstamped changelog.
#
# Usage:
#   tools/release-notes.sh <version>
#
set -euo pipefail

version="${1:-}"
[ -n "$version" ] || { echo "Usage: $0 <version>" >&2; exit 2; }

changelog="CHANGELOG.md"
[ -f "$changelog" ] || { echo "$changelog not found" >&2; exit 1; }

section="$(awk -v v="$version" '
    /^## \[/ {
        if (seen) exit
        if (index($0, "[" v "]") == 4) { seen = 1; next }
    }
    seen { print }
' "$changelog")"

if [ -z "$section" ]; then
    echo "No [${version}] section found in ${changelog}; rename [Unreleased] first." >&2
    exit 1
fi

# Drop blank lines at the start and end of the section (portable awk;
# BSD sed cannot express this without GNU extensions).
printf '%s\n' "$section" | awk '
    { lines[++n] = $0 }
    END {
        first = 1; last = n
        while (first <= n && lines[first] == "") first++
        while (last >= first && lines[last] == "") last--
        for (i = first; i <= last; i++) print lines[i]
    }'
