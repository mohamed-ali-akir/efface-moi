# Analyse d'impact relative à la protection des données (AIPD) : trame pré-remplie

> L'article 35 du RGPD impose une AIPD quand un traitement est susceptible d'engendrer un risque élevé. Ici, deux critères
> de la liste de la CNIL sont souvent réunis : **personnes vulnérables** (usagers accompagnés par une structure sociale) et
> **croisement de données** (recherche en ligne sur la personne). La structure doit donc en principe la réaliser.
> Cette trame suit la méthode de la CNIL (outil PIA) ; les réponses pré-remplies décrivent l'application, les crochets
> sont à compléter par la structure. Ce n'est pas un avis juridique.

---

## 1. Contexte

- **Traitement** : accompagnement des usagers dans l'exercice de leurs droits RGPD avec l'application Efface-moi.
- **Responsable** : [structure]. **DPO ou référent** : [ ]. **Prestataire éventuel** : [ ] (voir `contrat-sous-traitance.md`).
- **Description** : un agent ouvre un dossier pour l'usager, dépose son mandat signé, cherche (à sa demande) les pages
  publiques qui le citent, prépare des lettres à partir de modèles fixes et les envoie au nom de l'usager depuis l'adresse
  de la structure, puis suit les réponses et vérifie l'effacement.
- **Données, durées, destinataires** : voir le registre (`registre-des-traitements.md`, fiches 1 à 5).

## 2. Principes fondamentaux

| Question | Réponse pré-remplie | À vérifier par la structure |
|---|---|---|
| Finalités déterminées et légitimes ? | Oui : exercice des droits de l'usager, rien d'autre (pas de profilage, pas de publicité, pas d'IA) | [ ] |
| Base légale | Mandat (art. 6.1.b) | Le mandat est-il signé avant toute recherche ? [ ] |
| Minimisation | Seuls nom, prénom, e-mail, téléphone servent aux recherches ; les pages lues ne sont pas gardées, seulement un extrait | [ ] |
| Exactitude | L'agent confirme chaque résultat ; les homonymes sont écartés et supprimés après 6 mois | [ ] |
| Durées | Purge automatique : 12 mois après clôture, 6 mois (résultats écartés), 12 mois (recherches) | Purge planifiée active (`schedule:run`) ? [ ] |
| Information des personnes | Page « Données personnelles » générée depuis la configuration ; mandat, article 5 | [ ] |
| Droits des personnes | Accès, rectification, effacement du dossier par un agent ; révocation du mandat immédiate | Procédure interne écrite ? [ ] |
| Sous-traitants (art. 28) | Hébergeur, fournisseur SMTP, prestataire d'installation et de maintenance ([contrat](contrat-sous-traitance.md)), métamoteur SearXNG s'il est hébergé par un tiers | Contrats art. 28 signés ? [ ] |
| Autres destinataires | API Recherche d'entreprises de l'État : service public consulté (prénom et nom), pas un sous-traitant ; moteurs publics interrogés par SearXNG (nom, e-mail, téléphone, sans adresse IP de l'usager) ; organismes destinataires des demandes. Liste calculée sur `/privacy` | Mentionnés dans l'information ? [ ] |
| Transferts hors UE | Aucun avec la configuration recommandée | [ ] |

## 3. Risques

Pour chaque risque, la gravité et la vraisemblance sont notées de 1 (négligeable) à 4 (maximale), avant et après mesures.

| Risque | Sources | Impacts sur l'usager | Mesures existantes dans l'application | Gravité / vraisemblance résiduelles |
|---|---|---|---|---|
| **Accès illégitime** aux dossiers | Agent malveillant, compte volé, faille, vol du serveur ou d'une sauvegarde | Divulgation de son identité, des pages qui le citent, de ses démarches | Chiffrement en base et des mandats ; sauvegardes chiffrées sous une clé distincte ; rôles ; journal de sécurité ; limitation des tentatives de connexion ; HTTPS ; mots de passe hachés | [2 / 1] |
| **Modification non désirée** | Erreur d'agent, lettre envoyée sans mandat valide | Demande faite au nom de l'usager sans son accord | Envoi refusé hors période de validité du mandat ; révocation immédiate ; historique horodaté de chaque envoi | [2 / 1] |
| **Disparition** des données | Panne, erreur de déploiement, rançongiciel | Perte du suivi des demandes et des preuves | Sauvegardes quotidiennes chiffrées et restauration testée en CI ; déploiement atomique avec retour arrière | [2 / 1] |
| **Détournement de la recherche** | Agent qui cherche une autre personne que l'usager | Surveillance d'un tiers | Recherche impossible sans usager rattaché sous mandat en vigueur ; quotas ; historique des recherches par agent et par usager (table `scans`, consultable par l'admin, pas dans le journal de sécurité) | [3 / 1] |

## 4. Plan d'action et validation

| Mesure complémentaire | Responsable | Échéance |
|---|---|---|
| Former les agents (confidentialité, homonymes, mandat) | [ ] | [ ] |
| Tester une restauration de sauvegarde chaque trimestre | [ ] | [ ] |
| Revoir cette AIPD chaque année ou à chaque changement de sous-traitant | [ ] | [ ] |

- **Avis du DPO** : [ ] — date : [ ]
- **Avis des personnes concernées ou de leurs représentants** (art. 35.9) : [ ]
- **Décision du responsable** : [ ] — date : [ ]. Si un risque résiduel reste élevé, consulter la CNIL avant la mise en
  œuvre (art. 36).
