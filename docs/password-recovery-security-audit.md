# Audit de sécurité — récupération du mot de passe

## Périmètre

Cet audit couvre le compte client local : demande de récupération, livraison
SMTP, traitement du lien, changement du mot de passe, révocation des sessions
et réinitialisation manuelle par le back-office. Le secret du back-office
`NICHOIR_ADMIN_PASSWORD_HASH` reste une configuration opérateur distincte et
n'est pas récupérable par courriel.

## Flux actif

1. `POST /api/auth/forgot-password` accepte un courriel et retourne toujours la
   même réponse générique admissible.
2. Pour un compte actif, le serveur invalide les anciens liens, génère 32 octets
   aléatoires, conserve seulement leur SHA-256 et envoie un lien construit avec
   `NICHOIR_PUBLIC_BASE_URL`.
3. Le navigateur reçoit le secret dans le fragment `#reset_token`, le retire de
   l'historique et affiche les deux champs du nouveau mot de passe.
4. `POST /api/auth/reset-password` revendique atomiquement le jeton non utilisé
   et non expiré, met à jour le hash du mot de passe, invalide tous les autres
   liens et révoque toutes les sessions client.
5. Le compte n'est pas reconnecté automatiquement. Un courriel distinct confirme
   le changement sans contenir le mot de passe.

## Contrôles vérifiés

| Risque | Contrôle actif | Preuve automatisée |
|---|---|---|
| Énumération de comptes | Corps et statut identiques, plancher temporel, limites globales/IP/courriel | comparaison corps/temps HTTP |
| Deviner ou voler un jeton en base | 256 bits aléatoires; seulement le SHA-256 est persisté | inspection SQLite isolée |
| Réutilisation ou concurrence | revendication SQL atomique, expiration 30 minutes et usage unique | succès puis rejeu refusé |
| Fuite URL/log/referrer/cache | origine configurée, HTTPS exigé en production, secret dans le fragment, `no-referrer`, `no-store`, retrait de l'historique | headers et absence du secret dans DB/log |
| Brute force et envoi massif | limites globales, par IP, par courriel et par jeton | contrats de rate limit |
| Compte suspendu ou non activé | demande et consommation réservées au statut `active` | condition serveur vérifiée |
| Session volée encore valide | révocation serveur de toutes les sessions après reset | anciens cookies refusés |
| Ancien lien après changement d'identité | invalidation lors d'un nouveau lien, mot de passe, courriel, état ou action admin | ancien lien refusé |
| Faible mot de passe ou erreur de saisie | politique 8–200 cohérente avec le compte et confirmation obligatoire | mismatch/faible refusés |
| Host-header injection | lien basé sur `NICHOIR_PUBLIC_BASE_URL`, jamais sur `Host` | garde HTTPS production |
| Scanner de courriel | un GET n'utilise pas le jeton; seul le POST avec le nouveau mot de passe le consomme | architecture du flux |

Les choix suivent le [Forgot Password Cheat Sheet OWASP](https://cheatsheetseries.owasp.org/cheatsheets/Forgot_Password_Cheat_Sheet.html)
et la révocation serveur suit le [Session Management Cheat Sheet OWASP](https://cheatsheetseries.owasp.org/cheatsheets/Session_Management_Cheat_Sheet.html).

## Persistance et migrations

- SQLite : `server-php/migrations/007_password_reset_tokens.sql`.
- MySQL : miroir dans `ensure_mysql_schema()`.
- Marqueur : `release:2026-07-16.1`.
- Les lignes utilisées ou expirées sont supprimées par le nettoyage auth après
  le délai de conservation technique.

## Validations

- `scripts/test-auth-security.sh`
- `scripts/test-schema-release.sh`
- `scripts/test-security-controls.sh`
- `scripts/test-mysql-schema.sh` sur une base MySQL 8.0 jetable
- `NICHOIR_REQUIRE_BROWSER=1 scripts/test-all.sh`

La suite utilise une base SQLite et un SMTP loopback jetables. Elle ne contient
aucun compte, secret ou courriel réel.

## Risques résiduels et preuve de lancement

- Le SMTP est synchrone. Le plancher temporel réduit l'énumération mesurable en
  fonctionnement normal, mais une latence SMTP supérieure à ce plancher peut
  encore différencier les chemins. Une file asynchrone serait le durcissement
  supérieur si ce risque devient prioritaire.
- Les limites applicatives réduisent l'abus initial; le monitoring production
  doit décider si un CAPTCHA devient nécessaire.
- La livraison réelle, SPF/DKIM/DMARC, l'origine HTTPS et le comportement du
  proxy cPanel doivent encore être prouvés sur staging avec
  `docs/staging-evidence-template.md`.

Après correction, aucun défaut de niveau élevé ou moyen n'est connu dans le
code du parcours. La mise en production reste conditionnée aux preuves externes
SMTP/TLS ci-dessus.
