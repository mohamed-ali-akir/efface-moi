# Efface-moi — faire effacer des données personnelles publiées en ligne (RGPD)

[![CI](https://github.com/mohamed-ali-akir/efface-moi/actions/workflows/ci.yml/badge.svg)](https://github.com/mohamed-ali-akir/efface-moi/actions/workflows/ci.yml)

Application web qu'une **structure** (association d'aide aux victimes, point d'accès au droit, service social, cabinet)
installe pour **ses usagers** : un agent ouvre le dossier d'une personne, dépose le mandat qu'elle a signé, repère les
pages qui la citent, prépare la demande d'effacement (art. 17) et d'opposition (art. 21) **au nom de l'usager**,
l'envoie depuis l'adresse de la structure, suit le délai légal d'un mois (art. 12.3) et prépare si besoin un dossier de
plainte pour la CNIL (art. 77).

**Une instance par structure** : chaque structure a sa propre installation, sa base, ses clés de chiffrement, son
serveur d'envoi et ses pages légales. Il n'y a pas de service central qui mélangerait les usagers de plusieurs structures.

L'application fonctionne aussi pour **un particulier** qui fait ses propres demandes (mode par défaut), et en **démo
publique** sans compte réel.

> ⚠️ **Ce n'est pas un service de conseil juridique.** L'application aide à exercer des droits prévus par le RGPD à partir
> de règles générales ; l'agent ou l'utilisateur reste responsable du contenu de la demande, qu'il peut modifier avant l'envoi.

Projet né dans le cadre du BTS SIO option SLAM (épreuve E6), repris pour un usage par des structures.

![Mode structure : tableau de bord de l'agent, liste des usagers, dossier et mandat, nouvelle demande et recherche au nom d'un usager, tableau de bord de la structure, comptes de l'équipe et contacts à vérifier](docs/demo-structure.gif)

*Mode structure sur une instance locale : structure, agents, usagers et organismes fictifs.*

## En bref

**Ce que fait l'application**

- Un dossier par usager, distinct du compte de l'agent, avec le mandat signé déposé en PDF chiffré : sans mandat en
  vigueur, aucune demande ni recherche ne part. **[testé]** `MandateTest.php`
- La lettre d'effacement, d'accès, de rectification ou de limitation est rédigée selon la base légale déclarée ; un motif
  incompatible est refusé. **[testé]** `LetterGroundsTest.php`
- Envoi depuis le serveur SMTP de la structure, suivi du délai légal compté depuis la réception, relance puis dossier de
  plainte CNIL. **[testé]** `SmtpSenderTest.php`, `DeadlineReceptionTest.php`
- Recherche des pages qui citent l'usager (registre des entreprises, métamoteur SearXNG), confirmée à la main.
  **[simulé]** `ScannerTest.php`
- Admin : comptes de l'équipe (invitation, rôle, désactivation), vérification des contacts d'organismes saisis par les
  agents, tableau de bord de la charge et des délais. **[testé]** `AdminPanels.test.tsx`, `AdminDashboardTest.php`

**Ce que j'ai soigné côté technique**

- Cloisonnement : chaque route est inventoriée et une matrice vérifie qui peut faire quoi (agent, autre agent, admin,
  compte désactivé, invité). **[testé]** `RouteInventoryTest.php`, `AccessMatrixTest.php`
- Données chiffrées en base et sur disque (identités, URL, mandats), rotation de clé, sauvegardes chiffrées sous une
  clé distincte. **[testé]** `KeyRotationTest.php`, `BackupTest.php`
- Journal de sécurité sans donnée personnelle en clair (empreintes HMAC), consultable et exportable par l'admin.
  **[testé]** `SecurityLogTest.php`
- Conservation limitée et configurable : purge des demandes, dossiers et mandats, anonymisation des comptes inutilisés.
  **[testé]** `RetentionTest.php`
- Exploitation : files `mail` et `scans`, supervision `/up`, déploiement par versions avec retour arrière essayé en CI.
  **[testé]** `HealthTest.php`, `deploy/release/test-deploy.sh`
- Qualité mesurée en CI : couverture minimale de 85 % (back) et 70 % (front), score de mutations minimal de 80 %,
  Larastan niveau 6, contrôle d'accessibilité axe sur les pages de connexion, de l'agent et de l'admin. **[réel]** `.github/workflows/ci.yml`

## Comment lire ce README : le mode de preuve

Chaque affirmation sur le comportement de l'application porte l'un de ces repères :

| Repère | Sens |
|---|---|
| **[testé]** | Vérifié par un test automatique lancé à chaque modification par la CI (fichier de test cité). |
| **[simulé]** | Vérifié contre un faux service (faux Gmail, faux moteur de recherche, serveur HTTP local), jamais contre le vrai. |
| **[réel]** | Vérifié contre le vrai service ou logiciel (MySQL 8.4 en CI, vrai navigateur, vrai serveur). |
| **[non vérifié]** | Écrit et relu, mais jamais exécuté contre le vrai service : à vérifier lors de la première installation. |

Les fichiers de test cités sont dans `backend/tests/Feature/` ou `backend/tests/Unit/` (Pest), ou dans `frontend/src/` (Vitest).

## Instance d'une structure (`APP_MODE=structure`)

### Installer

1. Déployer l'application (voir [Mise en production](#mise-en-production)).
2. Lancer l'assistant d'installation, qui écrit le `.env` et crée le premier admin :

   ```bash
   php artisan structure:install
   ```

   Il demande le nom, l'adresse, l'e-mail de contact et l'e-mail du DPO (ou référent RGPD) de la structure, son
   hébergeur et l'adresse de celui-ci, le serveur SMTP et ses identifiants, l'adresse d'envoi des lettres, puis le nom
   et l'e-mail du premier admin. Chaque réponse peut aussi être passée en option (`--name=…`, `--smtp-host=…`).
   **[testé]** `StructureInstallTest.php`
3. Vérifier la configuration, puis envoyer un e-mail de test à `STRUCTURE_CONTACT_EMAIL` (ou à l'adresse `--to=`) :

   ```bash
   php artisan structure:check
   ```

   **[testé]** `StructureInstallTest.php`, `ConfigValidationTest.php`

En production, **l'application refuse de servir les requêtes web** (erreur 500) si l'identité de la structure (nom,
adresse, e-mails de contact et du DPO valides), l'hébergeur, `APP_KEY`, `APP_URL` en HTTPS ou le serveur d'envoi
manque, si `MAIL_SENDER` n'est pas `smtp` en mode structure, si `APP_DEBUG` est actif, si `APP_MODE` est inconnu, ou
si la démo est activée en mode structure. Les commandes artisan, les workers et le cron ne sont pas bloqués :
`structure:check` liste les mêmes problèmes. **[testé]** `ConfigValidationTest.php`, `LegalPagesTest.php`

### Équipe : admins et agents

- L'inscription publique est fermée : on n'entre que par invitation. **[testé]** `InvitationTest.php`
- L'admin invite les agents (`POST /api/admin/invitations`). Le lien ne sert qu'une fois et expire après
  `TEAM_INVITATION_DAYS` jours (7 par défaut) ; seule son empreinte est gardée en base. **[testé]** `InvitationTest.php`
- L'admin peut désactiver un agent : sa session est fermée à son appel suivant. Le dernier admin actif ne peut être ni
  rétrogradé, ni désactivé, ni supprimer son propre compte. Relancer `structure:install` ne réactive un compte
  désactivé que s'il ne reste aucun admin actif (reprise de l'instance), et jamais un compte anonymisé. **[testé]** `TeamTest.php`, sondes des juges (`tests/Feature/SondeJuge*`)
- `php artisan team:admin <e-mail>` donne le rôle admin à un compte existant.
- **Tableau de bord de la structure** (menu « Structure », admins seulement, `/admin`) : dossiers et demandes en
  cours par agent, délais dépassés, mandats qui expirent sous 30 jours, contacts de l'annuaire à revérifier, et export
  CSV de l'activité pour le rapport annuel (une ligne par demande : identifiants, type, statut et dates, aucun nom ni
  adresse d'usager). **[testé]** `AdminDashboardTest.php`, `AdminDashboardPage.test.tsx`
- Accessibilité : la page d'accueil de l'agent et le tableau de bord de l'admin passent `axe` sans violation (règles
  WCAG 2.1 A et AA ; le contraste n'est pas mesurable sous jsdom). **[testé]** `src/a11y/pages.test.tsx`

### Dossiers d'usagers et mandats (mode mandataire)

L'agent agit **au nom de l'usager, en vertu d'un mandat signé**. Menu **Usagers** : créer le dossier, téléverser le
mandat, puis lancer depuis le dossier une demande ou une recherche à son nom (l'assistant et la recherche demandent
l'usager, parmi ceux sous mandat en vigueur). **[testé]** `Beneficiaries.test.tsx`

- L'agent crée le dossier de la personne qu'il aide (`POST /api/beneficiaries`) : identité et coordonnées chiffrées
  en base, distinctes de son propre profil. Chaque agent ne voit et ne modifie que ses dossiers ; un admin les voit
  tous (consultation, export, mandat) sans pouvoir les modifier, sauf ceux d'un agent désactivé ou anonymisé, qu'il
  reprend (révocation du mandat, effacement, suivi des demandes) ; chaque consultation de mandat est journalisée.
  **[testé]** `BeneficiaryTest.php`, `AccessMatrixTest.php`, `SecurityLogTest.php`
- Il téléverse le mandat signé (`POST /api/beneficiaries/{id}/mandates` : PDF, date de signature, date de fin). Le
  fichier est chiffré avant d'être écrit sur le disque ; le mandat peut être révoqué. Un modèle de mandat est dans
  [docs/legal/modele-mandat.md](docs/legal/modele-mandat.md). **[testé]** `MandateTest.php`
- Sans mandat en vigueur (absent, expiré ou révoqué), rien ne part : ni brouillon au nom de l'usager, ni envoi, ni
  relance ; une lettre déjà en file n'est pas envoyée si le mandat tombe entre-temps. **[testé]** `MandateTest.php`
- La lettre porte l'identité de l'usager, précise « agissant au nom de … en vertu d'un mandat signé le … et valable
  jusqu'au … », propose d'en transmettre une copie sur demande, et est signée « représenté(e) par … ».
  **[testé]** `MandateTest.php`
- Le scanner ne recherche que l'identité d'un usager sous mandat en vigueur : en mode structure, une recherche sans
  usager est refusée, et les recherches automatiques mensuelles sont coupées. **[testé]** `MandateTest.php`,
  `ReadmeClaims*Test.php`
- `GET /api/beneficiaries/{id}/export` rend tout ce qui concerne l'usager (mandats et fichiers compris) ;
  `DELETE /api/beneficiaries/{id}` efface ses demandes, leur historique, ses recherches, ses mandats et leurs fichiers.
  **[testé]** `BeneficiaryTest.php`

### Envoi par le serveur SMTP de la structure

En mode structure, les lettres partent **du serveur SMTP de la structure** (`MAIL_SENDER=smtp`), depuis son adresse :
pas de Gmail.

- Chaque lettre part de `MAIL_FROM_ADDRESS` au nom de `STRUCTURE_NAME`, avec `MAIL_REPLY_TO` s'il est renseigné et,
  si `MAIL_COPY_AGENT=true`, une copie à l'agent qui l'envoie. Le `Message-ID` est gardé dans l'historique.
  **[testé]** `SmtpSenderTest.php`
- Un refus définitif du serveur (code SMTP 5xx) n'est pas retenté : l'historique affiche « Envoi refusé
  définitivement par le serveur d'envoi », avec le code SMTP en fin de ligne. Une erreur temporaire (4xx, serveur
  muet) est retentée deux fois (après 1 puis 5 minutes), puis l'historique affiche « Envoi échoué ».
  **[testé]** `tests/Unit/MailSenderErrorsTest.php`, `ReadmeClaimsTest.php`, `Timeline.test.tsx`
- Quotas quotidiens : `DAILY_SEND_LIMIT` par agent (10 par défaut) et `DAILY_SEND_LIMIT_INSTANCE` pour toute la
  structure (0 = aucun plafond). **[testé]** `SmtpSenderTest.php`
- L'envoi par un vrai serveur SMTP (alwaysdata ou autre) et la délivrabilité (SPF, DKIM, DMARC du domaine) :
  **[non vérifié]**, c'est la première chose à essayer après l'installation, en s'envoyant une lettre à soi-même.

### Annuaire des organismes, modéré

- Un contact (e-mail ou formulaire DPO) saisi par un agent reste « en attente » : les autres agents ne le voient pas,
  et aucune lettre ne part automatiquement vers lui. Seul un admin le valide (`POST /api/admin/organizations/{id}/verify`,
  avec la page officielle où il l'a relevé) ou le refuse. **[testé]** `OrganizationModerationTest.php`
- Un contact vérifié depuis plus de `ORGANIZATION_REVERIFY_MONTHS` mois (12 par défaut) est signalé « à revérifier ».
  **[testé]** `OrganizationModerationTest.php`
- `php artisan organizations:import contacts.csv` importe des contacts déjà vérifiés ; une ligne sans page source ou
  sans date de vérification est rejetée. **[testé]** `OrganizationModerationTest.php`
- L'annuaire livré ne contient **aucun contact inventé** : voir
  [Contacts des organismes](#contacts-des-organismes--vérification-manuelle-obligatoire).

### Pages légales de l'instance

Les pages « Mentions légales » (`/mentions-legales`) et « Données personnelles » (`/privacy`) sont **calculées depuis
la configuration** (`GET /api/legal`) : éditeur, directeur de la publication, hébergeur, DPO ; chaque traitement avec
sa base légale, ses données, sa durée de conservation et ses destinataires ; les sous-traitants (hébergeur, SMTP,
moteurs du scanner) et les transferts hors de l'Union, avec leur garantie. Changer l'hébergeur ou le moteur de
recherche dans le `.env` change la page. **[testé]** `LegalPagesTest.php`, `LegalNoticePage.test.tsx`

Modèles à adapter par la structure, dans [docs/legal/](docs/legal/) : registre des traitements, contrat de
sous-traitance (art. 28) entre le prestataire qui installe l'instance et la structure, trame d'analyse d'impact (AIPD)
et modèle de mandat. Ce sont des modèles, pas des avis juridiques : à faire relire par le DPO de la structure.

### Sauvegardes

- `php artisan backup:run` écrit une sauvegarde chiffrée (AES-256-GCM, clé `BACKUP_KEY`, distincte de `APP_KEY`) de
  la base et des mandats ; le planificateur la lance chaque nuit à 2 h 30 et garde les `BACKUP_KEEP` dernières (14 par
  défaut). `php artisan backup:key` génère la clé. **[testé]** `BackupTest.php`
- `php artisan backup:restore <fichier>` restaure après confirmation ; il refuse une sauvegarde d'une autre
  `APP_KEY` ou d'un autre schéma de base. **[testé]** `BackupTest.php`
- Aller-retour sauvegarde puis restauration sur une vraie base MySQL 8.4 : **[réel]** en CI (`backend/tests/backup-roundtrip.sh`).
- Gardez `APP_KEY` et `BACKUP_KEY` **hors du serveur** : sans elles, une sauvegarde est illisible.

### Rotation de la clé de chiffrement

Nouvelle `APP_KEY`, ancienne dans `APP_PREVIOUS_KEYS`, puis `php artisan security:reencrypt` (avec `--dry-run` pour
voir sans écrire) : toutes les colonnes chiffrées et les fichiers de mandat passent sous la nouvelle clé.
**[testé]** `KeyRotationTest.php` ; procédure détaillée dans [deploy/README.md](deploy/README.md).

### Supervision

- `GET /up` : contrôle de santé (base, battements du planificateur et de chaque groupe de workers ; 503 si l'un
  manque). **[testé]** `HealthTest.php`
- `GET /api/admin/monitoring` (admins) : envois et échecs des dernières 24 h, jobs en attente par file, jobs en échec,
  état de santé ; uniquement des nombres, aucune donnée d'usager. **[testé]** `MonitoringTest.php`
- Alertes aux admins par e-mail, et par webhook si `MONITORING_WEBHOOK_URL` est renseignée (Slack, Mattermost,
  ntfy…) : un job en échec alerte au plus une fois par heure et par job ; une source du scanner alerte à son
  3e échec de suite, puis plus rien jusqu'à ce qu'elle refonctionne.
  **[testé]** `MonitoringTest.php`, `ScannerSourceAlertTest.php`

## Mode particulier (par défaut) et Gmail

Sans `APP_MODE=structure`, chacun crée son compte et fait ses propres demandes. Il peut les envoyer **depuis son
Gmail** (scope `gmail.send` seul : l'application ne peut pas lire la boîte) ou les envoyer lui-même.

> **Gmail est une option, et l'application Google n'est pas vérifiée par Google.** Pour l'activer, l'exploitant crée
> son propre projet OAuth Google ([docs/CONFIGURATION.md](docs/CONFIGURATION.md)). Tant que Google n'a pas vérifié ce
> projet, l'utilisateur voit un écran « Google n'a pas validé cette application » et le nombre de comptes est limité.
> Le flux OAuth et l'envoi sont **[simulé]** dans les tests (faux client Google) ; l'envoi par un vrai compte Gmail est
> **[non vérifié]** dans la CI. Une structure n'en a pas besoin : elle envoie par son serveur SMTP.

Fonctionnalités communes aux deux modes :

- **Assistant en 4 étapes** : URL, organisme (détecté, recherché ou créé), données concernées, lettre modifiable, avec
  fondements juridiques et avertissements par des **règles fixes, sans IA**. Les motifs dépendent de la base légale
  déclarée, jamais devinée : voir [docs/juridique/lettres.md](docs/juridique/lettres.md). **[testé]**
- **Suivi du délai légal** d'un mois compté depuis la réception, « délai dépassé » automatique, notification, relance,
  réponse reçue et **dossier de plainte CNIL en PDF**. **[testé]**
- **Scanner « Mes données en ligne »** : cherche le nom, l'e-mail et le téléphone dans le registre des entreprises et
  sur le web (SearXNG), avec indice de confiance ; chaque résultat est confirmé à la main. **[simulé]** : moteur de
  recherche et registre remplacés par des faux dans les tests ; seul le client HTTP qui lit les pages est essayé en
  vraie requête, vers un serveur local.
- **Vérification de l'effacement** après une réponse favorable, et autres droits : accès, rectification, limitation. **[testé]**

Liste complète : [docs/FONCTIONNALITES.md](docs/FONCTIONNALITES.md).

## Mode démo

![Démonstration : URL, organisme détecté, lettre générée, envoi, délai dépassé, relance et dossier de plainte CNIL](docs/demo.gif)

*Captures et animation du mode démo : compte, organismes et adresses fictifs.*

`APP_DEMO=true` (refusé en mode structure) : bouton « Essayer la démo » vers un compte fictif partagé, au mot de passe
aléatoire connu de personne ; bandeau « Mode démo » ; **aucun envoi réel** (l'historique indique « envoi simulé ») ;
scanner et vérifications simulés, sans accès réseau ; inscription, mot de passe oublié, connexion Gmail, modification
du profil et suppression du compte désactivés ; remise à zéro toutes les heures (`php artisan demo:reset`).
**[testé]** `DemoModeTest.php`, `DemoEntryTest.php`

```bash
cd backend
# Dans backend/.env : APP_DEMO=true
php artisan config:clear
php artisan migrate:fresh --seed
php artisan serve
# Dans un 2e terminal
cd frontend; npm run dev           # http://localhost:5173 → « Essayer la démo »
```

Déploiement de la démo publique sur alwaysdata : [deploy/alwaysdata/README.md](deploy/alwaysdata/README.md) et
[docs/DEPLOIEMENT_DEMO.md](docs/DEPLOIEMENT_DEMO.md).

## Stack

| Couche | Choix |
|---|---|
| Front | React 19, TypeScript, Vite, React Router, TanStack Query, react-hook-form + zod, Tailwind CSS |
| Back | Laravel 13 (API REST), Sanctum (SPA : cookies + CSRF), Socialite (OAuth Google), dompdf |
| Données | MySQL en production, SQLite en développement et en mémoire pour les tests |
| Asynchrone | File d'attente Laravel (driver `database`), planificateur Laravel (cron) |
| Tests | Pest (back), Vitest + React Testing Library (front) ; aucun test ne sort de la machine |
| Qualité | Larastan (PHPStan niveau 6), Pint, ESLint, TypeScript strict ; couverture et tests de mutation mesurés en CI avec un seuil minimal |
| Sécurité | Recherche de secrets dans tout l'historique git (Gitleaks) en CI, failles connues des dépendances (`composer audit`, `npm audit`), audit OWASP Top 10 : [docs/OWASP.md](docs/OWASP.md) |
| CI | GitHub Actions : Pest sur SQLite et sur MySQL 8.4, tsc, ESLint, Vitest, build Vite, déploiement et retour arrière essayés |

## Architecture

```
navigateur ──► Nginx (un seul domaine)
                ├── /              → build React (frontend/dist)
                └── /api, /sanctum → Laravel (backend/public/index.php)
                                       ├── contrôleurs → services métier → modèles Eloquent → MySQL
                                       └── jobs (files mail, scans, default) → table "jobs" ← workers (queue:work)
cron (chaque minute) → schedule:run → battement (chaque minute), requests:check-deadlines (8 h),
                                      requests:verify-erasures (9 h), scans:run-scheduled (10 h), model:prune,
                                      agents:review-inactive, auth:clear-resets (chaque jour),
                                      backup:run (2 h 30, hors démo), demo:reset (chaque heure, démo seulement ;
                                      sur alwaysdata, une tâche planifiée la lance chaque nuit à 3 h)
```

- **Dépendances externes derrière des interfaces** (`MailSender`, `SearchProvider`, `ScanSource`, `HostResolver`) :
  chaque implémentation réelle a un double « fake » pour les tests et la démo.
- **Toute la logique métier est dans le back** (machine à états, règles juridiques, délais) : le front affiche les
  actions que l'API lui indique (`available_actions`). Tout changement de statut passe par
  `ErasureRequest::transitionTo()`, qui vérifie la transition et écrit l'historique dans la même transaction.

Guide détaillé, fichier par fichier : [docs/GUIDE.md](docs/GUIDE.md).

## Installation en développement

Prérequis : PHP 8.4 + Composer (par exemple via [Laravel Herd](https://herd.laravel.com)), Node.js 22+. Les commandes
utilisent `;` et non `&&`, que Windows PowerShell 5.1 ne reconnaît pas.

```bash
# Backend
cd backend
composer install
cp .env.example .env
php artisan key:generate
php artisan migrate --seed      # crée database/database.sqlite + organismes + compte de démo
php artisan serve               # http://127.0.0.1:8000

# Dans un 2e terminal : le worker de toutes les files
cd backend; php artisan queue:work --queue=mail,scans,default --timeout=650

# Dans un 3e terminal : le front
cd frontend
npm install
npm run dev                     # http://localhost:5173 (ouvrir cette adresse)
```

Ouvrez **http://localhost:5173** : le serveur Vite transmet `/api` et `/sanctum` à Laravel, comme en production.
Compte créé par le seeder en local : `demo@example.test`, mot de passe `password`. En développement, les e-mails sont
écrits dans `backend/storage/logs/laravel.log` et rien n'est envoyé à Gmail (`MAIL_SENDER=fake`).

Pour essayer le mode structure en local : `APP_MODE=structure` dans `backend/.env`, puis `php artisan structure:install`.

### Tests

```bash
cd backend; vendor/bin/pest
cd backend; vendor/bin/phpstan analyse --memory-limit=1G
cd frontend; npm test
cd frontend; npm run typecheck; npm run lint; npm run build
```

Le nombre de tests n'est volontairement écrit nulle part : la CI fait foi.

## Mise en production

- Guide pas à pas (VPS Ubuntu, Nginx, PHP-FPM, MySQL, HTTPS, worker, cron, sauvegardes, rotation de clé) :
  [deploy/README.md](deploy/README.md).
- **Déploiement atomique avec retour arrière** : `deploy/release/deploy-release.sh` prépare chaque version dans son
  dossier, migre, puis bascule le lien `current` d'un coup ; en cas d'échec, la version en ligne ne bouge pas ;
  `deploy/release/rollback.sh` revient à la précédente. **[testé]** en CI (`deploy/release/test-deploy.sh`, sur
  un faux PHP) ; sur un vrai serveur : **[non vérifié]**.
- `deploy/alwaysdata/deploy-structure.sh` : déploiement d'une instance de structure chez alwaysdata, **[non vérifié]**
  (il faut un compte alwaysdata de la structure).
- Résumé des réglages de production : [docs/CONFIGURATION.md](docs/CONFIGURATION.md#mise-en-production).

## Contacts des organismes : vérification manuelle obligatoire

`backend/database/seeders/OrganizationSeeder.php` contient une trentaine de sites français (nom, domaine, catégorie)
**sans aucun contact** : aucune adresse de DPO ni URL de formulaire n'a été inventée. Pour chaque organisme, relever
le contact sur sa politique de confidentialité officielle et le renseigner avec sa date de vérification (ou l'importer
avec `organizations:import`). Tant qu'un organisme n'est pas vérifié, l'application affiche « coordonnées non
vérifiées » et propose l'envoi manuel. Point de départ, avec sources et niveau de confiance :
[docs/contacts-a-verifier.md](docs/contacts-a-verifier.md).

## Ce que l'application fait des données qu'elle traite

- **Accès** : toute route de l'API exige une session, un compte actif et une adresse e-mail vérifiée, sauf une liste
  blanche courte ; l'administration exige en plus le rôle admin. Un test parcourt toutes les routes et échoue si une
  route est ajoutée sans protection. **[testé]** `RouteInventoryTest.php`
- **Chiffrement en base** (clé `APP_KEY`) : identité et coordonnées des usagers et des profils, adresses des pages
  visées, objet et texte des lettres, historique des demandes, titres et extraits du scanner, jeton Google. Les mandats
  sont chiffrés sur le disque. Restent en clair l'adresse e-mail des comptes (la connexion la recherche) et celle du
  compte Gmail relié.
  **[testé]** `EncryptionAtRestTest.php`, `KeyRotationTest.php`
- **Pas de jeton dans le navigateur** : session par cookie `HttpOnly` + protection CSRF (Sanctum SPA).
- **Conservation limitée** (durées réglables par variables d'environnement : `RETENTION_*` dans
  `config/retention.php`, `SCANNER_DISMISSED_RETENTION_MONTHS` et `SCANNER_SCANS_RETENTION_MONTHS` dans
  `config/scanner.php`, `SECURITY_LOG_RETENTION_DAYS` dans `config/security.php`) : demandes clôturées supprimées 12 mois
  après leur clôture (`closed_at`) ; dossiers d'usagers sans demande en cours ni mandat encore conservé supprimés
  après 24 mois sans activité (un brouillon jamais envoyé ne les garde pas) ; mandats expirés ou révoqués supprimés 12 mois après, fichier compris ; comptes
  désactivés (agents et admins) ou d'agents sans connexion depuis 12 mois signalés aux admins, puis anonymisés 30 jours plus tard
  (accès Gmail révoqué chez Google, invitations et jetons de réinitialisation à leur adresse effacés, compte qui ne
  peut plus être réactivé ; leurs dossiers d'usagers passent sous la gestion des admins). Historique
  des recherches 12 mois après chaque recherche, résultats écartés 6 mois après la décision, journal de sécurité
  365 jours. **[testé]** `RetentionTest.php`, `LifecycleTest.php`, `ReadmeClaimsTest.php`, `ScannerTest.php`,
  `SecurityLogTest.php`, les contre-sondes `SondeContre7_*`
- **Pas de données personnelles dans les journaux.** La file d'attente ne stocke que des identifiants, sauf deux
  e-mails envoyés à une adresse sans compte ou avant connexion (invitation, réinitialisation du mot de passe) : leur
  adresse et leur lien sont chiffrés dans la file (`ShouldBeEncrypted`, clé `APP_KEY`). **[testé]** `QueuePayloadTest.php`
- **Accès et portabilité** : export JSON de toutes ses données (ce qui concerne un usager s'exporte avec son dossier) ;
  **effacement** du compte en cascade : profil, demandes, dossiers d'usagers et mandats (fichiers compris), sessions,
  jetons de réinitialisation et invitations reçues à son adresse. **[testé]** `LifecycleTest.php` et les sondes du juge 8 (`SondeJuge8_*`)

## Choix techniques

Les écarts au cahier des charges et leurs raisons : [docs/CHOIX-TECHNIQUES.md](docs/CHOIX-TECHNIQUES.md).

## Limites connues

- Le scanner ne voit que ce que le registre des entreprises et SearXNG indexent : un résultat absent ne prouve pas que
  les données ne sont publiées nulle part. Les homonymes restent possibles, d'où la confirmation manuelle.
- La vérification de l'effacement compare le texte de la page : une donnée affichée en image ou chargée en JavaScript
  n'est pas détectée. Une demande qui ne vise que des données introuvables dans un texte est marquée « vérification
  impossible » au lieu d'être validée.
- La connexion est limitée à six tentatives par minute par adresse IP et par adresse e-mail. Revers : quelqu'un qui
  connaît l'adresse d'un compte peut en bloquer la connexion tant qu'il continue (au plus une minute après son dernier
  essai) ; le compte n'est ni verrouillé ni modifié.
- Aucune installation de structure n'a encore tourné en vrai : envoi SMTP réel, délivrabilité et déploiement sur un
  vrai serveur restent à vérifier lors du premier pilote.
