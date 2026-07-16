# Plan de plateforme multi-WASM

## Objectif produit

Faire du produit une plateforme où un même compte peut choisir plusieurs
applications WASM et payer leurs opérations avec un portefeuille de crédits
commun. Chaque application garde son moteur et son interface métier; PHP reste
l'autorité unique pour l'identité, les coûts, les réservations, les débits et
les droits de re-téléchargement.

Ce document est le contrat anti-dérive pour le portail d'applications, le shell
frontend commun et l'intégration des prochains WASM. Le contrat comptable déjà
implémenté reste dans
[`credit-accounting-remediation-plan.md`](credit-accounting-remediation-plan.md).
L'avancement courant et la prochaine action sont tenus séparément dans
[`multi-wasm-handover.md`](multi-wasm-handover.md).

## Décision produit non négociable

- Un utilisateur possède un seul compte et un seul portefeuille pour toutes
  les applications.
- Un crédit n'est pas attaché à un WASM : il est utilisable par tout produit
  enregistré auquel le compte a accès.
- Une application est identifiée par un `app_id` stable et allowlisté côté PHP.
- Une opération facturable est identifiée par le couple
  `(app_id, product_code)`; deux apps peuvent employer le même `product_code`
  sans partager coût, autorisation ou entitlement.
- Le coût de chaque produit vient des réglages admin et du registre serveur,
  jamais du JavaScript ou du binaire WASM.
- La génération lourde reste locale dans le navigateur. Seules les opérations
  commerciales et d'identité passent par PHP.
- Les clients sont servis sous le même origin que le compte PHP afin de
  partager la session HttpOnly sans créer de bearer token applicatif.
- Un nouveau WASM ne doit introduire ni second système de compte, ni second
  portefeuille, ni débit direct.

## État vérifié au 16 juillet 2026

### Déjà implémenté

- `nichoir` et `hello_wasm` sont enregistrés dans le catalogue fermé
  [`../server-php/src/credits.php`](../server-php/src/credits.php).
- `GET /api/apps` expose les apps, leurs produits et leurs coûts administrés.
- `GET /api/me` expose l'utilisateur et son portefeuille
  `total / réservé / utilisable`.
- Les routes `quote`, `authorize`, `cancel` et `consume` valident `app_id` et
  `product_code` côté serveur.
- `export_authorizations` et `export_entitlements` conservent `app_id` et
  `product_code`; la raison du ledger incorpore ces deux identifiants.
- Le compte affiche les apps enregistrées; l'administration permet de modifier
  un coût distinct pour chaque couple `(app_id, product_code)`.
- Les contrats SQLite et MySQL vérifient que les réservations de Nichoir et
  Hello partagent bien le même portefeuille.
- Le client Hello prouve qu'un second binaire WASM peut réserver puis consommer
  exactement un crédit.

### Lacunes qui motivent ce plan

- La navigation publique, les CTA et le pied de page ouvrent encore Nichoir
  directement; il n'existe pas de portail `/apps` où choisir une application.
- Les apps n'ont pas encore de shell partagé pour la navigation, la langue,
  le compte et l'état du portefeuille.
- Le client Hello ne rafraîchit pas l'identité après un retour navigateur
  depuis la connexion et ignore actuellement la langue demandée.
- Le catalogue retourne la liste globale des formats pour chaque app au lieu
  de dériver les formats de ses produits.
- Le parcours Hello ne présente pas encore le bonus partiel comme Nichoir.
- Le test Chromium initialise Hello, mais le clic authentifié et le retour de
  connexion ne font pas encore partie du gate automatisé.
- Une réponse `consume` perdue après le commit serveur n'a pas encore de
  parcours explicite de réconciliation côté client.

## Frontières de responsabilité

| Couche | Possède | Ne possède pas |
|---|---|---|
| Compte PHP | identité, session, statut du compte | état UI propre à une app |
| Crédits PHP | catalogue fermé, coûts, portefeuille, réservations, débits, entitlements, ledger | génération métier ou confiance dans un coût client |
| Portail `/apps` | découverte, sélection et accès aux apps enregistrées | duplication du catalogue ou des coûts |
| Shell frontend commun | navigation, langue, compte, portefeuille, changement d'app | logique métier des moteurs WASM |
| Client d'une app | orchestration API, génération locale, remise du résultat | mutation directe du solde ou décision du coût |
| Crate WASM | calcul/génération propre au métier | compte, session, réseau, prix ou crédit |
| Admin | configuration des coûts par app/produit et lecture des consommations | modification d'un coût compilé dans un client |

## Contrats runtime

### Découverte et identité

1. Le portail et chaque client lisent `GET /api/apps`; ils ne maintiennent pas
   une seconde liste d'apps ou de prix.
2. L'app sélectionne uniquement l'entrée correspondant à son `app_id` attendu.
3. Le shell lit `GET /api/me` au chargement, après une mutation commerciale,
   lors de `pageshow` et au retour de visibilité.
4. Une session absente conduit vers le compte avec une destination de retour
   locale et validée; le retour recharge l'identité avant de réactiver l'action.

### Opération facturable

```text
GET /api/apps + GET /api/me
          ↓
POST /api/exports/quote
          ↓
confirmation utilisateur si coût/bonus l'exige
          ↓
POST /api/exports/authorize  ── réserve les crédits
          ↓
génération et validation locales par le client/WASM
          ├── échec → POST /api/exports/cancel
          ↓
POST /api/exports/consume    ── débit + ledger atomiques
          ↓
affichage ou téléchargement du résultat
```

Le résultat facturable ne doit jamais être remis avant le succès de
`consume`. Une app à politique `always_charge` n'envoie pas de fingerprint;
une app à politique `model_fingerprint` utilise l'empreinte uniquement selon
le contrat serveur.

## Architecture frontend cible

### Portail d'applications

Le site doit offrir une route `/apps` bilingue alimentée par `/api/apps`. Chaque
carte présente au minimum le nom localisé, la description, l'état de
disponibilité, l'accès à l'app et une indication de coût provenant des produits
retournés. Les CTA génériques « ouvrir l'app » dirigent vers ce portail; un CTA
explicitement nommé « ouvrir Nichoir » peut continuer à viser Nichoir.

Les métadonnées de présentation nécessaires au portail doivent être ajoutées
au registre PHP plutôt que dispersées dans les pages : ordre, visibilité,
libellés FR/EN et asset local allowlisté. Le portail ne doit jamais accepter un
chemin ou une app arbitraire fourni par le navigateur.

### Shell partagé

Chaque app métier doit conserver son propre DOM et son cycle de rendu, mais
présenter une couche commune et stable :

- lien vers toutes les applications et indication de l'app active;
- compte/connexion et portefeuille utilisable;
- sélection FR/EN propagée à l'app et aux liens PHP;
- états chargement, indisponibilité, crédit insuffisant et erreur réseau;
- rafraîchissement à la reprise de page sans recréer le renderer métier.

Le shell peut commencer comme un petit module JavaScript/CSS partagé. Il ne
doit pas devenir un framework ni déplacer le shell Rust de Nichoir sans preuve
qu'un tel changement est nécessaire.

## Intégrer une nouvelle application WASM

Une intégration n'est complète que lorsque toutes les étapes suivantes sont
satisfaites :

1. Attribuer un `app_id` immuable et un `product_code` stable par opération.
2. Définir dans `EXPORT_APPS` le chemin d'entrée allowlisté, les métadonnées
   bilingues, les produits, formats, coûts par défaut et politiques
   d'entitlement.
3. Construire le crate WASM sans identité, réseau ni logique de crédit.
4. Construire son client avec le shell commun et le cycle
   `quote → authorize → generate → consume → reveal/download`.
5. Ajouter le client, le binaire généré et leurs assets à l'allowlist de
   packaging cPanel; un checkout propre doit contenir les `pkg/` requis ou les
   reconstruire avant release.
6. Vérifier que l'admin affiche et modifie son coût sans modifier ceux des
   autres apps.
7. Ajouter un contrat croisé prouvant qu'une réservation de cette app réduit le
   portefeuille utilisable dans une autre app.
8. Ajouter un test navigateur authentifié couvrant succès, refus de crédits,
   annulation après échec et retour depuis la connexion.
9. Vérifier FR/EN, clavier, focus visible, mobile 320 px et absence de
   dépendance CDN.
10. Mettre à jour le README de l'app, du crate, des tests, des scripts et du
    packaging uniquement lorsque leurs contrats réels changent.

## Phases d'exécution

### Phase 1 — Corriger le parcours Hello

- Rafraîchir catalogue, utilisateur et bouton sur `pageshow` et retour de
  visibilité sans créer de requêtes concurrentes.
- Ajouter un retour de connexion local validé vers l'app d'origine.
- Respecter `?lang=fr|en` et présenter le coût/bonus avec les mêmes règles que
  Nichoir.
- Automatiser le clic authentifié et le scénario connexion → retour.

### Phase 2 — Nettoyer le contrat de catalogue

- Dériver les formats d'une app depuis ses produits au lieu d'exposer la liste
  globale.
- Ajouter seulement les métadonnées de présentation nécessaires au portail,
  avec valeurs bilingues et chemins locaux fermés.
- Garder les coûts dynamiques issus de `app_settings` et vérifier leur
  isolation par app/produit.

### Phase 3 — Créer le portail `/apps`

- Ajouter la route bilingue et ses états chargement/vide/indisponible.
- Séparer les cartes d'applications des explications d'infrastructure ou de
  paiement présentes dans le compte.
- Rediriger les CTA génériques, l'en-tête et le pied de page vers le portail.
- Conserver des liens directs nommés vers chaque app pour les favoris et les
  retours de connexion.

### Phase 4 — Introduire le shell commun

- Extraire uniquement les fonctions partagées de langue, session, portefeuille
  et sélection d'app.
- Intégrer d'abord Hello, puis Nichoir sans perturber le renderer Three.js ni
  les hooks DOM générés par Rust.
- Assurer une navigation persistante, un état actif clair et des cibles tactiles
  adaptées au web desktop/mobile.

### Phase 5 — Fermer les ambiguïtés commerciales

- Définir une réconciliation sûre lorsqu'une réponse `consume` est perdue après
  le commit serveur, sans permettre un second débit.
- Rendre `app_id` explicitement obligatoire dans le nouveau contrat client tout
  en traitant séparément la compatibilité des anciens appels Nichoir.
- Ajouter un vrai test de concurrence MySQL avec deux connexions indépendantes.

### Phase 6 — Valider avec une troisième app

- Ajouter une application métier seulement après stabilisation du portail et
  du shell.
- Appliquer la checklist d'intégration sans copier le code commercial de Hello
  ou Nichoir.
- Prouver par les tests qu'elle partage identité et portefeuille tout en gardant
  ses produits, coûts et entitlements isolés.

## Critères d'acceptation de la plateforme

- Un visiteur peut découvrir et choisir les apps sans connaître leur URL.
- Une seule connexion donne accès aux apps autorisées et le retour de connexion
  restaure l'app d'origine dans le bon état.
- Le même total/réservé/utilisable est visible dans le compte et chaque app
  après rafraîchissement.
- Une réservation dans l'app A réduit immédiatement l'utilisable vu par l'app B.
- Un coût modifié dans l'admin change devis et débit du seul produit ciblé.
- Un couple app/produit inconnu est refusé côté PHP avant toute réservation.
- Un échec local annule la réservation; un succès débite une fois; le résultat
  apparaît seulement après confirmation ou réconciliation de la consommation.
- Les consommations et entitlements restent attribuables à l'app et au produit
  dans l'admin et les audits.
- L'ajout d'une app ne nécessite aucune modification du schéma de comptes ni un
  nouveau mécanisme de paiement.
- Le gate complet, le smoke MySQL, le navigateur authentifié et l'audit
  documentaire strict passent sur un checkout de release.

## Hors périmètre

- Charger un WASM arbitraire téléversé par un client ou un administrateur.
- Exécuter la génération métier sur PHP.
- Créer un portefeuille ou une authentification distincts par application.
- Refaire les offres Stripe dans le cadre du chantier frontend.
- Transformer Hello World en produit commercial.
- Migrer vers un framework frontend sans besoin démontré.

## Sources de vérité et validations

- Registre/coûts/portefeuille :
  [`../server-php/src/credits.php`](../server-php/src/credits.php).
- Routes : [`../server-php/public/index.php`](../server-php/public/index.php).
- Schémas SQLite/MySQL : [`../server-php/migrations/`](../server-php/migrations/)
  et [`../server-php/src/db.php`](../server-php/src/db.php).
- Clients de référence : [`../app/app.js`](../app/app.js) et
  [`../hello-app/app.js`](../hello-app/app.js).
- Contrats : [`../tests/credit-accounting.php`](../tests/credit-accounting.php),
  [`../scripts/test-credit-accounting.sh`](../scripts/test-credit-accounting.sh)
  et [`../tests/mysql-schema-smoke.php`](../tests/mysql-schema-smoke.php).
- Packaging :
  [`../scripts/build-cpanel-artifact.sh`](../scripts/build-cpanel-artifact.sh).

Commandes de validation depuis la racine :

```bash
scripts/test-credit-accounting.sh
NICHOIR_REQUIRE_BROWSER=1 scripts/test-cpanel-artifact-http.sh
NICHOIR_DB_HOST=127.0.0.1 NICHOIR_DB_NAME=nichoir_test \
  NICHOIR_DB_USER=nichoir_test NICHOIR_DB_PASSWORD='test-only' \
  scripts/test-mysql-schema.sh
NICHOIR_REQUIRE_BROWSER=1 scripts/test-all.sh
python3 /home/marc/.agents/skills/codebase-context-docs/scripts/audit_context_docs.py \
  /home/marc/Documents/nichoir16 --strict
```

Les tests locaux ne remplacent pas la validation SMTP, Stripe, TLS et MySQL de
staging décrite par les documents de release.
