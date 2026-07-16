# Nichoir

Application web bilingue pour concevoir un nichoir paramétrable, le visualiser
en 3D et produire des fichiers de fabrication, avec comptes, crédits,
abonnements, bibliothèque privée et administration.

## Stack technique

- Backend/runtime : PHP 8.1 minimum; PHP 8.4 dans la CI.
- Client : JavaScript natif, Three.js r128 vendorié et Rust édition 2024 compilé
  avec `wasm-bindgen`/`wasm-pack`.
- Données : SQLite uniquement pour le développement et les tests jetables;
  MySQL/MariaDB obligatoire en production.
- Déploiement : artefact précompilé `public_html/` + `nichoir_private/` pour
  Namecheap/cPanel.
- Validation : scripts Bash/PHP, tests Rust, Chromium headless et MySQL 8.4 en
  CI.

## Carte des dossiers

- [`app/`](app/) : shell navigateur, orchestration JavaScript, viewer Three.js,
  styles et limites de fichiers côté client.
- [`wasm/`](wasm/) : géométrie, calculs, HTML dense de l'atelier et génération
  locale des STL/ZIP/SVG.
- [`server-php/`](server-php/) : site public, comptes, crédits, Stripe, support,
  bibliothèque, administration et API JSON.
- [`tests/`](tests/) : contrats PHP isolés et fixtures pour sécurité, identité,
  crédits, rétention, schéma et packaging.
- [`scripts/`](scripts/) : porte d'entrée des validations, packaging,
  sauvegarde/restauration et vérification staging.
- [`deployment/namecheap/`](deployment/namecheap/) : frontière publique/privée
  du déploiement cPanel.
- [`installation/`](installation/) : installateur temporaire hors artefact de
  production.
- [`docs/`](docs/) : architecture, plan de lancement, opérations et plans de
  refactoring.
- [`server/`](server/) : prototype FastAPI historique, non consommé par le
  produit actif.

L'ancien `nichoir_v16.html` est une référence monofichier. Le produit actif est
le triplet `app/` + `wasm/` + `server-php/`.

## Architecture active

Le navigateur demande à PHP un devis et une autorisation courte, génère le
fichier localement avec Rust/WASM, puis consomme l'autorisation. PHP reste
l'autorité pour l'identité, les crédits, les prix, les entitlements et les
téléchargements de bibliothèque; il ne reçoit pas la géométrie lourde.

Les STL importés par l'utilisateur restent entièrement dans le navigateur. Un
Web Worker analyse les fichiers lourds et produit un LOD surfacique borné pour WebGL,
tandis que les octets complets sont conservés pour la validation et l'export
WASM; un LOD plus léger est utilisé pendant les interactions. Pour la
bibliothèque publique, PHP produit et met en cache quatre vues
PNG (`iso`, `front`, `top`, `side`); ni l'original payant ni une géométrie
échantillonnée ne traverse l'API de prévisualisation.

Les comptes utilisent un cookie HttpOnly SameSite, des mots de passe hachés et
des sessions stockées par le backend local. SMTP livre les codes de
vérification et les liens de récupération à usage unique; une réinitialisation
réussie révoque toutes les sessions client. Aucun fournisseur d'identité
externe n'est requis.

## Commandes essentielles

Toutes les commandes partent de la racine sauf indication contraire.

- Installation des dépendances : non automatisée; PHP, Node, Rust,
  `wasm-pack`, Chromium et les extensions PDO requises doivent être présents.
- Serveur PHP local :
  `php -d upload_max_filesize=25M -d post_max_size=64M -S 127.0.0.1:8021 -t server-php/public server-php/public/index.php`.
- Serveur statique local : `php -S 127.0.0.1:8016 -t .`.
- Build WASM : `(cd wasm && wasm-pack build --target web)`.
- Tests complets : `NICHOIR_REQUIRE_BROWSER=1 scripts/test-all.sh`.
- Sécurité identité/récupération : `scripts/test-auth-security.sh`.
- Test géométrique ciblé : `node scripts/mesh-smoke.mjs` après un build WASM.
- Lint : inclus dans `scripts/test-all.sh`; contrôles ciblés avec `php -l` et
  `node --check`.
- Migration explicite : `php server-php/bin/migrate.php` avec la configuration
  de base de données voulue.
- Artefact cPanel :
  `scripts/build-cpanel-artifact.sh /tmp/nichoir-cpanel-artifact`.
- Candidat de release :
  `scripts/release-check.sh /tmp/nichoir-release-candidate`.

## Conventions non négociables

- La production exige `NICHOIR_ENV=production`, MySQL/MariaDB et un marqueur de
  schéma courant; aucune requête HTTP de production ne doit exécuter du DDL.
- PHP décide des coûts, soldes, autorisations, entitlements et débits; le
  navigateur et WASM n'inventent jamais une politique commerciale.
- Une miniature publique de bibliothèque ne doit jamais exposer le STL original
  ou une géométrie échantillonnée; les vues publiques restent des PNG rendus
  côté serveur.
- Les téléchargements facturables conservent le flux
  `quote → authorize → generate → consume`, y compris le coût zéro admin.
- Les secrets, bases, fichiers clients, dumps, docs et outils de développement
  restent hors de `public_html` et de l'artefact public.
- Three.js reste local et épinglé; ne pas réintroduire un CDN sans décision de
  dépendance et validation CSP.
- Les migrations appliquées ne sont pas réécrites; toute évolution de schéma
  reçoit une nouvelle migration et un nouveau marqueur de release.
- Un lien de récupération reste haché en base, expire, ne fonctionne qu'une
  fois et ne doit jamais apparaître dans une route, un log ou une preuve.

## Reprendre le travail

1. Aucun `AGENTS.md` racine n'est configuré; lire ce README explicitement.
2. Lire le README du module concerné avant son code détaillé.
3. Vérifier [`docs/architecture.mmd`](docs/architecture.mmd) pour les flux et
   [`docs/launch-readiness-plan.md`](docs/launch-readiness-plan.md) pour l'état
   de lancement, sans recopier cet état dans les README.
4. Exécuter le test ciblé du module, puis `scripts/test-all.sh` après un
   changement transversal.

## Documentation par section

- [`app/README.md`](app/README.md) : propriété JavaScript/Three.js et contrat
  avec le shell Rust.
- [`wasm/README.md`](wasm/README.md) : bindings WASM, géométrie et invariants de
  maillage.
- [`server-php/README.md`](server-php/README.md) : frontières backend, routes et
  données.
- [`tests/README.md`](tests/README.md) : stratégie d'isolation et fixtures.
- [`scripts/README.md`](scripts/README.md) : commandes de validation et
  opérations.
- [`deployment/namecheap/README.md`](deployment/namecheap/README.md) : contenu
  exact de l'artefact et ordre de déploiement.
- [`docs/README.md`](docs/README.md) : index documentaire et ownership des
  sources de vérité.
- [`installation/README.md`](installation/README.md) : usage limité de
  l'installateur.

## Sources de vérité

- Architecture et ownership : code actif et
  [`docs/architecture.mmd`](docs/architecture.mmd).
- Produits/coûts/entitlements :
  [`server-php/src/credits.php`](server-php/src/credits.php).
- Schéma : [`server-php/migrations/`](server-php/migrations/) et
  [`server-php/src/db.php`](server-php/src/db.php).
- Release/packaging : [`scripts/test-all.sh`](scripts/test-all.sh),
  [`scripts/build-cpanel-artifact.sh`](scripts/build-cpanel-artifact.sh) et
  [`deployment/namecheap/README.md`](deployment/namecheap/README.md).
- État de lancement, volontairement séparé :
  [`docs/launch-readiness-plan.md`](docs/launch-readiness-plan.md).
- Audit récupération de mot de passe :
  [`docs/password-recovery-security-audit.md`](docs/password-recovery-security-audit.md).
