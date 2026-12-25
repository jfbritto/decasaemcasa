@extends('emails.layout')

{{-- Divulgação da turnê nos teatros (spec 2026-12-24-divulgacao-turne-teatros-design, DT11). Sem preço: muda por lote. --}}

@section('subject', config('tour_announcement.subject'))

@section('preheader', config('tour_announcement.preheader'))

@section('hide_app_links', '1')

@section('badge')
<span style="display:inline-block; background-color:#fdebd6; color:#9a4f0c; padding:6px 20px; border-radius:20px; font-size:12px; font-weight:700; text-transform:uppercase; letter-spacing:1px;">
    Turnê 2027
</span>
@endsection

@section('content')
<p style="margin:0 0 16px; color:#1a2e6e; font-size:16px; line-height:1.6;">
@if (filled($name))
    Olá, <strong>{{ $name }}</strong>!
@else
    Olá!
@endif
</p>
<p style="margin:0 0 18px; color:#4a4639; font-size:15px; line-height:1.7;">
    Feliz Natal! Tem um recado do Marcos pra você:
</p>

{{-- O recado do Marcos (DT16): a capa leva à página com o vídeo e os shows desta pessoa; o link de texto é para quem bloqueia imagens --}}
<table role="presentation" width="100%" cellpadding="0" cellspacing="0" style="margin:0 0 22px;">
    <tr>
        <td align="center" style="padding:0;">
            <a href="{{ $videoPageUrl }}" target="_blank" style="text-decoration:none;">
                <img src="{{ $coverUrl }}" width="400" alt="Assistir ao recado do Marcos, vídeo de 29 segundos" style="display:block; width:100%; max-width:400px; height:auto; border:0; border-radius:10px;">
            </a>
            <p style="margin:10px 0 0; font-size:14px; line-height:1.6;">
                <a href="{{ $videoPageUrl }}" target="_blank" style="color:#1a2e6e; font-weight:700; text-decoration:underline;">Assistir ao recado do Marcos</a>
            </p>
        </td>
    </tr>
    @if (isset($shows[0]))
    <tr>
        <td align="center" style="padding:18px 0 0;">
            <a href="{{ $shows[0]->url }}" target="_blank" style="display:inline-block; background-color:#e88a2d; color:#ffffff; text-decoration:none; padding:14px 30px; border-radius:8px; font-size:16px; font-weight:700; letter-spacing:0.3px;">
                Garantir meu ingresso {{ $shows[0]->inCity() }}
            </a>
        </td>
    </tr>
    @endif
</table>

<p style="margin:0 0 16px; color:#4a4639; font-size:15px; line-height:1.7;">
    Você esteve com a gente nas casas, bem de perto, e por isso fica sabendo em primeira mão: a pré-venda da turnê <strong>Todo Santo Dia</strong> já está liberada, com algumas surpresas para as primeiras vagas.
</p>
<p style="margin:0 0 20px; color:#4a4639; font-size:15px; line-height:1.7;">
    {{ count($shows) === 1 ? 'Este é o seu link especial:' : 'Estes são os seus links especiais:' }}
</p>

@foreach ($shows as $show)
<table role="presentation" width="100%" cellpadding="0" cellspacing="0" style="margin:0 0 20px; background-color:#f7f3ed; border-radius:10px; overflow:hidden;">
    @if ($show->bannerUrl)
    <tr>
        <td style="padding:0; font-size:0; line-height:0;">
            <a href="{{ $show->url }}" target="_blank" style="text-decoration:none;">
                <img src="{{ $show->bannerUrl }}" width="520" alt="Cartaz do show de Marcos Almeida em {{ $show->city }}" style="display:block; width:100%; max-width:520px; height:auto; border:0; border-radius:10px 10px 0 0;">
            </a>
        </td>
    </tr>
    @endif
    <tr>
        <td style="padding:18px 22px 20px; border-left:4px solid #e88a2d;">
            <p style="margin:0 0 4px; color:#1a2e6e; font-size:18px; font-weight:800;">
                {{ $show->place() }}
            </p>
            <p style="margin:0 0 4px; color:#4a4639; font-size:14px; line-height:1.6;">
                {{ $show->when() }}
            </p>
            @if ($show->venue)
            <p style="margin:0 0 16px; color:#4a4639; font-size:14px; line-height:1.6;">
                {{ $show->venue }}
            </p>
            @endif
            <a href="{{ $show->url }}" target="_blank" style="display:inline-block; background-color:#e88a2d; color:#ffffff; text-decoration:none; padding:12px 28px; border-radius:8px; font-size:15px; font-weight:700; letter-spacing:0.3px;">
                Garantir meu ingresso
            </a>
        </td>
    </tr>
</table>
@endforeach

<p style="margin:0 0 16px; color:#4a4639; font-size:14px; line-height:1.7;">
    Meia-entrada para quem tem direito, na página do show.
</p>
<p style="margin:0 0 16px; color:#4a4639; font-size:15px; line-height:1.7;">
    Saudade de vocês. A gente se vê na turnê, se Deus quiser!
</p>
<p style="margin:0; color:#4a4639; font-size:15px; line-height:1.7;">
    Um beijo,<br>
    <strong>Marcos Almeida e Equipe De Casa em Casa</strong>
</p>
@endsection

@section('footer_note')
Você recebe este e-mail porque se inscreveu no De Casa em Casa.<br>
<a href="{{ $unsubscribeUrl }}" target="_blank" style="color:#6b6455; text-decoration:underline;">Não quero mais receber</a>
@endsection
