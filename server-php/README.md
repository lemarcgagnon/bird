# Backend et site PHP

## Role

Servir le site public, les comptes, l'administration, les crédits, la
bibliothèque, Stripe, le support et l'API qui autorise les exports WASM.

## Why This Module Exists

Il centralise l'identité et les décisions commerciales dans un backend adapté
à PHP/MySQL sur hébergement cPanel, pendant que le navigateur génère les
fichiers lourds.

## Does NOT Do

- Ne génère pas les STL, ZIP, PDF ou maillages de l'atelier.
- Ne sert jamais un original de bibliothèque depuis le webroot.
- N'utilise pas SQLite en production.
- Ne dépend pas d'un fournisseur d'identité externe; SMTP ne sert qu'à livrer
  les codes de vérification.

## Public Interface

- [`public/index.php`](public/index.php) : front controller des pages, API,
  admin et `/stripe/webhook`.
- `/api/auth/*`, `/api/me`, `/api/profile*` : comptes locaux, activation,
  récupération par lien courriel, sessions cookie et changements d'identité
  vérifiés.
- `/api/apps` : registre fermé des apps WASM, produits et coûts administrés.
- `/api/exports/quote|authorize|cancel|consume` : devis, réservation globale,
  libération et débit des fichiers générés localement.
- `/api/library/thumbnail|authorize|download` : miniature ou vue PNG STL
  allowlistée (`iso`, `front`, `top`, `side`) et téléchargement privé
  atomiquement débité.
- `/api/health` : état environnement/base et `schema_release` attendu.
- [`bin/migrate.php`](bin/migrate.php) et
  [`bin/run-retention-cleanup.php`](bin/run-retention-cleanup.php) : commandes
  CLI packagées, jamais routes web.
- Hors production, les pages de connexion affichent une bascule
  Utilisateur/Admin avec identifiants en placeholder et remplissage en un clic
  (module `src/dev_signin.php`, chargé par `helpers.php` hors production et
  exclu de l'artefact cPanel); valeurs via `NICHOIR_DEV_USER_EMAIL`,
  `NICHOIR_DEV_USER_PASSWORD` et `NICHOIR_DEV_ADMIN_PASSWORD`, le compte
  client devant exister en base locale.

## Key Files

- [`src/`](src/) : modules runtime; commencer par son README.
- [`public/`](public/) : surface HTTP et assets du site PHP.
- [`migrations/`](migrations/) : migrations SQLite versionnées et contrat de
  release partagé avec le schéma MySQL de `src/db.php`.
- [`data/`](data/) : données locales privées et stockage bibliothèque.
- [`scripts/`](scripts/) : utilitaires locaux non packagés.

## Dependencies

- Upstream : MySQL/MariaDB en production, SMTP pour les courriels, Stripe
  lorsque le paiement est activé, configuration privée/env et bibliothèque.
- Downstream : pages publiques, [`../app/`](../app/), artefact cPanel, jobs de
  rétention, tests backend et outils admin.

## Validation

- Gate backend complet : `NICHOIR_REQUIRE_BROWSER=1 scripts/test-all.sh` depuis la racine.
- Auth/identité : `scripts/test-auth-security.sh`.
- Crédits Stripe simulés : `scripts/test-stripe-plan-credits.sh`.
- Portefeuille et exports : `scripts/test-credit-accounting.sh`.
- Bibliothèque privée : `scripts/test-library-preview-security.sh`.
- Schéma MySQL : `scripts/test-mysql-schema.sh` avec variables explicites de
  base jetable.

## Decisions on Record

- L'auth locale utilise mots de passe hachés et cookie HttpOnly SameSite afin
  de conserver (to preserve) l'identité sous contrôle du produit, sans bearer
  persistant.
- Les liens de récupération sont aléatoires, hachés en base, valides 30
  minutes et utilisables une seule fois; une réussite révoque toutes les
  sessions client et déclenche un courriel de confirmation.
- Les changements de courriel restent `pending_email` jusqu'au code reçu afin
  d'éviter (to avoid) de transformer une adresse non vérifiée en identité.
- Les recharges sont indépendantes des abonnements; Atelier et Pro accordent la
  quantité admin après chaque facture payée unique afin d'éviter (to avoid)
  les doubles crédits de webhooks chevauchants.
- Le portefeuille appartient au compte et couvre toutes les apps enregistrées;
  les coûts et entitlements restent isolés par `(app_id, product_code)`.
- Une autorisation client réserve le montant utilisable sans débiter; annuler,
  expirer ou consommer libère la réservation, et seul consume écrit le débit.
- Les aperçus STL publics sont des PNG multi-angles rendus et mis en cache côté
  serveur afin d'améliorer la lecture de la forme sans exposer l'original ou
  des coordonnées de maillage réutilisables.
- La production vérifie un marqueur de schéma au démarrage de requête afin de
  refuser une release non migrée sans exécuter du DDL en trafic.
- Les pages publiques ne révèlent pas `NICHOIR_ADMIN_PATH` afin de garder le
  routage admin hors du HTML partagé, sans le considérer comme seul contrôle.

## Before Modifying

- Pour le catalogue, le portail ou le shell multi-WASM, lire le
  [plan de plateforme](../docs/multi-wasm-platform-plan.md) et son
  [document de reprise](../docs/multi-wasm-handover.md).
- Tracer tout débit jusqu'à `credit_ledger`, aux logs et à son test
  d'idempotence.
- Vérifier les deux drivers lors d'une évolution de schéma: migration SQLite et
  `ensure_mysql_schema()`.
- Rejouer auth, export et bibliothèque après un changement de session, cookie,
  CSRF, route ou configuration.
- Vérifier que les pages FR/EN et l'admin français restent cohérents.

## Forbidden

- Ne jamais faire confiance à un coût, solde, `user_id` ou droit envoyé par le
  navigateur.
- Ne pas débiter à l'autorisation; le débit appartient à la consommation ou au
  téléchargement effectif.
- Ne jamais logger mot de passe, cookie, code complet, token, secret ou payload
  de paiement brut.
- Ne pas placer config, base, migration, original bibliothèque ou log dans
  `public/`.
- Ne pas réintroduire `/admin` ou `/administration` comme back-office actif.
