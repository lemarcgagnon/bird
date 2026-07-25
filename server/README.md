# Prototype FastAPI historique

## Role

Conserver le prototype Python/SQLite qui a servi à valider login et licence
avant la plateforme PHP.

## Why This Module Exists

Il garde une trace exécutable des premières décisions d'autorisation sans
confondre ce prototype avec le backend livré.

## Does NOT Do

- Ne sert aucune route du produit actif.
- Ne possède plus les comptes, crédits, paiements, exports ou bibliothèque.
- N'entre pas dans l'artefact cPanel.

## Public Interface

- `GET /health`, `POST /auth/login`, `GET /license/status` : API historique.
- `POST /dev/bootstrap` : bootstrap local uniquement lorsque
  `ALLOW_DEV_BOOTSTRAP=true`.

## Key Files

- [`app/`](app/) : code FastAPI historique.
- [`requirements.txt`](requirements.txt) : dépendances Python du prototype.
- [`.env.example`](.env.example) : configuration de développement historique.

## Dependencies

- Upstream : Python, FastAPI, SQLAlchemy et SQLite propres à ce dossier.
- Downstream : aucun consommateur du produit actif; usage manuel de référence
  seulement.

## Validation

- Aucun test automatisé maintenu n'est configuré pour ce prototype.
- Smoke manuel optionnel :
  `cd server && ALLOW_DEV_BOOTSTRAP=true uvicorn app.main:app --reload --host 127.0.0.1 --port 8018`.
- La gate active `scripts/test-all.sh` ne dépend pas de ce serveur.

## Decisions on Record

- Garder ce prototype isolé afin de préserver l'historique (to preserve)
  sans créer un second backend à maintenir.
- Diriger toute évolution produit vers `../server-php/` because c'est la
  plateforme compatible avec le déploiement cible.

## Before Modifying

- Confirmer explicitement que le prototype est réactivé avant d'y investir du
  travail.
- Vérifier qu'aucun changement ne crée une dépendance depuis `app/` ou
  `server-php/`.

## Forbidden

- Ne pas ajouter ici de logique produit, facturation ou autorisation active.
- Ne jamais copier les credentials de bootstrap dans les docs ou artefacts.
- Ne pas présenter cette API comme le backend de production.
