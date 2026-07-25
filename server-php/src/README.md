# Modules PHP runtime

## Rôle

Implémenter les domaines chargés par le front controller dans un namespace PHP
procédural partagé.

## Pourquoi ce module existe

Il sépare base, identité, crédits, pages, bibliothèque, courrier, Stripe,
administration et observabilité sans imposer un framework non disponible sur
l'hébergement cible.

## Ne fait PAS

- Ne route pas directement les requêtes; le dispatch reste dans
  `../public/index.php`.
- Ne contient pas les assets publics ni les données runtime.
- Ne génère pas les fichiers de fabrication WASM.

## Interface publique

- `db()` / `run_migrations_for_pdo()` / `schema_require_current()` : connexion,
  évolution explicite et gate de release.
- `current_user()` / `require_user()` / `admin_logged_in()` : identité vérifiée
  consommée par les routes protégées.
- `invalidate_password_reset_tokens()` / `revoke_all_account_sessions()` :
  invalidation des preuves de récupération et des sessions après changement
  d'identité.
- Registre fermé de `credits.php` : apps, produits, coûts administrables,
  portefeuille global, réservations et entitlements par app/produit.
- `page_response()` / `json_response()` : sorties HTML/JSON et headers de
  sécurité.
- Helpers Stripe et bibliothèque : opérations appelées par le front controller
  et les actions admin.
- `dev_signin.php` (`dev_signin_credentials()` / `dev_field_placeholder()` /
  `dev_signin_panel()`) : connexion locale avec bascule Utilisateur/Admin,
  chargée par `helpers.php` hors production seulement et exclue de l'artefact
  cPanel; valeurs surchargeables via `NICHOIR_DEV_USER_*` /
  `NICHOIR_DEV_ADMIN_PASSWORD`.

## Fichiers repères

- [`db.php`](db.php), [`auth.php`](auth.php), [`credits.php`](credits.php) :
  données, identité et politique commerciale.
- [`stripe.php`](stripe.php), [`stripe_webhook.php`](stripe_webhook.php) : API
  Stripe, signature, synchronisation et idempotence.
- [`library.php`](library.php) : stockage privé, limites, miniatures et
  autorisations.
- [`response.php`](response.php), [`layout.php`](layout.php),
  [`public_pages.php`](public_pages.php), [`account_pages.php`](account_pages.php)
  : HTTP et rendu.
- `admin_core.php`, `admin_actions.php`, `admin_pages.php` : sécurité et
  back-office.
- [`retention.php`](retention.php) et [`logger.php`](logger.php) : nettoyage,
  logs et audit.

## Dépendances

- Amont : PDO SQLite/MySQL, configuration privée/env, SMTP, Stripe et stockage
  filesystem privé.
- Aval : `../public/index.php`, commandes `../bin/`, installateur, tests et
  artefact cPanel.

## Validation

- Syntaxe :
  `find server-php/src -name '*.php' -type f -print -exec php -l {} \;`.
- Contrats backend : `scripts/test-auth-security.sh`,
  `scripts/test-stripe-plan-credits.sh` et
  `scripts/test-library-preview-security.sh` depuis la racine.
- Gate transversale : `NICHOIR_REQUIRE_BROWSER=1 scripts/test-all.sh`.

## Décisions actées

- `credits.php` possède la politique de produits afin d'éviter des coûts
  divergents dans le front controller, JavaScript ou Rust.
- Un utilisateur partage un portefeuille entre toutes les apps; chaque coût et
  entitlement reste identifié par le couple stable `(app_id, product_code)`.
- Une autorisation réserve le crédit utilisable; annulation, expiration ou
  consommation libèrent la réservation, et seule la consommation débite.
- La politique `model_fingerprint` autorise une reprise gratuite du même
  produit; `always_charge` ignore tout fingerprint fourni par le client.
- Les autorisations client sont en base mais les autorisations admin coût zéro
  restent en session afin de ne pas créer de faux mouvements client.
- Les scripts PHP inline utilisent un nonce CSP par réponse afin de supprimer
  `script-src 'unsafe-inline'` sans migration JavaScript risquée.
- Les logs utilisent des identifiants corrélables et des valeurs hachées afin
  de diagnostiquer sans conserver les secrets bruts.
- Les jetons de récupération utilisent le même générateur cryptographique que
  les sessions, sont hachés en base et revendiqués atomiquement avant tout
  changement de mot de passe.
- Les identifiants de démonstration des pages de connexion ne s'affichent que
  hors production afin de ne rien exposer dans l'artefact.
- Le back-office suit les conventions HIG actées (notices typées, redirections
  avec contexte conservé, confirmations natives, tableaux en cartes sous
  820 px, coquille compacte) documentées dans
  [`docs/admin-hig-remediation-plan.md`](../../docs/admin-hig-remediation-plan.md).

## Avant de modifier

- Pour le registre, les pages ou le contrat commercial multi-WASM, lire le
  [plan de plateforme](../../docs/multi-wasm-platform-plan.md) et son
  [document de reprise](../../docs/multi-wasm-handover.md).
- Vérifier les consommateurs procéduraux avant de renommer une fonction ou une
  constante globale.
- Maintenir les branches SQLite et MySQL ensemble.
- Invalider les liens de récupération lors de tout changement de mot de passe,
  courriel ou état du compte.
- Documenter toute nouvelle clé de notice admin dans `admin_notice_message()`.
- Rejouer le test spécialisé du domaine et le gate complet si plusieurs
  modules sont couplés.

## Interdits

- Ne jamais dupliquer le catalogue produit hors de `credits.php`.
- Ne pas affaiblir CSRF, rate limits, expiration, revendication atomique ou
  idempotence pour faire passer un test.
- Ne jamais logger, persister en clair ou placer dans la query string un jeton
  de récupération.
- Ne pas rendre publique une valeur de configuration privée ou un chemin
  d'original.
- Ne jamais rendre le panneau de connexion développement ou un identifiant de
  démonstration lorsque `NICHOIR_ENV=production`.
- Ne pas transformer `pages.php` en nouveau module monolithique; il reste un
  include de compatibilité.
