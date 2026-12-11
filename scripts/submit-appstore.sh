#!/usr/bin/env bash
# Submit the Deck Flows CSR to the Nextcloud App Store (opens the certificate PR).
# Usage: APPSTORE_TOKEN="..." bash scripts/submit-appstore.sh
set -euo pipefail
cd "$(dirname "$0")/.."

TOKEN="${APPSTORE_TOKEN:-}"
if [ -z "$TOKEN" ]; then
  echo "APPSTORE_TOKEN boş. Önce https://apps.nextcloud.com/account/token adresinden token alıp" >&2
  echo "APPSTORE_TOKEN=... bash scripts/submit-appstore.sh şeklinde çalıştır." >&2
  exit 1
fi

CERT_DIR="${HOME}/.nextcloud/certificates"
CSR="${CERT_DIR}/deckflows.csr"
[ -f "$CSR" ] || { echo "CSR yok: $CSR" >&2; exit 1; }

# CSR common name must equal the app id
CN="$(openssl req -noout -subject -in "$CSR" | sed -n 's/.*CN *= *\([^,/]*\).*/\1/p')"
if [ "$CN" != "deckflows" ]; then
  echo "CSR CN '$CN' != deckflows - CSR'i yeniden üret:" >&2
  echo 'openssl req -nodes -newkey rsa:4096 -keyout ~/.nextcloud/certificates/deckflows.key -out ~/.nextcloud/certificates/deckflows.csr -subj "/CN=deckflows"' >&2
  exit 1
fi

CSR_PATH="$CSR" python3 - <<'PY' > /tmp/deckflows-submit.json
import json, os
with open(os.environ['CSR_PATH']) as f:
    csr = f.read()
print(json.dumps({
    'app_id': 'deckflows',
    'repository': 'https://github.com/headersalreadysent/nextcloud-deck-flows',
    'csr': csr,
}))
PY

echo ">> CSR gönderiliyor..."
curl -sS -i -X POST https://apps.nextcloud.com/api/v1/apps/submit \
  -H "Authorization: Token $TOKEN" \
  -H "Content-Type: application/json" \
  --data-binary @/tmp/deckflows-submit.json
