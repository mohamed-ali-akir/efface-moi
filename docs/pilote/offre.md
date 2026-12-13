# Trame d'offre (à adapter)

Trame à compléter par le prestataire. Les montants entre crochets sont à fixer ; ce document n'est pas une offre
tant qu'ils ne le sont pas. Préalables du côté du prestataire : statut pour facturer, conditions générales de vente,
assurance responsabilité civile professionnelle, et relecture des modèles de lettres par un juriste.

## Objet

Mise à disposition d'une instance Efface-moi réservée à **[nom de la structure]**, pour aider les personnes qu'elle
accompagne à faire effacer, rectifier ou limiter leurs données personnelles publiées en ligne, ou à y accéder
(RGPD, articles 15 à 18 et 21).

## Formules

| | Pilote (4 semaines) | Abonnement annuel |
|---|---|---|
| Prix | [montant, ou gratuit] | [montant] € HT par an |
| Installation et configuration (domaine, SMTP, pages légales) | incluse | [incluse, ou montant] à la première année |
| Hébergement en France | inclus | inclus |
| Agents | jusqu'à 5 | [nombre], puis [montant] par agent supplémentaire |
| Formation | 1 h, plus l'accompagnement de la semaine 1 | 1 h par an, plus les nouveaux agents |
| Support | réponse sous 1 jour ouvré | réponse sous [délai] ouvré |
| Mises à jour de sécurité et de l'application | incluses | incluses |
| Sauvegardes chiffrées quotidiennes, 14 jours | incluses | incluses |
| Vérification de contacts d'organismes | 30 au départ | [nombre] par an |

## Ce qui n'est pas inclus

- Le conseil juridique : l'application prépare des lettres à partir de modèles ; elle ne remplace pas un juriste.
- Les actions en justice et le dépôt des plaintes auprès de la CNIL (préparées, déposées par la personne ou la
  structure).
- Le coût du serveur d'envoi de la structure, s'il est distinct de l'hébergement.

## Données et réversibilité

- La structure est **responsable du traitement** ; le prestataire est **sous-traitant** (contrat art. 28 :
  [docs/legal/contrat-sous-traitance.md](../legal/contrat-sous-traitance.md)).
- Les données restent dans l'instance de la structure, hébergée en France, chiffrées en base ; elles ne sont ni
  revendues ni réutilisées.
- **Réversibilité** : à tout moment, chaque dossier s'exporte depuis l'application (JSON avec ses demandes, son
  historique et ses mandats). À la fin du contrat, la structure reçoit la sauvegarde chiffrée complète et ses clés
  (contrat art. 28, point 8), puis l'instance et ses sauvegardes sont supprimées sous [30] jours, attestation écrite.
- Le code est sous licence libre : la structure peut faire héberger l'instance par un autre prestataire.

## Durée et résiliation

Pilote : 4 semaines, sans engagement. Abonnement : 12 mois, renouvelable ; résiliation avec [1 mois] de préavis.
