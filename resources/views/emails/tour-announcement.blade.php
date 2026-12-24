@extends('emails.layout')

{{-- Divulgação da turnê nos teatros (spec 2026-12-24-divulgacao-turne-teatros-design, DT11). Sem preço: muda por lote. --}}

@section('subject', \App\Services\NotificationService::TOUR_SUBJECT)

@section('hide_app_links', '1')

@section('badge')
<span style="display:inline-block; background-color:#fdebd6; color:#9a4f0c; padding:6px 20px; border-radius:20px; font-size:12px; font-weight:700; text-transform:uppercase; letter-spacing:1px;">
    Turnê 2027
</span>
@endsection

@section('content')
<p style="margin:0 0 16px; color:#1a2e6e; font-size:16px; line-height:1.6;">
@if (filled($name))
    Olá <strong>{{ $name }}</strong>,
@else
    Olá!
@endif
</p>
<p style="margin:0 0 16px; color:#4a4639; font-size:15px; line-height:1.7;">
    Você esteve com a gente nas casas, bem de perto. Agora a turnê <strong>Todo Santo Dia</strong> chega aos teatros, e queremos você lá.
</p>
<p style="margin:0 0 20px; color:#4a4639; font-size:15px; line-height:1.7;">
    {{ count($shows) === 1 ? 'Separamos o show mais perto de você:' : 'Separamos os shows mais perto de você:' }}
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
<p style="margin:0; color:#4a4639; font-size:15px; line-height:1.7;">
    Um abraço,<br>
    <strong>Marcos Almeida e Equipe De Casa em Casa</strong>
</p>
@endsection

@section('footer_note')
Você recebe este e-mail porque se inscreveu no De Casa em Casa.<br>
<a href="{{ $unsubscribeUrl }}" target="_blank" style="color:#6b6455; text-decoration:underline;">Não quero mais receber</a>
@endsection
