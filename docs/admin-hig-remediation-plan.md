# Plan de remédiation HIG — back-office admin

- Statut : **en cours**
- Créé : 2026-07-25, après audit HIG de `/gestion-nichoir` (code + session admin
  réelle + screenshots Chromium 1280 px/320 px).

## But

Corriger par lots vérifiables les problèmes HIG du back-office admin identifiés
par l'audit du 2026-07-25, sans dériver vers un redesign ni toucher aux
contrats serveur (auth, crédits, CSRF, routage).

## Sources

- Audit HIG du 2026-07-25 (findings C1, M1-M6, m1-m8, session courante).
- [`hig-ux-audit-2026-06-23.md`](hig-ux-audit-2026-06-23.md) : audit précédent;
  les points déjà corrigés par L-09 (onglets sémantiques, focus trap, cibles
  44 px, tableaux scrollables focusables) ne sont pas reprise de travail.
- Skill HIG (`~/.agents/skills/hig/references/`) pour les critères.

## Frontières anti-dérive (non négociables)

- Périmètre : `server-php/src/admin_pages.php`, `admin_actions.php`,
  `admin_core.php`, `layout.php` et les styles admin de
  `server-php/public/site.css`. Rien d'autre sauf preuve qu'un lot l'exige.
- Aucun changement de contrat serveur : routes, champs POST, politiques de
  crédits, auth, CSRF et idempotence restent identiques; les frictions de
  confirmation sont côté client.
- Aucun redesign visuel global : corrections ciblées sur les constats de
  l'audit, style cohérent avec l'existant, zéro nouvelle dépendance.
- L'admin reste français uniquement (décision existante du README
  `server-php/`); le mélange FR/EN des libellés n'est pas un lot.
- Le site public et l'atelier WASM ne sont pas modifiés; toute variable CSS
  partagée ne change que si l'impact hors admin est vérifié neutre.
- Ne jamais affaiblir un test pour faire passer un lot; si un contrat de test
  existant entre en conflit avec un lot, le lot est redécoupé, pas le test.
- CSP : tout nouveau script inline utilise le nonce par réponse; pas de
  gestionnaire `onclick` inline.
- Un lot = une modification minimale + ses vérifications + un commit; le
  journal ci-dessous est mis à jour à chaque lot terminé.

## Vérifications communes

- Syntaxe : `php -l` sur chaque fichier PHP modifié.
- Rendu réel : curl authentifié (ou screenshot Chromium) du comportement visé.
- Contrats : `scripts/test-accessibility-mobile.sh` après tout lot CSS/DOM;
  `scripts/test-auth-security.sh` après tout lot touchant formulaires admin
  ou notices; `NICHOIR_REQUIRE_BROWSER=1 scripts/test-all.sh` après le
  dernier lot.
- Documentation : mettre à jour ce plan (journal) et tout README dont une
  affirmation devient fausse.

## Lots

### Lot 1 — Notices admin typées (C1)

Constat : toutes les notices utilisent `class="notice"` ambre; `.notice.danger`
n'existe pas en CSS; aucun rôle ARIA.

- Typer les clés dans `admin_notice_message()` (erreur vs succès) et rendre
  `notice danger` + `role="alert"` ou `notice success` + `role="status"`.
- Ajouter les variantes `.notice.success` / `.notice.danger` dans `site.css`
  en réutilisant les couleurs existantes du système.
- Vérifier : curl d'une notice succès (`credits_ajustes`) et d'une notice
  erreur (`email_test_erreur`); page de login admin inchangée;
  `test-auth-security.sh`.

### Lot 2 — Contraste des actions (M2)

Constat : `--accent` #b56f18 = 3,85:1 pour le texte 12 px des boutons
primaires et onglets inactifs (< 4,5:1 requis).

- Utiliser `--accent-strong` (5,92:1) pour les textes petits sur accent et les
  onglets inactifs, sans changer `--accent` global (bordures, grands chiffres).
- Vérifier l'impact hors admin avant toute modification de sélecteur partagé.
- Vérifier : calcul de contraste sur les paires modifiées, screenshot onglets
  et boutons, `test-accessibility-mobile.sh`.

### Lot 3 — Chevauchement fiche client (M3)

Constat : email long empiète sur la colonne crédits de `.client-summary`.

- Ajouter `overflow-wrap: anywhere` sur les valeurs et ajuster la grille.
- Vérifier : screenshot modale client avec `client.demo@nichoir.local`.

### Lot 4 — Contexte conservé après POST (M4)

Constat : sauvegardes SMTP/Stripe sans `#admin-settings`; `redirect_admin()`
perd `return_tab`/`client_panel`.

- Suffixer l'onglet d'origine dans les redirections concernées et faire passer
  le contexte de retour dans `redirect_admin()`.
- Ne pas changer les codes de notice ni les paramètres POST.
- Vérifier : curl des `Location` après POST SMTP, Stripe, crédits, ticket;
  `test-auth-security.sh`.

### Lot 5 — Confirmations destructives cohérentes (M5)

Constat : reset mot de passe sans friction; `confirm()` natif pour l'archivage;
« Suspendre » au même poids visuel qu'une action primaire.

- Ajouter une friction client (case de confirmation ou modale stylée) pour le
  reset mot de passe et l'archivage, sans nouveau champ serveur requis.
- Donner à « Suspendre » un style secondaire (action réversible).
- Vérifier : markup rendu, tests auth inchangés, `test-auth-security.sh`.

### Lot 6 — Correctifs mineurs groupés (m1, m2, m3, m5, m6, m7, m8)

- `.compact-link` à 44 px; `status-pill` sur statuts/priorités tickets et
  clients; `aria-label` des `.table-wrap` en français depuis le titre du
  panneau; fermeture modale au clic backdrop; hiérarchie visuelle
  « Tester » vs « Enregistrer »; textarea ticket hors grille 3 colonnes;
  `:focus-visible` sur `<summary>`.
- Vérifier : screenshots desktop/320 px des panneaux touchés,
  `test-accessibility-mobile.sh`.

### Lot 7 — Tableaux en cartes à 320 px (M6)

Constat : `min-width: 680px` oblige un scroll horizontal qui masque les
colonnes d'action (support, clients).

- Convertir les tableaux support et clients en rangées-cartes sous 820 px en
  réutilisant les primitives existantes (`.library-admin-card-meta`).
- Vérifier : screenshots 320 px support/clients, scroll restant focusable,
  `test-accessibility-mobile.sh`.

### Lot 8 — Coquille admin compacte (M1)

Constat : titre 74 px, chrome marketing, 8 cartes métriques pleine largeur
avant le contenu à 320 px.

- Réduire le titre en contexte admin, transformer les métriques en bandeau KPI
  compact; conserver en-tête/pied partagés sauf preuve qu'une exception est
  sûre.
- Vérifier : screenshots desktop/320 px, `test-accessibility-mobile.sh`, puis
  gate complet `test-all.sh`.

## Journal d'avancement

| Date | Lot | Changement | Vérifications exécutées | Reste |
|---|---|---|---|---|
| 2026-07-25 | Plan | Création après audit HIG | — | Lots 1 à 8 ouverts |
| 2026-07-25 | 1 | Notices admin typées succès/danger avec `role="status"`/`role="alert"` et variantes CSS | `php -l`; curl notices succès/erreur et login admin; `test-auth-security.sh` | Lots 2 à 8 |
| 2026-07-25 | 2 | Textes petits et boutons sur accent passés à `--accent-strong` (5,92:1); `--accent` conservé pour grands textes et bordures | Calculs de contraste; screenshots admin/accueil; `test-accessibility-mobile.sh` | Lots 3 à 8 |
| 2026-07-25 | 3 | `overflow-wrap` et taille réduite des valeurs de `.client-summary` | Screenshot fiche client avec email long | Lots 4 à 8 |
| 2026-07-25 | 4 | Hash `#admin-settings` sur redirections SMTP/Stripe/email; `return_tab`/`client_panel` transportés par les formulaires client et rejoués par `redirect_admin()` | `php -l`; curl des `Location` SMTP/Stripe/crédits/statut; `test-auth-security.sh` | Lots 5 à 8 |
| 2026-07-25 | 5 | Cases de confirmation requises (reset mot de passe, archivage bibliothèque) remplaçant le `confirm()` inline bloqué par CSP; « Suspendre » en style secondaire; fond des boutons non classés passé à `--accent-strong` (reliquat M2) | `php -l`; zéro handler inline restant; screenshots modale client et fiche bibliothèque; `test-library-preview-security.sh` | Lots 6 à 8 |
| 2026-07-25 | 6 | `.compact-link` à 44 px; `status-pill` sur statuts clients et priorités tickets; `aria-label` des `.table-wrap` dérivé du titre de section (repli FR/EN selon `lang`); fermeture modale au clic backdrop; « Tester connexion » en secondaire; textarea réponse ticket en pleine largeur; `summary:focus-visible` | `php -l`; curl (pills, bouton secondaire); screenshots clients/support/réglages/modale ticket/320 px; `test-accessibility-mobile.sh` | Lots 7 à 8 |
| 2026-07-25 | 7 | Tableaux répertoire clients et tickets ouverts convertis en cartes sous 820 px (classe `table-cards`, `data-label` par cellule, en-tête masqué visuellement); bureau inchangé | `php -l`; screenshots 320 px support/clients et bureau clients; `test-accessibility-mobile.sh` | Lot 8 |
| 2026-07-25 | 8 | Titre admin réduit (`page-title-compact`, 44 px max) et métriques en bandeau KPI dense (`metrics-compact`), sans toucher aux pages publiques; correctif packaging associé : module de connexion dev déplacé dans `src/dev_signin.php`, chargé hors production seulement et exclu de l'artefact cPanel | `php -l`; screenshots bureau/320 px; `test-accessibility-mobile.sh`; `test-auth-security.sh`; `test-cpanel-artifact-http.sh`; `test-all.sh` complet (13/13) | — |
