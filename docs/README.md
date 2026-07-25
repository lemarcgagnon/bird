# Documentation du codebase

## Role

Indexer les sources documentaires détaillées sans dupliquer les contrats stables
des README voisins.

## Why This Module Exists

L'architecture, l'état de lancement, le refactoring et les opérations évoluent
à des rythmes différents et nécessitent des propriétaires documentaires
explicites.

## Does NOT Do

- Ne remplace pas le code, les migrations ou les tests comme sources de vérité.
- Ne transforme pas un audit historique en état courant.
- Ne doit pas recopier les cartes de module maintenues dans les README locaux.

## Public Interface

- [`architecture.mmd`](architecture.mmd) : diagramme de l'architecture active.
- [`launch-readiness-plan.md`](launch-readiness-plan.md) : tracker de lancement,
  preuves et gates externes.
- [`release-operations.md`](release-operations.md) et
  [`release-record-template.md`](release-record-template.md) : déploiement,
  rollback, backup/restore, incidents et preuve de release.
- [`staging-evidence-template.md`](staging-evidence-template.md) : feuille de
  preuve MySQL/SMTP/HTTPS.
- [`legal-content-inputs.md`](legal-content-inputs.md) : faits métier et
  validations juridiques requis.
- [`dependency-provenance.md`](dependency-provenance.md) : provenance Three.js.
- [`password-recovery-security-audit.md`](password-recovery-security-audit.md) :
  modèle de menace, contrôles et preuves du parcours de récupération client.
- [`credit-accounting-remediation-plan.md`](credit-accounting-remediation-plan.md) :
  invariants et phases anti-dérive pour fiabiliser grants, réservations, débits
  et affichage du portefeuille de crédits.
- [`multi-wasm-platform-plan.md`](multi-wasm-platform-plan.md) : décision produit,
  frontières, contrat frontend et checklist d'intégration pour relier plusieurs
  applications WASM au même compte et au même portefeuille.
- [`multi-wasm-handover.md`](multi-wasm-handover.md) : état courant vérifié,
  lacunes, ordre de reprise et prochaine action du chantier multi-WASM.
- `refactoring-*.md` : plan, contrat de non-régression, smoke, journal et reprise.
- [`hig-ux-audit-2026-06-23.md`](hig-ux-audit-2026-06-23.md) : audit UX/HIG de
  référence.
- [`admin-hig-remediation-plan.md`](admin-hig-remediation-plan.md) : lots
  vérifiables et frontières anti-dérive de la remédiation HIG du back-office
  admin.

## Key Files

- [`launch-readiness-plan.md`](launch-readiness-plan.md) : état de préparation
  et seule source des gates ouvertes/fermées.
- [`refactoring-plan.md`](refactoring-plan.md) : phases structurelles, distinctes
  du lancement.
- [`hardening-source-of-truth.md`](hardening-source-of-truth.md) : décisions de
  durcissement à comparer au code courant.
- [`multi-wasm-platform-plan.md`](multi-wasm-platform-plan.md) : plan actif du
  portail d'applications et du shell partagé, distinct du contrat comptable
  déjà implémenté.
- [`multi-wasm-handover.md`](multi-wasm-handover.md) : seul propriétaire de
  l'avancement courant du chantier multi-WASM.

## Dependencies

- Upstream : implémentation active, résultats des scripts, décisions produit et
  preuves d'hébergement.
- Downstream : reprise de travail, release owner, audits et README
  racine/sections qui pointent vers ces documents.

## Validation

- Audit des README/liens :
  `python3 /home/marc/.agents/skills/codebase-context-docs/scripts/audit_context_docs.py /home/marc/Documents/nichoir16 --strict`.
- Contrat produit référencé : `NICHOIR_REQUIRE_BROWSER=1 scripts/test-all.sh`.
- Les templates de preuve nécessitent une validation humaine/externe; aucun test
  local ne peut la fabriquer.

## Decisions on Record

- Séparer les trackers des README afin d'éviter (to avoid) que le contexte
  stable ne devienne un journal de progression.
- Donner l'ownership de l'état de lancement à un seul plan because des
  pourcentages et blockers divergents apparaissent dès que plusieurs documents
  se le partagent.
- Conserver les documents historiques seulement lorsqu'ils sont clairement
  secondaires afin de préserver (to preserve) la traçabilité sans guider le
  produit actif.

## Before Modifying

- Vérifier le code/test cité et le README du module propriétaire.
- Mettre à jour le tracker concerné plutôt qu'un autre document par proximité.
- Vérifier chaque lien local après renommage.

## Forbidden

- Ne pas présenter une checklist locale comme preuve SMTP, Stripe, TLS, hosting
  ou légale.
- Ne pas laisser un document historique contredire le runtime actif sans label.
- Ne pas stocker de secret, cookie, code d'activation ou donnée client dans une
  preuve.
- Ne pas recopier l'état de lancement dans les README de référence.
