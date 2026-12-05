# Fonctionnalités

Liste complète des fonctionnalités ; le README n'en donne que le résumé.

## V1

- Inscription, connexion (Laravel Sanctum en mode SPA), vérification de l'adresse e-mail, mot de passe oublié
- Assistant en 4 étapes : URL → organisme (détecté, recherché ou créé) → données concernées → lettre modifiable
- Fondements juridiques suggérés et avertissements (registres légaux, presse, moteurs de recherche) par des **règles fixes, sans IA**
- Envoi depuis le Gmail de l'utilisateur (scope `gmail.send` uniquement) **ou** envoi manuel puis confirmation
- Suivi du délai légal : 1 mois, prolongeable de 2 mois ; passage automatique en « délai dépassé » chaque jour et notification
- Relance, saisie de la réponse reçue, dossier de plainte CNIL en PDF
- Historique horodaté de chaque demande (jamais modifié)
- Export de ses données (JSON), suppression du compte en cascade, purge automatique après 12 mois

## V2

Le cahier des charges complet est dans [docs/V2.md](V2.md).

- **Scanner « Mes données en ligne »** : recherche du nom, de l'e-mail et du téléphone du titulaire du compte dans le
  registre des entreprises (API publique Recherche d'entreprises, gratuite, sans clé) et sur le web (via une instance
  [SearXNG](https://docs.searxng.org)). Les pages trouvées sont relues pour confirmer la présence des données, avec un
  score de confiance. L'utilisateur confirme chaque résultat (homonymes), et les résultats confirmés deviennent des brouillons
  en un clic. Rien n'est envoyé automatiquement. Une recherche mensuelle automatique est disponible sur option.
- **Vérifications guidées** pour les sites qui refusent la lecture automatique (réseaux sociaux…) : un lien de recherche par site.
- **Vérification de l'effacement** : après une réponse positive, l'application relit la page (après 3 jours, puis toutes
  les semaines) et signale si les données sont toujours en ligne, avec relance ou plainte possible.
- **Autres droits** : accès (art. 15), rectification (art. 16) et limitation (art. 18), avec leurs propres lettres.
- **Mode démo** (`APP_DEMO=true`) : entrée en un clic sur un compte fictif, envois simulés et visibles dans l'historique,
  aucun e-mail, aucune recherche ni lecture de page réelle, inscription, Gmail et réglages du compte désactivés,
  remise à zéro automatique (voir [Mode démo](../README.md#mode-démo)).
- **Lecture web sécurisée** : protection SSRF (IP publiques uniquement, IP figée contre le DNS rebinding, redirections
  vérifiées une à une), respect de robots.txt, taille et durée limitées.
