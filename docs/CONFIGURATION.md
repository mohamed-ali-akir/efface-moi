# Configuration et mise en production

Détail déplacé du [README](../README.md) pour le garder court. Les liens relatifs partent de `docs/`.

## Simuler un délai dépassé

```bash
cd backend; php artisan requests:check-deadlines
```

## Configurer Gmail (OAuth Google)

1. [Google Cloud Console](https://console.cloud.google.com) → créer un projet.
2. « API et services » → Bibliothèque → activer **Gmail API**.
3. « Écran de consentement OAuth » → type **Externe** ; ajouter le seul scope
   `https://www.googleapis.com/auth/gmail.send` (scope « sensible »).
4. **Passer l'application en « En production »** sans demander la validation Google. En mode « Test », Google
   invalide les refresh tokens au bout de 7 jours, ce qui casserait les relances (envoyées au bout d'un mois).
   En production non validée, les utilisateurs voient un écran « application non validée » et l'application est
   limitée à 100 utilisateurs, ce qui suffit pour un projet de portfolio.
5. « Identifiants » → ID client OAuth de type **Application Web**, URI de redirection autorisée :
   `http://localhost:5173/api/auth/google/callback` (et l'équivalent `https://` en production).
6. Dans `backend/.env` : `GOOGLE_CLIENT_ID`, `GOOGLE_CLIENT_SECRET`, puis `MAIL_SENDER=gmail`.

Si un utilisateur retire l'accès, l'envoi échoue proprement : l'événement « Échec de l'envoi » s'affiche, la connexion
Gmail est supprimée et l'utilisateur est invité à la refaire (ou à passer en envoi manuel).

## Configurer la recherche web du scanner (SearXNG)

Il n'existe plus d'API gratuite de recherche sur tout le web : Google Custom Search n'accepte plus de nouveaux clients,
l'API Bing a fermé, et Brave exige une carte bancaire. Le scanner passe donc par **SearXNG**, un métamoteur libre qu'on
héberge soi-même (gratuit). Il est derrière l'interface `SearchProvider`, ce qui permet de changer de moteur sans toucher au scanner.

| `SEARCH_PROVIDER` | Effet |
|---|---|
| `none` (défaut) | Pas de recherche web : le scanner n'interroge que le registre des entreprises, et le rapport indique « non configurée » |
| `searxng` | Requêtes vers `SEARXNG_URL` (format JSON à activer dans la configuration de SearXNG) |
| `fake` | Résultats fictifs, pour le développement |

L'installation par Docker est décrite dans [deploy/README.md](../deploy/README.md#7-recherche-web-searxng-facultatif).

## Mise en production

Le guide pas à pas (VPS Ubuntu, Nginx, PHP-FPM, MySQL, HTTPS, worker, cron, sauvegardes) est dans
[deploy/README.md](../deploy/README.md), avec le modèle [backend/.env.production.example](../backend/.env.production.example).
La démo publique, sur l'offre gratuite d'alwaysdata et dans un sous-dossier (`/efface-moi`), a son propre guide :
[deploy/alwaysdata/README.md](../deploy/alwaysdata/README.md).
En résumé :

- Nginx : voir [deploy/nginx.conf](../deploy/nginx.conf) (SPA à la racine, `/api` et `/sanctum` vers PHP-FPM).
- `.env` de production : `APP_ENV=production`, `APP_DEBUG=false`, `APP_URL=https://votre-domaine`,
  `SANCTUM_STATEFUL_DOMAINS=votre-domaine`, `SESSION_SECURE_COOKIE=true`, `DB_CONNECTION=mysql` (+ identifiants),
  un vrai SMTP pour les e-mails de l'application, `MAIL_SENDER=gmail`.
- `TRUSTED_PROXIES` : vide si Nginx reçoit directement les visiteurs (cas du guide). Derrière un proxy ou un
  répartiteur de charge, y mettre ses seules adresses, sinon les limiteurs voient toutes les requêtes venir d'une IP.
- `php artisan migrate --force` puis `php artisan db:seed --class=OrganizationSeeder --force`.
- Deux workers permanents (systemd ou services alwaysdata, voir `deploy/`) :
  `php artisan queue:work --queue=mail,default --tries=3 --timeout=120` (lettres, e-mails du compte, alertes) et
  `php artisan queue:work --queue=scans --tries=3 --timeout=650` (un scan peut durer jusqu'à 10 minutes ;
  `DB_QUEUE_RETRY_AFTER=700` doit rester supérieur à ce délai, un test le vérifie). Un worker lancé sans `--queue`
  ne lit que la file `default` : aucune lettre ne partirait.
- Recherche web : `SEARCH_PROVIDER=searxng` et `SEARXNG_URL` (voir « Configurer la recherche web du scanner » ci-dessus). Sans cela, le scanner n'utilise que le registre des entreprises.
- Cron : `* * * * * cd /var/www/rgpd-app/backend && php artisan schedule:run >> /dev/null 2>&1`.
- Front : `cd frontend && npm ci && npm run build` (Nginx sert `frontend/dist`).
