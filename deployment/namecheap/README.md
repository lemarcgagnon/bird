# Packaging Namecheap/cPanel

## Role

Définir la disposition publique/privée et la configuration attendue pour
déployer Nichoir sur PHP + MySQL/MariaDB avec des assets WASM précompilés.

## Why This Module Exists

Un hébergement partagé exige un artefact allowlist qui sépare strictement le
webroot des sources, données, migrations, commandes et secrets.

## Does NOT Do

- Ne compile pas Rust/WASM sur l'hôte.
- N'inclut ni installateur, docs, tests, sources Rust, SQLite, dumps ni vraie
  configuration.
- Ne remplace pas le runbook de
  [`../../docs/release-operations.md`](../../docs/release-operations.md).

## Public Interface

- [`public_html/index.php`](public_html/index.php) : wrapper qui fixe
  `NICHOIR_ENV=production`, charge la config privée et le front controller.
- [`public_html/.htaccess`](public_html/.htaccess) : front controller, HSTS et
  blocages de chemins/fichiers.
- [`config/production.example.php`](config/production.example.php) : forme de
  la config à copier hors webroot; aucune valeur réelle n'est versionnée.
- [`../../scripts/build-cpanel-artifact.sh`](../../scripts/build-cpanel-artifact.sh)
  : producteur officiel de la disposition ci-dessous.

```text
public_html/
  index.php, .htaccess, CSS/JS/audio publics
  app/                 shell, app.js, style.css, Three.js local
  wasm/pkg/            wasm.js, wasm_bg.wasm
  hello-app/           shell, app.js, style.css du test multi-WASM
  hello-wasm/pkg/      hello_wasm.js, hello_wasm_bg.wasm
nichoir_private/
  config/production.php
  server-php/bin/      migrate.php, run-retention-cleanup.php
  server-php/public/   front controller runtime
  server-php/src/      modules PHP
  server-php/migrations/
  server-php/data/     stockage runtime privé
  logs/
```

## Key Files

- [`../../scripts/build-cpanel-artifact.sh`](../../scripts/build-cpanel-artifact.sh)
  : allowlist et scans de contenu interdit.
- [`public_html/index.php`](public_html/index.php) : calcul de
  `NICHOIR_PRIVATE_ROOT`/`NICHOIR_CONFIG_FILE`.
- [`config/production.example.php`](config/production.example.php) : noms de
  variables supportés.

## Dependencies

- Upstream : builds `wasm/pkg`/`hello-wasm/pkg`, clients navigateur, runtime
  PHP et config privée fournie par l'opérateur.
- Downstream : Apache/cPanel, MySQL/MariaDB, cron de rétention, monitoring et
  navigateur sur un même origin.

## Validation

- Build + HTTP + Chromium :
  `NICHOIR_REQUIRE_BROWSER=1 scripts/test-cpanel-artifact-http.sh`.
- Candidat et manifeste :
  `scripts/release-check.sh /tmp/nichoir-release-candidate`.
- Staging réel : `scripts/verify-staging.sh https://staging.example.com`.

## Decisions on Record

- Précompiler WASM afin de ne pas exiger Node/Rust sur l'hôte partagé
  (to avoid build toolchains on the shared host).
- Copier par allowlist because un nouveau fichier interne ne doit pas devenir
  public par défaut.
- Garder Three.js local afin de ne pas dépendre d'un CDN au runtime
  (to avoid a runtime CDN dependency).
- Exiger MySQL et un marqueur de schéma to ensure la production échoue fermée
  si la config ou la migration manque.

## Before Modifying

- Pour ajouter une app au packaging, suivre le
  [plan multi-WASM](../../docs/multi-wasm-platform-plan.md) et vérifier l'état
  du [document de reprise](../../docs/multi-wasm-handover.md).
- Rebuild WASM et lancer le smoke artefact après tout changement d'asset ou de
  chemin runtime.
- Vérifier que `production.example.php` contient les nouveaux noms sans secret.
- Mettre à jour le runbook si l'ordre upload/migrate/switch change.

## Forbidden

- Ne jamais copier la vraie `production.php`, une base, un dump, un log ou un
  original dans `public_html` ou l'artefact source.
- Ne pas uploader `installation/`, `tests/`, `docs/`, `.git` ou les sources
  Rust.
- Ne pas servir `server-php/src`, `migrations` ou `data` depuis le webroot.
- Ne pas activer debug ou webhooks non signés en production.
