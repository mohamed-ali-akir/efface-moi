# Installer une instance de structure (prestataire)

Une instance = une structure : sa base, son domaine, son serveur d'envoi, ses agents. Compter une demi-journée,
DNS compris. Chaque étape se termine par un contrôle ; ne passez pas à la suivante s'il échoue.

## 1. Avant de commencer (avec la structure)

- [ ] Nom, adresse, e-mail de contact et e-mail du DPO (ou référent RGPD) de la structure.
- [ ] Nom et e-mail de la personne qui sera **admin** (responsable du pilote).
- [ ] Un domaine ou sous-domaine (`efface-moi.structure.fr`) et l'accès à sa zone DNS.
- [ ] Un serveur SMTP au nom de la structure (celui de l'hébergeur, ou un service d'envoi français), avec une
      adresse d'envoi dédiée (`rgpd@structure.fr`).
- [ ] Le contrat de sous-traitance signé : [docs/legal/contrat-sous-traitance.md](../legal/contrat-sous-traitance.md).

## 2. Hébergement

Deux possibilités documentées :

- **alwaysdata (offre payante)** : site PHP 8.4, base MySQL, deux services (workers `mail` et `scans`) et une tâche
  planifiée chaque minute. Pas à pas : [deploy/alwaysdata/README.md](../../deploy/alwaysdata/README.md), section
  « Instance d'une structure » ; script `deploy/alwaysdata/deploy-structure.sh`.
- **VPS Ubuntu** (Nginx, PHP-FPM, MySQL) : [deploy/README.md](../../deploy/README.md), avec le déploiement par
  versions et retour arrière (`deploy/release/deploy-release.sh`, `rollback.sh`).

Contrôle : `https://<domaine>/up` répond 200 après l'installation des workers et du cron (503 sinon : le message dit
lequel manque).

## 3. Configuration

```bash
php artisan structure:install   # identité, hébergeur, SMTP, premier admin ; écrit le .env
php artisan backup:key          # clé des sauvegardes, à copier HORS du serveur avec APP_KEY
php artisan structure:check     # liste ce qui manque, puis envoie un e-mail de test
```

Contrôles :

- [ ] `structure:check` ne signale rien et l'e-mail de test arrive **en boîte de réception** (pas en indésirables).
- [ ] SPF, DKIM et DMARC du domaine d'envoi sont publiés (testez avec un service de vérification d'en-têtes).
- [ ] Les pages `/mentions-legales` et `/privacy` affichent la bonne structure, le bon hébergeur et le bon SMTP.
- [ ] `APP_KEY` et `BACKUP_KEY` sont rangées hors du serveur (gestionnaire de mots de passe de la structure).

## 4. Annuaire des organismes

Les contacts ne sont pas fournis. Relevez au moins 30 contacts de DPO sur les pages officielles (point de départ :
[docs/contacts-a-verifier.md](../contacts-a-verifier.md)), puis :

```bash
php artisan organizations:import contacts.csv
```

Contrôle : chaque ligne importée a sa page source et sa date de vérification (les autres sont rejetées).

## 5. Équipe et premier envoi

1. Connectez-vous avec le compte admin ; menu **Structure** → **Comptes de l'équipe** : invitez les agents (lien
   valable 7 jours). Le même écran vérifie les contacts d'organismes saisis par les agents.
2. Supervision : renseignez `MONITORING_WEBHOOK_URL` si la structure a une messagerie d'équipe ; sinon les alertes
   partent par e-mail aux admins.
3. **Premier envoi réel** : un agent crée un dossier pour un volontaire de l'équipe, avec un vrai mandat signé, et
   envoie une lettre à un organisme dont le contact est vérifié.

Contrôle : la lettre est reçue, l'historique montre « Demande envoyée » et son `Message-ID`, la réponse de l'organisme
peut être enregistrée.

## 6. Avant de rendre la main

- [ ] `php artisan backup:run`, puis une restauration d'essai sur une base vide (`backup:restore`).
- [ ] Une sonde externe sur `/up` (service de surveillance gratuit) prévient le prestataire.
- [ ] Les durées de conservation (`RETENTION_*` dans le `.env`) sont celles du registre des traitements de la
      structure ([docs/legal/registre-des-traitements.md](../legal/registre-des-traitements.md)).
- [ ] La [fiche agent](fiche-agent.md) est imprimée pour chaque agent.
