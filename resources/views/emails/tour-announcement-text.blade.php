{{-- Texto puro da divulgação da turnê (spec 2026-12-24-divulgacao-turne-teatros-design, DT11 e DT16). {!! !!} porque não é HTML: os links não podem virar &amp;. --}}
@if (filled($name))
Olá, {!! $name !!}!
@else
Olá!
@endif

Feliz Natal! Tem um recado do Marcos pra você:

Assista ao recado do Marcos: {!! $videoPageUrl !!}
@if (isset($shows[0]))

Garantir meu ingresso {!! $shows[0]->inCity() !!}: {!! $shows[0]->url !!}
@endif

Você esteve com a gente nas casas, bem de perto, e por isso fica sabendo em primeira mão: a pré-venda da turnê Todo Santo Dia já está liberada, com algumas surpresas para as primeiras vagas.

{{ count($shows) === 1 ? 'Este é o seu link especial:' : 'Estes são os seus links especiais:' }}

@foreach ($shows as $show)
{!! $show->place() !!}
{!! $show->when() !!}
@if ($show->venue)
{!! $show->venue !!}
@endif
Garantir meu ingresso: {!! $show->url !!}

@endforeach
Meia-entrada para quem tem direito, na página do show.

Saudade de vocês. A gente se vê na turnê, se Deus quiser!

Um beijo,
Marcos Almeida e Equipe De Casa em Casa

Você recebe este e-mail porque se inscreveu no De Casa em Casa.
Não quero mais receber: {!! $unsubscribeUrl !!}
