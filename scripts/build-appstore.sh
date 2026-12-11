#!/usr/bin/env bash
#
# Build a Nextcloud App Store release archive for Deck Flows.
#
# Requirements: openssl, tar. The signing key must be at
#   ~/.nextcloud/certificates/deckflows.key
# and the signed certificate at
#   ~/.nextcloud/certificates/deckflows.crt
#
# Usage: bash scripts/build-appstore.sh
#
# Output (in ./build):
#   deckflows.tar.gz      upload this to https://apps.nextcloud.com/developer/apps/releases/new
#   deckflows.tar.gz.sig   base64 signature to paste into the release form

set -euo pipefail

APP_ID="deckflows"
ROOT="$(cd "$(dirname "$0")/.." && pwd)"
VERSION="$(sed -n 's:.*<version>\(.*\)</version>.*:\1:p' "$ROOT/appinfo/info.xml" | head -n1)"
CERT_DIR="${HOME}/.nextcloud/certificates"
KEY="${CERT_DIR}/${APP_ID}.key"
CRT="${CERT_DIR}/${APP_ID}.crt"
OUT="${ROOT}/build"
STAGE="${OUT}/${APP_ID}"

if [ ! -f "$KEY" ]; then
  echo "!! Missing $KEY - generate a CSR/key first (see PUBLISHING.md)." >&2
  exit 1
fi
if [ ! -f "$CRT" ]; then
  echo "!! Missing $CRT - the signed certificate from Nextcloud is required." >&2
  exit 1
fi

echo ">> Building $APP_ID v$VERSION"
rm -rf "$OUT"
mkdir -p "$STAGE"

# The App Store requires exactly one top-level folder named after the app id.
for item in appinfo css img js l10n lib templates scripts README.md CHANGELOG.md LICENSE; do
  if [ -e "$ROOT/$item" ]; then
    cp -R "$ROOT/$item" "$STAGE/"
  fi
done
# The deploy helper is for self-hosted installs only, not part of the store app.
rm -f "$STAGE/scripts/deploy.sh"

# Must not ship the repository's git metadata
if [ -d "$STAGE/.git" ]; then rm -rf "$STAGE/.git"; fi

tar -czf "${OUT}/${APP_ID}.tar.gz" -C "$OUT" "$APP_ID"
openssl dgst -sha512 -sign "$KEY" "${OUT}/${APP_ID}.tar.gz" \
  | openssl base64 -A > "${OUT}/${APP_ID}.tar.gz.sig"

echo ">> Archive:  ${OUT}/${APP_ID}.tar.gz"
echo ">> Signature: ${OUT}/${APP_ID}.tar.gz.sig"
echo ">> Upload both to https://apps.nextcloud.com/developer/apps/releases/new"
