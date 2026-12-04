# Choix techniques et écarts au cahier des charges


| Sujet | Décision | Raison |
|---|---|---|
| Version de Laravel | 13 au lieu de 12 | Laravel 12 ne reçoit plus que des correctifs de sécurité depuis août 2026 |
| Lint du front | ESLint (le modèle Vite propose désormais oxlint) | Conforme au cahier des charges |
| Routes OAuth et téléchargements | Déclarées dans `routes/web.php` sous `/api` | Au retour de Google, la requête vient d'un autre site : Sanctum n'activerait pas la session sur une route d'API |
| Autorisations | Middleware `can:` sur les routes plutôt que `$this->authorize()` | La Policy s'exécute avant la validation : la demande d'un autre utilisateur renvoie toujours 403 |
| Événement `send_failed` | Ajouté à `EventType` | L'utilisateur doit voir qu'un envoi Gmail a échoué |
| Route `POST /requests/{id}/close` | Ajoutée | Permet d'atteindre le statut `closed` (et donc la purge à 12 mois) |
| `mark-sent` | Accepte une date d'envoi passée | Un courrier peut avoir été posté avant la saisie |
| Avertissement `unverified_contact` | Ajouté à LegalAdvisor | Les contacts du seeder doivent être vérifiés à la main |
| Profil créé à l'inscription | Prénom et nom demandés à l'inscription | Les lettres en ont besoin dès la première demande |
| Mot de passe oublié | Ajouté (`POST /api/forgot-password`, `POST /api/reset-password`) | Indispensable pour une vraie mise en ligne |
| Nom de l'application | « Efface-moi » (provisoire) | À remplacer librement (`APP_NAME`, `index.html`) |
| Recherche web (V2) | SearXNG auto-hébergé | Seule solution gratuite et durable (voir [CONFIGURATION.md](CONFIGURATION.md#configurer-la-recherche-web-du-scanner-searxng)) |
| Réseaux sociaux (V2) | Vérifications guidées plutôt que lecture automatique | Ces sites interdisent les robots (robots.txt, conditions d'utilisation) |
| Pages front (V2) | Chargées à la demande (`React.lazy`) | Le premier chargement passe sous la barre des 500 kB |
