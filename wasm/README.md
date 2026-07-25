# Moteur Rust/WebAssembly

## Role

Calculer le nichoir, rendre les contrôles structurants de l'atelier et générer
localement les maillages et fichiers de fabrication.

## Why This Module Exists

Rust fournit des calculs déterministes et un moteur de maillage testable tout
en conservant la fabrication dans le navigateur.

## Does NOT Do

- Ne gère ni compte, session, paiement, SMTP, autorisation ni politique de
  crédits.
- Ne fait pas d'appels réseau et ne décide pas si un export est facturable.
- Ne promet pas une CSG exacte pour les STL importés arbitraires.

## Public Interface

- `render_app_html(input)` : shell/contrôles consommés par `app/app.js`.
- Hooks `data-product-code`/`data-credit-cost` : emplacements de présentation
  hydratés par JavaScript depuis le catalogue PHP, sans prix compilé dans Rust.
- `scene_meshes_json(input)` : scène de prévisualisation Three.js.
- `compute_summary`, `compute_stats`, `compute_cut_layout` et
  `plan_preview_svg` : calculs et plan.
- `export_house_stl`, `export_door_stl`,
  `export_wall_mount_receiver_stl`, `export_panels_zip` : sorties de
  fabrication.
- `export_house_obj` et `mesh_report_json` : diagnostics locaux/admin.

## Key Files

- `wasm/Cargo.toml` : crate édition 2024 et dépendances.
- `wasm/src/lib.rs` : bindings, paramètres, i18n, HTML, géométrie,
  décors, exports et tests.
- `pkg/` : sortie générée par `wasm-pack`, ignorée par Git mais requise par
  l'artefact.

## Dependencies

- Upstream : paramètres JSON non fiables provenant de `app/app.js` et fichiers
  importés localement.
- Downstream : viewer et téléchargements de `app/`, smoke géométrique
  et builder cPanel.

## Validation

- Contrôle et tests : `(cd wasm && cargo check && cargo test)`.
- Build navigateur : `(cd wasm && wasm-pack build --target web)`.
- Topologie/export : `node scripts/mesh-smoke.mjs` depuis la racine après le
  build.
- Contrat complet : `NICHOIR_REQUIRE_BROWSER=1 scripts/test-all.sh`.

## Decisions on Record

- Rust possède le shell structurel afin d'éviter (to avoid) deux propriétaires
  DOM entre Rust et JavaScript.
- Rust expose l'identité du produit dans le DOM, tandis que PHP reste la seule
  source du coût et JavaScript ne fait qu'afficher la valeur reçue.
- Les pièces ZIP et décors survivants doivent être watertight afin de ne pas
  livrer silencieusement un STL cassé.
- La scène peut échantillonner un décor STL à 60 000 triangles; cette limite
  ne s'applique jamais aux fonctions d'export, qui reçoivent les octets
  complets et conservent les contrôles de topologie.
- Un décor qui devient ouvert/non-manifold après clipping est omis de l'export
  strict afin de préserver (to preserve) la fabricabilité, plutôt que réparé
  artificiellement.
- Le support mâle de fixation est fusionné à la maison; seul le récepteur
  femelle reste un STL séparé afin de refléter l'assemblage réel.

## Before Modifying

- Vérifier les consommateurs JavaScript de tout binding ou hook `data-*`
  modifié.
- Rebuild `pkg/` avant les tests navigateur et l'artefact.
- Comparer les rapports de topologie pour la maison, chaque pièce ZIP et chaque
  décor importé.

## Forbidden

- Ne jamais intégrer une clé Stripe, un solde, un coût produit ou une identité
  utilisateur dans le WASM.
- Ne pas traiter les valeurs d'entrée, SVG, images ou STL comme fiables.
- Ne pas utiliser la traduction Rust `credits_three` comme prix visible.
- Ne pas déclarer la maison CSG/manifold si le rapport ne le prouve pas.
