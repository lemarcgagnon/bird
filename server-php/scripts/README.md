# Utilitaires PHP locaux

## Role

Fournir des commandes opérateur/de développement qui ne sont pas exposées au
web et ne font pas partie de l'allowlist runtime cPanel.

## Why This Module Exists

Les opérations locales dangereuses ou de démonstration doivent rester séparées
des commandes minimales packagées sous `../bin/`.

## Does NOT Do

- Ne sert aucune route HTTP.
- N'est pas copié dans l'artefact de production.

## Public Interface

- `php server-php/scripts/seed_demo_dataset.php` : recrée le jeu de données de
  démonstration connu dans la base active.
- `php server-php/scripts/run_retention_cleanup.php` : lance le nettoyage sur
  une base déjà migrée et vérifie son marqueur.

## Dependencies

- Upstream : configuration DB active et modules de `../src/`.
- Downstream : tests/manipulations locales uniquement; `../bin/` possède les
  commandes opérateur packagées.

## Validation

- Syntaxe :
  `php -l server-php/scripts/seed_demo_dataset.php && php -l server-php/scripts/run_retention_cleanup.php`.
- Rétention : `scripts/test-retention-cleanup.sh` depuis la racine.
- Aucun test automatisé ne doit lancer le seed sur une base persistante.

## Decisions on Record

- Exclure ces scripts de l'artefact afin d'éviter (to avoid) qu'un seed
  destructif soit disponible sur l'hôte de production.
- Garder le cleanup packagé dans `../bin/` sous une entrée distincte, because
  cela limite l'allowlist de release.

## Before Modifying

- Vérifier que toute base cible est jetable avant le seed.
- Maintenir la logique de rétention dans `../src/retention.php`, pas en double
  dans les deux wrappers CLI.

## Forbidden

- Ne jamais exécuter le seed sur une base client/production.
- Ne pas publier de credentials de démonstration.
- Ne pas ajouter ces scripts à `public_html`.
