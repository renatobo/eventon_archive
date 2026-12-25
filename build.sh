#!/bin/bash
#
# Package the plugin for a GitHub release asset.
#
# The zip contains a single top-level directory named for the plugin slug.
# That name is the key WordPress uses to recognise an installed copy, so it
# must stay eventon_archive: a different one installs a second plugin beside
# the first and orphans its cache and schedule.
#
# The file list is explicit so development files cannot leak into a release.
# Nothing is compiled: this only copies and zips.

set -euo pipefail

PLUGIN_SLUG="eventon_archive"
PLUGIN_FILE="eventon_archive.php"

cd "$(dirname "$0")"

VERSION="$(sed -n 's/^[[:space:]]*\*[[:space:]]*Version:[[:space:]]*//p' "$PLUGIN_FILE" | head -n 1 | tr -d '[:space:]')"
CONST_VERSION="$(sed -n "s/^define( 'EVENTON_ARCHIVE_VERSION', '\([^']*\)' ).*/\1/p" "$PLUGIN_FILE" | head -n 1)"

if [[ -z "$VERSION" || "$VERSION" != "$CONST_VERSION" ]]; then
  echo "Version mismatch: header '$VERSION', EVENTON_ARCHIVE_VERSION '$CONST_VERSION'" >&2
  exit 1
fi

for f in "$PLUGIN_FILE" includes/*.php blocks/archive/*.php; do
  php -l "$f" >/dev/null || { echo "$f has a syntax error." >&2; exit 1; }
done

STAGE="$(mktemp -d)"
trap 'rm -rf "$STAGE"' EXIT
mkdir -p "$STAGE/$PLUGIN_SLUG/includes" "$STAGE/$PLUGIN_SLUG/blocks/archive" "$STAGE/$PLUGIN_SLUG/assets" dist

cp "$PLUGIN_FILE" readme.txt README.md CHANGELOG.md LICENSE "$STAGE/$PLUGIN_SLUG/"
cp includes/*.php "$STAGE/$PLUGIN_SLUG/includes/"
cp blocks/archive/* "$STAGE/$PLUGIN_SLUG/blocks/archive/"
cp assets/* "$STAGE/$PLUGIN_SLUG/assets/"
find "$STAGE" -name '.DS_Store' -delete

ZIP="$PWD/dist/$PLUGIN_SLUG-$VERSION.zip"
rm -f "$ZIP"
( cd "$STAGE" && zip -rq "$ZIP" "$PLUGIN_SLUG" )

LISTING="$(unzip -Z1 "$ZIP")"
[[ "$(awk -F/ '{print $1}' <<<"$LISTING" | sort -u)" == "$PLUGIN_SLUG" ]] \
  || { echo "zip must contain exactly one top-level $PLUGIN_SLUG/ folder" >&2; exit 1; }

echo "Built $ZIP ($(wc -l <<<"$LISTING" | tr -d ' ') entries)"
