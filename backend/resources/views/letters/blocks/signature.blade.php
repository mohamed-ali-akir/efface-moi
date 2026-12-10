Je vous prie d'agréer, Madame, Monsieur, l'expression de mes salutations distinguées.

{!! $d->fullName() !!}
@if ($d->mandate)
représenté(e) par {!! $d->mandate->agentName !!}, mandataire
@endif
