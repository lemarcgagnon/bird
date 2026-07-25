# Application FastAPI historique

## Role

Implémenter les quatre routes du prototype de licence conservé sous `server/`.

## Why This Module Exists

Il documente par le code l'ancien modèle users/sessions/licences avant la
migration vers PHP.

## Does NOT Do

- Ne participe pas à l'authentification ou aux crédits actuels.
- N'est pas importé par le client WASM ni par le backend PHP.

## Public Interface

- [`main.py`](main.py) : `/health`, bootstrap dev, login et statut licence.
- [`models.py`](models.py) : tables SQLAlchemy historiques.
- [`security.py`](security.py) : hash et token du prototype, non réutilisés par
  l'auth PHP.

## Key Files

- [`settings.py`](settings.py) : variables `DATABASE_URL`, CORS et bootstrap.
- [`database.py`](database.py) : engine/session SQLite SQLAlchemy.

## Dependencies

- Upstream : dépendances listées dans [`../requirements.txt`](../requirements.txt)
  et configuration optionnelle [`../.env.example`](../.env.example).
- Downstream : uniquement le smoke manuel du prototype; aucun module actif.

## Validation

- Aucun test automatisé maintenu n'est configuré.
- Smoke manuel :
  `cd server && ALLOW_DEV_BOOTSTRAP=true uvicorn app.main:app --reload --host 127.0.0.1 --port 8018`.

## Decisions on Record

- Ne pas partager les tokens ou modèles avec PHP, because deux autorités
  d'identité concurrentes rendraient les permissions ambiguës.
- Garder le stockage SQLite local afin que ce prototype reste autonome et sans
  effet sur les données du produit.

## Before Modifying

- Lire [`../README.md`](../README.md) et confirmer la réactivation explicite.
- Vérifier qu'aucun secret ou credential de bootstrap n'est ajouté.

## Forbidden

- Ne pas connecter l'app WASM ou les comptes clients à cette API.
- Ne pas utiliser ses credentials ou tokens en production.
- Ne pas ajouter une dépendance du packaging cPanel vers ce dossier.
