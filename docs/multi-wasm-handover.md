# Reprise du chantier multi-WASM

## But de cette reprise

Ce document indique où le chantier est rendu, ce qui a été réellement vérifié
et dans quel ordre continuer. Il est volontairement distinct des contrats
stables :

- [`multi-wasm-platform-plan.md`](multi-wasm-platform-plan.md) possède
  l'architecture cible, les frontières et les critères d'acceptation;
- [`credit-accounting-remediation-plan.md`](credit-accounting-remediation-plan.md)
  possède les invariants financiers déjà implémentés;
- ce fichier possède uniquement l'état courant et doit être actualisé à chaque
  étape multi-WASM terminée ou nouvel obstacle confirmé.

## Cible produit

Le produit doit permettre à un visiteur de découvrir plusieurs applications
WASM, d'en choisir une et d'utiliser le même compte et le même portefeuille de
crédits dans chacune d'elles. Chaque moteur génère localement son résultat;
PHP contrôle l'identité, le catalogue, le coût, la réservation, le débit et
l'entitlement.

Le parcours visé est :

```text
site → portail /apps → application choisie → connexion si nécessaire
     → retour dans cette application → devis/coût serveur
     → génération locale WASM → consommation atomique → résultat
```

L'ajout d'une application ne doit créer ni nouveau compte, ni nouveau
portefeuille, ni prix compilé dans le client, ni schéma financier parallèle.

## État du dépôt au 16 juillet 2026

- Branche de travail : `gpt561`, alignée avec `origin/gpt561` au dernier
  contrôle.
- Le socle multi-WASM de cette reprise est versionné sur cette branche :
  `hello-app/`, `hello-wasm/`, registre commercial multi-app, tests croisés,
  packaging des deux WASM, plan de plateforme et `AGENTS.md` local au dépôt.
- Avant de reprendre, inspecter `git status` et préserver toute modification
  locale plus récente qui ne fait pas partie de cette reprise.

## Ce qui est terminé et vérifié

### Comptes et portefeuille partagé

- Les apps utilisent l'identité locale PHP et la même session cookie.
- Le portefeuille `total / réservé / utilisable` appartient à l'utilisateur,
  pas à une app.
- Les réservations de toutes les apps sont agrégées avant une nouvelle
  autorisation afin d'empêcher la double dépense.
- Le débit, le ledger et le passage de l'autorisation à `consumed` sont dans la
  même transaction.

### Catalogue et configuration commerciale

- [`../server-php/src/credits.php`](../server-php/src/credits.php) enregistre
  `nichoir` et `hello_wasm` dans une allowlist PHP.
- Chaque opération est identifiée par `(app_id, product_code)`.
- Le coût de chaque produit est configurable séparément dans `app_settings`
  depuis l'administration.
- `GET /api/apps` fournit les apps, leurs produits et les coûts administrés.
- `quote`, `authorize`, `cancel` et `consume` refusent les couples inconnus.

### Deux applications WASM réelles

- Nichoir conserve son moteur de géométrie et ses exports locaux.
- `hello-wasm` est une seconde crate compilée qui retourne `Hello World`.
- `hello-app` exécute réellement
  `quote → authorize → hello_world → consume → affichage`.
- La politique `always_charge` de Hello ignore les fingerprints et facture
  chaque écriture; les produits Nichoir à fingerprint conservent leurs
  re-téléchargements gratuits.

### Tests et packaging

- L'artefact cPanel contient les deux clients et leurs deux `pkg/` WASM par
  allowlist.
- Le gate `NICHOIR_REQUIRE_BROWSER=1 scripts/test-all.sh` a passé ses 13 étapes
  après l'intégration de Hello.
- Le smoke MySQL 8 jetable a validé le schéma, le verrou `FOR UPDATE` et
  l'agrégation de réservations Nichoir/Hello.
- Un parcours Chromium authentifié réel a commencé avec 6 crédits, affiché
  `Hello World`, terminé avec 5 crédits, une autorisation `consumed` et un
  mouvement de ledger `export_hello_wasm_hello_world` de `-1`.
- L'audit documentaire strict et `git diff --check` passent pour cet état
  documentaire.

Ces preuves sont locales. Elles ne prouvent pas Stripe live, SMTP réel, TLS,
MySQL de staging ni la configuration finale de l'hébergeur.

## Lacunes confirmées

### 1. Retour de connexion Hello

Le défaut a été reproduit dans Chromium : après avoir ouvert Hello sans
session, s'être connecté dans `/account`, puis être revenu avec le bouton
Précédent, Hello reste désactivé et affiche encore l'état déconnecté.

Cause vérifiée : [`../hello-app/app.js`](../hello-app/app.js) ne charge l'état
commercial qu'à l'initialisation. Nichoir possède déjà des handlers `pageshow`
et `visibilitychange` qui peuvent guider une correction locale, sans recopier
son interface complète.

### 2. Frontend encore centré sur Nichoir

- Les CTA publics, l'en-tête et le pied de page utilisent encore l'URL directe
  de Nichoir.
- Il n'existe aucune route `/apps` publique pour découvrir et choisir les apps.
- La liste dynamique actuelle est enfouie dans le compte connecté et mélange
  choix d'app, explications serveur et paiement.

### 3. Expérience incohérente entre les apps

- Hello possède ses propres styles et n'a pas de navigation, portefeuille,
  sélecteur d'app ou langue partagés.
- `?lang=en` est transmis par certains liens du compte mais Hello reste en
  français.
- Hello n'explique pas le bonus partiel avant l'autorisation comme Nichoir.

### 4. Contrats techniques à fermer

- Le champ `export_types` de chaque entrée `/api/apps` expose aujourd'hui la
  liste globale au lieu des formats réellement présents dans ses produits.
- Une réponse `consume` perdue après le commit serveur peut laisser le client
  incertain alors que le crédit a été débité; il manque un mécanisme de
  réconciliation idempotent.
- L'absence de `app_id` retombe encore sur Nichoir pour compatibilité; le
  nouveau contrat multi-app devra l'exiger explicitement.
- Le smoke MySQL utilise le verrou de production, mais ne crée pas encore deux
  connexions concurrentes indépendantes.

### 5. Couverture navigateur incomplète

Le gate Chromium vérifie le chargement de Hello et son catalogue, mais pas
encore automatiquement :

- connexion puis retour dans Hello;
- clic authentifié et débit unique;
- refus pour crédits insuffisants;
- annulation si la génération locale échoue;
- reprise après une réponse réseau ambiguë.

## Ordre de reprise recommandé

### Étape 1 — Stabiliser Hello

1. Ajouter un rafraîchissement sérialisé sur `pageshow` et retour de visibilité.
2. Ajouter une destination de retour locale et validée au parcours de connexion.
3. Implémenter FR/EN dans Hello à partir de `?lang=`.
4. Présenter coût et bonus à partir du devis serveur.
5. Automatiser le bogue reproduit et le clic authentifié avant de considérer
   cette étape terminée.

### Étape 2 — Nettoyer `/api/apps`

1. Dériver les formats de chaque app depuis ses produits.
2. Ajouter au registre uniquement les métadonnées nécessaires au portail :
   libellés FR/EN, ordre, visibilité et asset local allowlisté.
3. Étendre les contrats afin qu'aucun coût, format ou libellé ne fuite d'une
   app à l'autre.

### Étape 3 — Construire le portail `/apps`

1. Ajouter une page publique bilingue alimentée par le registre serveur.
2. Afficher les apps comme destinations distinctes avec leur disponibilité et
   leurs coûts retournés par l'API.
3. Faire pointer les CTA génériques, l'en-tête et le pied de page vers le
   portail; conserver les liens directs explicitement nommés.
4. Séparer cette sélection des explications de compte, serveur et paiement.

### Étape 4 — Introduire le shell commun

1. Extraire seulement langue, session, portefeuille et changement d'app dans
   un petit module partagé.
2. L'intégrer d'abord à Hello, puis à Nichoir.
3. Préserver le renderer Three.js, les hooks DOM produits par Rust et les
   performances des gros STL.
4. Valider navigation clavier, focus visible, 320 px et FR/EN.

### Étape 5 — Fermer les risques transactionnels

1. Concevoir puis tester la réconciliation de consommation sans second débit.
2. Rendre `app_id` obligatoire pour les nouveaux clients en conservant une
   stratégie explicite pour les anciens appels Nichoir.
3. Ajouter un vrai test MySQL concurrent à deux connexions.

### Étape 6 — Prouver l'extensibilité

Ajouter une troisième application métier seulement après stabilisation du
portail et du shell. Elle doit suivre la checklist complète du plan de
plateforme et prouver l'isolation de ses produits tout en partageant le compte
et le portefeuille.

## Prochaine action exacte

Commencer par l'étape 1 dans `hello-app/` : écrire d'abord un test navigateur
qui reproduit le retour de connexion obsolète, corriger le rafraîchissement de
l'état sans requêtes concurrentes, puis vérifier un débit unique. Ne pas
commencer le portail ou une troisième app avant que ce parcours de référence
soit stable.

## Validation avant de transmettre de nouveau

Depuis la racine :

```bash
node --check hello-app/app.js
scripts/test-credit-accounting.sh
NICHOIR_REQUIRE_BROWSER=1 scripts/test-cpanel-artifact-http.sh
NICHOIR_REQUIRE_BROWSER=1 scripts/test-all.sh
python3 /home/marc/.agents/skills/codebase-context-docs/scripts/audit_context_docs.py \
  /home/marc/Documents/nichoir16 --strict
git diff --check
```

Pour MySQL, utiliser `scripts/test-mysql-schema.sh` uniquement avec une base
jetable et ses quatre variables `NICHOIR_DB_*` requises.

## Règles de mise à jour

- Déplacer une étape dans « terminé » uniquement avec le code et les preuves
  correspondantes.
- Remplacer les constats devenus faux; ne pas empiler un journal chronologique.
- Ne pas recopier les invariants du plan ou des README dans ce tracker.
- Avant commit, consigner les tests réellement exécutés et les limites de
  preuve encore ouvertes.
