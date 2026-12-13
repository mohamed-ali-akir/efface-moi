{{-- Vérification d'identité (art. 12.6) : ajoutée sur demande, pour prévenir une exigence de pièce disproportionnée --}}
@if ($d->mandate)
{{-- Au nom d'un usager : l'adresse de ce courrier est celle de la structure, pas celle que l'usager a donnée à l'organisme ; le courrier ne prétend donc pas que ses éléments suffisent à l'identifier. --}}
Si vous avez des doutes raisonnables sur mon identité, vous pouvez demander, par retour à l'adresse de ce courrier, les informations supplémentaires nécessaires pour la confirmer, ainsi que la copie du mandat, conformément à l'article 12.6 du RGPD. Une telle demande doit rester nécessaire et proportionnée : une copie de pièce d'identité ne peut être exigée que si elle est indispensable.
@else
Si vous avez des doutes raisonnables sur mon identité, vous pouvez me demander les informations supplémentaires nécessaires pour la confirmer, conformément à l'article 12.6 du RGPD. Une telle demande doit rester nécessaire et proportionnée : les éléments d'identification figurant dans ce courrier devraient suffire, et une copie de pièce d'identité ne peut être exigée que si elle est indispensable.
@endif
