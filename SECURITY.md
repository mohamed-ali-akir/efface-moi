# Sécurité

Efface-moi manipule des données personnelles (identité, lettres, jeton Gmail). Une faille m'intéresse, même petite.

## Signaler une faille

Merci de **ne pas ouvrir d'issue publique** : elle exposerait la faille avant sa correction.

Utilisez le signalement privé de GitHub : onglet **Security** du dépôt → **Report a vulnerability**
([lien direct](https://github.com/mohamed-ali-akir/efface-moi/security/advisories/new)).

Indiquez si possible :

- la page ou la route concernée, et les étapes pour reproduire ;
- ce qu'un attaquant peut obtenir (lire les données d'un autre compte, envoyer un e-mail, etc.) ;
- la version du code (identifiant du commit).

Je réponds dès que possible. C'est un projet d'études maintenu par une seule personne : il n'y a pas de prime.

## Versions suivies

Seule la branche `main` reçoit des correctifs.

## Ce qui est déjà en place

Les mesures de sécurité et de protection des données sont décrites dans le
[README](README.md#ce-que-nous-faisons-de-vos-données-privacy-by-design) : chiffrement en base, session par cookie
`HttpOnly`, protection CSRF, lecture web protégée contre les SSRF, limites d'envoi et de recherche.
