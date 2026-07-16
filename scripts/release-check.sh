#!/usr/bin/env bash
set -euo pipefail

ROOT="$(cd "$(dirname "$0")/.." && pwd)"
OUTPUT="${1:-$ROOT/build/release-candidate}"

if [ "${NICHOIR_SKIP_TESTS:-0}" != "1" ]; then
  "$ROOT/scripts/test-all.sh"
fi
"$ROOT/scripts/build-cpanel-artifact.sh" "$OUTPUT"
(
  cd "$OUTPUT"
  find public_html nichoir_private -type f -print0 \
    | sort -z \
    | xargs -0 sha256sum > RELEASE-SHA256SUMS
)

echo "Release candidate: $OUTPUT"
echo "Manifest: $OUTPUT/RELEASE-SHA256SUMS"
