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
| 3 | Premières échéances légales (1 mois) pour les demandes de la semaine 1 au plus tôt : relances | Point de 15 min |
| 4 | Relances, réponses, premiers dossiers de plainte ; export des indicateurs | Bilan de 1 h |

Une demande envoyée en semaine 4 n'aura pas sa réponse avant la fin : le bilan dit combien de demandes sont encore en
attente, et un relevé à 3 mois est prévu.

## Indicateurs

Source : l'**export CSV de l'activité** du tableau de bord admin (une ligne par demande, sans nom ni adresse
d'usager), complété par le journal du responsable.

| Indicateur | Calcul | Cible indicative |
|---|---|---|
| Dossiers ouverts | Nombre de dossiers d'usagers créés | 15 ou plus |
| Envois | Demandes au statut envoyé ou au-delà | 1 par dossier au moins |
| Réponses | Demandes acceptées + refusées, rapportées aux envois | La moitié des envois de plus de 30 jours |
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
