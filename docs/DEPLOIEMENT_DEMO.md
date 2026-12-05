# Héberger la démo sur alwaysdata (pas à pas)

Cette page décrit la mise en ligne de la démo (`APP_DEMO=true`) sur l'offre gratuite d'[alwaysdata](https://www.alwaysdata.com),
à l'adresse `https://<compte>.alwaysdata.net/efface-moi`, puis le déploiement automatique par GitHub Actions.
Le fonctionnement détaillé (chemin `/efface-moi`, `.htaccess`, cookies, vérifications) est dans
[deploy/alwaysdata/README.md](../deploy/alwaysdata/README.md) ; ici, le parcours complet dans l'ordre.

Dans les commandes, `akir` est le compte alwaysdata du propriétaire : le remplacer par le sien pour un autre
compte (variables `HOST`/`SSH_USER` de `.github/workflows/deploy.yml`, `SSH_TARGET` de `deploy.sh`, adresses de ce guide).

## Ce qui est prêt, ce qu'il reste à faire

| Déjà dans le dépôt | À faire par une personne (aucun compte n'est créé par le code) |
|---|---|
| Mode démo (`APP_DEMO=true`), compte fictif, envois simulés, remise à zéro | Créer le compte alwaysdata (offre gratuite) |
| `deploy/alwaysdata/deploy.sh`, `.htaccess`, `.env.demo.example` | Créer le site, activer SSH, ajouter la tâche planifiée |
| `.github/workflows/deploy.yml`, **inactif sans le secret** | Créer la clé SSH de déploiement et le secret GitHub |

## 1. Hébergeur

1. Créer un compte sur alwaysdata (100 Mo d'espace disque, offre gratuite, à vérifier sur la page des tarifs d'alwaysdata). Le compte donne une adresse
   `<compte>.alwaysdata.net` et un accès SSH `ssh-<compte>.alwaysdata.net`.
2. **Accès distant → SSH** : activer la connexion SSH pour l'utilisateur et cocher « connexion par mot de passe »
   le temps d'installer la clé (étape 3).
3. **Web → Sites → Ajouter un site** :
   - Adresses : `<compte>.alwaysdata.net/efface-moi`
   - Type : PHP, version 8.4
   - Répertoire racine : `efface-moi/public`
   - Onglet SSL : « Forcer le HTTPS » coché
   - Onglet Avancé : « Exclure le chemin » **décoché**
4. **Avancé → Tâches planifiées → Ajouter** : commande `cd ~/efface-moi && php artisan demo:reset`, tous les jours à 3 h
   (remise à zéro de la démo).

## 2. Variables d'environnement

Elles sont toutes dans le `.env` du **serveur**, créé au premier déploiement à partir de
`deploy/alwaysdata/.env.demo.example`. Rien n'est à saisir à la main, sauf cas particulier :

| Variable | Valeur | Remarque |
|---|---|---|
| `APP_DEMO` | `true` | active la démo (envois simulés, compte fictif) |
| `APP_KEY` | générée | `php artisan key:generate` au premier déploiement, jamais dans le dépôt |
| `APP_URL` | `https://<compte>.alwaysdata.net/efface-moi` | contient le chemin : les liens générés en dépendent |
| `QUEUE_CONNECTION` | `sync` | pas de worker permanent sur l'offre gratuite |
| `SESSION_PATH`, `SESSION_COOKIE` | `/efface-moi`, nom propre | cookies séparés des autres sites du compte |
| `TRUSTED_PROXIES` | vide, puis à renseigner **seulement si** le test de la limite d'entrée échoue | voir « Vérifier » du README d'alwaysdata |

La démo n'a besoin d'aucune clé Google ni SMTP.

## 3. Secrets (déploiement automatique)

Un seul secret, `ALWAYSDATA_SSH_KEY` : la clé privée SSH réservée au déploiement. Tant qu'il n'existe pas,
le workflow `deploy` se termine sans rien faire (message « le déploiement automatique est désactivé »).

1. Créer une clé qui ne sert qu'à cela (sans phrase secrète, car elle sera lue par GitHub Actions) et l'autoriser sur le serveur :

   ```bash
   ssh-keygen -t ed25519 -N "" -C "github-deploy-efface-moi" -f ~/.ssh/efface_moi_github_deploy
   cat ~/.ssh/efface_moi_github_deploy.pub | ssh akir@ssh-akir.alwaysdata.net "mkdir -p ~/.ssh && chmod 700 ~/.ssh && cat >> ~/.ssh/authorized_keys && chmod 600 ~/.ssh/authorized_keys"
   ```

2. Sur GitHub : **Settings → Secrets and variables → Actions → New repository secret**, nom `ALWAYSDATA_SSH_KEY`,
   valeur = le contenu du fichier `efface_moi_github_deploy` (la clé privée, sans `.pub`).
3. Supprimer la clé privée du poste si elle n'y sert à rien d'autre.

Pour couper le déploiement automatique : supprimer le secret et la ligne `github-deploy-efface-moi` de
`~/.ssh/authorized_keys` sur le serveur.

**Clé du serveur.** Le workflow écrit la clé publique d'`ssh-akir.alwaysdata.net` dans `known_hosts` (il ne la demande
pas à chaque exécution, ce qui laisserait n'importe quel répondeur se faire passer pour le serveur). Avant d'activer
le secret, comparer avec l'empreinte affichée par `ssh-keyscan -t ed25519 ssh-akir.alwaysdata.net | ssh-keygen -lf -`
(`SHA256:5i/vJYokzNsnXAeHkwzEm+3kxPQWwsRzwXFPQ7oOvNI` pour le compte `akir`). Pour un autre compte, remplacer la ligne.
Comparer aussi l'empreinte de la clé d'hôte SSH figée dans `deploy.yml` à celle affichée par alwaysdata (espace d'administration) avant d'ajouter le secret.
Si alwaysdata change sa clé, le déploiement s'arrête avant d'envoyer quoi que ce soit : vérifier la nouvelle empreinte.

## 4. Commande de déploiement

**Premier déploiement, depuis le PC** (Git Bash ou terminal Linux, dépôt commité, Node 22) :

```bash
bash deploy/alwaysdata/deploy.sh
```

Le script construit le front pour `/efface-moi/`, envoie le dernier commit du back par SSH, installe les dépendances
(`composer install --no-dev`), crée `.env`, la clé, la base SQLite et les données fictives, migre et met en cache.

**Ensuite, automatiquement** : une fois le secret créé, chaque push sur `main` dont la série `CI` est verte lance
`deploy` (trois jobs) :

1. `check` : le secret existe-t-il ? (aucun code du dépôt n'est exécuté) ;
2. `build` : `npm ci` et construction du front, **sans aucun secret** (le code des paquets npm tourne ici) ;
3. `deploy` : reçoit le front construit et la clé, lance `deploy/alwaysdata/deploy.sh` avec `DIST_DIR` (git, tar et ssh
   seulement, aucun code de paquet), puis vérifie `https://<compte>.alwaysdata.net/efface-moi/up`.

Seul un push sur `main` de ce dépôt déploie : une pull request, même d'un fork, ne le déclenche jamais.
Déploiement manuel de secours : la commande du premier déploiement.

## 5. Vérifier

- `https://<compte>.alwaysdata.net/efface-moi` : bandeau « Mode démo » et bouton « Essayer la démo ».
- `https://<compte>.alwaysdata.net/efface-moi/up` répond 200.
- Envoyer le brouillon : l'historique indique « envoi simulé (démo) ».
- Autres vérifications (limite d'entrée, `TRUSTED_PROXIES`, site voisin) : [deploy/alwaysdata/README.md](../deploy/alwaysdata/README.md#vérifier).
