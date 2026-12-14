#!/usr/bin/env bash
# Builds the upload package for shared PHP/MySQL hosting (Hostinger WordPress hosting).
# Output: hostinger/dist/adsl-hostinger.zip — extract it into the site's public_html.
set -euo pipefail

HERE="$(cd "$(dirname "$0")" && pwd)"
ROOT="$(dirname "$HERE")"
OUT="$HERE/dist"
SITE="$OUT/public_html"

rm -rf "$OUT"
mkdir -p "$SITE"

# 1. React app, built for same-domain use: API at /api/v1, images at /uploads.
(
  cd "$ROOT/frontend"
  VITE_API_BASE_URL=/api/v1 VITE_SERVER_ORIGIN= VITE_IMAGES_FIELD='images[]' \
    npx vite build --outDir "$SITE" --emptyOutDir
)

# 2. PHP backend, installer and Apache rules (trailing /. also copies dotfiles).
cp -R "$HERE/php/." "$SITE/"

# 3. Demo photos for the optional demo ads.
cp "$HERE"/demo-images/*.jpg "$SITE/uploads/ads/"

# 4. One-time setup code that install.php asks for (proves you can open the server's files).
LC_ALL=C tr -dc 'A-HJ-NP-Z2-9' < /dev/urandom | head -c 12 > "$SITE/api/private/setup-code.txt" || true

find "$SITE" -name '.DS_Store' -delete
find "$SITE" -name '.gitkeep' -delete

# 5. Zip the CONTENTS of public_html (so extracting inside public_html puts files in the right place).
(cd "$SITE" && zip -qr -X "$OUT/adsl-hostinger.zip" . -x '*.DS_Store')

echo "Built: $OUT/adsl-hostinger.zip ($(du -h "$OUT/adsl-hostinger.zip" | cut -f1))"
echo "Setup code (also inside the zip at api/private/setup-code.txt): $(cat "$SITE/api/private/setup-code.txt")"
