# Utilitaires PHP locaux

## Rôle

Fournir des commandes opérateur/de développement qui ne sont pas exposées au
web et ne font pas partie de l'allowlist runtime cPanel.

## Pourquoi ce module existe

Les opérations locales dangereuses ou de démonstration doivent rester séparées
des commandes minimales packagées sous `../bin/`.

## Ne fait PAS

- Ne sert aucune route HTTP.
- N'est pas copié dans l'artefact de production.

## Interface publique

- `php server-php/scripts/seed_demo_dataset.php` : recrée le jeu de données de
  démonstration connu dans la base active.
- `php server-php/scripts/run_retention_cleanup.php` : lance le nettoyage sur
  une base déjà migrée et vérifie son marqueur.

## Dépendances

- Amont : configuration DB active et modules de `../src/`.
- Aval : tests/manipulations locales uniquement; `../bin/` possède les commandes
  opérateur packagées.

## Validation

- Syntaxe :
  `php -l server-php/scripts/seed_demo_dataset.php && php -l server-php/scripts/run_retention_cleanup.php`.
- Rétention : `scripts/test-retention-cleanup.sh` depuis la racine.
- Aucun test automatisé ne doit lancer le seed sur une base persistante.

## Décisions actées

- Exclure ces scripts de l'artefact afin d'éviter qu'un seed destructif soit
  disponible sur l'hôte de production.
- Garder le cleanup packagé dans `../bin/` sous une entrée distincte afin de
  limiter l'allowlist de release.

## Avant de modifier

- Vérifier que toute base cible est jetable avant le seed.
- Maintenir la logique de rétention dans `../src/retention.php`, pas en double
  dans les deux wrappers CLI.

## Interdits

- Ne jamais exécuter le seed sur une base client/production.
- Ne pas publier de credentials de démonstration.
- Ne pas ajouter ces scripts à `public_html`.
