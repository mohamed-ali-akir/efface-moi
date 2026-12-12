# Contrat de sous-traitance (art. 28 RGPD) entre le prestataire et la structure : modèle

> À utiliser quand une personne ou une société (le « prestataire ») installe, héberge ou maintient l'instance pour la
> structure et peut, à ce titre, accéder aux données des usagers. Si la structure installe et exploite seule son instance,
> ce contrat est sans objet : ses sous-traitants sont alors l'hébergeur et le fournisseur SMTP, avec leurs propres
> conditions (vérifiez qu'elles contiennent les clauses de l'art. 28). Modèle à faire relire ; ce n'est pas un avis juridique.

---

## Parties

- **Le responsable du traitement** : [nom de la structure], [adresse], représentée par [nom, fonction], ci-après « la structure ».
- **Le sous-traitant** : [nom du prestataire], [statut, SIREN], [adresse], ci-après « le prestataire ».

## 1. Objet

Le prestataire installe, met à jour, sauvegarde et surveille l'instance de l'application Efface-moi de la structure, à
l'adresse [adresse de l'instance], selon le contrat de prestation du [date] (le « contrat principal »). Le présent
contrat fixe les conditions dans lesquelles il traite, pour le compte de la structure, des données personnelles.

## 2. Description du traitement confié

| Élément | Contenu |
|---|---|
| Nature des opérations | Hébergement ou administration du serveur, déploiement des versions, sauvegarde et restauration, rotation des clés, diagnostic d'incidents |
| Finalité | Permettre à la structure d'accompagner ses usagers dans l'exercice de leurs droits (voir son registre, fiches 1 à 5) |
| Données | Celles du registre de la structure : identité et coordonnées des usagers, mandats, demandes, résultats de recherche, comptes des agents |
| Personnes concernées | Usagers et agents de la structure |
| Durée | Celle du contrat principal |

## 3. Obligations du prestataire

Le prestataire s'engage à :

1. ne traiter les données que sur instruction documentée de la structure (le contrat principal, ce contrat et les demandes
   écrites de la structure) ; il l'informe si une instruction lui paraît contraire au RGPD ;
2. ne jamais consulter le contenu des dossiers hors diagnostic d'incident demandé par la structure, et le noter alors dans
   un journal remis à la structure ;
3. garantir la confidentialité : seules les personnes nommées en annexe accèdent au serveur, sous engagement de confidentialité ;
4. appliquer les mesures de sécurité de l'article 5 ;
5. ne pas recourir à un autre sous-traitant sans l'autorisation écrite préalable de la structure ; les sous-traitants
   autorisés sont listés en annexe (hébergeur, SMTP) ; il impose à chacun les mêmes obligations et reste responsable d'eux ;
6. aider la structure à répondre aux demandes des personnes (accès, effacement…) et à réaliser son analyse d'impact ;
7. notifier à la structure toute violation de données dans un délai de **24 heures** après en avoir pris connaissance,
   avec les éléments de l'article 33.3 du RGPD connus à ce moment, pour qu'elle puisse notifier la CNIL sous 72 heures ;
8. au terme du contrat, au choix de la structure, lui restituer les données (sauvegarde chiffrée et clés, voir
   `deploy/README.md`) puis supprimer toutes les copies, et le certifier par écrit ;
9. mettre à disposition les informations nécessaires pour démontrer le respect de ces obligations et permettre des audits,
   y compris sur place, avec un préavis de 15 jours.

## 4. Obligations de la structure

La structure fournit au prestataire les instructions écrites, veille au respect du RGPD par ses agents, tient son registre
et informe ses usagers (page « Données personnelles » de l'instance).

## 5. Mesures de sécurité

- Données chiffrées en base et mandats chiffrés sur disque ; clés (`APP_KEY`, `BACKUP_KEY`) remises à la structure et
  conservées hors du serveur ; rotation possible sans perte (`php artisan security:reencrypt`).
- HTTPS obligatoire ; démarrage refusé en production si la configuration est incomplète.
- Sauvegardes quotidiennes chiffrées, restauration testée au moins une fois par trimestre.
- Mises à jour de sécurité appliquées sous 15 jours (sous 72 heures si une faille est exploitée).
- Accès au serveur par clé SSH personnelle, révoquée au départ de la personne.

## 6. Localisation des données

Les données sont hébergées dans l'Union européenne ([pays]). Tout transfert hors de l'Union exige l'accord écrit préalable
de la structure et les garanties du chapitre V du RGPD.

## 7. Responsabilité et durée

Chaque partie répond des dommages qu'elle cause dans les conditions de l'article 82 du RGPD. Le présent contrat suit le
sort du contrat principal ; les articles 3.7, 3.8 et 3.9 survivent à sa fin.

## Annexe : personnes habilitées et sous-traitants ultérieurs autorisés

| Nom | Rôle | Pays |
|---|---|---|
| [ ] | Administration du serveur | [ ] |
| [Hébergeur] | Hébergement | [ ] |
| [Fournisseur SMTP] | Envoi des e-mails | [ ] |

Fait à [lieu], le [date].

| Pour la structure | Pour le prestataire |
|---|---|
| [nom, fonction, signature] | [nom, fonction, signature] |
