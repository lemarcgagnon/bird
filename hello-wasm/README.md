# WASM Hello World

## Rôle

Fournir un second binaire WebAssembly réel et minimal pour valider
l'orchestration commerciale multi-WASM.

## Pourquoi ce module existe

Le contrat multi-app doit être prouvé avec deux crates chargées par le
navigateur, pas seulement avec une ligne de test insérée en base.

## Ne fait PAS

- Ne contacte pas PHP et ne connaît ni compte, coût, crédit ni autorisation.
- Ne décide pas quand le résultat peut être montré à l'utilisateur.
- Ne partage aucun code de géométrie avec le moteur Nichoir.

## Interface publique

- `hello_world() -> String` : retourne exactement `Hello World` via
  `wasm-bindgen`.
- `pkg/hello_wasm.js` et `pkg/hello_wasm_bg.wasm` : sortie navigateur générée
  consommée par [`../hello-app/app.js`](../hello-app/app.js).

## Fichiers repères

- [`Cargo.toml`](Cargo.toml) / `Cargo.lock` : crate Rust 2024 et version résolue.
- [`src/lib.rs`](src/lib.rs) : fonction exportée et test unitaire.

## Dépendances

- Amont : `wasm-bindgen` seulement.
- Aval : client [`../hello-app/`](../hello-app/), smoke Node et artefact cPanel.

## Validation

- Rust : `(cd hello-wasm && cargo check && cargo test)`.
- Build : `(cd hello-wasm && wasm-pack build --target web)`.
- Binaire généré : `node scripts/hello-wasm-smoke.mjs` depuis la racine.

## Décisions actées

- Garder le binaire volontairement minimal afin de garantir que le test mesure
  le contrat multi-app, pas une logique métier secondaire.
- Laisser toute la comptabilité dans PHP et toute l'orchestration dans le
  client navigateur.

## Avant de modifier

- Vérifier le rôle de validation décrit dans le
  [plan multi-WASM](../docs/multi-wasm-platform-plan.md) et son
  [document de reprise](../docs/multi-wasm-handover.md).
- Rebuild `pkg/` et rejouer le smoke Node.
- Préserver la sortie exacte couverte par le contrat client.

## Interdits

- Ne pas ajouter d'appel réseau ou de logique de crédits au crate.
- Ne pas transformer ce module en bibliothèque commerciale générique.
