{{-- Mode structure : l'agent écrit au nom de l'usager, en vertu d'un mandat (le « je » de la lettre désigne l'usager) --}}
@if ($d->mandate)
Je vous écris en qualité de mandataire : {!! $d->mandate->agentName !!}@if ($d->mandate->structureName), pour {!! $d->mandate->structureName !!}@endif, agissant au nom de {!! $d->fullName() !!} en vertu d'un mandat signé le {!! $mandateSigned !!} et valable jusqu'au {!! $mandateExpires !!}. Une copie de ce mandat vous sera transmise sur simple demande. Dans la suite de ce courrier, « je » désigne {!! $d->fullName() !!}.

@endif
