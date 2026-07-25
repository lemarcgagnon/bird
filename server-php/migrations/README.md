# Migrations PHP

## Role

Versionner les évolutions du schéma SQLite et nommer le contrat de release que
le schéma MySQL de `../src/db.php` doit refléter.

## Why This Module Exists

Les bases existantes doivent évoluer de manière explicite et reproductible sans
réécrire leur historique.

## Does NOT Do

- N'exécute pas automatiquement les fichiers SQL sur MySQL.
- Ne remplace pas le gate `NICHOIR_SCHEMA_RELEASE` ni le smoke MySQL.

## Public Interface

- [`001_init.sql`](001_init.sql) à [`007_password_reset_tokens.sql`](007_password_reset_tokens.sql)
  : ordre alphabétique appliqué à SQLite et enregistré dans
  `schema_migrations`.
- `run_migrations_for_pdo()` : exécute ces fichiers pour SQLite et
  `ensure_mysql_schema()` pour MySQL.
- `NICHOIR_SCHEMA_RELEASE` : marqueur vérifié par les requêtes de production.

## Dependencies

- Upstream : schéma métier et compatibilité SQLite/MySQL de `../src/db.php`.
- Downstream : installateur, `../bin/migrate.php`, bases locales, MySQL de
  production et tests de schéma.

## Validation

- Gate de release : `scripts/test-schema-release.sh` depuis la racine.
- Intégration MySQL : `scripts/test-mysql-schema.sh` avec une base jetable
  explicitement configurée.
- Gate complet : `NICHOIR_REQUIRE_BROWSER=1 scripts/test-all.sh`.

## Decisions on Record

- Ajouter une migration numérotée au lieu de modifier un fichier appliqué afin
  de préserver (to preserve) les installations existantes.
- Maintenir le schéma MySQL dans le code PHP, because l'hébergement ne dispose
  pas d'outil de migration externe.
- Faire échouer la production sur un marqueur absent afin d'imposer (to ensure)
  la migration avant le basculement de trafic.

## Before Modifying

- Mettre à jour SQLite, `ensure_mysql_schema()`, le marqueur de release et les
  assertions MySQL dans le même changement.
- Tester une base vierge et une base sans marqueur courant.

## Forbidden

- Ne jamais réécrire une migration déjà livrée sans décision explicite de reset.
- Ne pas ajouter de donnée réelle, dump ou secret.
- Ne pas faire exécuter ces migrations par chaque requête HTTP de production.
