# Protocole du pilote : 4 semaines

**But** : savoir, chiffres à l'appui, si la structure continue après le pilote, et à quelles conditions.
**Qui** : 2 à 5 agents volontaires, un responsable du pilote (admin), le prestataire.
**Combien** : viser 15 à 30 personnes accompagnées sur les 4 semaines.

## Avant la semaine 1

- Installation terminée et contrôlée ([installation.md](installation.md)), premier envoi réel réussi.
- Au moins 30 contacts d'organismes vérifiés dans l'annuaire.
- Formation des agents : 1 h, avec la [fiche agent](fiche-agent.md) et un dossier d'essai.
- Relevé du « point de départ » : comment la structure traitait ces demandes jusqu'ici, combien par mois, en combien
  de temps (estimation du responsable).

## Déroulé

| Semaine | Ce qui se passe | Rendez-vous |
|---|---|---|
| 1 | Premiers dossiers, accompagnés par le prestataire (visio ou sur place) | Point de 30 min en fin de semaine : blocages, questions |
| 2 | Les agents travaillent seuls ; le prestataire répond aux questions | Point de 15 min |
| 3 | Nouveaux dossiers ; premières réponses spontanées des organismes, enregistrées au fil de l'eau | Point de 15 min |
| 4 | Export des indicateurs | Bilan de 1 h |

Le délai légal de réponse est d'**un mois** : les demandes de la semaine 1 arrivent à échéance juste après la fin du
pilote. Les relances, les refus et les dossiers de plainte se mesurent donc au **relevé à 3 mois**, prévu au contrat ;
le bilan de la semaine 4 dit combien de demandes sont encore dans le délai.

## Indicateurs

Sources : la page **Usagers** (nombre de dossiers, y compris ceux sans demande), l'**export CSV de l'activité** du
tableau de bord admin (une ligne par demande et son statut **actuel**, sans nom ni adresse d'usager) et le journal du
responsable, qui note chaque réponse à sa réception (le CSV ne garde pas l'historique des statuts après clôture).

| Indicateur | Calcul | Cible indicative |
|---|---|---|
| Dossiers ouverts | Nombre de dossiers d'usagers créés (page Usagers) | 15 ou plus |
| Envois | Demandes au statut envoyé ou au-delà | 1 par dossier au moins |
| Réponses | Réponses notées dans le journal du responsable, rapportées aux envois | Mesurée au relevé à 3 mois |
| Délais dépassés | Demandes passées en « délai dépassé » | À suivre ; chaque cas = une relance faite |
| Plaintes | Dossiers de plainte CNIL préparés | À suivre |
| Temps agent | Minutes par dossier (déclaré par les agents, semaines 2 et 4) | Moins de 30 min jusqu'à l'envoi |
| Incidents | Envois échoués, alertes de supervision, erreurs signalées | 0 bloquant non résolu en 48 h |

## Bilan (fin de semaine 4)

1. Les indicateurs ci-dessus, et l'écart avec le point de départ.
2. Ce que les agents ont aimé, ce qui les a bloqués (3 points chacun).
3. Les demandes encore en attente et la date du relevé à 3 mois.
4. Décision de la structure : continuer (selon [offre.md](offre.md)), prolonger le pilote, ou arrêter. En cas
   d'arrêt : export de toutes les données, puis suppression de l'instance (voir la réversibilité dans l'offre).
