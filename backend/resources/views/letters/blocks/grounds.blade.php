{{-- Fondements juridiques : opposition (art. 21.1, bases 6.1.e et 6.1.f seulement) puis effacement (art. 17.1) --}}
@if ($d->hasObjection())
En application de l'article 21.1 du RGPD, je m'oppose, pour des raisons tenant à ma situation particulière, au traitement de ces données.

@endif
En application de l'article 17 du RGPD, je vous demande d'effacer ces données dans les meilleurs délais, pour le(s) motif(s) suivant(s) :
@foreach ($d->legalGrounds as $ground)
- {!! $ground->letterText() !!} ({!! $ground->article() !!}){!! $loop->last ? '.' : ' ;' !!}
@endforeach
@if ($d->processingBasis === \App\Enums\ProcessingBasis::Unknown)

J'ignore sur quelle base légale repose ce traitement : si vous estimez qu'un fondement s'oppose à l'effacement, je vous remercie de m'indiquer la base légale sur laquelle il se fonde (art. 13.1.c et 14.1.c du RGPD).
@endif

Si ces données ont été communiquées à des tiers, je vous remercie de leur notifier cet effacement, conformément à l'article 19 du RGPD.
