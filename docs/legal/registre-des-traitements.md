# Registre des activités de traitement (art. 30 RGPD) : modèle pré-rempli

> À recopier dans le registre de la structure et à compléter (crochets). Les fiches décrivent ce que fait l'application
> telle qu'elle est configurée par défaut ; la page « Données personnelles » de l'instance (`/privacy`) donne les valeurs
> réelles calculées depuis sa configuration (hébergeur, SMTP, moteurs de recherche, durées). En cas d'écart, c'est la
> configuration qui fait foi : corrigez le registre.

**Responsable du traitement** : [nom de la structure], [adresse], représentée par [nom, fonction].
**DPO ou référent RGPD** : [nom, adresse e-mail] (variable `STRUCTURE_DPO_EMAIL`).
**Date de création de la fiche** : [ ] · **Dernière mise à jour** : [ ]

---

## Fiche 1 : accompagnement des usagers dans l'exercice de leurs droits RGPD

| Rubrique | Contenu |
|---|---|
| Finalité | Préparer, envoyer et suivre, au nom de l'usager, des demandes d'accès, de rectification, d'effacement, de déréférencement et d'opposition |
| Base légale | Exécution du mandat signé par l'usager (art. 6.1.b) |
| Personnes concernées | Usagers accompagnés par la structure |
| Données | Identité (nom, prénom), coordonnées (e-mail, téléphone, adresse postale facultative), adresses des pages concernées (chiffrées), types de données en cause, lettres et réponses (chiffrées), historique des envois |
| Données sensibles (art. 9) | Non collectées par l'application. Une page visée peut en contenir (santé, opinions) : l'agent ne les recopie pas dans le dossier |
| Destinataires | Agents habilités de la structure ; organismes destinataires de chaque demande ; fournisseur SMTP (acheminement des e-mails) |
| Sous-traitants | Hébergeur ([nom], [pays]) ; fournisseur SMTP ([nom], [pays]) ; prestataire d'installation et de maintenance ([nom], [pays], [contrat art. 28](contrat-sous-traitance.md)) |
| Transferts hors UE | Aucun avec la configuration recommandée (hébergeur et SMTP en France). Si Gmail est utilisé pour l'envoi : Google LLC, États-Unis, Data Privacy Framework |
| Durée de conservation | Demandes : 12 mois après leur clôture (`RETENTION_REQUESTS_MONTHS`) ; dossier de l'usager sans demande en cours ni mandat valide : 24 mois sans activité (`RETENTION_BENEFICIARIES_MONTHS`). Suppression automatique, tâche planifiée `model:prune` |
| Mesures de sécurité | Chiffrement en base (AES-256, clé `APP_KEY`, rotation documentée), HTTPS, sessions sécurisées, rôles admin et agent, journal de sécurité, sauvegardes chiffrées |

## Fiche 2 : preuve des mandats

| Rubrique | Contenu |
|---|---|
| Finalité | Conserver la preuve du pouvoir d'agir au nom de l'usager et la présenter aux organismes qui la demandent |
| Base légale | Exécution du mandat (art. 6.1.b) ; preuve du mandat (art. 1984 et suivants du Code civil) |
| Personnes concernées | Usagers |
| Données | Mandat signé (fichier chiffré au repos), dates de signature et de fin, date de révocation |
| Destinataires | Agents habilités ; organismes destinataires, sur demande |
| Durée de conservation | 12 mois après l'expiration ou la révocation (`RETENTION_MANDATES_MONTHS`), fichier compris ; au plus tard avec le dossier de l'usager |
| Mesures de sécurité | Fichier chiffré sur disque, téléchargement réservé aux agents, aucune lettre envoyée hors période de validité |

## Fiche 3 : recherche en ligne des pages citant l'usager

| Rubrique | Contenu |
|---|---|
| Finalité | Repérer les pages publiques qui citent l'usager, à sa demande, pour préparer les demandes d'effacement |
| Base légale | Exécution du mandat (art. 6.1.b) |
| Personnes concernées | Usagers (et, incidemment, homonymes : résultats écartés par l'agent) |
| Données | Nom, prénom, e-mail, téléphone de l'usager envoyés comme requêtes ; adresse, titre et court extrait des pages trouvées ; décision de l'agent |
| Destinataires | Agents habilités ; métamoteur SearXNG ([hébergé par la structure ou par [ ]]) qui interroge des moteurs publics sans transmettre l'adresse IP de l'usager ; API Recherche d'entreprises de l'État (recherche-entreprises.api.gouv.fr) |
| Durée de conservation | Résultats écartés : 6 mois après la décision ; historique des recherches : 12 mois |
| Mesures de sécurité | Recherche refusée sans usager rattaché ; respect de robots.txt ; pages lues non conservées ; quotas mensuels |

## Fiche 4 : comptes des agents et sécurité de l'application

| Rubrique | Contenu |
|---|---|
| Finalité | Gérer les accès des agents, tracer les événements de sécurité, détecter les abus |
| Base légale | Obligation légale (art. 6.1.c) : l'obligation de sécurité que l'art. 32 impose au responsable du traitement ; à défaut, intérêt légitime à protéger les données traitées (art. 6.1.f) |
| Personnes concernées | Agents et administrateurs de la structure |
| Données | Nom, e-mail, rôle, mot de passe haché ; journal : date, type d'événement, empreinte de l'adresse IP (`ip_hash`, jamais l'adresse en clair) |
| Destinataires | Administrateurs de la structure |
| Durée de conservation | Compte : désactivé depuis 12 mois (agent ou admin), ou compte d'agent sans connexion depuis 12 mois (`RETENTION_AGENTS_INACTIVE_MONTHS`), il est signalé aux admins puis anonymisé 30 jours plus tard (`RETENTION_AGENTS_ANONYMIZE_DAYS`), tâche `agents:review-inactive` ; journal : 365 jours (`SECURITY_LOG_RETENTION_DAYS`) |

## Fiche 5 : sauvegardes

| Rubrique | Contenu |
|---|---|
| Finalité | Restaurer les données après un incident (disponibilité, art. 32.1.c) |
| Base légale | Obligation légale (art. 6.1.c) : l'art. 32.1.c impose de pouvoir rétablir les données après un incident |
| Données | Toutes les données ci-dessus, chiffrées (AES-256-GCM, clé `BACKUP_KEY` distincte de `APP_KEY`) |
| Destinataires | Hébergeur (stockage) ; prestataire d'installation et de maintenance (restauration, sur instruction écrite) |
| Durée de conservation | Les 14 dernières sauvegardes quotidiennes (`BACKUP_KEEP`) |
