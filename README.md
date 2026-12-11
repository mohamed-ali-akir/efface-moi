# Efface-moi — exercer son droit à l'effacement (RGPD)

[![CI](https://github.com/mohamed-ali-akir/efface-moi/actions/workflows/ci.yml/badge.svg)](https://github.com/mohamed-ali-akir/efface-moi/actions/workflows/ci.yml)

Application web full stack qui aide une personne à obtenir la suppression de ses données personnelles publiées en ligne :
elle colle l'adresse de la page, l'application identifie l'organisme responsable, génère une demande d'effacement
(art. 17) et d'opposition (art. 21), l'envoie depuis son Gmail ou l'aide à l'envoyer elle-même, suit le délai légal
d'un mois (art. 12.3) et prépare si besoin un dossier de plainte pour la CNIL (art. 77).

> ⚠️ **Ce n'est pas un service de conseil juridique.** L'application aide à exercer des droits prévus par le RGPD à partir
> de règles générales ; l'utilisateur reste responsable du contenu de sa demande, qu'il peut modifier avant l'envoi.

Projet réalisé dans le cadre du BTS SIO option SLAM (épreuve E6).

![Démonstration : URL, organisme détecté, lettre générée, envoi, délai dépassé, relance et dossier de plainte CNIL](docs/demo.gif)

| Assistant de demande | Suivi des délais | Scanner « Mes données en ligne » |
|:---:|:---:|:---:|
| ![Assistant de demande, étape 2 : l'organisme détecté pour annuaire-demo.example, avec son e-mail RGPD et le bouton « Choisir cet organisme »](docs/captures/efface-moi-assistant.png) | ![Tableau de bord : une demande en « délai dépassé » à relancer ou à signaler à la CNIL, compteurs par statut et liste des demandes avec jours restants](docs/captures/efface-moi-suivi.png) | ![Page « Mes données en ligne » : dernière recherche et résultats à examiner avec score de confiance, boutons « C'est moi », « Ce n'est pas moi » et « Ignorer »](docs/captures/efface-moi-scanner.png) |

*Captures du mode démo : compte, organismes et adresses fictifs.*

## Fonctionnalités

- **Assistant en 4 étapes** : URL → organisme (détecté, recherché ou créé) → données concernées → lettre modifiable,
  avec fondements juridiques et avertissements par des **règles fixes, sans IA**. Les motifs dépendent de la
  **base légale déclarée** (consentement, intérêt légitime, prospection…), jamais devinée : voir
  [docs/juridique/lettres.md](docs/juridique/lettres.md).
- **Envoi depuis son Gmail** (scope `gmail.send` seul) ou envoi manuel, puis **suivi du délai légal** d'un mois
  **compté depuis la réception** (le jour même pour un e-mail ou un formulaire, à l'accusé de réception pour un
  courrier), « délai dépassé » automatique, notification, relance, réponse reçue et **dossier de plainte CNIL en PDF**.
- **Scanner « Mes données en ligne »** : cherche le nom, l'e-mail et le téléphone du titulaire dans le registre des
  entreprises et sur le web (SearXNG), avec score de confiance ; l'utilisateur confirme chaque résultat, rien n'est envoyé seul.
- **Vérification de l'effacement** après une réponse positive, et **autres droits** : accès, rectification, limitation.
- **Mode démo** (`APP_DEMO=true`) : compte fictif en un clic, envois simulés, aucun e-mail ni accès réseau réel
  (voir [Mode démo](#mode-démo)).
- Historique horodaté, export JSON, suppression du compte en cascade, purge après 12 mois, lecture web protégée contre le SSRF.

Liste complète : [docs/FONCTIONNALITES.md](docs/FONCTIONNALITES.md) ; cahier des charges V2 : [docs/V2.md](docs/V2.md).

## Stack

| Couche | Choix |
|---|---|
| Front | React 19, TypeScript, Vite, React Router, TanStack Query, react-hook-form + zod, Tailwind CSS |
| Back | Laravel 13 (API REST), Sanctum (SPA : cookies + CSRF), Socialite (OAuth Google), dompdf |
| Données | MySQL en production, SQLite en développement et en mémoire pour les tests |
| Asynchrone | File d'attente Laravel (driver `database`), planificateur Laravel (cron) |
| Tests | Pest (back), Vitest + React Testing Library (front) ; aucun test ne sort de la machine (seul le client HTTP du scanner est essayé en vraie requête, vers un petit serveur local) |
| Qualité | Larastan (PHPStan niveau 6), Pint, ESLint, TypeScript strict |
| Sécurité | Audit OWASP Top 10 (2025) assisté par IA : [docs/OWASP.md](docs/OWASP.md), revue IA sur chaque PR |
| CI | GitHub Actions : Pint, Larastan, Pest (SQLite et MySQL 8.4), tsc, ESLint, Vitest, build Vite, failles connues des dépendances (`composer audit`, `npm audit`) |

## Architecture

```
navigateur ──► Nginx (un seul domaine)
                ├── /              → build React (frontend/dist)
                └── /api, /sanctum → Laravel (backend/public/index.php)
                                       ├── contrôleurs → services métier → modèles Eloquent → MySQL
                                       └── jobs (files mail, scans, default) → table "jobs" ← workers (queue:work)
cron (chaque minute) → schedule:run → requests:check-deadlines (8 h), requests:verify-erasures (9 h),
                                      scans:run-scheduled (10 h), model:prune, demo:reset (chaque heure, démo seulement)
```

- **Dépendances externes derrière des interfaces** (`MailSender`, `SearchProvider`, `ScanSource`, `HostResolver`) :
  chaque implémentation réelle a un double « fake » pour les tests et la démo, et se choisit dans `AppServiceProvider`.

- **Monorepo** : `backend/` (Laravel) et `frontend/` (React).
- **Même domaine** pour le SPA et l'API : condition pour que le cookie de session Sanctum soit envoyé.
- **Toute la logique métier est dans le back** (machine à états, règles juridiques, délais, actions possibles) :
  le front affiche les boutons que l'API lui indique (`available_actions`).
- **Machine à états** : `RequestStatus::allowedTransitions()` ; tout changement de statut passe par
  `ErasureRequest::transitionTo()`, qui vérifie la transition et écrit l'événement d'historique dans la même transaction.

Le guide détaillé, fichier par fichier, est dans [docs/GUIDE.md](docs/GUIDE.md).

## Installation en développement

Prérequis : PHP 8.4 + Composer (par exemple via [Laravel Herd](https://herd.laravel.com)), Node.js 22+.

Les commandes sont à lancer depuis la racine du projet (`efface-moi`). Elles utilisent `;` et non `&&`, que
Windows PowerShell 5.1 ne reconnaît pas.

```bash
# Backend
cd backend
composer install
cp .env.example .env
php artisan key:generate
php artisan migrate --seed      # crée database/database.sqlite + organismes + compte de démo
php artisan serve               # http://127.0.0.1:8000

# Dans un 2e terminal : le worker de toutes les files (envois et e-mails sur « mail », scans et vérifications
# sur « scans », le reste sur « default ») ; en production, deux workers séparés (deploy/README.md)
cd backend; php artisan queue:work --queue=mail,scans,default --timeout=650

# Dans un 3e terminal : le front
cd frontend
npm install
npm run dev                     # http://localhost:5173 (ouvrir cette adresse)
```

Ouvrez **http://localhost:5173** (et non le port 8000) : le serveur Vite transmet `/api` et `/sanctum` à Laravel,
le front et l'API sont donc sur le même domaine, comme en production.

Compte de démonstration (créé par le seeder en local) : `demo@example.test`, mot de passe `password`.

En développement, les e-mails de l'application (vérification, alertes de délai) sont écrits dans
`backend/storage/logs/laravel.log` (`MAIL_MAILER=log`), et `MAIL_SENDER=fake` fait que **rien n'est envoyé à Gmail**.

### Tests

```bash
cd backend; vendor/bin/pest
cd backend; vendor/bin/phpstan analyse --memory-limit=1G
cd frontend; npm test
cd frontend; npm run typecheck; npm run lint; npm run build
```

Commande utile en développement, configuration de Gmail (OAuth) et de la recherche web (SearXNG) :
[docs/CONFIGURATION.md](docs/CONFIGURATION.md).

## Mode démo

Désactivé par défaut (`APP_DEMO=false`) : sans cette variable, l'application se comporte exactement comme avant.
Avec `APP_DEMO=true` :

- **entrée sans inscription** : la page de connexion n'affiche plus de formulaire mais un bouton « Essayer la démo »
  (`POST /api/demo`) qui connecte au compte fictif partagé « Camille Démo ». Ce compte a un mot de passe aléatoire,
  changé à chaque remise à zéro et connu de personne : aucun identifiant n'est écrit dans le dépôt ni affiché.
  Entrée limitée à **10 par minute et par adresse IP** (limiteur `demo-entry`) ;
- un bandeau « **Mode démo** » est visible sur toutes les pages ;
- **aucun envoi réel** : l'envoi Gmail passe toujours par `FakeSender`, quelle que soit la configuration, et l'historique
  de la demande indique « envoi simulé (démo) : aucun e-mail n'est parti ». Les e-mails de l'application (alerte de
  délai, fin de scan…) sont annulés avant l'envoi (écouteurs `NotificationSending` et `MessageSending`) ;
- le **dossier de plainte CNIL** (PDF) se génère normalement, avec les données fictives (demande « délai dépassé ») ;
- le scanner n'utilise que des résultats fictifs, et la vérification d'un effacement est simulée : aucun accès réseau ;
- l'inscription, le mot de passe oublié et sa réinitialisation, le renvoi du lien de vérification, la connexion Gmail,
  la modification du profil et la suppression du compte sont désactivés (middleware `not-in-demo`) : le compte de démo
  ne peut changer ni d'e-mail ni de mot de passe ; c'est un simple agent, et les routes `/api/admin` lui sont fermées ;
- **remise à zéro** : `php artisan demo:reset` rejoue `DemoSeeder` (demandes à chaque étape, résultats à examiner) et
  efface ce qu'un visiteur a écrit (demandes, organismes ajoutés). Le planificateur de Laravel la lance toutes les
  heures ; sur alwaysdata, une tâche cron la lance chaque nuit.

### Lancer la démo en local

```bash
cd backend
# Dans backend/.env : APP_DEMO=true
php artisan config:clear
php artisan migrate:fresh --seed   # en mode démo, le seeder crée le compte fictif (DemoSeeder)
php artisan serve

# Dans un 2e terminal
cd frontend; npm run dev           # http://localhost:5173 → « Essayer la démo »
```

Remise à zéro à la main : `php artisan demo:reset` (ou `php artisan schedule:work` pour la remise à zéro horaire).
Sans activer le mode démo, `php artisan demo:reset --force` crée seulement les données fictives.

### Déployer la démo sur alwaysdata

Comme StagePilot, sur l'offre gratuite d'alwaysdata, dans le sous-dossier `akir.alwaysdata.net/efface-moi` : guide
complet dans [deploy/alwaysdata/README.md](deploy/alwaysdata/README.md). En résumé : créer le site PHP (racine
`efface-moi/public`, HTTPS forcé, « Exclure le chemin » décoché), activer SSH, ajouter la tâche planifiée nocturne
`cd ~/efface-moi && php artisan demo:reset`, puis lancer `bash deploy/alwaysdata/deploy.sh` depuis son PC. Aucun
secret n'est dans le dépôt : le `.env` est créé sur le serveur à partir de `deploy/alwaysdata/.env.demo.example`, et
`APP_KEY` y est générée au premier déploiement. Le workflow
`deploy.yml` refait ces étapes après chaque `CI` verte sur `main`, mais reste inactif tant que le secret
`ALWAYSDATA_SSH_KEY` n'existe pas : parcours complet dans [docs/DEPLOIEMENT_DEMO.md](docs/DEPLOIEMENT_DEMO.md).

**Proxys de confiance (`TRUSTED_PROXIES`).** Sur alwaysdata, les requêtes passent par un proxy HTTP. Si Laravel voit
l'adresse de ce proxy à la place de celle du visiteur, les limiteurs `demo-entry` (10 entrées par minute et par IP) et
`guest-forms` comptent tous les visiteurs comme une seule IP : un seul visiteur pressé bloque tout le monde. La
variable `TRUSTED_PROXIES` du `.env` serveur liste les adresses (ou plages CIDR, séparées par des virgules) des proxys
dont Laravel accepte l'en-tête `X-Forwarded-For` (réglage dans `bootstrap/app.php` et `config/trustedproxy.php`).

- Vide par défaut : aucun proxy de confiance, l'en-tête est ignoré. C'est le bon réglage si Laravel voit déjà l'IP du
  visiteur, et partout où l'application est joignable sans proxy (un visiteur pourrait sinon choisir son IP).
- Mettre de préférence les seules adresses des proxys d'alwaysdata (à demander au support si elles ne sont pas
  publiées). `TRUSTED_PROXIES=*` fait confiance à l'adresse qui appelle, quelle qu'elle soit : acceptable seulement
  parce que, sur alwaysdata, le site n'est joignable qu'à travers leur proxy.
- Seuls l'IP, le protocole et le port sont lus dans les en-têtes du proxy ; l'adresse du site vient toujours d'`APP_URL`.
- Vérification : voir « Vérifier » dans [deploy/alwaysdata/README.md](deploy/alwaysdata/README.md).

## Mise en production

Guide pas à pas (VPS Ubuntu, Nginx, PHP-FPM, MySQL, HTTPS, worker, cron, sauvegardes) : [deploy/README.md](deploy/README.md).
Démo publique sur alwaysdata, dans un sous-dossier : [deploy/alwaysdata/README.md](deploy/alwaysdata/README.md).
Résumé des réglages de production : [docs/CONFIGURATION.md](docs/CONFIGURATION.md#mise-en-production).

### Instance d'une structure (`APP_MODE=structure`)

Pour une association ou un cabinet, `APP_MODE=structure` ferme l'inscription publique. Les comptes ont un rôle
`admin` ou `agent` :

1. Créez le premier compte, puis donnez-lui le rôle admin : `php artisan team:admin <e-mail>`.
2. L'admin invite les agents (`POST /api/admin/invitations`). Le lien reçu par e-mail ne sert qu'une fois et expire
   après `TEAM_INVITATION_DAYS` jours (7 par défaut) ; seule son empreinte est gardée en base.
3. L'admin peut désactiver un agent : sa session est fermée à son appel suivant. Le dernier admin actif ne peut être ni rétrogradé, ni désactivé, ni supprimer son propre compte : il doit d'abord en nommer un autre.

Dossiers d'usagers et mandats (API seulement pour l'instant, sans écran dans le front) :

- l'agent crée le dossier de la personne qu'il aide (`POST /api/beneficiaries`) : identité et coordonnées chiffrées
  en base, distinctes de son propre profil ; chaque agent ne voit et ne modifie que ses dossiers ; un admin les voit
  tous (consultation, export, mandat), sans pouvoir les modifier, et chaque consultation de mandat est journalisée ;
- il téléverse le mandat signé (`POST /api/beneficiaries/{id}/mandates` : PDF, date de signature, date de fin).
  Le fichier est chiffré avant d'être écrit sur le disque ; le mandat peut être révoqué ;
- sans mandat en vigueur (absent, expiré ou révoqué), rien ne part : ni brouillon au nom de l'usager, ni envoi Gmail,
  ni envoi manuel, ni relance ; une lettre déjà en file n'est pas envoyée si le mandat tombe entre-temps ;
- la lettre porte l'identité de l'usager, précise « agissant au nom de … en vertu d'un mandat signé le … et valable
  jusqu'au … » (avec `STRUCTURE_NAME` s'il est renseigné), propose d'en transmettre une copie sur demande, et est
  signée « représenté(e) par … » ;
- le scanner ne recherche que l'identité d'un usager sous mandat en vigueur ; les recherches automatiques sont
  coupées en mode structure ;
- `GET /api/beneficiaries/{id}/export` rend tout ce qui concerne l'usager (mandats et fichiers compris) ;
  `DELETE /api/beneficiaries/{id}` efface ses demandes, leur historique, ses recherches, ses mandats et leurs fichiers.

Annuaire modéré (API seulement pour l'instant) :

- un contact (e-mail ou formulaire DPO) saisi par un agent reste « en attente » : les autres agents ne le voient pas,
  et aucune lettre ne part automatiquement vers lui, même pour l'agent qui l'a saisi ;
- seul un admin le valide (`POST /api/admin/organizations/{id}/verify`, avec la page officielle où il l'a relevé) ou
  le refuse (`/reject`) ; `GET /api/admin/organizations?status=pending|to_reverify|verified` liste les contacts ;
- un contact vérifié depuis plus de `ORGANIZATION_REVERIFY_MONTHS` mois (12 par défaut) est signalé « à revérifier » ;
- `php artisan organizations:import contacts.csv` importe des contacts déjà vérifiés (en-tête
  `name,domain,category,privacy_email,privacy_form_url,dpo_name,contact_source_url,verified_at`) ; une ligne sans
  page source ou sans date de vérification est rejetée.

Envoi par le serveur SMTP de la structure (`MAIL_SENDER=smtp`, Gmail devient inutile) :

- réglages `MAIL_MAILER=smtp`, `MAIL_HOST`, `MAIL_PORT`, `MAIL_USERNAME`, `MAIL_PASSWORD` ; chaque lettre part de
  `MAIL_FROM_ADDRESS` au nom de `STRUCTURE_NAME`, avec `MAIL_REPLY_TO` s'il est renseigné et, si
  `MAIL_COPY_AGENT=true`, une copie à l'agent qui l'envoie ;
- le `Message-ID` de chaque lettre est gardé dans l'historique de la demande ;
- un refus définitif du serveur (code SMTP 5xx : adresse inexistante, message refusé) n'est pas retenté :
  l'historique affiche tout de suite « Envoi refusé définitivement », avec le seul code SMTP ;
- une erreur temporaire (code 4xx, serveur muet) est retentée deux fois (après 1 puis 5 minutes), puis
  l'historique affiche « Envoi échoué » ;
- quotas quotidiens (demandes et relances) : `DAILY_SEND_LIMIT` par agent (10 par défaut) et
  `DAILY_SEND_LIMIT_INSTANCE` pour toute la structure (0 = aucun plafond).

## Contacts des organismes : vérification manuelle obligatoire

`backend/database/seeders/OrganizationSeeder.php` contient une trentaine de sites français (nom, domaine, catégorie)
**sans aucun contact** : aucune adresse de DPO ni URL de formulaire n'a été inventée. Pour chaque organisme, relever
le contact sur sa politique de confidentialité officielle, le renseigner dans le seeder avec la date de vérification
(`'verified' => 'AAAA-MM-JJ'`), puis relancer le seeder. Tant qu'un organisme n'est pas vérifié, l'application
affiche « coordonnées non vérifiées » et propose l'envoi manuel.

Un point de départ pour cette vérification, avec les sources et un niveau de confiance pour chaque contact, se
trouve dans [docs/contacts-a-verifier.md](docs/contacts-a-verifier.md).

## Ce que nous faisons de vos données (privacy by design)

L'application applique à ses propres utilisateurs les principes qu'elle les aide à faire respecter :

- **Accès** : toute route de l'API exige une session, un compte actif et une adresse e-mail vérifiée, sauf une liste
  blanche courte (connexion, inscription, invitation, démo, et les pages du compte qui servent à vérifier l'adresse,
  exporter ou supprimer ses données). `tests/Feature/RouteInventoryTest.php` parcourt toutes les routes et échoue si
  une route est ajoutée sans protection ; l'administration exige en plus `role:admin`.
- **Minimisation** : seuls le nom et le prénom sont obligatoires (pour signer les lettres) ; adresse et téléphone sont facultatifs.
- **Chiffrement** : profil (nom, prénom, adresse, téléphone), nom du compte, objet et texte des lettres, historique des
  demandes (dont la note de réponse), titres et extraits du scanner et jeton Google sont chiffrés en base (cast
  `encrypted`, clé `APP_KEY`). Restent en clair : l'adresse e-mail du compte (la connexion la recherche dans la table),
  l'adresse Gmail connectée et l'adresse des pages visées.
- **Accès Gmail minimal** : scope `gmail.send` uniquement, l'application ne peut pas lire la boîte de réception ; la
  réponse de l'organisme est saisie par l'utilisateur.
- **Pas de jeton dans le navigateur** : session par cookie `HttpOnly` + protection CSRF (Sanctum SPA), rien dans `localStorage`.
- **Effacement** : la suppression du compte supprime en cascade profil, demandes, historique et compte Google, et révoque
  le jeton chez Google.
- **Accès et portabilité** : export JSON de toutes ses données (art. 15 et 20).
- **Conservation limitée** : demandes clôturées supprimées automatiquement après 12 mois sans modification, historique des
  recherches du scanner 12 mois après chaque recherche, résultats écartés 6 mois après la décision ; jetons de
  réinitialisation du mot de passe expirés purgés chaque jour (`auth:clear-resets`).
- **Pas de données personnelles dans les journaux** : les messages d'erreur et les sorties de commandes n'en contiennent
  pas, et la file d'attente ne stocke que l'identifiant de la demande.
- **Scanner limité au titulaire du compte** : le scanner ne cherche que l'identité du profil (pas de champ de recherche
  libre), avec un e-mail vérifié et 4 recherches par mois au maximum. Le nom du profil est déclaratif (l'application ne
  contrôle pas de pièce d'identité) : pour qu'il ne serve pas à chercher quelqu'un d'autre, le nom et le téléphone sont
  figés pendant 30 jours après une recherche lancée à la main (pas après le scan mensuel automatique, sinon un
  utilisateur qui l'a activé ne pourrait plus jamais les corriger). Titres et extraits des résultats sont chiffrés, et les résultats écartés
  sont supprimés 6 mois après la décision.
- Une page « Ce que nous faisons de vos données » est accessible dans l'application.

## Choix techniques

Les écarts au cahier des charges et leurs raisons (Laravel 13, routes OAuth dans `web.php`, SearXNG, vérifications
guidées pour les réseaux sociaux…) sont dans [docs/CHOIX-TECHNIQUES.md](docs/CHOIX-TECHNIQUES.md).

## Limites connues

- Mode particulier : un organisme ajouté par un utilisateur est visible par tous, mais ses coordonnées restent
  masquées aux autres tant qu'elles ne sont pas vérifiées, il ne vaut que pour son domaine exact, et l'application
  n'envoie pas seule une lettre vers une adresse saisie par un autre utilisateur. La modération par un admin
  (validation avec la page source) existe dans les deux modes, mais son écran n'est pas encore dans le front.
- Le scanner ne voit que ce que le registre des entreprises et SearXNG indexent : un résultat absent ne prouve pas que
  les données ne sont publiées nulle part. Les homonymes restent possibles, d'où la confirmation manuelle.
- La vérification de l'effacement compare le texte de la page : une donnée affichée en image ou chargée en JavaScript
  n'est pas détectée (le résultat est alors « absent » ; l'utilisateur garde la main). Une demande qui ne vise
  que des données introuvables dans un texte (photo, adresse…) est marquée « vérification impossible » au lieu d'être validée.
- La connexion est limitée à 6 essais par minute par adresse IP **et** par adresse e-mail, contre la force brute
  répartie sur plusieurs IP. Revers : quelqu'un qui connaît l'adresse d'un compte peut, en enchaînant les mauvais mots
  de passe, en bloquer la connexion tant qu'il continue (le blocage cesse au plus une minute après son dernier essai). Le
  compte n'est ni verrouillé ni modifié, et le mot de passe n'est pas exposé.
