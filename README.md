# Nichoir

Application web bilingue pour concevoir un nichoir paramétrable, le visualiser
en 3D et produire localement des fichiers de fabrication. Le produit actif
inclut aussi les comptes, crédits, abonnements Stripe, téléchargements de
bibliothèque, support et administration.

Le runtime utilise `app/` + `wasm/`, la validation `hello-app/` + `hello-wasm/`
et `server-php/`. Les HTML racine et le serveur FastAPI sont des références ou
prototypes; aucune route active ni aucun script de packaging ne les consomme.

## Stack technique

- Backend actif : PHP 8.1 minimum; PHP 8.4 dans la définition CI.
- Client : JavaScript natif, Three.js r128 vendorié et Rust édition 2024
  compilé avec `wasm-bindgen`/`wasm-pack`.
- Données : SQLite pour les environnements locaux et tests jetables;
  MySQL/MariaDB et marqueur de schéma exigés par le runtime de production.
- Déploiement : artefact précompilé séparé en `public_html/` et
  `nichoir_private/` pour Apache/cPanel.
- Validation : Bash, PHP, Node, Cargo, Chromium headless et un job MySQL 8.4.
- Dépendances : aucun manifest Composer/npm racine; crates actives : [`wasm/Cargo.toml`](wasm/Cargo.toml) et [`hello-wasm/Cargo.toml`](hello-wasm/Cargo.toml).

## Carte des dossiers

Cette carte fonctionnelle est tirée de l'arbre suivi par Git puis recoupée avec
les entrypoints, imports, manifests, routes, scripts de test et de packaging.
Elle montre les fichiers repères sans recopier chaque fichier d'implémentation;
les README locaux documentent leurs enfants exhaustivement.

```text
.
├── .github/
│   └── workflows/release-gates.yml   # Gates PHP/Rust/JS et schéma/restore MySQL 8.4
├── app/                              # Client navigateur actif
│   ├── index.html                    # Shell HTML et politique CSP de l'atelier
│   ├── bootstrap.js                  # Initialisation précoce de la langue
│   ├── app.js                        # État UI, API PHP, Three.js, imports et exports
│   ├── stl-preview-worker.js         # Parsing STL et LOD hors du thread principal
│   ├── style.css                     # Mise en page responsive de l'atelier
│   ├── vendor/three.module.min.js    # Three.js r128 local, sans CDN
│   ├── images/library/.gitkeep       # Emplacement vide; contenus de bibliothèque ignorés
│   └── README.md                     # Frontières et validations du client
├── wasm/                             # Moteur Rust compilé pour le navigateur
│   ├── Cargo.toml / Cargo.lock       # Crate Rust 2024 et versions résolues
│   ├── src/lib.rs                    # Géométrie, UI bilingue, calculs, STL/ZIP/SVG
│   └── README.md                     # Bindings, maillages et commandes du module
├── hello-app/                        # Client de validation: 1 crédit pour Hello World
├── hello-wasm/                       # Second crate WASM minimal et smoke multi-app
├── server-php/                       # Backend et site actifs
│   ├── public/                       # Document root logique et assets publics
│   │   ├── index.php                 # Front controller: pages, API et webhook Stripe
│   │   ├── site.css                  # Styles partagés site/compte/admin
│   │   ├── landing-home.css          # Styles de la page d'accueil active
│   │   ├── library-preview.js        # Viewer STL réservé aux opérations admin
│   │   ├── favicon.svg               # Source du favicon local; la route génère aussi le SVG
│   │   └── assets/                   # Audio public copié dans l'artefact
│   ├── src/                          # Auth, crédits, Stripe, mail, admin, bibliothèque
│   ├── migrations/                   # Migrations SQLite numérotées 001 à 007
│   ├── bin/                          # CLI packagées: migration et rétention
│   ├── data/README.md                # Contrat du stockage runtime privé
│   ├── scripts/                      # Utilitaires locaux non inclus dans la release
│   └── README.md                     # Carte et invariants du backend
├── tests/                            # Contrats PHP déterministes et doubles de services
│   └── support/                      # Faux SMTP, routeurs de test et données isolées
├── scripts/                          # Tests, build cPanel, release, backup et staging
│   ├── test-all.sh                   # Orchestrateur local des 13 gates
│   ├── mesh-smoke.mjs                # Topologie et exports du WASM généré
│   ├── build-cpanel-artifact.sh      # Copie allowlistée public/privé
│   ├── release-check.sh              # Tests, artefact et sommes SHA-256
│   └── README.md                     # Préconditions et commandes canoniques
├── deployment/namecheap/             # Contrat de déploiement Apache/cPanel
│   ├── public_html/                  # Wrapper PHP et .htaccess du webroot final
│   ├── config/production.example.php # Forme de la config privée, sans secret
│   ├── logrotate.nichoir.example     # Exemple de rotation des logs privés
│   └── README.md                     # Disposition exacte de l'artefact
├── installation/                     # Installateur web temporaire, hors artefact
│   ├── index.php                     # Vérifications et initialisation contrôlée
│   └── README.md                     # Usage puis suppression obligatoire
├── docs/                             # Architecture, lancement, sécurité et opérations
│   ├── architecture.mmd              # Diagramme des flux actifs
│   ├── launch-readiness-plan.md      # Source de vérité de l'état de lancement
│   ├── multi-wasm-handover.md        # État courant et ordre de reprise multi-WASM
│   ├── multi-wasm-platform-plan.md   # Contrat et phases du portail multi-WASM
│   ├── release-operations.md         # Déploiement, rollback et incidents
│   └── README.md                     # Index et ownership documentaire
├── server/                           # Prototype FastAPI historique, inactif
│   ├── requirements.txt              # Dépendances Python du prototype seulement
│   └── app/                          # Anciennes routes/modèles/services FastAPI
├── *.html                            # Ancienne app monofichier et maquettes statiques
├── .htaccess                         # Routage Apache du checkout, distinct du paquet cPanel
├── .gitignore                        # Exclusions secrets, données et sorties générées
├── AGENTS.md                         # Instructions locales anti-dérive pour ce dépôt
└── README.md                         # Carte d'entrée du dépôt
```

### Emplacements locaux ou générés

- `wasm/pkg/` et `hello-wasm/pkg/` : sorties `wasm-pack` précompilées exigées
  par les clients, les smokes et le packaging.
- Données/config privées : `config/production.php`, l'emplacement optionnel
  `deployment/namecheap/config/production.php` et `server-php/data/*` sont
  exclus; seuls l'exemple de config et le README de données sont suivis.
- Sorties/outils locaux : `build/`, `node_modules/`, `.agents/` et `.codex/`;
  aucun ne fait partie du produit livré.

## Architecture active

Le navigateur charge [`app/app.js`](app/app.js), Three.js local et le WASM
produit depuis [`wasm/src/lib.rs`](wasm/src/lib.rs). Rust possède la géométrie,
les calculs, le HTML dense de l'atelier et les exports; JavaScript possède
l'orchestration navigateur, la scène 3D et les appels API.

Pour un téléchargement facturable, le client réserve des crédits auprès de PHP,
génère le fichier localement, consomme l'autorisation puis déclenche le
téléchargement. Le portefeuille est global à toutes les apps WASM; PHP possède
le registre `(app_id, product_code)`, les coûts et les entitlements.

Les STL importés restent dans le navigateur : le Web Worker calcule les LOD du
viewer et l'application conserve les octets complets pour l'export WASM. Les
visiteurs de la bibliothèque reçoivent des PNG; l'original exige une route autorisée.
L'auth locale utilise mots de passe hachés, sessions backend, cookie
HttpOnly/SameSite et SMTP pour l'activation/récupération à usage unique.

## Commandes essentielles

Préparer PHP/PDO, Node, Rust/Cargo, `wasm-pack`, Chromium et, selon le test, les
outils MySQL. Le dépôt ne fournit pas d'installateur local pour cet outillage.
Construire les deux WASM, puis lancer les deux serveurs dans des terminaux distincts :

```bash
(cd wasm && wasm-pack build --target web)
(cd hello-wasm && wasm-pack build --target web)
php -d upload_max_filesize=25M -d post_max_size=64M \
  -S 127.0.0.1:8021 -t server-php/public server-php/public/index.php
php -S 127.0.0.1:8016 -t .
```

Ouvrir `http://127.0.0.1:8016/app/index.html?lang=fr&php_base=http%3A%2F%2F127.0.0.1%3A8021`.
La validation multi-app est sous `http://127.0.0.1:8016/hello-app/`.

```bash
NICHOIR_REQUIRE_BROWSER=1 scripts/test-all.sh
scripts/test-auth-security.sh
node scripts/mesh-smoke.mjs && node scripts/hello-wasm-smoke.mjs
scripts/build-cpanel-artifact.sh /tmp/nichoir-cpanel-artifact
scripts/release-check.sh /tmp/nichoir-release-candidate
```

Le gate complet, les smokes, le builder et la release consomment les deux `pkg/`
sans lancer `wasm-pack`. Le workflow GitHub appelle aussi le gate sans étape de
build WASM : sur un checkout propre, ce prérequis doit être satisfait.
L'artefact est copié par allowlist entre `public_html/` et `nichoir_private/` et
refuse docs, tests, Rust, installateur, secrets et données runtime.

## Conventions non négociables

- Production : `NICHOIR_ENV=production`, MySQL/MariaDB, schéma courant et aucun
  DDL pendant une requête HTTP.
- PHP décide coûts, réservations, entitlements et débits. Les quantités des
  forfaits et les coûts par app/produit viennent des réglages `app_settings`.
- Le flux reste `quote → authorize → generate → consume → download`, coût zéro admin
  compris; une miniature publique n'expose jamais le STL original/échantillonné.
- Three.js reste local; une migration appliquée n'est jamais réécrite.
- Un jeton de récupération est haché, expirant, à usage unique et absent des
  routes, logs et preuves.

## Reprendre le travail

1. Lire [`AGENTS.md`](AGENTS.md), limité à ce dépôt, puis ce README.
2. Lire le README de la section concernée avant son code détaillé.
3. Pour le chantier actif, lire la [reprise multi-WASM](docs/multi-wasm-handover.md),
   puis le [contrat de plateforme](docs/multi-wasm-platform-plan.md).
4. Exécuter le test ciblé, puis le gate complet après un changement transversal.

## Documentation par section

- Modules actifs : [`app/README.md`](app/README.md), [`wasm/README.md`](wasm/README.md),
  [`hello-app/README.md`](hello-app/README.md), [`hello-wasm/README.md`](hello-wasm/README.md) et [`server-php/README.md`](server-php/README.md).
- Qualité/release : [`tests/README.md`](tests/README.md),
  [`scripts/README.md`](scripts/README.md) et
  [`deployment/namecheap/README.md`](deployment/namecheap/README.md).
- Index et frontières secondaires : [`docs/README.md`](docs/README.md),
  [`installation/README.md`](installation/README.md) et
  [`server/README.md`](server/README.md).

## Sources de vérité

- Entrypoints : [`server-php/public/index.php`](server-php/public/index.php),
  [`app/app.js`](app/app.js), [`wasm/src/lib.rs`](wasm/src/lib.rs) et
  [`hello-app/app.js`](hello-app/app.js).
- Apps/exports : [`server-php/src/credits.php`](server-php/src/credits.php); quantités d'offres : [`server-php/src/stripe.php`](server-php/src/stripe.php) + `app_settings`.
- Schéma : [`server-php/migrations/`](server-php/migrations/) et miroir MySQL
  dans [`server-php/src/db.php`](server-php/src/db.php).
- Release : [`scripts/test-all.sh`](scripts/test-all.sh),
  [`scripts/build-cpanel-artifact.sh`](scripts/build-cpanel-artifact.sh),
  [`docs/release-operations.md`](docs/release-operations.md).
- État : [`docs/launch-readiness-plan.md`](docs/launch-readiness-plan.md) et [`docs/multi-wasm-handover.md`](docs/multi-wasm-handover.md); contrats : [`docs/credit-accounting-remediation-plan.md`](docs/credit-accounting-remediation-plan.md) et [`docs/multi-wasm-platform-plan.md`](docs/multi-wasm-platform-plan.md);
  récupération : [`docs/password-recovery-security-audit.md`](docs/password-recovery-security-audit.md);
  back-office : [`docs/admin-hig-remediation-plan.md`](docs/admin-hig-remediation-plan.md).
