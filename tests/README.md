# Contrats automatisés

## Rôle

Définir les assertions PHP et fixtures utilisées par les scripts de release
pour l'identité, les crédits, la sécurité, la rétention, le schéma et le
packaging.

## Pourquoi ce module existe

Les comportements qui portent argent, identité ou fichiers privés doivent être
reproductibles sans toucher une base ou un service réel.

## Ne fait PAS

- Ne teste pas Stripe live, SMTP réel, le TLS de l'hébergeur ou une approbation
  légale.
- Ne doit jamais utiliser la base persistante de `server-php/data/`.

## Interface publique

- `tests/*.php` : contrats appelés par les wrappers `scripts/test-*.sh`.
- [`support/`](support/) : routeurs HTTP, faux SMTP et seeds isolés.
- Variables `NICHOIR_*_TEST_PORT` : overrides optionnels de ports loopback.

## Fichiers repères

- [`stripe-plan-credits.php`](stripe-plan-credits.php) : grants et idempotence.
- [`credit-accounting.php`](credit-accounting.php) : portefeuille global,
  réservations Nichoir/Hello WASM, expiration et coûts par app/produit.
- [`security-controls.php`](security-controls.php) et
  [`retention-cleanup.php`](retention-cleanup.php) : hardening et cycle de vie.
- [`schema-release.php`](schema-release.php) et
  [`mysql-schema-smoke.php`](mysql-schema-smoke.php) : gates SQLite/MySQL.
- [`accessibility-contract.php`](accessibility-contract.php) : sémantique et
  comportement mobile source.

## Dépendances

- Amont : code actif PHP/JS/Rust et fixtures temporaires sous `/tmp`.
- Aval : [`../scripts/test-all.sh`](../scripts/test-all.sh) et workflow GitHub
  Actions.

## Validation

- Suite canonique : `NICHOIR_REQUIRE_BROWSER=1 scripts/test-all.sh` depuis la
  racine.
- MySQL séparé : `scripts/test-mysql-schema.sh` avec une base jetable.
- Les wrappers individuels sous `scripts/test-*.sh` sont les tests ciblés.

## Décisions actées

- Utiliser SQLite jetable pour les contrats locaux afin de garder les tests
  rapides et déterministes.
- Garder une suite MySQL distincte afin de vérifier le schéma de production.
- Utiliser un faux SMTP loopback afin de tester les codes d'identité sans
  dépendance externe, y compris le lien de récupération et les confirmations
  de changement de mot de passe.

## Avant de modifier

- Pour la couverture multi-app encore ouverte, consulter le
  [document de reprise](../docs/multi-wasm-handover.md) sans recopier son état
  dans ce README.
- Corriger le produit avant de changer une assertion métier légitime.
- Maintenir les refus et cas idempotents, pas seulement le chemin heureux.
- Vérifier que cleanup/fixtures ne peuvent viser qu'un chemin ou une base
  explicitement jetable.

## Interdits

- Ne jamais affaiblir une assertion pour accepter une régression.
- Ne pas contacter un service live ni charger des secrets.
- Ne pas conserver cookies, codes, emails capturés ou DB temporaires après le
  test.
