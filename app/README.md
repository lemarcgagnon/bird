# Application navigateur

## Role

Charger le module Rust/WASM, piloter le viewer Three.js et coordonner les
interactions navigateur avec l'API PHP.

## Why This Module Exists

Il relie le moteur de fabrication local aux comptes et autorisations serveur
sans envoyer les maillages lourds au backend.

## Does NOT Do

- Ne décide pas des prix, crédits, entitlements ou permissions admin.
- Ne possède pas la structure principale de l'atelier, rendue par
  `render_app_html()` dans Rust.
- Ne persiste pas de bearer token de compte; l'identité vient du cookie PHP
  HttpOnly.

## Public Interface

- [`index.html`](index.html) : shell statique, CSP et chargement de
  `bootstrap.js`/`app.js`.
- `?lang=fr|en` : langue de l'atelier et des liens PHP.
- `?php_base=...` : override d'API accepté seulement sur localhost pour les
  tests split-origin.
- `data-app-id=nichoir` + `product_code` + empreinte de modèle : identité stable
  envoyée à `/api/exports/quote`, `/authorize`, `/cancel` et `/consume`.
- Hooks `data-*` produits par Rust : interface DOM que `app.js` lie sans la
  reconstruire.
- `data-viewer-controls` : palette 3D toujours ouverte; sa poignée
  `data-viewer-controls-handle` est déplaçable à la souris, au toucher et aux
  flèches clavier, avec une position bornée à la zone de travail.
- `data-deco-preview` : viewer local du STL importé, alimenté par un LOD borné
  calculé hors du thread UI; les octets complets restent disponibles pour
  l'export de fabrication.
- `preview_views` des éléments de bibliothèque : quatre URLs PNG sécurisées
  (`iso`, `front`, `top`, `side`), sans transfert de géométrie au navigateur.

## Key Files

- [`app.js`](app.js) : orchestration WASM, API, téléchargements, modales,
  bibliothèque et viewer.
- [`stl-preview-worker.js`](stl-preview-worker.js) : analyse binaire/ASCII,
  bornes, normales et LOD des gros STL dans un Web Worker.
- [`style.css`](style.css) : thèmes, atelier, viewer, accessibilité et layout
  mobile 48/52.
- [`bootstrap.js`](bootstrap.js) : initialisation de langue avant le module.
- [`vendor/three.module.min.js`](vendor/three.module.min.js) : Three.js local
  épinglé; provenance dans
  [`../docs/dependency-provenance.md`](../docs/dependency-provenance.md).

## Dependencies

- Upstream : bindings de [`../wasm/`](../wasm/), API de
  [`../server-php/`](../server-php/) et Three.js vendorié.
- Downstream : navigateur utilisateur et artefact construit par
  [`../scripts/build-cpanel-artifact.sh`](../scripts/build-cpanel-artifact.sh).

## Validation

- Syntaxe ciblée : `node --check app/app.js && node --check app/stl-preview-worker.js && node --check app/bootstrap.js`.
- Contrats mobile/accessibilité : `scripts/test-accessibility-mobile.sh`.
- Runtime packagé : `NICHOIR_REQUIRE_BROWSER=1 scripts/test-cpanel-artifact-http.sh`.
- Après une modification WASM : `(cd wasm && wasm-pack build --target web)`
  puis `node scripts/mesh-smoke.mjs`.

## Decisions on Record

- Générer les fichiers dans le navigateur (to preserve) la géométrie lourde
  locale et réduire la charge serveur.
- Rendre les gros STL avec un LOD surfacique borné à 60 000 triangles dans la
  scène et 250 000 triangles dans l'aperçu d'import; le regroupement spatial
  conserve des surfaces continues et ne modifie pas le maillage d'export.
- Descendre temporairement à 12 000 triangles pendant le déplacement des
  contrôles, puis restaurer le LOD détaillé après 180 ms d'inactivité.
- Transférer les `ArrayBuffer` au Web Worker (to avoid) la construction de
  tableaux de triangles, chaînes base64 et JSON complets sur le thread UI.
- Utiliser des vues PNG multi-angles pour la bibliothèque publique (so that)
  la forme reste visible sans livrer l'original payant ni une géométrie
  exploitable.
- Garder PHP autoritaire pour la facturation, because un coût ou un solde
  côté client n'est jamais fiable.
- Charger les produits/coûts depuis `/api/apps`; chaque autre client WASM porte
  son propre `data-app-id` enregistré côté PHP et partage le portefeuille.
- Consommer l'autorisation avant `download()`; l'annuler si la génération ou la
  validation locale échoue (to ensure) la libération immédiate de la
  réservation.
- Servir Three.js localement (to ensure) un packaging hors CDN conforme à la
  CSP.
- Limiter les STL importés à 100 Mio/1 000 000 triangles, les exports binaires
  à 100 Mio et les ZIP à 50 Mio; ces plafonds protègent l'onglet même si le
  traitement reste entièrement local.

## Before Modifying

- Pour le portail ou le shell partagé, lire le
  [plan multi-WASM](../docs/multi-wasm-platform-plan.md) et son
  [document de reprise](../docs/multi-wasm-handover.md).
- Tracer les hooks `data-*` jusque dans `wasm/src/lib.rs` avant de changer le
  DOM ou les bindings.
- Conserver le cycle de vie des renderers Three.js lors d'un nouveau rendu du
  shell afin d'éviter plusieurs boucles WebGL ou des ressources non libérées.
- Tester un export normal, un re-téléchargement, un refus de crédits et le coût
  zéro admin après toute modification du flux de téléchargement.
- Vérifier FR/EN, clavier et 320 px après tout changement d'interface.

## Forbidden

- Ne jamais contourner `quote → authorize → generate → consume → download` pour un produit
  facturable.
- Ne pas réintroduire `nichoir-auth-token`, un token dans `localStorage` ou une
  URL d'original de bibliothèque.
- Ne pas remettre un import Three.js CDN dans le runtime de production.
- Ne pas déplacer ou recréer le shell Rust après `root.innerHTML`.
