# Grille de commercialisation — Efface-moi

Grille figée le 10/12/2026. Elle ne se modifie pas pendant la boucle : un critère trop dur reste dur.
Seul l'utilisateur peut la changer, et chaque changement se date en bas du fichier.
Audit de départ : [AUDIT.md](AUDIT.md) (constats B1 à B10, I1 à I13, M1 à M6).

## Cible

- **Forme de vente** : une **instance par structure** (association de consommateurs, clinique juridique, cabinet),
  hébergée par le vendeur, en marque blanche, vendue sur contrat et facture. Pas de SaaS grand public, pas de
  paiement en ligne : la facturation reste hors application (action T1).
- **Utilisateurs** : les **agents** de la structure (juristes, bénévoles) et un ou plusieurs **administrateurs**.
  Ils gèrent les dossiers des **usagers** de la structure, **par mandat**. Inscription publique fermée en mode
  structure ; le mode particulier actuel reste possible mais n'est pas la cible.
- **Fonction indispensable** : le **mode mandataire** (rôles, dossiers d'usagers, mandat, modération de l'annuaire).
  Hors cible : Stripe, catalogue de courtiers de données, envoi en lot.
- **Envoi** : par le **SMTP de l'instance**, depuis l'adresse de la structure. Gmail reste une option, non vérifiée
  par Google, et la documentation le dit.
- **Hébergement** : **alwaysdata** (France).
- **Budget de développement** : **0 €**. Tout fournisseur (SMTP, recherche, stockage de sauvegardes) se teste contre un
  faux qui respecte la même interface. Aucun compte créé, aucun achat.
- **Licence** : MIT conservée ; la valeur vendue est l'instance hébergée, son exploitation et son accompagnement.
- **Cloisonnement** (fixé, non configurable) : un agent ne voit que les dossiers d'usagers qu'il a créés ou qui lui
  sont attribués ; un admin voit tous les dossiers de l'instance.
- **Hors cible** : double authentification, page d'accueil publique, plusieurs langues.

## Deux notes

- **Note code, sur 100** : la somme des critères ci-dessous, moins les pénalités. La boucle peut l'atteindre seule.
- **Note vendable** : la note code, plafonnée tant que les actions de l'utilisateur (section T) ne sont pas faites.
  Voir « Plafond vendable ».

## Règles de notation

1. Chaque critère vaut **0**, **la moitié** ou **tous ses points**. Pas d'autre valeur.
2. Tous les points exigent la **preuve** indiquée, exécutée sur le commit noté, sortie à l'appui. Sans preuve
   exécutée, le critère vaut 0, même si le code semble correct.
3. **Sous-clauses** : chaque « Exigé » se découpe en sous-clauses, une par élément séparé par « ; », nommées dans
   l'ordre `a`, `b`, `c`… (A1.a, A1.b…). Une sous-clause est prouvée par au moins un test vert de son groupe
   (`->group('A1.b')`, ou `[A1.b]` dans le nom d'un test Vitest). Tous les points : toutes les sous-clauses prouvées ;
   la moitié : au moins la moitié ; sinon 0. Une sous-clause dont la preuve est « relu par le juge » est notée par le
   juge seul.
4. **Régression** : si un check du mode rapide de `scripts/grille.py` est rouge (Pest, Pint, Larastan, Vitest, tsc,
   ESLint, build, audits de dépendances), ou si un job de CI cité comme preuve est rouge sur le commit noté, la note
   code du passage vaut 0.
5. **Faille prouvée** : chaque sonde du juge qui réussit (lecture du dossier d'un autre agent, envoi sans mandat,
   donnée personnelle journalisée, route ouverte, lettre fausse, etc.) retire **5 points** tant qu'elle n'est pas
   corrigée et transformée en test. Une sonde s'écrit comme un test Pest qui affirme le comportement sûr : vert =
   tenue, échec d'assertion = faille, erreur d'exécution = sonde invalide, renvoyée au juge, sans effet sur la note.
6. **Affirmation fausse** : chaque phrase du README, de `SECURITY.md` ou de `docs/` contredite par le code ou par une
   mesure **exécutée** retire **2 points**. Le soupçon seul du juge ne retire rien : il déclenche une mesure.
7. Le juge ne voit ni la note précédente ni l'avis de l'auteur. Il reçoit un export propre (`git archive` de `main`),
   cette grille, `reports/grille.json` et le texte des sondes déjà tenues.
8. **Note retenue par critère** : toujours le **minimum** entre `scripts/grille.py` et le juge. Pour les sous-clauses
   notées par le juge seul, le script vérifie seulement les préconditions mécaniques (fichiers présents, liens
   valides) : s'il les valide, la note du juge est retenue ; sinon 0. Chaque désaccord est écrit dans le journal.
9. **Tests creux** : un test rattaché à un critère ne compte que si le juge confirme qu'il vérifie l'« Exigé ». Un test
   trivial vaut 0 pour sa sous-clause et retire **2 points**. Un test sauté (`skip`, `todo`) ou sans assertion ne
   compte jamais : Pest le signale dans le JUnit, Vitest tourne avec `expect.requireAssertions: true`.
10. La note code ne descend pas sous 0.

Rattachement des preuves : `scripts/grille.py` tient la **liste fermée** des fichiers de test, groupes et commandes
acceptés par sous-clause : un test hors de cette liste ne rapporte rien. Le filtre Vitest échappe les crochets
(`-t "\[A7\.a\]"`) et le script vérifie dans le JUnit que chaque test retenu contient le libellé exact.

**Verrou du script** : après sa relecture neuve au premier tour, l'empreinte SHA-256 de `scripts/grille.py` est écrite
une fois dans l'historique en bas de ce fichier, et une étape d'un job de CI exigé compare `sha256sum` à cette valeur.
Toute modification ultérieure du script exige une demande de l'utilisateur, datée ici.

## A. Produit (35 points)

| ID | Critère | Pts | Exigé | Preuve |
|---|---|---|---|---|
| A1 | Équipe et rôles | 5 | Rôles `admin` et `agent` ; l'admin invite, désactive et réactive un agent (lien d'invitation à usage unique, expirant) ; un agent désactivé perd sa session et ses accès au prochain appel ; inscription publique fermée quand `APP_MODE=structure` ; au moins un admin actif toujours (le dernier admin ne peut pas se rétrograder ni se désactiver) | Tests Pest `->group('A1')`, **à créer** |
| A2 | Dossiers d'usagers et mandat | 7 | En `APP_MODE=structure` : un dossier d'usager distinct du profil de l'agent (identité, coordonnées chiffrées) ; **aucun envoi** sans mandat valide (fichier PDF téléversé, chiffré au repos, date de signature, date de fin) ; mandat expiré ou révoqué = envoi refusé ; la lettre indique « agissant au nom de … en vertu d'un mandat » et joint ou mentionne le mandat ; le scanner ne cherche que l'identité d'un usager qui a un mandat valide ; export et effacement d'un usager (ses demandes, son mandat, son historique) | Tests Pest `->group('A2')`, **à créer** ; test qui tente un envoi sans mandat, avec mandat expiré, avec mandat révoqué |
| A3 | Envoi par le SMTP de l'instance | 4 | Implémentation `SmtpSender` de `MailSender` ; `From` = adresse de la structure, `Reply-To` configurable, copie optionnelle à l'agent ; `Message-ID` conservé dans l'historique ; erreur SMTP = nouvel essai puis statut visible « envoi échoué », jamais silencieux ; canal choisi par configuration, Gmail optionnel ; quota d'envoi quotidien configurable par instance (remplace `DAILY_GMAIL_LIMIT` codé en dur) | Tests Pest `->group('A3')` avec transport `array` et transport en échec, **à créer** |
| A4 | Annuaire modéré et contacts vérifiés | 6 | Seul un admin valide un contact (e-mail ou formulaire DPO, URL de la source, date de vérification) ; un contact saisi par un agent reste « en attente » et n'est pas montré aux autres agents ; envoi automatique **seulement** vers un contact vérifié ; contact vérifié depuis plus de 12 mois signalé « à revérifier » ; commande `organizations:import` d'un CSV de contacts vérifiés (rejette les lignes sans source ni date) ; aucun contact inventé dans le seeder | Tests Pest `->group('A4')`, **à créer** ; `OrganizationTest.php` existe et ne couvre pas la modération |
| A5 | Lettres juridiquement exactes | 6 | Le retrait du consentement (17.1.b) n'est proposé que si l'agent déclare que le traitement repose sur le consentement, jamais déduit de « a un compte » ; l'opposition art. 21 n'est mise que pour les bases 6.1.e ou 6.1.f déclarées, ou pour la prospection (21.2, sans condition) ; aucune affirmation « il n'existe pas d'autre fondement » sans base déclarée ; bloc « demande de pièce d'identité » (art. 12.6) disponible ; une fiche `docs/juridique/lettres.md` justifie chaque fondement par l'article cité | Tests Pest `->group('A5')` sur chaque combinaison (`LegalAdvisorTest.php` existe, à étendre) ; mutations sur `LegalAdvisor` (voir E3) |
| A6 | Délai compté depuis la réception | 3 | Date de réception distincte de la date d'envoi : égale à l'envoi pour un e-mail ou un formulaire, saisie (accusé de réception) pour un courrier ; échéance et « délai dépassé » calculés depuis la réception ; tant qu'un courrier n'a pas de date de réception, pas de « délai dépassé » mais un rappel à l'agent | Tests Pest `->group('A6')` avec horloge figée (`DeadlineCalculatorTest.php` existe, à étendre) |
| A7 | Tableau de bord de la structure | 4 | Vue admin : dossiers par agent, délais dépassés, mandats qui expirent sous 30 jours, contacts à revérifier ; export CSV de l'activité (sans donnée personnelle des usagers au-delà de l'identifiant de dossier) pour un rapport d'activité ; pages agent et admin sans violation `axe` (règles WCAG 2.1 A et AA disponibles sous jsdom, contraste exclu) | Tests Pest `->group('A7')` ; tests Vitest `[A7]` avec `axe`, **à créer** |

## B. Fiabilité métier (14 points)

| ID | Critère | Pts | Exigé | Preuve |
|---|---|---|---|---|
| B1 | Files séparées | 3 | Files `mail`, `scans` et `default` ; e-mails de compte et envois sur `mail` ; scans planifiés étalés (pas tous au même instant) ; fichiers de service ou tâches alwaysdata pour 2 workers documentés | Tests Pest `->group('B1')` (`Queue::assertPushedOn`), **à créer** ; `QueueTest.php` existe |
| B2 | Erreurs des fournisseurs | 3 | Gmail 403 `rateLimitExceeded` ou `userRateLimitExceeded` = nouvel essai, pas révocation ; 401 ou `invalid_grant` = révocation ; SMTP refusé (5xx) = échec définitif visible, SMTP temporaire (4xx) = nouvel essai ; source du scanner en échec 3 fois de suite = alerte admin | Tests Pest `->group('B2')` avec `Http::fake` et transport en échec, **à créer** |
| B3 | Transitions atomiques | 2 | Transition de statut, événement d'historique et mise en file de la notification dans la même transaction (`afterCommit`) ; une notification en échec ne laisse pas une demande « délai dépassé » sans trace pour l'agent | Tests Pest `->group('B3')`, **à créer** |
| B4 | Banc de lettres rejouable | 3 | Fichiers de référence pour chaque type de droit × fondements × canal × mandat (au moins 20 lettres) dans `backend/tests/Fixtures/lettres/` ; un test compare la sortie exacte ; une commande les régénère et la CI échoue si un fichier change sans être commité | Test Pest `->group('B4')` et commande, **à créer** ; `LetterGeneratorTest.php` existe |
| B5 | Conservation exacte | 3 | Colonne `closed_at` ; purge des demandes 12 mois après `closed_at` (pas `updated_at`) ; purge configurable des usagers sans demande ouverte ni mandat valide ; purge des mandats expirés depuis la durée configurée ; comptes d'agents désactivés ou sans connexion depuis une durée configurée signalés à l'admin, puis anonymisés | Tests Pest `->group('B5')` avec horloge figée, **à créer** |

## C. Sécurité et données personnelles (22 points)

| ID | Critère | Pts | Exigé | Preuve |
|---|---|---|---|---|
| C1 | Aucune route ouverte par erreur | 4 | Un test parcourt **toutes** les routes (`Route::getRoutes()`) et exige pour chacune : `auth:sanctum` + e-mail vérifié + agent actif, ou une liste blanche écrite dans le test (connexion, invitation, démo…) ; toute route d'administration (préfixe `/api/admin`, noms `admin.*`) porte le middleware `role:admin` ; une route ajoutée sans protection fait échouer le test | Test Pest `->group('C1')`, **à créer** |
| C2 | Matrice d'accès | 4 | Pour chaque ressource (dossier d'usager, mandat, demande, résultat de scan, organisme en attente, journal) et chaque acteur (admin, agent auteur, autre agent, agent désactivé, invité) : le code HTTP attendu est vérifié ; le cloisonnement de la « Cible » est vérifié (un agent ne voit ni ne modifie le dossier d'un autre agent) | Tests Pest `->group('C2')` par jeu de données, **à créer** ; `ErasureRequestPolicyTest.php` existe (partiel) |
| C3 | Journal de sécurité | 4 | Événements journalisés : connexion réussie et échouée, blocage par limiteur, refus 403, invitation, changement de rôle, désactivation, téléversement et consultation d'un mandat, export, suppression ; jamais d'e-mail ni de nom en clair (identifiant ou empreinte) ; consultation et export par l'admin ; purge après une durée configurée | Tests Pest `->group('C3')`, **à créer** ; un test cherche les données personnelles du scénario dans les journaux et la table |
| C4 | Documents légaux de l'instance | 3 | Identité de la structure en configuration (nom, adresse, contact, DPO) ; pages mentions légales et politique de confidentialité générées depuis cette configuration, avec base légale par traitement, destinataires et sous-traitants (hébergeur, SMTP, moteurs du scanner) et transferts hors UE ; démarrage refusé en production si l'identité manque ; modèles `docs/legal/` : registre des traitements, contrat de sous-traitance (art. 28) entre vendeur et structure, trame d'AIPD, modèle de mandat | Tests Pest `->group('C4')` et Vitest `[C4]`, **à créer** ; fichiers `docs/legal/` relus par le juge |
| C5 | Chiffrement complet et rotation de clé | 3 | URL des demandes et des résultats chiffrées (empreinte gardée pour la recherche) ; mandats chiffrés au repos ; rotation de clé par `APP_PREVIOUS_KEYS` avec une commande qui rechiffre et un test qui lit les données après rotation | Tests Pest `->group('C5')` ; `EncryptionAtRestTest.php` existe, à étendre |
| C6 | Chaîne de dépendances et secrets | 2 | `composer audit` et `npm audit --audit-level=high` verts ; recherche de secrets (Gitleaks ou équivalent) dans la CI, sur tout l'historique | Jobs de CI ; Gitleaks **à créer** |
| C7 | Durcissements OWASP ouverts | 2 | Constat OWASP-M1 de `docs/OWASP.md` fermé (IP réellement contactée comparée à l'IP vérifiée) ; OWASP-F1 fermé (`Permissions-Policy`) ; OWASP-F4 fermé (pas d'énumération de comptes) ; chacun prouvé par un test | Tests Pest `->group('C7')`, **à créer** ; `DeployConfigTest.php` existe |

## D. Exploitation (19 points)

| ID | Critère | Pts | Exigé | Preuve |
|---|---|---|---|---|
| D1 | Supervision | 4 | `/up` renvoie 503 si la base est inaccessible, si le planificateur n'a pas battu depuis 5 min ou si un worker n'a pas battu depuis 5 min ; `Queue::failing` et une source du scanner en panne alertent l'admin (e-mail, et webhook optionnel) ; compteurs exposés à l'admin (envois, échecs, file en attente) | Tests Pest `->group('D1')` avec horloge figée, **à créer** |
| D2 | Sauvegarde et restauration | 4 | Commande `backup:run` (dump de la base, chiffré, rotation des anciens) et `backup:restore` ; la clé `APP_KEY` est rappelée et jamais écrite dans le dump ; job de CI : données créées, sauvegarde, base vidée, restauration, lecture d'une colonne chiffrée | Étape d'un job de CI exigé, **à créer** ; tests Pest `->group('D2')` |
| D3 | Déploiement de production avec retour arrière | 4 | Script de déploiement par dossiers de version et lien symbolique (`releases/`, `current`) pour alwaysdata ; migrations avant bascule ; échec = l'ancienne version reste servie ; commande de retour arrière ; distinct du déploiement de la démo | Test bash, étape d'un job de CI exigé, qui déploie 2 versions dans un dossier temporaire, simule un échec et un retour arrière, **à créer** ; le vrai déploiement dépend de T3 |
| D4 | Installation d'une structure | 3 | `php artisan structure:install` : identité, premier admin, réglages SMTP ; validation de la configuration au démarrage en production (identité, `APP_URL`, SMTP, `APP_MODE`) avec un message clair par manque ; `structure:check` qui envoie un e-mail de test au transport configuré | Tests Pest `->group('D4')` sur un environnement fourni par le test (jamais le vrai `.env`), **à créer** |
| D5 | Migrations sur base existante | 2 | Toutes les migrations postérieures au commit `21fd343` passent `migrate:rollback` puis `migrate` sur MySQL avec données ; une base au schéma de `21fd343`, remplie de données, monte jusqu'à `HEAD` sans perte (comptes, demandes et colonnes chiffrées relus) | Étape d'un job de CI exigé (MySQL 8.4), **à créer** ; `backend/tests/migration-reversible.sh` existe mais ne couvre que les 2 migrations de chiffrement |
| D6 | Tenue en charge | 2 | 20 agents et 5 000 demandes : `requests:check-deadlines` traite par lots (`chunkById`) avec un nombre de requêtes SQL borné indépendant du nombre de demandes ; pages de liste et tableau de bord à nombre de requêtes SQL borné (pas de N+1) | Tests Pest `->group('D6')` avec compteur `DB::listen`, **à créer** |

## E. Qualité et vérité (10 points)

| ID | Critère | Pts | Exigé | Preuve |
|---|---|---|---|---|
| E1 | Documentation exacte | 4 | Aucun nombre de tests écrit à la main dans le README (ou vérifié par un script en CI) ; le README décrit la cible « instance par structure » et le mode mandataire, avec pour chaque affirmation son mode de preuve (testé, simulé, réel) ; Gmail présenté comme option non vérifiée par Google ; le juge vérifie 10 affirmations tirées au hasard, la boucle mesure celles qu'il conteste | Rapport du juge et mesures |
| E2 | Kit pilote | 3 | `docs/pilote/` : guide d'installation pour le vendeur, fiche d'une page pour l'agent, modèle de mandat, protocole de 4 semaines avec indicateurs (dossiers ouverts, envois, réponses, délais dépassés, plaintes), trame d'offre (prix, ce qui est inclus, réversibilité des données) | Fichiers relus par le juge |
| E3 | Rigueur | 3 | Couverture backend mesurée en CI (pcov) ≥ 85 % des lignes, frontend ≥ 70 % ; mutations Pest (`--mutate`) sur `LegalAdvisor`, `DeadlineCalculator`, les politiques d'accès et la garde SSRF, score ≥ 80 % ; seuils écrits dans la CI et jamais baissés | Étapes de couverture (pcov) et de mutations dans les jobs de CI exigés, **à créer** ; seuils lus par `scripts/grille.py`, qui vérifie aussi que la CI n'utilise pas de seuil inférieur |

## T. Actions de l'utilisateur (hors note code)

| ID | Action | Débloque |
|---|---|---|
| T1 | Statut pour facturer (micro-entreprise), conditions générales de vente pour les structures, assurance responsabilité civile professionnelle | Encaisser |
| T2 | Avis d'un juriste ou d'un avocat : frontière entre modèle de lettre et consultation juridique (loi du 31/12/1971) dans le cadre d'une structure mandataire ; relecture des lettres (`docs/juridique/lettres.md`) et des modèles `docs/legal/` | Vente |
| T3 | Instance de production sur alwaysdata avec domaine, SMTP réel avec SPF, DKIM et DMARC, sonde externe sur `/up`, sauvegardes copiées hors du serveur ; premier envoi réel de bout en bout (lettre reçue, réponse enregistrée) | Installation réelle |
| T4 | Au moins 30 contacts d'organismes vérifiés à la main (ou par la structure pilote) et importés par `organizations:import` | Envoi automatique réel (constat B1 de l'audit) |
| T5 | Une structure pilote, et 4 semaines de test selon le protocole E2 | Preuve d'usage |

## Plafond vendable

- T3 manquant : note vendable plafonnée à 70.
- T2 manquant : plafonnée à 75.
- T4 manquant : plafonnée à 80.
- T5 manquant : plafonnée à 85.
- T1 manquant : plafonnée à 89.

Le produit est **commercialisable** quand la note vendable atteint **90** : note code ≥ 90 et T1 à T5 faits.

## Couverture de l'audit

| Constat | Couvert par |
|---|---|
| B1, B2 contacts et envoi | A4, T4 |
| B3 vérification Google | Cible (SMTP, Gmail optionnel), E1 |
| B4 facturation, quota codé en dur | Cible (hors application), T1 ; A3 (quota configurable) |
| B5 documents légaux | C4, T2 |
| B6 consultation juridique | T2, T1 (assurance) |
| B7 lettres inexactes | A5, B4, T2 |
| B8 délai | A6 |
| B9 supervision | D1, T3 (sonde externe) |
| B10 file unique | B1 |
| I1 journal | C3 |
| I2 Gmail 403 | B2 |
| I3 sauvegardes, clé | D2, C5, T3 |
| I4 déploiement | D3 |
| I5 annuaire | A4 |
| I6 identité, mandat | A2 |
| I7 multi-tenant | Cible (une instance par structure) |
| I8 courtiers, envoi en lot | Cible (hors cible) |
| I9 e-mails transactionnels | A3, T3 |
| I10 services gratuits du scanner | B2 (alerte), D1 |
| I11 accueil, accessibilité | A7 (`axe`) ; accueil public hors cible (instance privée) |
| I12 couverture, mutations | E3 |
| I13 licence | Cible |
| M1 URL en clair | C5 |
| M2 purge | B5 |
| M3 OWASP | C7 (OWASP-M1, F1, F4), C6 (Gitleaks) ; double authentification hors cible |
| M4 comptes inactifs | B5 (comptes d'agents) |
| M5 transaction | B3 |
| M6 pièce d'identité | A5 |

## Historique des changements de la grille

- 10/12/2026 : création, puis relecture par un agent neuf. Ajouts : sous-clauses (règle 3), sondes en tests Pest,
  verrou du script, note du juge seule pour les sous-clauses relues, plancher 0, cloisonnement et hors cible fixés,
  preuves en étapes des jobs exigés, D5 et D6 précisés, quota d'envoi (A3), comptes d'agents inactifs (B5).
- 10/12/2026 : script de notation relu par un agent neuf (15 écarts corrigés), vérifié par 4 sondes, puis figé.
  Empreinte de `scripts/grille.py` : `9dbcd75d186a05eaeec77d378d1d56d61c868e6ded53f0cfbd94d2911b80ddb6`
