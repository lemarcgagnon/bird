# Document root PHP

## Rôle

Exposer le front controller et les seuls assets publics du site PHP.

## Pourquoi ce module existe

Il fournit une frontière webroot explicite pour que code, configuration,
données, migrations et originaux restent privés.

## Ne fait PAS

- Ne stocke aucune base, config privée, migration, log ou original de
  bibliothèque.
- N'est pas copié tel quel comme `public_html`; le wrapper cPanel charge ce
  runtime depuis `nichoir_private`.

## Interface publique

- [`index.php`](index.php) : pages `/`, `/pricing`, `/library`, `/account`,
  `/terms`, `/legal`, admin configurable, API `/api/*` et `/stripe/webhook`.
- `/api/apps` publie le registre autorisé et ses coûts; `/api/exports/quote`,
  `/authorize`, `/cancel` et `/consume` appliquent le portefeuille global.
- `POST /api/auth/forgot-password` et `POST /api/auth/reset-password` : demande
  générique puis consommation atomique du lien de récupération client.
- `/api/health` : `env`, état DB, driver et marqueur de schéma.
- [`site.css`](site.css), [`landing-home.css`](landing-home.css),
  [`library-preview.js`](library-preview.js) et `assets/*` : assets servis par le
  routeur local et comme fichiers dans l'artefact.
- [`.htaccess`](.htaccess) : réécriture Apache et headers/défenses webroot.

## Fichiers repères

- [`index.php`](index.php) : commencer ici pour une route ou un bootstrap.
- [`site.css`](site.css) : style partagé public, compte et admin.
- [`library-preview.js`](library-preview.js) : viewer/editor STL réservé admin;
  les visiteurs ne reçoivent qu'une miniature PNG.

## Dépendances

- Amont : modules de [`../src/`](../src/), assets locaux et configuration
  runtime.
- Aval : serveur PHP local, wrapper cPanel, navigateur et tests HTTP/Chromium.

## Validation

- Syntaxe : `php -l server-php/public/index.php`.
- Headers/runtime : `scripts/test-security-controls.sh`.
- Routes et packaging :
  `NICHOIR_REQUIRE_BROWSER=1 scripts/test-cpanel-artifact-http.sh`.
- Contrat complet : `NICHOIR_REQUIRE_BROWSER=1 scripts/test-all.sh`.

## Décisions actées

- En développement, le front controller applique les migrations afin de rendre
  les bases jetables autonomes; en production il vérifie seulement le marqueur
  afin d'éviter du DDL en trafic.
- Le CSP utilise des nonces PHP et un bootstrap statique afin de refuser les
  scripts inline non autorisés.
- Le chemin admin est configurable et absent des réponses publiques afin de
  limiter les informations partagées, en complément de l'auth/CSRF.
- La page `/account` applique `no-store` et `no-referrer`; le jeton reçu dans le
  fragment URL est retiré de l'historique avant toute autre interaction.
- Les routes d'export refusent les `app_id`/`product_code` hors registre et
  sérialisent réservation, annulation et débit avec le verrou utilisateur.

## Avant de modifier

- Pour ajouter `/apps` ou modifier le retour de connexion d'une app, lire le
  [plan multi-WASM](../../docs/multi-wasm-platform-plan.md) et son
  [document de reprise](../../docs/multi-wasm-handover.md).
- Vérifier le contrat source et artefact pour tout nouvel asset.
- Ajouter un test d'autorisation pour toute route qui sert un fichier privé.
- Tester production fail-closed si le bootstrap DB/config change.
- Rejouer `scripts/test-auth-security.sh` après toute modification des routes
  compte, SMTP, sessions, rate limits ou headers de récupération.

## Interdits

- Ne jamais placer de secret, DB, dump, config, migration, original ou fichier
  de test dans ce dossier.
- Ne pas servir un STL original/échantillonné à un visiteur ou compte client.
- Ne pas exposer le vrai `NICHOIR_ADMIN_PATH` dans le HTML/JS public.
- Ne pas ajouter `script-src 'unsafe-inline'` au CSP.
