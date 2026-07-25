# Application Hello World

## Role

Prouver qu'une seconde application WASM consomme le portefeuille global géré
par PHP, indépendamment du moteur Nichoir.

## Why This Module Exists

Il transforme le support multi-app en parcours exécutable : une écriture de
`Hello World` coûte le crédit configuré pour `hello_wasm/hello_world`.

## Does NOT Do

- Ne fixe pas le coût et ne modifie jamais directement un solde.
- Ne crée pas de droit de re-téléchargement ou de fingerprint.
- Ne remplace pas une application métier; c'est une validation intégrée.

## Public Interface

- [`index.html`](index.html) : shell avec `data-app-id="hello_wasm"`.
- [`app.js`](app.js) : charge le WASM puis exécute
  `quote → authorize → hello_world → consume → affichage`.
- [`style.css`](style.css) : mise en page autonome sans dépendance externe.

## Dependencies

- Upstream : [`../hello-wasm/`](../hello-wasm/), cookie de compte PHP et
  registre [`../server-php/src/credits.php`](../server-php/src/credits.php).
- Downstream : artefact cPanel et contrat Chromium de
  [`../scripts/test-cpanel-artifact-http.sh`](../scripts/test-cpanel-artifact-http.sh).

## Validation

- Syntaxe : `node --check hello-app/app.js` depuis la racine.
- Comptabilité croisée : `scripts/test-credit-accounting.sh`.
- Runtime packagé : `NICHOIR_REQUIRE_BROWSER=1 scripts/test-cpanel-artifact-http.sh`.

## Decisions on Record

- Afficher le résultat seulement après confirmation de `consume` to ensure que
  le comportement visible corresponde au ledger.
- Annuler l'autorisation si le WASM ou la consommation échoue avant le débit,
  to avoid tout débit sans livrable.
- Servir cette app sous le même origin que Nichoir to avoid un second
  mécanisme d'identité et partager le cookie de compte host-only.

## Before Modifying

- Lire le [plan multi-WASM](../docs/multi-wasm-platform-plan.md) et son
  [document de reprise](../docs/multi-wasm-handover.md); Hello est le parcours
  de référence à stabiliser avant le portail et le shell commun.
- Garder `APP_ID` et `PRODUCT_CODE` alignés avec le registre PHP.
- Tester une réservation simultanée avec Nichoir et une consommation one-shot.
- Recompiler `hello-wasm/pkg/` après tout changement Rust.

## Forbidden

- Ne jamais afficher `Hello World` avant le succès de `consume`.
- Ne pas envoyer de fingerprint pour ce produit `always_charge`.
- Ne pas intégrer de prix, secret ou solde dans le binaire WASM.
