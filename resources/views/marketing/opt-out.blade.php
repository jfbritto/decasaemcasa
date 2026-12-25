@extends('layouts.app')

{{-- "Não quero mais receber" da divulgação (spec 2026-12-24-divulgacao-turne-teatros-design, DT9) --}}

@section('title', 'Divulgação por e-mail')

@section('content')
<div class="min-h-screen bg-gradient-to-b from-amber-50 to-white py-10">
    <div class="max-w-xl mx-auto px-4 sm:px-6 lg:px-8">
        <div class="bg-white rounded-2xl shadow-lg p-6 sm:p-10 text-gray-700 leading-relaxed space-y-5">
            @if ($stopped)
                <h1 class="text-2xl font-bold text-gray-900">Pronto</h1>
                <p>
                    O endereço <strong>{{ $email }}</strong> não vai mais receber os e-mails de divulgação do De Casa em Casa.
                </p>
                <p>
                    Os avisos das suas inscrições continuam chegando normalmente.
                </p>
            @else
                <h1 class="text-2xl font-bold text-gray-900">Não quer mais receber?</h1>
                <p>
                    Confirme abaixo e o endereço <strong>{{ $email }}</strong> deixa de receber os e-mails de divulgação do De Casa em Casa, como os avisos de shows da turnê.
                </p>
                <p>
                    Os avisos das suas inscrições continuam chegando normalmente.
                </p>
                <form method="POST" action="{{ $action }}">
                    <button type="submit" class="w-full sm:w-auto px-6 py-3 rounded-lg bg-orange-500 text-white font-semibold hover:bg-orange-600">
                        Não quero mais receber
                    </button>
                </form>
            @endif
        </div>
    </div>
</div>
@endsection
