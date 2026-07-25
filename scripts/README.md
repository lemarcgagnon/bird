# Scripts de validation et d'opérations

## Role

Fournir les commandes canoniques de test, packaging, release, staging,
sauvegarde et restauration du produit.

## Why This Module Exists

Une release cPanel doit être vérifiable avec les mêmes contrats en local et en
CI, sans procédure implicite ni manipulation directe des données.

## Does NOT Do

- Ne remplace pas les preuves externes SMTP, Stripe, TLS, monitoring ou revue
  légale.
- Ne contient pas le runtime PHP packagé; seules les commandes allowlistées de
  `server-php/bin/` entrent dans l'artefact privé.

## Public Interface

- [`test-all.sh`](test-all.sh) : gate local en 13 étapes, utilisé par la CI.
- `test-auth-security.sh`, `test-stripe-plan-credits.sh`,
  `test-credit-accounting.sh`, `test-library-preview-security.sh`, `test-security-controls.sh`,
  `test-retention-cleanup.sh`, `test-schema-release.sh` et
  `test-accessibility-mobile.sh` : contrats ciblés.
- [`test-cpanel-artifact-http.sh`](test-cpanel-artifact-http.sh) : artefact,
  routes, MIME, secrets et Chromium desktop/320 px.
- [`test-mysql-schema.sh`](test-mysql-schema.sh) et
  [`test-backup-restore-mysql.sh`](test-backup-restore-mysql.sh) : intégrations
  MySQL qui exigent des variables de base jetable.
- [`build-cpanel-artifact.sh`](build-cpanel-artifact.sh) : builder allowlist.
- [`build-wasm.sh`](build-wasm.sh) : build `wasm-pack` des deux crates, puis
  retrait des `pkg/README.md` copiés (liens relatifs cassés depuis `pkg/`) et
  restauration du `hello-wasm/pkg/.gitignore` curé écrasé par wasm-pack.
- [`release-check.sh`](release-check.sh) : tests, artefact et manifeste SHA-256.
- [`verify-staging.sh`](verify-staging.sh) : vérification réseau explicite d'un
  origin HTTPS production/MySQL.
- [`backup-production.sh`](backup-production.sh) et
  [`restore-production.sh`](restore-production.sh) : dump/archive checksummés et
  restauration uniquement vers des cibles vides.

## Key Files

- [`mesh-smoke.mjs`](mesh-smoke.mjs) : topologie et exports Nichoir.
- [`hello-wasm-smoke.mjs`](hello-wasm-smoke.mjs) : sortie du second binaire WASM.
- [`test-credit-accounting.sh`](test-credit-accounting.sh) : total, réservations,
  utilisable, annulation et consommation des crédits sur API réelle.
- [`test-all.sh`](test-all.sh) : ordre officiel des contrôles locaux.
- [`../.github/workflows/release-gates.yml`](../.github/workflows/release-gates.yml)
  : consommation CI de ces commandes.

## Dependencies

- Upstream : PHP, Node, Rust, `wasm-pack`, Chromium, curl et outils MySQL selon
  la commande.
- Downstream : développeurs, GitHub Actions, artefacts cPanel, runbook release
  et preuve staging.

## Validation

- Gate canonique : `NICHOIR_REQUIRE_BROWSER=1 scripts/test-all.sh`.
- Syntaxe des wrappers :
  `while IFS= read -r f; do bash -n "$f"; done < <(find scripts -maxdepth 1 -name '*.sh' -type f -print)`.
- WASM ciblés : reconstruire les deux crates avec `scripts/build-wasm.sh`,
  puis lancer `node scripts/mesh-smoke.mjs` et `node scripts/hello-wasm-smoke.mjs`.

## Decisions on Record

- Utiliser des DB et dossiers `mktemp` pour les tests locaux afin de préserver
  (to preserve) toute donnée persistante.
- Le contrat d'auth vérifie les réponses génériques, le plancher temporel, le
  hachage/expiration/usage unique des liens, HTTPS, l'absence de fuite et la
  révocation des sessions avec un faux SMTP loopback.
- Exiger un navigateur en CI afin que le packaging soit validé au runtime, pas
  seulement par présence de fichiers.
- Refuser l'écrasement d'un artefact ou d'une cible restore non vide afin de
  rendre les opérations destructives explicites.
- Autoriser le réseau seulement dans les scripts nommés staging/MySQL/backup
  afin que la suite locale reste indépendante d'Internet.

## Before Modifying

- Lire le [document de reprise multi-WASM](../docs/multi-wasm-handover.md) avant
  d'étendre les gates navigateur, MySQL ou packaging de ce chantier.
- Conserver le même contrat entre wrapper, fichier `tests/` et workflow CI.
- Vérifier que tout cleanup reste limité à son `mktemp` ou à des noms de DB
  explicitement fournis.
- Mettre à jour le runbook si une commande opérateur change.

## Forbidden

- Ne jamais embarquer docs, tests, `.git`, secrets, DB, dumps, logs ou fichiers
  clients dans l'artefact.
- Ne pas utiliser une base production pour un smoke ou restore drill.
- Ne pas rendre un test réseau silencieusement optionnel en CI.
- Ne pas contourner une validation échouée pour produire une release.
