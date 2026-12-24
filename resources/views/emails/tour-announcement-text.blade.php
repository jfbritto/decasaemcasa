{{-- Texto puro da divulgação da turnê (spec 2026-12-24-divulgacao-turne-teatros-design, DT11). {!! !!} porque não é HTML: os links não podem virar &amp;. --}}
@if (filled($name))
Olá {!! $name !!},
@else
Olá!
@endif

Você esteve com a gente nas casas, bem de perto. Agora a turnê Todo Santo Dia chega aos teatros, e queremos você lá.

{{ count($shows) === 1 ? 'Separamos o show mais perto de você:' : 'Separamos os shows mais perto de você:' }}

@foreach ($shows as $show)
{!! $show->place() !!}
{!! $show->when() !!}
@if ($show->venue)
{!! $show->venue !!}
@endif
Garantir meu ingresso: {!! $show->url !!}

@endforeach
Meia-entrada para quem tem direito, na página do show.

Um abraço,
Marcos Almeida e Equipe De Casa em Casa

Você recebe este e-mail porque se inscreveu no De Casa em Casa.
Não quero mais receber: {!! $unsubscribeUrl !!}
