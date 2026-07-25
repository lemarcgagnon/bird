# Installateur temporaire

## Role

Configurer une base et quelques réglages initiaux lors d'une installation
contrôlée, puis se verrouiller.

## Why This Module Exists

Il offre une option one-shot aux environnements partagés sans CLI fiable, tout
en gardant le chemin de production normal basé sur config privée et migration
explicite.

## Does NOT Do

- Ne crée pas de compte admin; l'admin utilise
  `NICHOIR_ADMIN_PASSWORD_HASH`.
- Ne remplace pas le hardening, le staging ou le runbook de release.
- N'est jamais inclus dans l'artefact Namecheap validé.

## Public Interface

- [`index.php`](index.php) : formulaire CSRF de configuration DB/SMTP et
  création de `server-php/data/installed.lock.php`.
- `INSTALL_MIN_PHP_VERSION=8.1.0` : version minimale contrôlée.

## Dependencies

- Upstream : PDO, modules DB/mail PHP, migrations lisibles et dossier data
  inscriptible.
- Downstream : config/lock locaux uniquement; aucun runtime de production ne
  dépend de la présence continue de ce dossier.

## Validation

- Syntaxe : `php -l installation/index.php`.
- Exclusion artefact : `scripts/test-cpanel-artifact-http.sh` depuis la racine.
- Aucun test navigateur dédié n'est configuré pour l'assistant lui-même
  (no test navigateur).

## Decisions on Record

- Exclure l'installateur de l'artefact afin de supprimer (to avoid) une
  surface de setup inutile après déploiement.
- Écrire un lock one-shot pour empêcher une reconfiguration web accidentelle,
  parce que (because) le dossier peut rester exposé après usage.

## Before Modifying

- Vérifier les règles `.htaccess`, l'exclusion builder et la résolution de
  configuration dans `server-php/src/db.php`.
- Tester localement uniquement avec une base jetable.

## Forbidden

- Ne jamais laisser `installation/` sur le serveur après usage.
- Ne pas y ajouter un mot de passe admin magique ou un secret en source.
- Ne pas autoriser SQLite lorsque `NICHOIR_ENV=production`.
- Ne pas commit `db-config.php` ou `installed.lock.php`.
