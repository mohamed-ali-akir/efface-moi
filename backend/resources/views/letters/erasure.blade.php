@include('letters.blocks.header')

Objet : {!! $subject !!}

Madame, Monsieur,

@include('letters.blocks.mandate')

Je constate que des données personnelles me concernant sont publiées à l'adresse suivante :
{!! $d->url !!}

Les données concernées sont : {!! $dataList !!}.

@include('letters.blocks.grounds')

@if ($d->identityBlock)
@include('letters.blocks.identity')

@endif
@include('letters.blocks.deadline')

@include('letters.blocks.cnil')

@include('letters.blocks.signature')
