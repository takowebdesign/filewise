#!/usr/bin/env bash
# Build release zips into dist/:
#   filewise.zip        self-hosted build (GitHub updater included)
#   tako-filewise.zip   WordPress.org build (slug tako-filewise, no updater, no Update URI header)
# The self-hosted build keeps the "filewise" folder so existing installs keep updating.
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
# The folder and main file must match the WordPress.org slug.
mv "$TMP/filewise" "$TMP/tako-filewise"
mv "$TMP/tako-filewise/filewise.php" "$TMP/tako-filewise/tako-filewise.php"
(cd "$TMP" && rm -f "$DIST/tako-filewise.zip" && zip -qr "$DIST/tako-filewise.zip" tako-filewise)

echo "Built: $DIST/filewise.zip and $DIST/tako-filewise.zip"
