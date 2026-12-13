# Fondements des lettres

Cette fiche justifie chaque phrase juridique des lettres générées. Le code qui choisit les motifs est
[`LegalAdvisor`](../../backend/app/Services/LegalAdvisor.php). Les textes sont dans
[`LegalGround::letterText()`](../../backend/app/Enums/LegalGround.php) et les
[blocs Blade](../../backend/resources/views/letters/blocks/).

Sources : le [RGPD (règlement (UE) 2016/679)](https://eur-lex.europa.eu/legal-content/FR/TXT/?uri=CELEX:32016R0679)
et les [fiches de la CNIL sur les droits des personnes](https://www.cnil.fr/fr/les-droits-pour-maitriser-vos-donnees-personnelles).

Cette fiche n'est pas un avis juridique. Un juriste doit la relire avant toute mise en service (action T du
[`GRILLE.md`](../../GRILLE.md)).

## Principe : la base légale est déclarée, jamais devinée

Les motifs d'effacement dépendent de la base légale du traitement (art. 6.1). L'application ne peut pas la
connaître. L'agent ou l'utilisateur la déclare, en général d'après la politique de confidentialité du site.

Avoir un compte sur le site ne prouve pas que le traitement repose sur le consentement. Un compte relève le plus
souvent du contrat (art. 6.1.b). C'est pourquoi les cases « j'ai publié moi-même » et « j'ai un compte » ne
choisissent plus aucun motif.

| Base déclarée | Motifs proposés | Pourquoi |
|---|---|---|
| Consentement (6.1.a) | Retrait du consentement (7.3) et effacement (17.1.b) | L'art. 7.3 permet de retirer son consentement à tout moment ; l'art. 17.1.b ouvre alors l'effacement, mais seulement pour un traitement fondé sur le consentement (art. 6.1.a ou 9.2.a) et sans autre fondement juridique. |
| Intérêt public (6.1.e) ou intérêt légitime (6.1.f) | Opposition (21.1) et effacement (17.1.c) | L'art. 21.1 ne vise que les traitements fondés sur l'art. 6.1.e ou 6.1.f. |
| Contrat (6.1.b), obligation légale (6.1.c) ou inconnue | Données plus nécessaires (17.1.a) | Ni retrait du consentement ni opposition de l'art. 21.1 ne s'appliquent. |
| Prospection déclarée, quelle que soit la base | Opposition à la prospection (21.2) et effacement (17.1.c) | L'art. 21.2 ouvre l'opposition à la prospection sans condition ; l'art. 21.3 oblige à cesser le traitement. |

Le serveur refuse (erreur 422) un motif incompatible avec la base déclarée, même si l'agent le coche à la main.
Si l'agent change la base légale ou la prospection d'un brouillon sans choisir de motifs, le serveur recalcule les
motifs selon le tableau ci-dessus.

**Contrat en cours (6.1.b) et prospection** : la lettre combine alors l'opposition à la prospection (21.2), toujours
recevable, et l'effacement des données plus nécessaires (17.1.a). Tant que le contrat court (abonnement, compte
client actif), les données utiles à son exécution restent nécessaires : l'organisme cessera la prospection, mais
refusera probablement d'effacer ces données-là. L'agent le dit à l'usager avant l'envoi ; pour un effacement
complet, l'usager doit d'abord mettre fin au contrat.

**Base « obligation légale » (6.1.c)** : l'art. 17.3.b permet à l'organisme de refuser l'effacement si la loi
l'oblige à conserver les données. La lettre demande quand même l'effacement des données qui ne sont plus nécessaires
(17.1.a), mais l'agent doit s'attendre à ce refus, et vérifier que l'obligation invoquée couvre bien ces données.

## Motifs que l'agent ajoute lui-même

Ces motifs ne dépendent pas de la base légale. L'application ne les propose jamais seule : ils supposent un fait que
seul l'agent peut établir. Ils restent disponibles dans l'éditeur, quelle que soit la base.

| Motif | Article | Quand le cocher |
|---|---|---|
| Traitement illicite | 17.1.d | Le traitement n'a aucune base légale valable ou viole le RGPD (par exemple, publication sans information ni base). |
| Obligation légale d'effacer | 17.1.e | Une loi impose à l'organisme d'effacer ces données (par exemple, un délai de conservation légal expiré). |
| Données collectées quand la personne était mineure | 17.1.f et art. 51 II de la loi Informatique et Libertés | L'art. 17.1.f vise les services en ligne de l'art. 8.1 ; en France, l'art. 51 II de la loi du 6 janvier 1978 impose l'effacement « dans les meilleurs délais » des données collectées par ces services quand la personne était **mineure** au moment de la collecte (sans condition d'âge plus basse : l'âge de 15 ans de l'art. 45 ne règle que le consentement). |
| Données plus nécessaires | 17.1.a | Toujours possible : les données ne sont plus nécessaires aux finalités annoncées. |

## Articles cités par les autres lettres

| Lettre ou bloc | Articles | Ce qu'ils fondent |
|---|---|---|
| Accès | 15 | Droit d'obtenir la confirmation du traitement, une copie des données et les informations de l'art. 15.1. |
| Rectification | 16 | Droit de faire corriger des données inexactes ou compléter des données incomplètes. |
| Limitation | 18 (et 18.2) | Droit de geler le traitement pendant une contestation ; 18.2 limite alors l'usage des données à leur conservation, sauf exceptions. |
| Effacement, rectification, limitation | 19 | L'organisme doit notifier la mesure aux destinataires des données. |
| Toutes | 12.3 | Délai de réponse d'un mois, prolongeable de deux mois, à compter de la réception. |
| Toutes (bloc optionnel) | 12.6 | Vérification d'identité limitée au doute raisonnable. |
| Toutes, au nom d'un usager (bloc mandat) | Décret n° 2019-536 du 29 mai 2019, art. 77 ; Code civil, art. 1984 | Une personne spécialement mandatée peut exercer les droits de l'usager si elle justifie de son identité, de celle du mandant, du mandat, de sa durée et de son objet. La lettre donne le mandataire, la structure, les dates du mandat ; la copie (qui porte l'objet) est transmise à la demande de l'organisme. |
| Toutes | 77 | Droit d'introduire une réclamation auprès de la CNIL sans réponse satisfaisante. |
| Effacement, base inconnue | 13.1.c et 14.1.c | L'organisme doit indiquer la base légale du traitement. |

## Avertissements affichés à l'agent (art. 17.3)

[`LegalAdvisor::warnings()`](../../backend/app/Services/LegalAdvisor.php) prévient l'agent avant l'envoi, sans
changer la lettre :

- **Presse** : l'art. 17.3.a écarte l'effacement quand le traitement est nécessaire à la liberté d'expression et
  d'information. Le déréférencement auprès des moteurs de recherche (CJUE, 13 mai 2014, *Google Spain*, C-131/12)
  est souvent plus efficace.
- **Publications légales** (registres, annonces légales) : l'art. 17.3.b écarte l'effacement quand la loi impose la
  publication.
- **Moteurs de recherche** : ils traitent le déréférencement par leur propre formulaire.

## Phrases retirées

- « Il n'existe pas d'autre fondement juridique au traitement » : la personne ne peut pas le savoir. La lettre pose
  désormais la condition de l'art. 17.1.b : « en l'absence d'autre fondement juridique, ces données doivent être
  effacées ».
- « Il n'existe pas de motif légitime impérieux » : l'art. 21.1 met la preuve à la charge du responsable du
  traitement. La lettre lui demande donc de démontrer ces motifs.

## Base inconnue

Quand la base est inconnue, la lettre demande à l'organisme d'indiquer la base légale du traitement. Il doit
l'indiquer dans son information (art. 13.1.c et 14.1.c).

## Vérification d'identité (art. 12.6)

Un paragraphe optionnel rappelle que l'organisme ne peut demander des informations d'identité supplémentaires
qu'en cas de doute raisonnable (art. 12.6). La demande doit rester nécessaire et proportionnée, comme le rappelle
la CNIL. Il prévient l'exigence systématique d'une copie de pièce d'identité.

Au nom d'un usager, l'adresse de la lettre et l'expéditeur de l'e-mail sont ceux de la structure, pas l'adresse que
l'usager a donnée à l'organisme : l'organisme ne peut pas rapprocher l'envoi de son compte. Le paragraphe ne dit
donc pas que « les éléments de ce courrier suffisent » ; il invite l'organisme à demander, par retour, les
informations nécessaires et la copie du mandat.

## Délai de réponse (art. 12.3)

Le délai d'un mois court à compter de la réception de la demande, pas de son envoi (art. 12.3). Une prolongation de
deux mois porte le total à trois mois après la réception.

- Pour un e-mail ou un formulaire, la réception est le jour de l'envoi.
- Pour un courrier, la réception est la date de l'accusé de réception. Tant qu'elle n'est pas saisie, aucune
  échéance n'est calculée et la demande ne passe jamais en « délai dépassé ». Après dix jours, l'application
  rappelle une seule fois à l'agent de saisir cette date.
