# Journal des modifications

Les changements notables du projet sont listés ici.
Le format suit [Keep a Changelog](https://keepachangelog.com/fr/1.1.0/),
et le projet suit le [versionnage sémantique](https://semver.org/lang/fr/).

## [Non publié]

### Ajouté

- Workflow `deploy.yml` : déploiement de la démo sur alwaysdata après chaque `CI` verte sur `main`, en trois jobs
  (le build npm n'a aucun secret, le déploiement n'exécute aucun code de paquet), inactif sans le secret `ALWAYSDATA_SSH_KEY`.
- `docs/DEPLOIEMENT_DEMO.md` : guide pas à pas (hébergeur, variables, secrets, commande) ; `deploy.sh` accepte un front déjà construit (`DIST_DIR`).
- Trois captures du mode démo dans le README ; liste complète des fonctionnalités dans `docs/FONCTIONNALITES.md`.

### Modifié

- README raccourci avant la section « Stack » (le détail des fonctionnalités est dans `docs/`).

## [1.0.0] - 2026-12-05

Première version publiée.

### Ajouté

- API REST Laravel 13 avec authentification Sanctum (SPA), machine à états des demandes d'effacement et tests (Pest).
- Interface React : authentification, assistant de création de demande, suivi des demandes, mot de passe oublié.
- Envoi des lettres par Gmail, avec une lettre qui ne part jamais deux fois.
- Plainte CNIL (art. 77) : préparation du dossier et téléchargement en PDF.
- Autres droits RGPD : accès, rectification et limitation, via l'action `CreateDraftRequest`.
- Scanner des données personnelles publiques, lecture web sécurisée (garde SSRF, `robots.txt`) et vérification automatique de l'effacement.
- Relance des demandes sans réponse, avec rappel du délai légal.
- Mode démo : aucun envoi réel, moteur de recherche simulé, compte de démonstration remis à zéro chaque heure.
- Export RGPD des données du compte.
- Fichiers de mise en production (Nginx avec HSTS et CSP, worker systemd durci, `deploy.sh`) et démo sur alwaysdata.
- Intégration continue GitHub Actions : Pint, Larastan, Pest sur SQLite et MySQL 8.4, tsc, eslint, vitest, build Vite, audit des dépendances.
- Politique de sécurité (`SECURITY.md`), licence MIT, documentation dans `docs/`.

### Modifié

- Projet renommé « efface-moi » (badge CI, README, `package.json`).
- README au format vitrine, détail déplacé dans `docs/`.
- Actions GitHub épinglées par SHA, droits minimaux du jeton ; Dependabot pour les dépendances Composer, npm et Actions.

### Sécurité

- Chiffrement en base du nom du compte, des lettres et de l'historique.
- Mots de passe présents dans une fuite connue refusés.
- Limiteurs de débit par compte pour la connexion, les routes connectées et les téléchargements.
- Garde SSRF renforcée (IPv4 internes écrites en NAT64 ou SIIT refusées) et en-têtes de sécurité Nginx.
- Mises à jour de sécurité des dépendances Composer et npm.

### Corrigé

- Plus de captation des lettres d'autres comptes via un organisme ajouté par un utilisateur.
- Envoi Gmail : plus de renvoi après une coupure, canal et adresse revérifiés par le worker.
- Vérification d'effacement : pas de validation à tort, lecture correcte des pages Latin-1 et Windows-1252.
- Jobs abandonnés proprement quand la demande, le scan ou le compte a été supprimé.
- Formulaires : un tableau à la place d'une chaîne donne une erreur 422 et non plus 500.
- Plainte CNIL : le dossier décrit le vrai motif (refus, délai dépassé ou données toujours en ligne).
- Interface : erreurs signalées, accessibilité, affichage mobile, attente d'envoi Gmail bornée à 2 minutes.

[1.0.0]: https://github.com/mohamed-ali-akir/efface-moi/releases/tag/v1.0.0
