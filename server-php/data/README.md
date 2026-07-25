# Données PHP locales

## Role

Recevoir les données runtime privées du backend local: SQLite, configuration
générée, lock d'installation et fichiers de bibliothèque.

## Why This Module Exists

Il isole les données mutables du code et du document root afin d'empêcher leur
publication accidentelle.

## Does NOT Do

- Ne contient pas de schéma source; celui-ci appartient aux migrations et à
  `../src/db.php`.
- Ne fournit aucun asset directement au navigateur.

## Public Interface

- `nichoir.sqlite` : base locale/développement ignorée par Git.
- `db-config.php` : configuration locale générée, ignorée par Git.
- `installed.lock.php` : lock one-shot de l'installateur, ignoré par Git.
- `library/` : originaux et miniatures privés servis uniquement par les routes
  autorisées.

## Dependencies

- Upstream : backend PHP, installateur et actions admin locales.
- Downstream : PDO SQLite en développement, routes bibliothèque et packaging
  privé cPanel pour le dossier runtime vide.

## Validation

- Contrat d'exclusion/packaging : `scripts/test-cpanel-artifact-http.sh` depuis
  la racine.
- Bibliothèque privée : `scripts/test-library-preview-security.sh`.
- Aucun test ne doit utiliser une base persistante de ce dossier; les tests
  automatisés utilisent `/tmp`.

## Decisions on Record

- Ignorer toutes les données runtime afin d'éviter (`to avoid`) de versionner
  des secrets ou données clients.
- Interdire SQLite en production afin de conserver un seul contrat de données
  cPanel supporté (`to preserve` un seul chemin opérationnel).

## Before Modifying

- Vérifier `.gitignore`, le builder d'artefact et les routes de fichiers privés.
- Représenter toute évolution de structure dans une migration, jamais dans une
  base committée.

## Forbidden

- Ne jamais commit une base, config, lock, dump, backup, original ou donnée
  client.
- Ne pas placer de secret de production ici.
- Ne pas exposer ce dossier sous `public_html`.
