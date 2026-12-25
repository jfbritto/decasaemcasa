@extends('layouts.app')

{{-- O recado do Marcos com os shows à venda (spec 2026-12-24-divulgacao-turne-teatros-design, DT16). Sem dado pessoal. --}}

@section('title', 'Um recado do Marcos')
@section('meta_description', 'Um recado do Marcos Almeida e a pré-venda da turnê Todo Santo Dia.')
@section('og_title', 'Um recado do Marcos Almeida')
@section('og_description', 'A pré-venda da turnê Todo Santo Dia já está liberada.')

@push('head')
    <meta name="robots" content="noindex, nofollow">
@endpush

@section('content')
<div class="min-h-screen bg-gradient-to-b from-amber-50 to-white py-8">
    <div class="max-w-md mx-auto px-4">
        <div class="text-center mb-6">
            <span class="inline-block bg-amber-100 text-amber-700 text-xs font-bold uppercase tracking-wide px-4 py-1 rounded-full">Turnê 2027</span>
            <h1 class="mt-3 text-3xl font-bold text-gray-900">Um recado do Marcos</h1>
            <p class="mt-2 text-gray-600 leading-relaxed">
                A pré-venda da turnê <strong>Todo Santo Dia</strong> já está liberada, com algumas surpresas para as primeiras vagas.
            </p>
        </div>

        <div class="mx-auto rounded-2xl overflow-hidden shadow-lg bg-gray-900" style="max-width: 360px;">
            <video class="block w-full h-auto" controls playsinline preload="metadata" poster="{{ $posterUrl }}" width="720" height="1280">
                <source src="{{ $videoUrl }}" type="video/mp4">
                <a href="{{ $videoUrl }}">Assistir ao recado do Marcos</a>
            </video>
        </div>

        <div class="mt-8">
            @if (empty($shows))
                <div class="bg-white rounded-2xl shadow-lg p-6 text-center">
                    <p class="text-gray-700 leading-relaxed">
                        @if ($shows === null || ! $forPerson)
                            Os ingressos da turnê estão no TakeTicket.
                        @else
                            Este show não está à venda agora. Veja os outros shows da turnê no TakeTicket.
                        @endif
                    </p>
                    <a href="{{ $organizerUrl }}" class="mt-4 inline-block px-6 py-3 rounded-lg bg-orange-500 text-white font-semibold hover:bg-orange-600">
                        Ver os shows da turnê
                    </a>
                </div>
            @else
                <h2 class="text-xl font-bold text-gray-900 text-center mb-4">
                    @if ($forPerson)
                        {{ count($shows) === 1 ? 'Este é o seu link especial' : 'Estes são os seus links especiais' }}
                    @else
                        Os shows à venda
                    @endif
                </h2>

                @foreach ($shows as $show)
                    <div class="bg-white rounded-2xl shadow-lg overflow-hidden mb-5">
                        @if ($show->bannerUrl)
                            <a href="{{ $links[$show->key] }}">
                                <img src="{{ $show->bannerUrl }}" alt="Cartaz do show de Marcos Almeida em {{ $show->city }}" class="block w-full h-auto" loading="lazy">
                            </a>
                        @endif
                        <div class="p-5 border-l-4 border-orange-500">
                            <p class="text-lg font-bold text-gray-900">{{ $show->place() }}</p>
                            <p class="mt-1 text-sm text-gray-600">{{ $show->when() }}</p>
                            @if ($show->venue)
                                <p class="text-sm text-gray-600">{{ $show->venue }}</p>
                            @endif
                            <a href="{{ $links[$show->key] }}" class="mt-4 block w-full text-center px-6 py-3 rounded-lg bg-orange-500 text-white font-semibold hover:bg-orange-600">
                                Garantir meu ingresso
                            </a>
                        </div>
                    </div>
                @endforeach

                <p class="text-sm text-gray-600 text-center">Meia-entrada para quem tem direito, na página do show.</p>
            @endif
        </div>
    </div>
</div>
@endsection
