# Kit pilote : 4 semaines avec une structure

Ce dossier sert à mener un premier essai réel d'Efface-moi avec une structure d'accompagnement (France Services,
CCAS, association d'aide numérique, point d'accès au droit). Il est écrit pour le **prestataire** qui installe
l'instance (le « vendeur ») et pour la **structure** qui l'utilise.

| Fichier | Pour qui | Contenu |
|---|---|---|
| [installation.md](installation.md) | Prestataire | Installer une instance de structure, de zéro à la première lettre envoyée |
| [fiche-agent.md](fiche-agent.md) | Agents | Une page : accompagner une personne, du dossier à la réponse |
| [mandat.md](mandat.md) | Agents, usagers | Comment faire signer le mandat (le modèle est dans [docs/legal/modele-mandat.md](../legal/modele-mandat.md)) |
| [protocole.md](protocole.md) | Prestataire, responsable de la structure | Déroulé des 4 semaines, indicateurs, bilan |
| [offre.md](offre.md) | Prestataire, structure | Trame d'offre : prix, ce qui est inclus, réversibilité des données |

Ce que le pilote doit établir, dans l'ordre : que l'installation tient (envois réels, sauvegardes, supervision), que
les agents s'en servent sans aide au bout d'une semaine, et que les organismes répondent dans le délai légal.

Limites à annoncer avant de commencer (elles figurent aussi dans le README) :

- les écrans des **dossiers d'usagers et des mandats** ne sont pas encore dans l'interface : pendant le pilote, le
  prestataire les crée par l'API à la demande de l'agent (voir [fiche-agent.md](fiche-agent.md)), ou attend leur
  livraison avant de commencer ;
- l'envoi par un vrai serveur SMTP et la délivrabilité du domaine ne sont vérifiés qu'à l'installation ;
- les contacts des organismes ne sont pas fournis : la structure (ou le prestataire) en vérifie au moins 30 avant le
  pilote ;
- les modèles de lettres et de documents légaux n'ont pas été relus par un juriste : à faire relire avant tout usage
  réel (voir [offre.md](offre.md)).
