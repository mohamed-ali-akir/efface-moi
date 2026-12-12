# Audit de commercialisation — Efface-moi

Audit du 10/12/2026, commit `21fd343`. Trois relectures indépendantes en lecture seule (sécurité et conformité,
fiabilité et exploitation, produit et vérité de la documentation), puis revérification des constats clés dans le code.

Mesures exécutées le 10/12/2026 : Pest **442 tests verts** (via Herd), Vitest **146 tests verts** (22 fichiers).

> **Suivi au 12/12/2026.** Corrigés depuis cet audit, avec leurs tests : B8 (délai compté depuis la
> réception, `tests/Feature/DeadlineReceptionTest.php`), B9 (pouls du worker et du cron, alerte admin,
> `Services/Monitoring/`, `tests/Feature/MonitoringTest.php`), I1 (journal de sécurité,
> `Services/SecurityLog.php`, `tests/Feature/SecurityLogTest.php`), I3 (sauvegarde chiffrée et restauration
> outillées, `Services/Backup/`, `tests/Feature/BackupTest.php`). Les autres constats ci-dessous restent à
> relire avant d'en déduire l'état actuel du produit.

## Verdict

Le cœur métier est solide et bien testé : machine à états, chiffrement en base, isolation entre comptes, garde SSRF,
idempotence des jobs, mode démo. **Le produit n'est pas vendable en l'état.** Les blocages sont surtout hors code
(Google, juriste, statut, contacts vérifiés), puis l'exploitation (file unique, aucune alerte, sauvegardes non
outillées) et l'absence de facturation.

## Bloquants

| ID | Constat | Preuve dans le code | Nature |
|---|---|---|---|
| B1 | **0 contact d'organisme vérifié** : 33 organismes, aucun `privacy_email`, `privacy_form_url` ni `verified` | `backend/database/seeders/OrganizationSeeder.php:13-16, 28-69` ; `docs/contacts-a-verifier.md:3` | Humain (vérification) + code (outil de vérification) |
| B2 | **L'envoi Gmail ne marche sur aucun organisme du catalogue**, seulement sur ceux qu'un utilisateur crée | `Organization.php:92-99` ; `LegalAdvisor.php:86` ; `ErasureRequestActionController.php:145` | Conséquence de B1 |
| B3 | **Application OAuth Google non vérifiée** : plafond de 100 utilisateurs, écran « application non validée » | `docs/CONFIGURATION.md:15-20` ; `GoogleAccountController.php:22,33` | Humain |
| B4 | **Aucune facturation** ni notion d'offre ; quotas codés en dur | aucun Stripe/Cashier dans `composer.json` ; `ErasureRequestActionController.php:31` (`DAILY_GMAIL_LIMIT = 10`) ; `config/scanner.php:39` | Code + humain (statut, TVA) |
| B5 | **Ni mentions légales, ni CGU/CGV, ni acceptation à l'inscription** ; politique de confidentialité sans responsable de traitement, bases légales, sous-traitants, transferts hors UE | `frontend/src/App.tsx:35-61` ; `RegisterRequest.php:13-18` ; `frontend/src/pages/PrivacyPage.tsx` | Juriste + code |
| B6 | **Risque de consultation juridique** (loi du 31/12/1971) : le service choisit les fondements selon la situation | `LegalAdvisor.php:11-46` ; `LegalDisclaimer.tsx` | Juriste + statut + assurance RC pro |
| B7 | **Lettres juridiquement inexactes** : « retrait du consentement… il n'existe pas d'autre fondement » ajouté dès qu'il y a un compte (souvent base contractuelle 6.1.b) ; opposition art. 21 mise d'office (ne vaut que pour 6.1.e et f) | `LegalAdvisor.php:39-45` ; `Enums/LegalGround.php:36-37` | Code + relecture juriste |
| B8 | **Délai calculé depuis l'envoi**, alors que la lettre dit « à compter de la réception » : courrier postal marqué « délai dépassé » trop tôt | `Services/DeadlineCalculator.php:22,27` ; `resources/views/letters/blocks/deadline.blade.php:2` | Code |
| B9 | **Aucune supervision** : si le worker ou le cron tombe, rien ne prévient ; `/up` ne vérifie ni l'un ni l'autre | `bootstrap/app.php:17` ; aucun `Queue::failing` | Code + humain (sonde externe) |
| B10 | **Une seule file pour tout** : les scans planifiés de 10 h (jusqu'à 600 s chacun) retardent e-mails de vérification, mots de passe oubliés et envois | aucun `onQueue` dans `app/` ; `RunScanJob.php:26` ; `RunScheduledScansCommand.php:69-82` ; `deploy/rgpd-queue.service:21` | Code |

## Importants

| ID | Constat | Preuve | Nature |
|---|---|---|---|
| I1 | Aucun journal de sécurité (échecs de connexion, 403, connexion Gmail, suppression de compte) : violation indétectable, notification 72 h impossible | seul `Log::` : `Services/Scanner/Scanner.php:54` ; `docs/OWASP.md` M4 ouvert | Code |
| I2 | Tout 403 Gmail traité comme une révocation : un quota dépassé (`rateLimitExceeded`) déconnecte le compte Google | `Services/Mail/GmailSender.php:50` ; `Jobs/SendErasureRequestJob.php:146-150` | Code |
| I3 | Sauvegarde et restauration décrites, non outillées ni testées ; perte d'`APP_KEY` = données illisibles ; pas de rotation (`APP_PREVIOUS_KEYS`) | `deploy/README.md:138-141` | Code + humain |
| I4 | Déploiement de production manuel, sans retour arrière ; reste en maintenance si échec | `deploy/deploy.sh:52-55` | Code |
| I5 | Annuaire partagé sans modération ni rôle administrateur ; contact saisi par un autre utilisateur visible de tous | `Http/Resources/OrganizationResource.php:21-23` ; aucun rôle dans `app/` | Code |
| I6 | Identité déclarative : on peut scanner ou écrire pour un tiers ; AIPD probable ; pas de mode mandataire (cabinet, association) | `StoreErasureRequestRequest.php:36` | Code + juriste |
| I7 | Pas de multi-tenant : une instance par client obligatoire | `OrganizationController.php:21` | Choix de vente |
| I8 | Aucun courtier de données (data broker) dans le catalogue ; envoi demande par demande, 10 par jour | seeder ; `ErasureRequestActionController.php:31` | Produit |
| I9 | Fournisseur d'e-mails transactionnels non choisi (SPF, DKIM, DMARC) | `.env.production.example:52-59` | Humain |
| I10 | Scanner adossé à des services gratuits sans garantie (SearXNG `limiter: false`, API Recherche d'entreprises) | `deploy/README.md:100` ; `config/scanner.php:72-78` | Humain + code (alerte) |
| I11 | Pas de page d'accueil publique ni d'onboarding ; français seul ; aucun outillage d'accessibilité (axe, jsx-a11y) | `App.tsx:37-38` | Code |
| I12 | CI sans couverture mesurée, sans mutation ni test de restauration | `.github/workflows/ci.yml` (`coverage: none`) | Code |
| I13 | Licence MIT : n'importe qui peut reprendre et revendre le code | `LICENSE:1` | Choix de vente |

## Mineurs

- M1 : URL des pages visées non chiffrées (`ErasureRequest.url`, `Finding.url`), alors qu'elles identifient souvent la personne.
- M2 : purge « 12 mois après clôture » calculée sur `updated_at` (`ErasureRequest.php:310`), pas sur une date de clôture.
- M3 : durcissements ouverts de `docs/OWASP.md` (IP réellement contactée non comparée, `Permissions-Policy`, Gitleaks,
  énumération des comptes à l'inscription, pas de double authentification).
- M4 : pas de purge des comptes inactifs.
- M5 : notification de délai dépassé hors de la transaction de la transition (`CheckDeadlinesCommand.php:26-28`).
- M6 : aucun bloc de lettre pour une demande de pièce d'identité (art. 12.6).

## Affirmations fausses mesurées dans la documentation

| Affirmation | Mesure |
|---|---|
| « 405 tests » Pest (`README.md:46, 111`) | 442 |
| « 96 tests » front (`README.md:46`) et « 98 tests » (`README.md:113`) | 146 |
| Scope « `gmail.send` seul » (`README.md:27, 209`) | Socialite ajoute `openid`, `profile`, `email` ; la lecture de la boîte reste impossible |

19 autres affirmations vérifiées vraies (durées de conservation, limiteurs, planification, chiffrement, interfaces, CI).

## Déjà en place (preuves existantes)

Chiffrement : `tests/Feature/EncryptionAtRestTest.php`. Isolation : `ErasureRequestPolicyTest.php`, `ScannerApiTest.php`.
SSRF : `Unit/WebSafetyTest.php`, `Feature/PageFetcherTest.php`, `Unit/SafeHttpClientCurlTest.php`. Authentification :
`AuthTest.php`, `PasswordResetTest.php`. Droits des utilisateurs : `AccountTest.php`. Envoi unique : `SendOnceTest.php`.
Démo : `DemoModeTest.php`, `DemoEntryTest.php`. CI : Pint, Larastan 6, Pest SQLite et MySQL 8.4, migrations réversibles,
tsc, ESLint, Vitest, build, `composer audit`, `npm audit`.
