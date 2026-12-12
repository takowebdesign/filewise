#!/usr/bin/env bash
# Build release zips into dist/:
#   filewise.zip        self-hosted build (GitHub updater included)
#   filewise-wporg.zip  WordPress.org build (no updater, no Update URI header)
set -euo pipefail
ROOT="$(cd "$(dirname "$0")/.." && pwd)"
DIST="$ROOT/dist"
TMP="$(mktemp -d)"
trap 'rm -rf "$TMP"' EXIT
mkdir -p "$DIST"

# Only files tracked by git, minus dev files listed in .gitattributes (export-ignore).
git -C "$ROOT" archive --format=tar --prefix=filewise/ HEAD | tar -x -C "$TMP"
(cd "$TMP" && rm -f "$DIST/filewise.zip" && zip -qr "$DIST/filewise.zip" filewise)

# WordPress.org build.
rm -f "$TMP/filewise/includes/class-updater.php"
sed -i '/^ \* Update URI:/d' "$TMP/filewise/filewise.php"
# WordPress.org loads language packs itself.
sed -i '/load_plugin_textdomain(/d' "$TMP/filewise/includes/class-plugin.php"
# Drop GitHub-update notes from the readme.
sed -i -e '/^= How do updates work? =$/,/^== /{/^== /!d}' -e '/filewise_update_repo/d' "$TMP/filewise/readme.txt"
(cd "$TMP" && rm -f "$DIST/filewise-wporg.zip" && zip -qr "$DIST/filewise-wporg.zip" filewise)

echo "Built: $DIST/filewise.zip and $DIST/filewise-wporg.zip"
