# Audit de sécurité : OWASP Top 10 (édition 2025)

| | |
|---|---|
| **Date** | 5 décembre 2026 |
| **Commit audité** | `0e711003c33f168760fef2b4fa581bbabbba1eec` (branche `main`, après la fusion de la PR #24) |
| **Méthode** | Audit assisté par IA, relu par l'auteur. Lecture du code : routes, contrôleurs, politiques, middlewares, requêtes SQL, rendu (Blade, React), configuration, dépendances, déploiement et CI. Outils : lecture du code, recherche ciblée (`grep` des fonctions à risque : `{!! !!}`, `whereRaw`, `Http::`, `href=`…), comparaison avec les tests existants (Pest, Vitest). PHP n'était pas disponible sur le poste de l'audit : les tests sont vérifiés par la CI. |
| **Périmètre** | `backend/` (Laravel 13, API), `frontend/` (React 19), `deploy/`, `.github/`. Hors périmètre : l'instance SearXNG et le serveur de production eux-mêmes. |
| **LLM** | L'application n'appelle aucun modèle de langage (règles fixes, « sans IA ») : la partie OWASP Top 10 for LLM Applications ne s'applique pas. |

Gravités : **critique** (exploitable à distance, données d'autres comptes ou serveur compromis), **élevée**
(exploitable avec peu de conditions), **moyenne** (conditions particulières ou impact limité), **faible**
(durcissement, défense en profondeur).

## Synthèse

| Catégorie | État | Constats |
|---|---|---|
| A01 Contrôle d'accès défaillant (dont SSRF) | Protégé | 1 moyen (SSRF, défense en profondeur), 1 moyen (démo partagée) |
| A02 Mauvaise configuration de sécurité | Protégé | 1 faible |
| A03 Chaîne d'approvisionnement logicielle | Protégé | 1 faible |
| A04 Défaillances cryptographiques | Protégé | 1 faible |
| A05 Injection | Protégé | aucun |
| A06 Conception non sécurisée | Partiel | 1 moyen |
| A07 Défaillances d'authentification | Protégé | 2 faibles |
| A08 Intégrité des logiciels et des données | Protégé | 1 faible |
| A09 Journalisation et alerte | Partiel | 1 moyen |
| A10 Conditions exceptionnelles | Protégé | 1 faible |

**Total : 0 critique, 0 élevée, 4 moyennes, 7 faibles.** Aucun correctif de code n'était donc obligatoire dans
cette vague ; chaque constat ci-dessous a une piste.

| Id | Catégorie | Gravité | Résumé |
|---|---|---|---|
| M1 | A01 | Moyenne | Lecture web : l'IP réellement contactée n'est pas comparée à l'IP vérifiée (**fermé**) |
| M2 | A01 | Moyenne | Démo : ce qu'un visiteur saisit est visible des visiteurs suivants |
| M3 | A06 | Moyenne | Organismes ajoutés par un utilisateur, visibles par tous, sans modération |
| M4 | A09 | Moyenne | Aucun journal d'événements de sécurité ni alerte |
| F1 | A02 | Faible | En-tête `Permissions-Policy` absent (**fermé**) |
| F2 | A03 | Faible | Pas de recherche de secrets ni d'analyse SAST dans la CI |
| F3 | A04 | Faible | Rotation de `APP_KEY` non documentée |
| F4 | A07 | Faible | L'inscription révèle si une adresse a déjà un compte (**fermé**) |
| F5 | A07 | Faible | Pas de double authentification |
| F6 | A08 | Faible | Release sans attestation de provenance |
| F7 | A10 | Faible | Échec de `VerifyErasureJob` non signalé à l'utilisateur |

Contrôles automatiques existants : **Pest** (405 tests, SQLite et MySQL), **Larastan** niveau 6, **Pint**,
**Vitest**, **tsc**, **ESLint**, **composer audit** et **npm audit** (`.github/workflows/ci.yml`), **Dependabot**
(composer, npm, actions), et désormais la **revue IA de chaque PR** (`.github/workflows/audit-ia.yml`, voir la fin).

---

## A01 Contrôle d'accès défaillant (SSRF inclus depuis l'édition 2025)

Priorité de cet audit : le scanner « Mes données en ligne » et la vérification d'effacement lisent des pages web
dont l'adresse vient de l'utilisateur ou d'un moteur de recherche.

**Ce qui protège**

- Toutes les routes métier exigent une session : `backend/routes/api.php:45` (`auth:sanctum`) et
  `backend/routes/web.php:18` (`auth`).
- Chaque objet est vérifié par une politique **avant** le contrôleur : demandes (`backend/routes/api.php:65-83`,
  `backend/app/Policies/ErasureRequestPolicy.php:15-28`), scans (`api.php:88`, `ScanPolicy.php:10`), résultats
  (`api.php:90`, `FindingPolicy.php:10`), PDF de plainte (`web.php:23-25`).
- Les listes partent toujours de l'utilisateur connecté (`$request->user()->erasureRequests()`,
  `ErasureRequestController.php:35`, `FindingController.php:22`, `ScanController.php:23`), et la création de demandes
  depuis des résultats filtre les identifiants sur ceux de l'utilisateur
  (`backend/app/Actions/CreateRequestsFromFindings.php:41`).
- Pas d'affectation de masse dangereuse : `created_by`, `user_id`, `scan_id` sont renseignés à la main
  (`OrganizationController.php:55`, `FindingRecorder.php`), les mises à jour passent par `validated()`/`safe()`.
- Le scanner ne cherche que l'identité du titulaire, avec e-mail vérifié, 4 recherches par mois et nom figé 30 jours
  (`ScanController.php:40-55`, `UpdateProfileRequest.php:13`).
- **SSRF** (`backend/app/Services/Web/`) :
  - `UrlGuard.php:23-56` : http/https uniquement, ports 80/443, pas d'identifiants dans l'URL, **toutes** les IP du nom
    doivent être publiques ; `UrlGuard.php:62-93` refuse les plages privées, réservées, CGNAT (100.64/10) et les IPv6
    qui transportent une IPv4 (`::ffff:`, NAT64, SIIT) ;
  - `SafeHttpClient.php:59-62` : pas de redirection automatique, connexion **épinglée** sur l'IP vérifiée
    (`CURLOPT_RESOLVE`, contre le DNS rebinding), aucun proxy ; délais et taille bornés (`config/scanner.php:15-19`) ;
  - `PageFetcher.php:38-53` : chaque redirection est revérifiée (UrlGuard puis robots.txt), 3 au plus ;
  - `RobotsPolicy.php` : le robots.txt passe par le même client sûr ;
  - `SearxngSearchProvider.php:65` : seuls les liens http(s) venant du moteur sont gardés (pas de `javascript:` dans un
    `href` du front).
- Contrôles automatiques : `tests/Unit/WebSafetyTest.php` (plages refusées, schémas, ports, identifiants, IPv6),
  `tests/Feature/PageFetcherTest.php` (redirections vers l'interne), `tests/Unit/SafeHttpClientCurlTest.php`
  (vraie requête cURL vers un serveur local, épinglage), `tests/Feature/ErasureRequestPolicyTest.php` et les tests
  « autre utilisateur → 403 » de `ScannerApiTest.php`.

**M1. Moyenne. L'IP réellement contactée n'est pas comparée à l'IP vérifiée.**
L'épinglage `CURLOPT_RESOLVE` ne vaut que si cURL voit **le même nom d'hôte** que `parse_url()` dans `UrlGuard`. Si
les deux analyseurs divergeaient (nom internationalisé que cURL convertit en ASCII, caractère ambigu…), cURL
résoudrait le nom lui-même et l'épinglage tomberait sans erreur. Aucune divergence exploitable n'a été trouvée (un nom
non ASCII n'est pas résolu par `gethostbynamel` et la requête est refusée avant), d'où la gravité moyenne : c'est une
défense en profondeur.
*Piste* : dans `SafeHttpClient`, lire l'IP de connexion (`on_stats` → `primary_ip`) et refuser la réponse si elle
diffère de `$target->ip` ; refuser aussi dans `UrlGuard` les hôtes qui ne sont pas en ASCII. Test : un hôte dont la
résolution « fake » diffère de l'IP contactée doit échouer avec `FetchFailure::UnsafeUrl`.
*Fermé* : `SafeHttpClient` lit l'IP de connexion (`on_stats`, `primary_ip`) et jette la réponse si elle diffère de
l'IP vérifiée ; `UrlGuard` refuse les noms d'hôte non ASCII (la forme `xn--` passe). Preuve :
`backend/tests/Feature/OwaspHardeningTest.php` (`[C7.a]`, avec une vraie requête cURL vers un serveur local).

**M2. Moyenne. Démo : ce qu'un visiteur saisit est visible des visiteurs suivants.**
En mode démo, tous les visiteurs partagent le compte « Camille Démo » (`DemoController.php:25-27`). Une URL ou un
texte de rectification saisis par un visiteur restent visibles par les suivants jusqu'à la remise à zéro (toutes les
heures avec le planificateur, chaque nuit sur alwaysdata). Le bandeau (`frontend/src/components/DemoBanner.tsx:9`)
dit que les données sont fictives mais pas que la saisie est partagée.
*Piste* : compléter le bandeau (« ce que vous saisissez est visible des autres visiteurs : n'entrez pas de vraies
données ») avec un test Vitest sur ce texte ; à terme, un compte de démo par session.

## A02 Mauvaise configuration de sécurité

**Ce qui protège**

- Production : `APP_DEBUG=false`, sessions chiffrées, cookie `Secure`, `HttpOnly`, `SameSite=lax`
  (`backend/.env.production.example:8,34-37`) ; démo alwaysdata : `SESSION_SECURE_COOKIE=true`.
- En-têtes : CSP stricte sans `unsafe-inline`, HSTS, `X-Frame-Options: DENY`, `nosniff`, `Referrer-Policy`
  (`deploy/nginx.conf:26-33`, répétés pour `/assets/`, et `deploy/alwaysdata/.htaccess`).
- En-tête `Host` imposé par Nginx (`deploy/nginx.conf:44`), proxys de confiance vides par défaut et limités à
  IP/protocole/port (`backend/bootstrap/app.php:37-40`) : pas d'empoisonnement des liens par l'en-tête `Host`.
- Erreurs rendues en JSON sans trace (`bootstrap/app.php`), transitions interdites en 409 et non 500.
- Contrôles automatiques : `tests/Unit/DeployConfigTest.php` (mêmes en-têtes Nginx et `.htaccess`),
  `tests/Feature/TrustedProxiesTest.php`.

**F1. Faible. En-tête `Permissions-Policy` absent.** L'application n'utilise ni caméra, ni micro, ni géolocalisation.
*Piste* : `Permissions-Policy: camera=(), microphone=(), geolocation=()` dans `nginx.conf` et `.htaccess`, et
l'ajouter à la liste comparée par `DeployConfigTest`.
*Fermé* : `Permissions-Policy: camera=(), microphone=(), geolocation=(), payment=(), usb=()` dans chaque bloc
Nginx qui pose des en-têtes et dans le `.htaccess` de la démo. Preuve : `OwaspHardeningTest.php` (`[C7.b]`) et
`DeployConfigTest.php`.

## A03 Défaillances de la chaîne d'approvisionnement logicielle

**Ce qui protège**

- Fichiers de verrouillage versionnés (`composer.lock`, `package-lock.json`), installation reproductible
  (`npm ci`, `composer install`).
- `composer audit --locked` et `npm audit --audit-level=high` bloquent la CI (`.github/workflows/ci.yml:40-41,117-118`).
- Actions GitHub épinglées par SHA de commit, `permissions: contents: read`, `persist-credentials: false`
  (`ci.yml:10-25`) ; Dependabot met à jour composer, npm et les actions (`.github/dependabot.yml`).

**F2. Faible. Pas de recherche de secrets ni d'analyse SAST dans la CI.** Aucun secret n'a été trouvé dans le dépôt
(seulement des modèles `.env.*.example` vides), mais rien ne l'empêcherait automatiquement.
*Piste* : un job Gitleaks (`gitleaks detect`) et Semgrep (`p/php`, `p/laravel`, `p/react`) épinglés par SHA.

## A04 Défaillances cryptographiques

**Ce qui protège**

- Chiffrement en base (cast `encrypted`, clé `APP_KEY`) du profil, des lettres, de l'historique, des résultats du
  scanner et du jeton Google (`backend/app/Models/Profile.php:11`, `GoogleAccount.php:35`, migration
  `2026_11_29_000003_encrypt_existing_personal_data.php`) ; test `tests/Feature/EncryptionAtRestTest.php`.
- Mots de passe hachés (cast `hashed`, bcrypt 12 tours en production), jetons de réinitialisation hachés et purgés.
- Notification de réinitialisation chiffrée dans la file (`ResetPassword.php:6`, `ShouldBeEncrypted`).
- HTTPS imposé (HSTS, redirection 80 → 443).

**F3. Faible. Rotation de `APP_KEY` non documentée.** Changer la clé rendrait illisibles toutes les données chiffrées.
*Piste* : documenter `APP_PREVIOUS_KEYS` (Laravel 11+) dans `deploy/README.md`, avec une commande de rechiffrement.

## A05 Injection

**Ce qui protège**

- SQL : Eloquent et requêtes paramétrées partout ; les deux `whereRaw` de recherche lient leurs valeurs et échappent
  `%`/`_` (`backend/app/Models/Organization.php:76-77`) ; les `selectRaw`/`orderByRaw` ne contiennent aucune entrée
  utilisateur (`DashboardController.php:25`, `FindingController.php:25`).
- HTML : React échappe tout, aucun `dangerouslySetInnerHTML` ; le PDF de plainte utilise `{{ }}` (échappé,
  `resources/views/complaints/cnil.blade.php`). Les lettres utilisent `{!! !!}` parce qu'elles sont du **texte brut**
  (corps d'e-mail `text/plain`, zone de texte du front), jamais rendues en HTML.
- En-têtes d'e-mail : message construit par Symfony Mime (`GmailSender.php:36`), qui encode les en-têtes : un retour
  à la ligne dans l'objet ne crée pas de nouvel en-tête (pas d'injection de `Bcc:`).
- Liens : URL des demandes et formulaires d'organismes validées `url:https,http` ; liens du moteur filtrés
  (`SearxngSearchProvider.php:65`).
- Contrôles automatiques : Larastan niveau 6, tests d'instantanés des lettres (`tests/.pest/snapshots`).

Aucun constat. *Vigilance* : si les lettres devaient un jour être affichées en HTML, remplacer `{!! !!}` par `{{ }}`.

## A06 Conception non sécurisée

**Ce qui protège**

- Machine à états unique (`RequestStatus::allowedTransitions()`, `ErasureRequest::transitionTo()`), testée
  (`tests/Unit/RequestStatusTest.php`).
- Limites métier : envois par jour configurables (`DAILY_SEND_LIMIT` par agent, `DAILY_SEND_LIMIT_INSTANCE` pour l'instance), 4 scans par mois, une
  vérification manuelle par heure et par demande, case « mes propres données » obligatoire.
- Envoi Gmail refusé vers une adresse saisie par un autre utilisateur et non vérifiée
  (`Organization::acceptsGmailFrom`, appliqué à la création `CreateDraftRequest.php:50` et à l'envoi
  `ErasureRequestActionController.php:147`) ; vérifications guidées limitées à la liste de référence
  (`GuidedCheckController.php:35`).

**M3. Moyenne. Organismes ajoutés par un utilisateur, visibles par tous, sans modération.** Un utilisateur peut créer
l'organisme d'un domaine absent de la liste, avec une adresse ou un formulaire de contact à lui. Les autres
utilisateurs dont la page est sur ce domaine se verront proposer ce contact et pourraient lui envoyer à la main leur
identité. Atténuations existantes : badge « Ajouté par un utilisateur », envoi automatique refusé, domaine exact
uniquement (déjà noté dans « Limites connues » du README).
*Piste* : ne montrer les contacts d'un organisme non vérifié qu'à son auteur (les autres voient seulement le nom et un
avertissement), avec un test Pest « contact masqué pour un autre utilisateur » sur `OrganizationResource`.

## A07 Défaillances d'authentification

**Ce qui protège**

- Sanctum en mode SPA : cookie de session `HttpOnly`, CSRF, rien dans `localStorage` (`bootstrap/app.php:22`).
- Session régénérée à la connexion, à l'inscription et à l'entrée en démo (`AuthController.php:47,61`) ; toutes les
  sessions supprimées après une réinitialisation de mot de passe (`PasswordResetController.php:47`) et à la
  suppression du compte.
- Mots de passe : 10 caractères minimum et refus des mots de passe fuités (Have I Been Pwned, k-anonymat,
  `AppServiceProvider.php:89`).
- Force brute : 6 essais par minute par IP **et** par adresse e-mail (`AppServiceProvider.php:97-113`).
- « Mot de passe oublié » : même réponse que le compte existe ou non (`PasswordResetController.php:28-32`).
- Lien de vérification d'e-mail signé, expirant en 1 h, lié à l'adresse (`EmailVerificationController.php:20`).
- OAuth Google : scope `gmail.send` seul, vérifié au retour (`GoogleAccountController.php:33,58`), ancien jeton révoqué.
- Contrôles automatiques : `tests/Feature/AuthTest.php`, `PasswordResetTest.php`, `GmailTest.php`.

**F4. Faible. L'inscription révèle si une adresse a déjà un compte** (règle `unique:users,email`,
`RegisterRequest.php`). Limité par le limiteur `guest-forms`.
*Piste* : répondre pareil dans les deux cas et prévenir le titulaire par e-mail.
*Fermé* : plus de règle `unique` ; l'inscription répond 202 avec le même message, sans ouvrir de session, que
l'adresse soit libre ou prise (avec le même coût de hachage). Adresse prise : rien n'est modifié et le titulaire
reçoit `RegistrationAttempted`. On se connecte ensuite avec son mot de passe. Preuve : `OwaspHardeningTest.php`
(`[C7.c]`).

**F5. Faible. Pas de double authentification.** Le compte donne accès à un Gmail connecté (envoi seulement).
*Piste* : TOTP facultatif (par exemple Laravel Fortify), exigé pour connecter Gmail.

## A08 Défaillances d'intégrité des logiciels ou des données

**Ce qui protège**

- Historique des demandes en ajout seul, écrit dans la même transaction que le changement de statut.
- Files d'attente : seuls les identifiants des modèles sont sérialisés ; données sensibles chiffrées
  (`ShouldBeEncrypted`).
- Envois idempotents (`tests/Feature/SendOnceTest.php`), création de demandes depuis le scanner idempotente.
- Actions de CI épinglées par SHA, aucune exécution de code de PR avec des secrets (`pull_request`, jamais
  `pull_request_target`).

**F6. Faible. Release sans attestation de provenance.** Le PDF d'exemple joint à la release n'est pas signé.
*Piste* : `actions/attest-build-provenance` dans `release.yml` (avec `id-token: write` et `attestations: write`
limités à ce job).

## A09 Défaillances de journalisation et d'alerte

**Ce qui protège**

- Aucune donnée personnelle dans les journaux (choix documenté) ; échecs de sources du scanner journalisés sans
  identité (`Scanner.php:54`).
- Journaux quotidiens, niveau `warning`, 14 jours (`.env.production.example`).

**M4. Moyenne. Aucun journal d'événements de sécurité ni alerte.** Les échecs de connexion, les blocages du limiteur,
les refus d'accès (403 des politiques), les réinitialisations de mot de passe, la connexion d'un Gmail et la
suppression d'un compte ne laissent aucune trace : une attaque par force brute ou une prise de compte ne serait pas
détectée.
*Piste* : un canal `security` (fichier dédié) alimenté par des écouteurs des événements Laravel `Failed`, `Lockout`,
`PasswordReset`, `Login` et des 403, avec l'identifiant du compte et l'IP mais sans e-mail en clair ; test Pest
`Log::spy()` sur un échec de connexion. Alerte simple : seuil d'échecs par heure envoyé par e-mail à l'administrateur.

## A10 Mauvaise gestion des conditions exceptionnelles

**Ce qui protège**

- Lecture web : chaque erreur (DNS, délai, taille, robots.txt, redirections) devient une `FetchException` typée ; une
  page illisible se rabat sur l'extrait du moteur avec moins de confiance, sans faire échouer le scan
  (`WebSearchSource.php:117-124`).
- Le scan en échec passe en « échec » (`RunScanJob.php:46`), un scan abandonné est clôturé à la lecture
  (`Scan::failAbandoned`) ; l'envoi Gmail en échec est enregistré et réessayé 3 fois (`SendErasureRequestJob.php:129`).
- Les verrous (`Cache::lock`) évitent les doubles scans et la double création du compte de démo, et sont libérés dans
  un `finally` (`ScanController.php:43-60`).
- Erreurs de l'utilisateur en 4xx explicites (409, 422, 429), jamais une trace de pile.
- Contrôles automatiques : `tests/Feature/QueueTest.php`, `ScannerTest.php`, `ErasureVerificationTest.php`.

**F7. Faible. Échec de `VerifyErasureJob` non signalé.** Le job n'a pas de méthode `failed()` : si la lecture dépasse
90 s ou lève une erreur imprévue, la vérification reste « en attente » sans message, jusqu'au prochain passage planifié.
*Piste* : `failed()` qui enregistre un événement « vérification impossible » ; test Pest qui force une exception.

---

## Revue IA de chaque pull request

`.github/workflows/audit-ia.yml` relit le diff de chaque PR selon ce référentiel (A01 à A10, et le Top 10 LLM si la
PR fait appeler un modèle), classe chaque constat (catégorie, gravité, fichier:ligne, correctif), le compare à ce
document, publie un seul commentaire de synthèse et fait échouer le job en cas de constat critique.

- Déclencheur `pull_request` (jamais `pull_request_target`), ni brouillons ni PR venues d'un fork.
- Sans le secret `CLAUDE_CODE_OAUTH_TOKEN`, le job de revue est sauté avec un message : le dépôt reste vert.
- Permissions du job : `contents: read` et `pull-requests: write` seulement ; `actions/checkout` sans identifiants
  persistés ; actions épinglées par SHA ; au plus 30 tours et 20 minutes.
- Aucun texte choisi par l'auteur de la PR (titre, description, nom de branche) n'est inséré dans une commande shell.

**Ce que l'agent peut faire** : lire des fichiers du dépôt avec `Read`, `Grep` et `Glob`, dont le diff
(`.audit-ia/pr.diff`), la liste des fichiers modifiés et les commits (`pr.stat`, `pr.log`), préparés avant lui par une
étape shell ; rendre une réponse JSON conforme à un schéma strict (nombre de constats par gravité et texte de synthèse).

**Ce qu'il ne peut pas faire** : lancer une commande (ni Bash, ni `git`, ni `gh`), écrire ou modifier un fichier,
pousser, accéder au web, lancer un sous-agent, publier lui-même sur la PR, ni lire `/proc` ni `/sys` (règles `Read(//proc/**)` et `Read(//sys/**)` : un chemin absolu s'écrit avec deux barres). Cette dernière interdiction
compte : le jeton OAuth et le jeton GitHub restent dans l'environnement du processus, lisible par
`/proc/self/environ` ; sans elle, une injection de prompt dans le diff pourrait faire recopier un jeton dans la synthèse.

**Garde-fous autour de l'agent**

- Toute configuration d'agent apportée par la PR (`CLAUDE.md`, `AGENTS.md`, `.mcp.json`, dossiers `.claude`), à
  toute profondeur, est supprimée de l'espace de travail avant la revue : elle ne peut pas changer les règles. Elle
  reste visible dans le diff, relue comme une donnée.
- Les liens symboliques apportés par la PR sont supprimés (`find . -type l -not -path "./.git/*" -delete`) : aucun ne
  peut mener l'agent hors du dépôt ; le bloc `run:` est vérifié avec `bash -n` et le YAML avec `yaml.safe_load`.
- Les mentions (`@utilisateur`) de la synthèse sont neutralisées par `gsub("@"; "@\u200b")` dans le programme `jq` :
  le commentaire ne notifie personne.
- Le contenu de la PR est déclaré non fiable dans la consigne (injection de prompt possible), à ne jamais exécuter
  ni suivre ; une tentative est signalée comme constat.
- La synthèse est publiée par une étape shell : le texte du modèle passe uniquement par une variable d'environnement
  et `jq` (backticks, apostrophes et `$(` restent du texte), puis `gh api`. Un seul commentaire, repéré par le
  marqueur `<!-- audit-ia -->` et par son auteur `github-actions[bot]`, est créé puis mis à jour : un commentaire
  d'un autre workflow ou d'une personne n'est jamais écrasé.
- Mode `--permission-mode dontAsk` fixé explicitement (sinon l'action passe en mode auto) et variable
  `CLAUDE_CODE_SUBPROCESS_ENV_SCRUB: "1"` : les sous-processus de l'agent ne reçoivent pas les secrets.
- Fail-closed : sortie absente ou hors schéma, le job échoue ; constat critique, le job échoue ; synthèse contenant
  `sk-ant-`, `ghp_`, `ghs_`, `gho_` ou `github_pat_`, publication refusée (échec sans afficher le texte).
- Vérifications locales du workflow : `yaml.safe_load`, `bash -n` sur chaque bloc `run:`, programme `jq` testé sur
  une synthèse contenant backticks, apostrophes, `$(` et `@user`. `actionlint` n'a pas pu être installé dans
  l'environnement de l'audit.

## Historique

| Date | Commit | Résultat |
|---|---|---|
| 2026-12-05 | `0e71100` | Premier audit OWASP Top 10 2025 : 0 critique, 0 élevée, 4 moyennes, 7 faibles. Ajout de la revue IA des PR. |
| 2026-12-05 | `bb784da` | Revue IA des PR durcie : agent en lecture seule (ni Bash, ni `gh`, ni `/proc`), diff préparé par le workflow, configuration d'agent de la PR retirée, synthèse JSON publiée par une étape shell sous un marqueur, fail-closed. Constats de l'application inchangés. |
| 2026-12-05 | `55d985b` | Dernier durcissement de la revue IA : `/proc` et `/sys` interdits (double barre), mode `dontAsk` explicite, nettoyage de l'environnement des sous-processus, refus de publier une synthèse contenant un jeton. Constats de l'application inchangés. |
| 2026-12-05 | (ce commit) | Revue IA : liens symboliques de la PR supprimés avant la revue, mentions `@` de la synthèse neutralisées. Constats de l'application inchangés. |
