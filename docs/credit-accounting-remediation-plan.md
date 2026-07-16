# Plan de fiabilisation des crédits

## Objectif

Rendre cohérents et vérifiables le solde total, les crédits temporairement
réservés et les crédits réellement utilisables depuis l'achat jusqu'au
téléchargement, pour Nichoir et les autres applications WASM enregistrées,
sans déplacer la géométrie vers PHP ni remplacer le portefeuille unique existant.

## État d'exécution

Implémenté et validé le 16 juillet 2026 : contrats ciblés, gate local en 13
étapes avec Chromium, reconstruction WASM, smoke MySQL 8 et audit documentaire
strict passent. Ce document reste le contrat anti-dérive pour les prochaines
apps et évolutions de produits.

## Ancrage anti-dérive

Dans le périmètre :

- grants de crédits Stripe et leur idempotence;
- registre PHP des applications WASM et de leurs produits;
- coûts d'export décidés par PHP et configurables par application/produit;
- portefeuille `total / réservé / utilisable`;
- autorisation, annulation, consommation et expiration;
- ordre `générer → consommer → remettre le fichier`;
- affichage dans l'atelier et la page compte;
- contrats SQLite jetables et vérification du schéma MySQL.

Hors périmètre :

- changement des offres ou de leur prix Stripe;
- expiration de crédits selon leur origine;
- remplacement de Stripe, de PHP ou du moteur Rust/WASM;
- ajout d'autres applications métier au-delà de la validation Hello World;
- génération des fichiers sur le serveur;
- refonte générale de l'interface ou du schéma de comptes.

## Invariants comptables

1. `total` est la valeur persistée dans `users.credits`.
2. `réservé` est la somme des autorisations client payantes, non expirées et
   encore au statut `authorized`, toutes applications confondues, plus la
   bibliothèque commune.
3. `utilisable = max(0, total - réservé)`.
4. Un devis ne réserve rien; une autorisation réserve; une annulation, une
   expiration ou une consommation libère la réservation.
5. Deux autorisations concurrentes ne peuvent jamais réserver le même crédit.
6. Un débit, son mouvement de ledger et l'état consommé sont atomiques.
7. Un fichier généré localement n'est remis au navigateur qu'après confirmation
   du débit ou d'une consommation à coût zéro.
8. Un paiement Stripe non confirmé n'accorde aucun crédit.
9. Une session/facture Stripe confirmée n'accorde ses crédits qu'une fois.
10. PHP reste l'unique autorité du coût et du portefeuille; JavaScript ne garde
    que des valeurs de secours pour présenter une erreur dégradée.
11. Le portefeuille appartient à l'utilisateur, pas à une application : les
    crédits achetés ou reçus sont utilisables dans toute app WASM enregistrée.
12. Chaque app possède un `app_id` stable et allowlisté; chaque produit est
    identifié par le couple `(app_id, product_code)`.
13. Les entitlements, coûts, autorisations et rapports ne fusionnent jamais deux
    produits homonymes provenant d'apps différentes.

## Défauts reproduits avant correction

- `checkout.session.completed` avec `payment_status=unpaid` accordait 40
  crédits.
- Deux autorisations de 3 crédits étaient acceptées avec un solde total de 3;
  la seconde consommation échouait ensuite.
- L'atelier déclenchait `download()` avant `/api/exports/consume`.
- Le réglage admin `export_credit_cost=9` laissait `house_stl` facturé à 3.
- L'atelier affichait le solde brut sous le libellé « crédits disponibles ».

## Phases d'exécution

### Phase 1 — Verrouiller les régressions

- Étendre le contrat Stripe avec paiement immédiat payé, paiement différé non
  payé, succès asynchrone, échec et doublons.
- Ajouter un contrat portefeuille couvrant total, réservations export et
  bibliothèque, réservations croisées entre deux `app_id`, concurrence
  séquentielle, annulation, expiration, consommation one-shot, bonus et
  entitlement gratuit.
- Utiliser exclusivement des bases SQLite créées sous `/tmp`.

### Phase 2 — Sécuriser les grants Stripe

- N'accorder une recharge sur `checkout.session.completed` que si
  `payment_status=paid`.
- Traiter `checkout.session.async_payment_succeeded` avec la même clé
  idempotente de session.
- Ne rien accorder pour `unpaid`, `async_payment_failed` ou facture échouée.

### Phase 3 — Introduire le portefeuille utilisable

- Centraliser dans `credits.php` le calcul total/réservé/utilisable.
- Verrouiller la ligne utilisateur pendant authorize/consume/cancel.
- Laisser SQLite sérialiser ses écritures locales (un conflit échoue fermé) et
  utiliser une transaction avec verrou `FOR UPDATE` sous MySQL en production.
- Retourner le résumé dans `/api/me`, quote, authorize, consume et cancel.

### Phase 4 — Rendre le catalogue multi-app explicite

- Conserver un registre PHP fermé des apps WASM avec `app_id`, chemin d'entrée
  et produits autorisés.
- Résoudre produit, coût et entitlement à partir du couple
  `(app_id, product_code)`; refuser tout couple inconnu.
- Exposer le registre via `/api/apps` afin que le site puisse proposer les apps
  disponibles et que chaque client récupère sa politique commerciale.
- Garder `nichoir` comme app métier et enregistrer `hello_wasm/hello_world`
  comme validation minimale du contrat partagé, sans la présenter comme un
  second produit métier.

### Phase 5 — Fermer le cycle d'autorisation

- Faire réserver les autorisations export et bibliothèque actives.
- Ajouter l'annulation explicite d'un export si la génération locale échoue.
- Exclure automatiquement les autorisations expirées du montant réservé.
- Conserver la consommation et le ledger atomiques et idempotents.

### Phase 6 — Remettre le fichier après consommation

- Générer et valider le contenu localement.
- Appeler consume et attendre sa réponse.
- Déclencher ensuite seulement le téléchargement navigateur.
- Rafraîchir le portefeuille après consume/cancel et au retour de visibilité de
  la page.

### Phase 7 — Configurer les coûts par application et produit

- Conserver le registre `EXPORT_APPS` et ses catalogues de produits comme
  listes fermées et valeurs par défaut.
- Stocker un réglage admin distinct par `(app_id, product_code)` dans
  `app_settings`.
- Faire utiliser ces réglages par `/api/apps`, pricing, quote et authorize.
- Supprimer de l'admin le champ global trompeur.

### Phase 8 — Présenter et valider

- Afficher total, réservé et utilisable dans l'atelier et la page compte.
- Expliquer qu'une réservation expire ou est libérée par annulation/consommation.
- Exécuter les contrats ciblés, `scripts/test-all.sh`, le schéma MySQL et les
  audits documentaires avant commit.

## Critères d'acceptation

- Un top-up `unpaid` produit un grant de 0; le succès asynchrone produit le
  grant attendu une seule fois.
- Avec 3 crédits, une autorisation de coût 3 donne
  `total=3, réservé=3, utilisable=0`; une seconde est refusée.
- Une réservation créée par `nichoir` réduit immédiatement le montant
  utilisable par `hello_wasm`, et inversement.
- Deux apps peuvent définir le même `product_code` sans partager coût ni
  entitlement, car `app_id` reste dans toutes les clés commerciales.
- Une génération échouée annule l'autorisation et rend les crédits utilisables.
- Aucun appel à `download()` d'un produit facturable ne précède consume.
- Un changement admin du coût d'un couple `(app_id, product_code)` modifie
  `/api/apps`, quote et son débit sans modifier l'autre app ou produit.
- Le solde affiché après consommation correspond à `/api/me` et au ledger.
- Les chemins admin restent à coût zéro et les re-téléchargements avec
  entitlement restent gratuits.
- Aucun test ne touche `server-php/data/nichoir.sqlite` ni un service live.

## Alternative écartée

Débiter dès l'autorisation aurait évité la double dépense avec moins de calculs,
mais aurait exigé des remboursements fiables pour les générations échouées et
les fermetures d'onglet. Une réservation dérivée des autorisations existantes
préserve le modèle actuel « débit seulement quand le fichier est prêt » et
limite les changements de schéma.
