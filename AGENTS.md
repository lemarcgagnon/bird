# Instructions agents — Nichoir

## Portée locale

- Ces instructions s'appliquent uniquement à ce dépôt, depuis sa racine et
  dans tous ses sous-dossiers.
- Elles sont versionnées avec le projet. Ne pas créer ni modifier une
  configuration d'agent globale dans le dossier personnel pour les reproduire.
- Des instructions utilisateur ou un éventuel `AGENTS.md` plus proche du
  fichier modifié restent prioritaires dans leur propre périmètre.

## Lecture obligatoire

- Lire [`README.md`](README.md) avant le code détaillé pour connaître le runtime
  actif, les frontières et les commandes canoniques.
- Avant toute modification concernant une application WASM, le portail, le
  compte ou les crédits, lire
  [`docs/multi-wasm-platform-plan.md`](docs/multi-wasm-platform-plan.md) et
  [`docs/credit-accounting-remediation-plan.md`](docs/credit-accounting-remediation-plan.md).
- Pour reprendre le chantier multi-WASM en cours, lire ensuite
  [`docs/multi-wasm-handover.md`](docs/multi-wasm-handover.md).
- Lire le `README.md` de la section modifiée avant son implémentation.
- Pour une release, lire
  [`docs/launch-readiness-plan.md`](docs/launch-readiness-plan.md) et
  [`docs/release-operations.md`](docs/release-operations.md).

## Avant de modifier

- Inspecter l'état Git et préserver tous les changements utilisateur sans
  rapport avec la tâche.
- Tracer les consommateurs des routes, fonctions, hooks DOM, tables et scripts
  de packaging concernés.
- Vérifier le registre PHP, les routes, le schéma et les tests plutôt que de
  transformer une hypothèse ou un README en source de vérité.
- Pour un nouveau WASM, suivre intégralement la checklist d'intégration du plan
  multi-WASM; ne pas copier une politique commerciale dans son crate ou client.

## Règles non négociables

- Un compte et un portefeuille servent toutes les apps enregistrées.
- PHP reste l'unique autorité des apps, produits, coûts, réservations, débits
  et entitlements; l'identité commerciale reste `(app_id, product_code)`.
- Un client facturable respecte
  `quote → authorize → generate → consume → reveal/download` et annule sa
  réservation si la génération locale échoue.
- Les crates WASM ne possèdent ni compte, ni session, ni prix, ni crédit.
- La génération métier et les fichiers lourds restent dans le navigateur.
- Ne pas ajouter de second système d'authentification, de portefeuille ou de
  configuration commerciale par app.
- Ne jamais affaiblir sécurité, isolation de tests ou assertions financières
  pour faire passer une validation.

## Validation

- Documentation seulement : `git diff --check`, puis l'audit documentaire
  strict indiqué dans [`docs/README.md`](docs/README.md).
- Crédits ou app WASM : `scripts/test-credit-accounting.sh` puis les tests
  ciblés du README de la section.
- Changement transversal ou avant release :
  `NICHOIR_REQUIRE_BROWSER=1 scripts/test-all.sh`.
- Schéma production : `scripts/test-mysql-schema.sh` uniquement avec une base
  MySQL jetable et les variables requises décrites par le script.

## Maintien du contexte

- Mettre à jour le README propriétaire et le plan actif lorsqu'une interface,
  une dépendance, une décision durable ou une phase réellement terminée change.
- Ne pas dupliquer dans ce fichier les cartes et contrats déjà documentés;
  conserver des liens vers leurs sources propriétaires.
- Ne pas inscrire de secret, donnée client, date cible ou affirmation non
  vérifiée dans la documentation du dépôt.
