# Mise en production (VPS Ubuntu)

Guide pour un serveur Ubuntu LTS avec Nginx, PHP-FPM et MySQL. Il faut au préalable un nom de domaine dont
l'enregistrement DNS `A` pointe vers l'adresse IP du serveur. Remplacer `efface-moi.example` par votre domaine.

Fichiers de ce dossier :

| Fichier | Rôle |
|---|---|
| `nginx.conf` | SPA à la racine, `/api` et `/sanctum` vers Laravel, sur le même domaine |
| `rgpd-queue.service` | Worker des files `mail` puis `default` (lettres, e-mails du compte, alertes), relancé par systemd ; `--timeout=120` |
| `rgpd-queue-scans.service` | Worker de la file `scans` (recherches, vérifications d'effacement), relancé par systemd ; `--timeout=650` car un scan peut durer 10 min |
| `crontab` | La ligne de cron qui lance le planificateur Laravel chaque minute |
| `deploy.sh` | Mise à jour : `git pull`, dépendances, migrations, caches, build du front |
| `alwaysdata/` | Variante pour la démo publique sur l'offre gratuite d'alwaysdata, dans un sous-dossier (voir son README) |
| `../backend/.env.production.example` | Modèle du `.env` de production |

## 1. Paquets

```bash
sudo apt update
sudo apt install -y nginx mysql-server git unzip certbot python3-certbot-nginx
# PHP 8.3 minimum (voir composer.json). Si la distribution propose une version plus ancienne,
# ajouter d'abord le dépôt : sudo add-apt-repository ppa:ondrej/php && sudo apt update
sudo apt install -y php8.4-fpm php8.4-cli php8.4-mysql php8.4-mbstring php8.4-xml php8.4-curl php8.4-gd php8.4-zip php8.4-intl
# Composer : suivre https://getcomposer.org/download/ (vérification de la signature incluse)
# Node.js 22 LTS : suivre https://nodejs.org/en/download (gestionnaire de paquets)
```

## 2. Base de données

```bash
sudo mysql
```

```sql
CREATE DATABASE rgpd_app CHARACTER SET utf8mb4 COLLATE utf8mb4_unicode_ci;
CREATE USER 'rgpd_app'@'localhost' IDENTIFIED BY 'un-mot-de-passe-long-et-aleatoire';
GRANT ALL PRIVILEGES ON rgpd_app.* TO 'rgpd_app'@'localhost';
FLUSH PRIVILEGES;
```

## 3. Code et configuration

```bash
sudo mkdir -p /var/www && sudo chown $USER:www-data /var/www
git clone <url-du-depot-github> /var/www/rgpd-app
cd /var/www/rgpd-app/backend
cp .env.production.example .env        # puis remplir chaque valeur <...>
composer install --no-dev --optimize-autoloader
php artisan key:generate               # À SAUVEGARDER : sans APP_KEY, profils et jetons chiffrés sont perdus
php artisan migrate --force
php artisan db:seed --class=OrganizationSeeder --force
sudo chown -R www-data:www-data storage bootstrap/cache

cd ../frontend && npm ci && npm run build
```

## 4. Nginx et HTTPS

```bash
sudo cp /var/www/rgpd-app/deploy/nginx.conf /etc/nginx/sites-available/rgpd-app
# Adapter server_name et la version de PHP-FPM dans le fichier, puis :
sudo ln -s /etc/nginx/sites-available/rgpd-app /etc/nginx/sites-enabled/
sudo certbot --nginx -d efface-moi.example   # certificat Let's Encrypt, renouvelé automatiquement
sudo nginx -t && sudo systemctl reload nginx
```

## 5. Worker et planificateur

```bash
sudo cp /var/www/rgpd-app/deploy/rgpd-queue.service /var/www/rgpd-app/deploy/rgpd-queue-scans.service /etc/systemd/system/
sudo systemctl daemon-reload && sudo systemctl enable --now rgpd-queue rgpd-queue-scans
sudo crontab -u www-data /var/www/rgpd-app/deploy/crontab
```

Trois files : `mail` (lettres, relances, e-mails du compte : vérification, mot de passe oublié, invitation, alertes),
`scans` (recherches et vérifications d'effacement, longues) et `default` (le reste). Deux workers : l'un traite `mail`
puis `default`, l'autre `scans`, si bien qu'une lettre ou un e-mail de compte n'attend jamais la fin d'un scan. Les
scans planifiés sont étalés (`SCANNER_SCHEDULED_SPACING` secondes entre deux, 120 par défaut).

Les e-mails du compte passent par la file `mail` : **sans le worker `rgpd-queue` actif, aucun n'arrive**. Leurs liens sont construits par le worker, hors de toute requête,
donc à partir de `APP_URL` seul : il doit valoir exactement l'adresse publique du site (`https://efface-moi.example`,
sans `/` final). Une autre valeur donne des liens qui mènent ailleurs, et des liens de vérification signés refusés
(signature invalide). Après tout changement de `APP_URL` : `php artisan config:cache` puis
`sudo systemctl restart rgpd-queue rgpd-queue-scans` (les workers gardent l'ancienne configuration en mémoire).

### Installer une structure

```bash
php artisan migrate --force
php artisan structure:install     # identité, SMTP, premier admin : chaque valeur est demandée
php artisan config:cache
php artisan structure:check       # configuration complète + e-mail de test à STRUCTURE_CONTACT_EMAIL
```

`structure:install` écrit dans le `.env` l'identité (`STRUCTURE_NAME`, `STRUCTURE_ADDRESS`,
`STRUCTURE_CONTACT_EMAIL`, `STRUCTURE_DPO_EMAIL`), `APP_MODE=structure` et les réglages SMTP (`MAIL_*`,
`MAIL_SENDER=smtp`), puis crée le premier admin, qui reçoit un lien pour choisir son mot de passe. Il refuse
une valeur manquante ou invalide, et un second admin (les suivants s'invitent depuis l'application).

En production, une requête web n'est pas servie tant que la configuration est incomplète : l'erreur, dans
`storage/logs/laravel.log`, liste chaque variable à renseigner (identité, `APP_URL` en https, `APP_DEBUG=false`,
`APP_KEY`, SMTP). `structure:check` affiche la même liste sans bloquer.

### Mettre à jour sans coupure, et revenir en arrière

Pour une instance de structure, le déploiement se fait par versions (`deploy/release/`) :

```
efface-moi/
  releases/20261211-a1b2c3d/   une version complète (backend, front construit dans public/)
  shared/.env                  configuration de l'instance (structure:install --env-file=shared/.env)
  shared/storage/              mandats chiffrés, sauvegardes, journaux
  current -> releases/…        version servie : le site pointe sur current/public
```

`deploy-release.sh` décompresse la version, la relie à `shared/`, installe les dépendances, lance les
migrations et les caches **avant** de basculer `current` (rename atomique), puis relance les workers. Une
erreur avant la bascule supprime la nouvelle version : l'ancienne reste servie, inchangée. `rollback.sh`
resert la version précédente (le code seulement : les migrations doivent rester compatibles avec elle).
Le script refuse un `.env` où `APP_DEMO` est activé : la démo a son propre déploiement.

```bash
SSH_TARGET=compte@ssh-compte.alwaysdata.net bash deploy/alwaysdata/deploy-structure.sh   # nouvelle version
ssh compte@ssh-compte.alwaysdata.net 'cd efface-moi && DEPLOY_ROOT=$PWD bash rollback.sh' # retour arrière
```

La CI rejoue à chaque commit, dans un dossier temporaire : deux versions, migrations avant bascule, échec de
composer ou des migrations, retour arrière, refus de la démo (`deploy/release/test-deploy.sh`). Le premier
vrai déploiement attend l'hébergement de la structure.

### Changer la clé de chiffrement (APP_KEY)

Noms, lettres, historique, URL des demandes et des résultats, jetons Google et mandats sont chiffrés par
`APP_KEY`. Pour la changer (fuite suspectée, départ d'un administrateur système) :

```bash
php artisan backup:run                      # 1. sauvegarde, avec l'ancienne clé
php artisan key:generate --show             # 2. nouvelle clé, affichée
# 3. dans le .env : APP_PREVIOUS_KEYS=<ancienne APP_KEY>  puis  APP_KEY=<nouvelle clé>
php artisan config:cache
php artisan security:reencrypt --dry-run    # 4. ce qui sera rechiffré
php artisan security:reencrypt              # 5. tout est relu puis réécrit sous la nouvelle clé
# 6. files d'attente vides (php artisan queue:monitor), puis retirer APP_PREVIOUS_KEYS du .env
```

Pendant l'opération, l'ancienne clé reste acceptée en lecture : le site continue de fonctionner. La commande
est rejouable (ce qui est déjà sous la nouvelle clé est laissé) et échoue, sans rien abîmer, si une valeur
n'est lisible avec aucune des clés. Les sauvegardes faites avant la rotation se restaurent avec l'ancienne
`APP_KEY`.

### Sauvegardes

```bash
php artisan backup:key            # affiche BACKUP_KEY=… : à mettre dans le .env ET dans un coffre hors du serveur
php artisan backup:run            # lancé aussi chaque nuit à 2 h 30 par le planificateur
php artisan backup:restore        # la plus récente ; ou backup:restore <fichier> ; demande confirmation
```

Une sauvegarde contient toutes les tables (sauf cache, sessions, files d'attente et jetons de mot de passe) et les
fichiers de mandat. Elle est compressée puis chiffrée par `BACKUP_KEY` (AES-256-GCM) dans
`storage/app/private/backups/` ; seules les `BACKUP_KEEP` plus récentes (14 par défaut) sont gardées. Copiez ce
dossier ailleurs (autre serveur, stockage objet) : une sauvegarde sur le même disque ne protège pas d'une panne.

`APP_KEY` n'est **jamais** écrite dans la sauvegarde : les colonnes chiffrées y restent chiffrées par elle. Pour
restaurer, il faut donc la même `APP_KEY` (vérifiée avant de toucher à quoi que ce soit), la `BACKUP_KEY` et le
même schéma (`php artisan migrate` avec la même version de l'application). Gardez les deux clés hors du serveur.
La CI vérifie à chaque commit, sur MySQL : données créées, sauvegarde, base vidée, restauration, lecture d'une
colonne chiffrée (`backend/tests/backup-roundtrip.sh`).

### Supervision

`GET /up` renvoie `200` et `{"status":"ok"}` seulement si la base répond, si le planificateur a battu depuis
moins de 5 min (tâche `heartbeat`, chaque minute) et si chaque worker de `MONITORING_WORKERS` a battu depuis moins
de 5 min ; sinon `503`, avec le composant en cause (`stale (412 s)`, `never`, `unreachable`). À brancher sur une
sonde externe (UptimeRobot, Uptime Kuma…) qui prévient quand la réponse n'est plus 200.

Les admins de la structure reçoivent un e-mail quand un job épuise ses essais (une fois par heure et par job) et
quand une source du scanner échoue 3 scans de suite. Avec `MONITORING_WEBHOOK_URL`, la même alerte part en JSON
(`type`, `context`, `at`) vers ce webhook. Les compteurs (envois et échecs des dernières 24 h, files en attente,
jobs en échec, état des battements) sont lisibles par un admin sur `GET /api/admin/monitoring`.

## 6. Google OAuth en production

Dans la Google Cloud Console, ajouter l'URI de redirection `https://efface-moi.example/api/auth/google/callback`
et le domaine dans l'écran de consentement. Voir la section « Configurer Gmail » du README principal.

## 7. Recherche web (SearXNG, facultatif)

Sans cette étape, le scanner fonctionne avec le seul registre des entreprises (`SEARCH_PROVIDER=none`).
SearXNG tourne dans un conteneur Docker, accessible **uniquement depuis le serveur** (127.0.0.1) :

```bash
sudo apt install -y docker.io
sudo mkdir -p /etc/searxng
sudo tee /etc/searxng/settings.yml > /dev/null <<EOF
use_default_settings: true
server:
  secret_key: "$(openssl rand -hex 32)"
  limiter: false          # instance privée : seul Laravel l'interroge
search:
  formats: [html, json]   # l'API JSON est désactivée par défaut
EOF
# Image épinglée (version + empreinte) : "searxng/searxng" seul prendrait la dernière version publiée,
# sans relecture. Pour mettre à jour : choisir une version sur hub.docker.com/r/searxng/searxng/tags.
sudo docker run -d --name searxng --restart unless-stopped \
  -p 127.0.0.1:8888:8080 -v /etc/searxng:/etc/searxng \
  searxng/searxng:2026.11.13-8a53a6aa5@sha256:82b222dd1854c43241874874fbc985006556230804dc819ef2a639eeb574d0e2
curl -s 'http://127.0.0.1:8888/search?q=test&format=json' | head -c 200   # doit renvoyer du JSON
```

Puis dans `backend/.env` : `SEARCH_PROVIDER=searxng` et `SEARXNG_URL=http://127.0.0.1:8888`, et enfin
`php artisan config:cache`. Le port n'est pas ouvert sur Internet : personne d'autre ne peut utiliser l'instance.

## 8. Mode démo (facultatif)

Pour une mise en ligne publique sans risque (portfolio) : `APP_DEMO=true` dans `.env`, puis `php artisan config:cache`
et `php artisan demo:reset`. Les envois, le scanner et la vérification des effacements sont alors fictifs, les visiteurs
entrent par le bouton « Essayer la démo » (sans mot de passe), et le compte de démo est réinitialisé toutes les heures.

## 9. Vérifications

- [ ] `https://efface-moi.example` affiche la page de connexion, `http://` redirige vers `https://`
- [ ] Inscription → l'e-mail de vérification arrive (SMTP, via le worker) et son lien commence par `APP_URL` et fonctionne
- [ ] Connexion Gmail → retour sur Paramètres avec « Gmail est connecté »
- [ ] Envoi d'une demande de test vers votre propre adresse : statut « Envoyée » après quelques secondes
- [ ] `systemctl status rgpd-queue rgpd-queue-scans` : les deux actifs
- [ ] `curl -s https://efface-moi.example/up` : `{"status":"ok", …}` après 1 min (premier battement du planificateur)
- [ ] `php artisan schedule:list` : les tâches planifiées apparaissent (délais, vérifications, scans mensuels, purges)
- [ ] Page « Mes données en ligne » → « Lancer ma première recherche » : le rapport s'affiche après quelques minutes
- [ ] `APP_DEBUG=false` : une URL inexistante sous `/api` renvoie une erreur JSON sans détail technique

## Mises à jour

```bash
cd /var/www/rgpd-app && bash deploy/deploy.sh
```

## Sauvegardes

Sauvegarder chaque jour la base (`mysqldump rgpd_app`) **et** la valeur de `APP_KEY` : les colonnes chiffrées
(profil, nom du compte, lettres, historique, jetons Google) sont illisibles sans elle. Conserver les sauvegardes sur un autre support que le serveur.
