# Application FastAPI historique

## Rôle

Implémenter les quatre routes du prototype de licence conservé sous `server/`.

## Pourquoi ce module existe

Il documente par le code l'ancien modèle users/sessions/licences avant la
migration vers PHP.

## Ne fait PAS

- Ne participe pas à l'authentification ou aux crédits actuels.
- N'est pas importé par le client WASM ni par le backend PHP.

## Interface publique

- [`main.py`](main.py) : `/health`, bootstrap dev, login et statut licence.
- [`models.py`](models.py) : tables SQLAlchemy historiques.
- [`security.py`](security.py) : hash et token du prototype, non réutilisés par
  l'auth PHP.

## Fichiers repères

- [`settings.py`](settings.py) : variables `DATABASE_URL`, CORS et bootstrap.
- [`database.py`](database.py) : engine/session SQLite SQLAlchemy.

## Dépendances

- Amont : dépendances listées dans [`../requirements.txt`](../requirements.txt)
  et configuration optionnelle [`../.env.example`](../.env.example).
- Aval : uniquement le smoke manuel du prototype; aucun module actif.

## Validation

- Aucun test automatisé maintenu n'est configuré.
- Smoke manuel :
  `cd server && ALLOW_DEV_BOOTSTRAP=true uvicorn app.main:app --reload --host 127.0.0.1 --port 8018`.

## Décisions actées

- Ne pas partager les tokens ou modèles avec PHP parce que deux autorités
  d'identité concurrentes rendraient les permissions ambiguës.
- Garder le stockage SQLite local afin que ce prototype reste autonome et sans
  effet sur les données du produit.

## Avant de modifier

- Lire [`../README.md`](../README.md) et confirmer la réactivation explicite.
- Vérifier qu'aucun secret ou credential de bootstrap n'est ajouté.

## Interdits

- Ne pas connecter l'app WASM ou les comptes clients à cette API.
- Ne pas utiliser ses credentials ou tokens en production.
- Ne pas ajouter une dépendance du packaging cPanel vers ce dossier.
