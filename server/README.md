# Prototype FastAPI historique

## Rôle

Conserver le prototype Python/SQLite qui a servi à valider login et licence
avant la plateforme PHP.

## Pourquoi ce module existe

Il garde une trace exécutable des premières décisions d'autorisation sans
confondre ce prototype avec le backend livré.

## Ne fait PAS

- Ne sert aucune route du produit actif.
- Ne possède plus les comptes, crédits, paiements, exports ou bibliothèque.
- N'entre pas dans l'artefact cPanel.

## Interface publique

- `GET /health`, `POST /auth/login`, `GET /license/status` : API historique.
- `POST /dev/bootstrap` : bootstrap local uniquement lorsque
  `ALLOW_DEV_BOOTSTRAP=true`.

## Fichiers repères

- [`app/`](app/) : code FastAPI historique.
- [`requirements.txt`](requirements.txt) : dépendances Python du prototype.
- [`.env.example`](.env.example) : configuration de développement historique.

## Dépendances

- Amont : Python, FastAPI, SQLAlchemy et SQLite propres à ce dossier.
- Aval : aucun consommateur du produit actif; usage manuel de référence
  seulement.

## Validation

- Aucun test automatisé maintenu n'est configuré pour ce prototype.
- Smoke manuel optionnel :
  `cd server && ALLOW_DEV_BOOTSTRAP=true uvicorn app.main:app --reload --host 127.0.0.1 --port 8018`.
- La gate active `scripts/test-all.sh` ne dépend pas de ce serveur.

## Décisions actées

- Garder ce prototype isolé afin de préserver l'historique sans créer un second
  backend à maintenir.
- Diriger toute évolution produit vers `../server-php/` car c'est la plateforme
  compatible avec le déploiement cible.

## Avant de modifier

- Confirmer explicitement que le prototype est réactivé avant d'y investir du
  travail.
- Vérifier qu'aucun changement ne crée une dépendance depuis `app/` ou
  `server-php/`.

## Interdits

- Ne pas ajouter ici de logique produit, facturation ou autorisation active.
- Ne jamais copier les credentials de bootstrap dans les docs ou artefacts.
- Ne pas présenter cette API comme le backend de production.
