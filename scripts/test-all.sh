#!/usr/bin/env bash
set -euo pipefail

ROOT="$(cd "$(dirname "$0")/.." && pwd)"
cd "$ROOT"

echo "[1/13] PHP syntax"
while IFS= read -r file; do
  php -l "$file" > /dev/null
done < <(find server-php installation deployment/namecheap tests -name '*.php' -type f -print | sort)

echo "[2/13] JavaScript syntax"
node --check app/app.js
node --check app/bootstrap.js
node --check hello-app/app.js
node --check server-php/public/library-preview.js

echo "[3/13] Rust checks"
(cd wasm && cargo check --quiet && cargo test --quiet)
(cd hello-wasm && cargo check --quiet && cargo test --quiet)

echo "[4/13] WASM smokes"
node scripts/mesh-smoke.mjs
node scripts/hello-wasm-smoke.mjs

echo "[5/13] Stripe credit grant contract"
scripts/test-stripe-plan-credits.sh

echo "[6/13] Credit reservation and consumption contract"
scripts/test-credit-accounting.sh

echo "[7/13] Authentication contract"
scripts/test-auth-security.sh

echo "[8/13] Library authorization contract"
scripts/test-library-preview-security.sh

echo "[9/13] Security controls"
scripts/test-security-controls.sh

echo "[10/13] Retention contract"
scripts/test-retention-cleanup.sh

echo "[11/13] Explicit schema release gate"
scripts/test-schema-release.sh

echo "[12/13] Accessibility/mobile source contract"
scripts/test-accessibility-mobile.sh

echo "[13/13] Packaged HTTP/browser contract"
scripts/test-cpanel-artifact-http.sh

echo "Nichoir local release gates: PASS"
