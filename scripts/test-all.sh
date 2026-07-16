#!/usr/bin/env bash
set -euo pipefail

ROOT="$(cd "$(dirname "$0")/.." && pwd)"
cd "$ROOT"

echo "[1/12] PHP syntax"
while IFS= read -r file; do
  php -l "$file" > /dev/null
done < <(find server-php installation deployment/namecheap tests -name '*.php' -type f -print | sort)

echo "[2/12] JavaScript syntax"
node --check app/app.js
node --check app/bootstrap.js
node --check server-php/public/library-preview.js

echo "[3/12] Rust checks"
(cd wasm && cargo check --quiet && cargo test --quiet)

echo "[4/12] Geometry smoke"
node scripts/mesh-smoke.mjs

echo "[5/12] Commercial credit contract"
scripts/test-stripe-plan-credits.sh

echo "[6/12] Authentication contract"
scripts/test-auth-security.sh

echo "[7/12] Library authorization contract"
scripts/test-library-preview-security.sh

echo "[8/12] Security controls"
scripts/test-security-controls.sh

echo "[9/12] Retention contract"
scripts/test-retention-cleanup.sh

echo "[10/12] Explicit schema release gate"
scripts/test-schema-release.sh

echo "[11/12] Accessibility/mobile source contract"
scripts/test-accessibility-mobile.sh

echo "[12/12] Packaged HTTP/browser contract"
scripts/test-cpanel-artifact-http.sh

echo "Nichoir local release gates: PASS"
