#!/usr/bin/env bash
# Construit les deux crates WASM puis fait le ménage des régénérés wasm-pack :
# - pkg/README.md est une copie du README de crate dont les liens relatifs
#   cassent depuis pkg/ et font échouer l'audit documentaire strict;
# - hello-wasm/pkg/.gitignore versionné (allowlist) est écrasé par wasm-pack.
set -eu

ROOT="$(cd "$(dirname "$0")/.." && pwd)"

(cd "$ROOT/wasm" && wasm-pack build --target web)
(cd "$ROOT/hello-wasm" && wasm-pack build --target web)

rm -f "$ROOT/wasm/pkg/README.md" "$ROOT/hello-wasm/pkg/README.md"
git -C "$ROOT" checkout -- hello-wasm/pkg/.gitignore 2>/dev/null || true

echo "WASM builds OK; pkg READMEs retires, .gitignore cure restaure."
