# Le mandat : quand, comment, combien de temps

Le **modèle à imprimer** est dans [docs/legal/modele-mandat.md](../legal/modele-mandat.md) (à faire relire par le
DPO de la structure avant le pilote). Cette page dit comment s'en servir.

## Pourquoi un mandat

L'agent écrit **au nom** de la personne. Sans mandat, l'organisme peut refuser de répondre à un tiers ; avec le
mandat, la lettre indique qui agit, pour qui, depuis quand et jusqu'à quand, et propose d'en transmettre une copie.
L'application refuse tout envoi, relance ou recherche pour une personne sans mandat en vigueur.

## Faire signer

1. Remplissez l'identité de la personne et celle de la structure (l'agent peut être nommé, ou « tout agent habilité »).
2. Lisez-le avec elle : ce que la structure fera (lettres, relances, plainte CNIL préparée), ce qu'elle ne fera pas
   (pas de conseil juridique, pas d'action en justice), combien de temps le dossier est gardé.
3. Date de fin : **6 à 12 mois** couvrent le délai légal (1 mois, prolongeable de 2) et les relances.
4. Signature manuscrite ; numérisez en PDF. Rendez l'original à la personne ou classez-le selon les règles de la
   structure.

## Dans l'application

- Ajoutez le PDF au dossier avec la date de signature et la date de fin. Le fichier est chiffré.
- Le tableau de bord de l'admin liste les mandats qui expirent dans les 30 jours : renouvelez avec la personne si
  une demande est encore en cours.
- La personne retire son accord : **révoquez** le mandat. Plus rien ne part en son nom.

## Combien de temps

Réglages par défaut, à reporter dans le registre des traitements de la structure :

| Quoi | Durée | Réglage |
|---|---|---|
| Mandat expiré ou révoqué | supprimé 12 mois après, fichier compris | `RETENTION_MANDATES_MONTHS` |
| Dossier sans demande en cours ni mandat valide | supprimé après 24 mois sans activité | `RETENTION_BENEFICIARIES_MONTHS` |
| Demande clôturée | supprimée 12 mois après la clôture | `RETENTION_REQUESTS_MONTHS` |
