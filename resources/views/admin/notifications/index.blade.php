@extends('layouts.app')

@section('title', 'Notificações - Painel Admin')

@section('content')
<div class="py-6">
    <div class="max-w-7xl mx-auto px-4 sm:px-6 lg:px-8">

        <div class="flex items-center justify-between mb-6">
            <h1 class="text-2xl font-bold text-gray-900">Histórico de Notificações</h1>
        </div>

        {{-- Progresso de reenvio em curso --}}
        @if(($rateLimitInFlightCount ?? 0) > 0)
        <div class="bg-blue-50 border border-blue-300 rounded-xl p-4 mb-6 flex flex-col sm:flex-row sm:items-center gap-3"
             x-data="{ countdown: 30 }"
             x-init="setInterval(() => { if (countdown > 0) countdown--; else window.location.reload(); }, 1000)">
            <div class="flex items-start gap-3 flex-1">
                <svg class="w-5 h-5 mt-0.5 text-blue-600 flex-shrink-0 animate-spin" fill="none" viewBox="0 0 24 24">
                    <circle class="opacity-25" cx="12" cy="12" r="10" stroke="currentColor" stroke-width="4"/>
                    <path class="opacity-75" fill="currentColor" d="M4 12a8 8 0 018-8V0C5.373 0 0 5.373 0 12h4zm2 5.291A7.962 7.962 0 014 12H0c0 3.042 1.135 5.824 3 7.938l3-2.647z"/>
                </svg>
                <div class="flex-1">
                    <p class="font-semibold text-blue-900">
                        {{ $rateLimitInFlightCount }} {{ $rateLimitInFlightCount === 1 ? 'reenvio em andamento' : 'reenvios em andamento' }}
                        @if(($rateLimitCompletedRecentlyCount ?? 0) > 0)
                            · <span class="text-blue-700">{{ $rateLimitCompletedRecentlyCount }} já {{ $rateLimitCompletedRecentlyCount === 1 ? 'concluído' : 'concluídos' }} nas últimas 2h</span>
                        @endif
                    </p>
                    <p class="text-sm text-blue-800 mt-1">
                        Os e-mails estão sendo disparados em segundo plano (1 a cada 2s). A página atualiza sozinha em <span x-text="countdown"></span>s.
                    </p>
                </div>
            </div>
            <button type="button" @click="window.location.reload()"
                    class="px-4 py-2 bg-blue-600 text-white font-semibold rounded-lg hover:bg-blue-700 transition-colors text-sm whitespace-nowrap">
                Atualizar agora
            </button>
        </div>
        @endif

        {{-- Alerta de rate-limit pendentes --}}
        @if(($rateLimitPendingCount ?? 0) > 0)
        <div class="bg-amber-50 border border-amber-300 rounded-xl p-4 mb-6 flex flex-col sm:flex-row sm:items-center gap-3" x-data>
            <div class="flex items-start gap-3 flex-1">
                <svg class="w-5 h-5 mt-0.5 text-amber-600 flex-shrink-0" fill="currentColor" viewBox="0 0 20 20">
                    <path fill-rule="evenodd" d="M8.257 3.099c.765-1.36 2.722-1.36 3.486 0l5.58 9.92c.75 1.334-.213 2.98-1.742 2.98H4.42c-1.53 0-2.493-1.646-1.743-2.98l5.58-9.92zM11 13a1 1 0 11-2 0 1 1 0 012 0zm-1-8a1 1 0 00-1 1v3a1 1 0 002 0V6a1 1 0 00-1-1z" clip-rule="evenodd"/>
                </svg>
                <div class="flex-1">
                    <p class="font-semibold text-amber-900">
                        {{ $rateLimitPendingCount }} {{ $rateLimitPendingCount === 1 ? 'notificação falhou' : 'notificações falharam' }} por erros temporários (limite de envio, autenticação ou configuração) e ainda não foram reenviadas
                    </p>
                    <p class="text-sm text-amber-800 mt-1">
                        O reenvio é processado em segundo plano com 1 envio a cada 2 segundos (~1.800/hora).
                    </p>
                </div>
            </div>
            <form method="POST" action="{{ route('admin.notificacoes.bulk-resend-rate-limit') }}">
                @csrf
                <button type="button"
                    @click="
                        const total = {{ $rateLimitPendingCount }};
                        const minutes = Math.ceil((total * 2) / 60);
                        Swal.fire({
                            title: 'Enfileirar ' + total + ' reenvios?',
                            html: 'Os reenvios serão processados em segundo plano com intervalo de 2s entre cada um.<br><strong>Tempo estimado: ~' + minutes + ' min</strong>.',
                            icon: 'question',
                            showCancelButton: true,
                            confirmButtonColor: '#d97706',
                            cancelButtonColor: '#6b7280',
                            confirmButtonText: 'Sim, enfileirar',
                            cancelButtonText: 'Cancelar'
                        }).then((result) => { if (result.isConfirmed) $el.closest('form').submit() })
                    "
                    class="px-4 py-2 bg-amber-600 text-white font-semibold rounded-lg hover:bg-amber-700 transition-colors text-sm whitespace-nowrap">
                    Reenviar pendentes
                </button>
            </form>
        </div>
        @endif

        {{-- Contadores --}}
        @php
            $notifBase = array_filter(request()->only(['search', 'channel', 'event_id', 'inscription_status']));
        @endphp
        <div class="grid grid-cols-2 sm:grid-cols-4 gap-4 mb-6">
            <a href="{{ route('admin.notificacoes.index', $notifBase) }}" class="bg-white rounded-xl shadow p-4 text-center hover:ring-2 hover:ring-gray-300 transition {{ !request('status') ? 'ring-2 ring-gray-400' : '' }}">
                <p class="text-2xl font-bold text-gray-900">{{ $counts['total'] }}</p>
                <p class="text-sm text-gray-500">Total</p>
            </a>
            <a href="{{ route('admin.notificacoes.index', array_merge($notifBase, ['status' => 'sent'])) }}" class="bg-green-50 rounded-xl shadow p-4 text-center border border-green-200 hover:ring-2 hover:ring-green-400 transition {{ request('status') === 'sent' ? 'ring-2 ring-green-400' : '' }}">
                <p class="text-2xl font-bold text-green-700">{{ $counts['sent'] }}</p>
                <p class="text-sm text-green-600">Enviadas</p>
            </a>
            <a href="{{ route('admin.notificacoes.index', array_merge($notifBase, ['status' => 'failed'])) }}" class="bg-red-50 rounded-xl shadow p-4 text-center border border-red-200 hover:ring-2 hover:ring-red-400 transition {{ request('status') === 'failed' ? 'ring-2 ring-red-400' : '' }}">
                <p class="text-2xl font-bold text-red-700">{{ $counts['failed'] }}</p>
                <p class="text-sm text-red-600">Falharam</p>
            </a>
            <a href="{{ route('admin.notificacoes.index', array_merge($notifBase, ['status' => 'skipped'])) }}" class="bg-gray-50 rounded-xl shadow p-4 text-center border border-gray-200 hover:ring-2 hover:ring-gray-400 transition {{ request('status') === 'skipped' ? 'ring-2 ring-gray-400' : '' }}">
                <p class="text-2xl font-bold text-gray-700">{{ $counts['skipped'] }}</p>
                <p class="text-sm text-gray-600">Ignoradas</p>
            </a>
        </div>

        {{-- Filtros --}}
        <div class="bg-white rounded-xl shadow p-4 mb-6">
            <form method="GET" action="{{ route('admin.notificacoes.index') }}">
                <div class="flex flex-col sm:flex-row gap-3 mb-3">
                    <div class="flex-1">
                        <input type="text" name="search" value="{{ request('search') }}"
                               placeholder="Buscar por destinatário, assunto ou mensagem..."
                               class="w-full rounded-lg border-gray-300 shadow-sm focus:border-indigo-500 focus:ring-indigo-500 text-sm">
                    </div>
                    <div class="sm:w-36">
                        <select name="status" class="w-full rounded-lg border-gray-300 shadow-sm focus:border-indigo-500 focus:ring-indigo-500 text-sm">
                            <option value="">Envio (todos)</option>
                            <option value="sent" {{ request('status') === 'sent' ? 'selected' : '' }}>Enviada</option>
                            <option value="failed" {{ request('status') === 'failed' ? 'selected' : '' }}>Falhou</option>
                            <option value="skipped" {{ request('status') === 'skipped' ? 'selected' : '' }}>Ignorada</option>
                        </select>
                    </div>
                    <div class="sm:w-44">
                        <select name="channel" class="w-full rounded-lg border-gray-300 shadow-sm focus:border-indigo-500 focus:ring-indigo-500 text-sm">
                            <option value="">Tipo de email</option>
                            <option value="inscription_received" {{ request('channel') === 'inscription_received' ? 'selected' : '' }}>Inscrição Recebida</option>
                            <option value="inscription_approved" {{ request('channel') === 'inscription_approved' ? 'selected' : '' }}>Aprovação</option>
                            <option value="inscription_waitlisted" {{ request('channel') === 'inscription_waitlisted' ? 'selected' : '' }}>Fila de Espera</option>
                            <option value="inscription_confirmed" {{ request('channel') === 'inscription_confirmed' ? 'selected' : '' }}>Confirmação</option>
                            <option value="inscription_rejected" {{ request('channel') === 'inscription_rejected' ? 'selected' : '' }}>Rejeição</option>
                            <option value="inscription_cancelled" {{ request('channel') === 'inscription_cancelled' ? 'selected' : '' }}>Cancelamento</option>
                            <option value="inscription_cancelled_by_admin" {{ request('channel') === 'inscription_cancelled_by_admin' ? 'selected' : '' }}>Cancelamento pelo Admin</option>
                            <option value="event_full" {{ request('channel') === 'event_full' ? 'selected' : '' }}>Vagas Esgotadas</option>
                            <option value="inscription_migrated" {{ request('channel') === 'inscription_migrated' ? 'selected' : '' }}>Migração de Evento</option>
                            <option value="social_request_submitted" {{ request('channel') === 'social_request_submitted' ? 'selected' : '' }}>Solicitação Social Recebida</option>
                            <option value="social_request_approved" {{ request('channel') === 'social_request_approved' ? 'selected' : '' }}>Solicitação Social Aprovada</option>
                            <option value="social_request_rejected" {{ request('channel') === 'social_request_rejected' ? 'selected' : '' }}>Solicitação Social Rejeitada</option>
                            <option value="payment_reminder" {{ request('channel') === 'payment_reminder' ? 'selected' : '' }}>Lembrete de Pagamento</option>
                            <option value="custom_message" {{ request('channel') === 'custom_message' ? 'selected' : '' }}>Mensagem Personalizada</option>
                            <option value="app_announcement" {{ request('channel') === 'app_announcement' ? 'selected' : '' }}>Divulgação do app</option>
                            <option value="tour_announcement" {{ request('channel') === 'tour_announcement' ? 'selected' : '' }}>Divulgação da turnê</option>
                        </select>
                    </div>
                </div>
                <div class="flex flex-col sm:flex-row gap-3">
                    <div class="sm:w-48">
                        <select name="event_id" class="w-full rounded-lg border-gray-300 shadow-sm focus:border-indigo-500 focus:ring-indigo-500 text-sm">
                            <option value="">Todos os encontros</option>
                            @foreach($events as $event)
                                <option value="{{ $event->id }}" {{ request('event_id') == $event->id ? 'selected' : '' }}>
                                    {{ $event->city ?? $event->title }} - {{ $event->date->format('m/Y') }}
                                </option>
                            @endforeach
                        </select>
                    </div>
                    <div class="sm:w-44">
                        <select name="inscription_status" class="w-full rounded-lg border-gray-300 shadow-sm focus:border-indigo-500 focus:ring-indigo-500 text-sm">
                            <option value="">Status inscrição</option>
                            <option value="pendente" {{ request('inscription_status') === 'pendente' ? 'selected' : '' }}>Pendente</option>
                            <option value="aprovado" {{ request('inscription_status') === 'aprovado' ? 'selected' : '' }}>Aprovado</option>
                            <option value="confirmado" {{ request('inscription_status') === 'confirmado' ? 'selected' : '' }}>Confirmado</option>
                            <option value="fila_de_espera" {{ request('inscription_status') === 'fila_de_espera' ? 'selected' : '' }}>Fila de Espera</option>
                            <option value="rejeitado" {{ request('inscription_status') === 'rejeitado' ? 'selected' : '' }}>Rejeitado</option>
                            <option value="cancelado" {{ request('inscription_status') === 'cancelado' ? 'selected' : '' }}>Cancelado</option>
                        </select>
                    </div>
                    <div class="flex gap-2">
                        <button type="submit" class="px-4 py-2 bg-indigo-600 text-white rounded-lg hover:bg-indigo-700 text-sm font-medium">
                            Filtrar
                        </button>
                        @if(request()->hasAny(['search', 'status', 'channel', 'event_id', 'inscription_status']))
                            <a href="{{ route('admin.notificacoes.index') }}" class="px-4 py-2 border border-gray-300 text-gray-700 rounded-lg hover:bg-gray-50 text-sm font-medium text-center">
                                Limpar
                            </a>
                        @endif
                    </div>
                </div>
            </form>
        </div>

        {{-- Legenda de status --}}
        <div class="mb-4" x-data="{ open: false }">
            <button @click="open = !open" class="flex items-center gap-2 text-sm text-gray-500 hover:text-gray-700 transition">
                <svg class="w-4 h-4" fill="none" viewBox="0 0 24 24" stroke="currentColor">
                    <path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M13 16h-1v-4h-1m1-4h.01M21 12a9 9 0 11-18 0 9 9 0 0118 0z"/>
                </svg>
                <span>Legenda dos status</span>
                <svg class="w-3 h-3 transition-transform" :class="open ? 'rotate-180' : ''" fill="none" viewBox="0 0 24 24" stroke="currentColor">
                    <path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M19 9l-7 7-7-7"/>
                </svg>
            </button>
            <div x-show="open" x-transition x-cloak class="mt-3 bg-gray-50 border border-gray-200 rounded-xl p-4 text-sm space-y-2">
                <div class="flex flex-wrap gap-x-6 gap-y-2">
                    <div class="flex items-center gap-2">
                        <span class="inline-flex items-center px-2.5 py-0.5 rounded-full text-xs font-medium bg-green-100 text-green-800">Enviada</span>
                        <span class="text-gray-600">Email entregue com sucesso.</span>
                    </div>
                    <div class="flex items-center gap-2">
                        <span class="inline-flex items-center px-2.5 py-0.5 rounded-full text-xs font-medium bg-red-100 text-red-800">Falhou</span>
                        <span class="text-gray-600">Erro no envio (quota, caixa inexistente, etc).</span>
                    </div>
                    <div class="flex items-center gap-2">
                        <span class="inline-flex items-center px-2.5 py-0.5 rounded-full text-xs font-medium bg-gray-100 text-gray-800">Ignorada</span>
                        <span class="text-gray-600">Envio não realizado (mailer não configurado).</span>
                    </div>
                </div>
                <hr class="border-gray-200">
                <p class="text-xs text-gray-500 font-semibold uppercase tracking-wide">Indicadores de reenvio</p>
                <div class="flex flex-wrap gap-x-6 gap-y-2">
                    <div class="flex items-center gap-2">
                        <span class="inline-flex items-center px-2.5 py-0.5 rounded-full text-xs font-medium bg-blue-100 text-blue-800">Reenviado</span>
                        <span class="text-gray-600">A falha já foi corrigida com um novo envio.</span>
                    </div>
                    <div class="flex items-center gap-2">
                        <span class="inline-flex items-center px-2.5 py-0.5 rounded-full text-xs font-medium bg-blue-100 text-blue-800">Reenvio ✓</span>
                        <span class="text-gray-600">Reenviado com o layout HTML completo.</span>
                    </div>
                    <div class="flex items-center gap-2">
                        <span class="inline-flex items-center px-2.5 py-0.5 rounded-full text-xs font-medium bg-amber-100 text-amber-800">Reenvio · Texto puro</span>
                        <span class="text-gray-600">Reenviado sem layout, apenas texto simples. Reenvie novamente para corrigir.</span>
                    </div>
                    <div class="flex items-center gap-2">
                        <span class="inline-flex items-center px-2.5 py-0.5 rounded-full text-xs font-medium bg-amber-100 text-amber-800">Reenvio · Verificar</span>
                        <span class="text-gray-600">Reenvio antigo — pode ter sido texto puro. Reenvie para garantir o layout correto.</span>
                    </div>
                </div>
            </div>
        </div>

        {{-- Lista --}}
        <div class="bg-white rounded-xl shadow overflow-hidden">
            @if($notifications->count() > 0)
                <div class="overflow-x-auto">
                    <table class="min-w-full divide-y divide-gray-200">
                        <thead class="bg-gray-50">
                            <tr>
                                <th class="px-4 py-3 text-left text-xs font-semibold text-gray-500 uppercase">Tipo</th>
                                <th class="px-4 py-3 text-left text-xs font-semibold text-gray-500 uppercase">Destinatário</th>
                                <th class="px-4 py-3 text-left text-xs font-semibold text-gray-500 uppercase">Encontro</th>
                                <th class="px-4 py-3 text-left text-xs font-semibold text-gray-500 uppercase">Status</th>
                                <th class="px-4 py-3 text-left text-xs font-semibold text-gray-500 uppercase">Data</th>
                                <th class="px-4 py-3 text-center text-xs font-semibold text-gray-500 uppercase">Ações</th>
                            </tr>
                        </thead>
                        @foreach($notifications as $notification)
                        <tbody x-data="{ showDetails: false }" class="divide-y divide-gray-200">
                                <tr class="hover:bg-gray-50">
                                    <td class="px-4 py-3 text-sm text-gray-700">
                                        @php
                                            $channelLabels = [
                                                'inscription_received' => 'Inscrição Recebida',
                                                'inscription_approved' => 'Aprovação',
                                                'inscription_waitlisted' => 'Fila de Espera',
                                                'inscription_confirmed' => 'Confirmação',
                                                'inscription_rejected' => 'Rejeição',
                                                'inscription_cancelled' => 'Cancelamento',
                                                'inscription_cancelled_by_admin' => 'Cancelamento pelo Admin',
                                                'event_full' => 'Vagas Esgotadas',
                                                'inscription_migrated' => 'Migração de Evento',
                                                'social_request_submitted' => 'Solicitação Social Recebida',
                                                'social_request_approved' => 'Solicitação Social Aprovada',
                                                'social_request_rejected' => 'Solicitação Social Rejeitada',
                                                'payment_reminder' => 'Lembrete de Pagamento',
                                                'custom_message' => 'Mensagem Personalizada',
                                                'app_announcement' => 'Divulgação do app',
                                                'tour_announcement' => 'Divulgação da turnê',
                                                'general' => 'Geral',
                                            ];
                                        @endphp
                                        {{ $channelLabels[$notification->channel] ?? $notification->channel }}
                                    </td>
                                    <td class="px-4 py-3 text-sm text-gray-700">
                                        @if($notification->metadata['inscription_id'] ?? null)
                                            <a href="{{ route('admin.inscricoes.show', $notification->metadata['inscription_id']) }}" target="_blank" class="text-indigo-600 hover:text-indigo-800 hover:underline">
                                                {{ $notification->recipient }}
                                            </a>
                                        @else
                                            {{ $notification->recipient }}
                                        @endif
                                    </td>
                                    <td class="px-4 py-3 text-sm text-gray-700">
                                        @php
                                            $insc = $inscriptions[$notification->metadata['inscription_id'] ?? null] ?? null;
                                        @endphp
                                        @if($insc && $insc->event)
                                            <span class="font-medium">{{ $insc->event->city ?? $insc->event->title }}</span>
                                            <p class="text-xs text-gray-400">{{ $insc->event->date->format('d/m/Y') }}</p>
                                        @else
                                            <span class="text-gray-400">-</span>
                                        @endif
                                    </td>
                                    <td class="px-4 py-3">
                                        @if($notification->status === 'sent')
                                            <span class="inline-flex items-center px-2.5 py-0.5 rounded-full text-xs font-medium bg-green-100 text-green-800">
                                                Enviada
                                            </span>
                                            @if(isset($notification->metadata['resent_from']))
                                                @if(!empty($notification->metadata['template_used']))
                                                    <span class="inline-flex items-center px-2.5 py-0.5 rounded-full text-xs font-medium bg-blue-100 text-blue-800 ml-1" title="Reenvio com layout HTML completo">
                                                        Reenvio ✓
                                                    </span>
                                                @else
                                                    <span class="inline-flex items-center px-2.5 py-0.5 rounded-full text-xs font-medium bg-amber-100 text-amber-800 ml-1" title="Reenviado sem layout HTML, apenas texto simples">
                                                        Reenvio · Texto puro
                                                    </span>
                                                @endif
                                            @elseif(in_array($notification->recipient.'|'.$notification->channel, $failedKeys))
                                                <span class="inline-flex items-center px-2.5 py-0.5 rounded-full text-xs font-medium bg-amber-100 text-amber-800 ml-1" title="Provável reenvio anterior à correção — pode ter sido enviado como texto puro. Reenvie para garantir o layout completo.">
                                                    Reenvio · Verificar
                                                </span>
                                            @endif
                                        @elseif($notification->status === 'failed')
                                            <span class="inline-flex items-center px-2.5 py-0.5 rounded-full text-xs font-medium bg-red-100 text-red-800" title="{{ $notification->error_message }}">
                                                Falhou
                                            </span>
                                            @if(in_array($notification->recipient . '|' . $notification->channel, $resentKeys))
                                                <span class="inline-flex items-center px-2.5 py-0.5 rounded-full text-xs font-medium bg-blue-100 text-blue-800 ml-1">
                                                    Reenviado
                                                </span>
                                            @endif
                                        @elseif($notification->status === 'skipped')
                                            <span class="inline-flex items-center px-2.5 py-0.5 rounded-full text-xs font-medium bg-gray-100 text-gray-800" title="{{ $notification->error_message }}">
                                                Ignorada
                                            </span>
                                        @endif
                                    </td>
                                    <td class="px-4 py-3 text-sm text-gray-500">
                                        {{ $notification->created_at->format('d/m/Y H:i') }}
                                    </td>
                                    <td class="px-4 py-3 text-center">
                                        <div class="flex items-center justify-center gap-2">
                                            {{-- A divulgação da turnê se reenvia pelo comando (spec 2026-12-24-divulgacao-turne-teatros-design, DT15) --}}
                                            @if($notification->channel === 'tour_announcement')
                                            <span class="text-xs text-gray-400" title="Rode o inscriptions:announce-tour de novo: só quem não recebeu volta para a lista">Reenvio pelo comando</span>
                                            @else
                                            <form method="POST" action="{{ route('admin.notificacoes.resend', $notification) }}" class="inline">
                                                @csrf
                                                <button type="button" class="px-3 py-1 bg-indigo-600 text-white text-xs font-medium rounded-lg hover:bg-indigo-700" title="Reenviar"
                                                        @click="Swal.fire({ title: 'Reenviar notificação?', text: 'A notificação será reenviada para {{ $notification->recipient }}.', icon: 'question', showCancelButton: true, confirmButtonColor: '#4f46e5', cancelButtonColor: '#6b7280', confirmButtonText: 'Sim, reenviar', cancelButtonText: 'Cancelar' }).then((result) => { if (result.isConfirmed) $el.closest('form').submit() })">
                                                    Reenviar
                                                </button>
                                            </form>
                                            @endif
                                            <button @click="showDetails = !showDetails" class="px-3 py-1 border border-gray-300 text-gray-700 text-xs font-medium rounded-lg hover:bg-gray-50" title="Ver detalhes">
                                                <span x-text="showDetails ? 'Ocultar' : 'Detalhes'"></span>
                                            </button>
                                        </div>
                                    </td>
                                </tr>
                                {{-- Detalhes expandíveis --}}
                                <tr x-show="showDetails" x-transition x-cloak>
                                    <td colspan="6" class="px-4 py-3 bg-gray-50">
                                        <div class="space-y-2">
                                            <div>
                                                <p class="text-xs font-semibold text-gray-500 uppercase">Mensagem:</p>
                                                <p class="text-sm text-gray-700 whitespace-pre-line mt-1">{{ Str::limit($notification->message, 500) }}</p>
                                            </div>
                                            @if($notification->error_message)
                                                @php
                                                    $errLower = strtolower($notification->error_message);
                                                    $isInvalidMailbox = str_contains($errLower, 'mailbox does not exist')
                                                        || str_contains($errLower, 'user unknown')
                                                        || str_contains($errLower, 'no such user')
                                                        || (str_contains($errLower, '550 5.4.6') && !str_contains($errLower, 'quota'))
                                                        || str_contains($errLower, '550 5.1.1');
                                                    $isQuotaExceeded = str_contains($errLower, 'daily quota exceeded')
                                                        || str_contains($errLower, 'sender daily quota')
                                                        || str_contains($errLower, 'daily sending limit')
                                                        || str_contains($errLower, 'rate limit');
                                                @endphp
                                                <div>
                                                    <p class="text-xs font-semibold text-red-500 uppercase">Erro:</p>
                                                    @if($isInvalidMailbox)
                                                        <p class="text-sm text-red-700 mt-1 font-medium">
                                                            O e-mail do destinatário não existe ou foi rejeitado pelo servidor de destino.
                                                            Verifique se o endereço <strong>{{ $notification->recipient }}</strong> está correto.
                                                        </p>
                                                        <p class="text-xs text-red-400 mt-1">O processo de envio funcionou normalmente — o problema é no endereço de e-mail do participante.</p>
                                                    @elseif($isQuotaExceeded)
                                                        <p class="text-sm text-red-700 mt-1 font-medium">
                                                            Limite diário de envios atingido no servidor de e-mail.
                                                        </p>
                                                        <p class="text-xs text-red-400 mt-1">O e-mail do participante está correto — o problema é na cota de envios da conta. Use o botão "Reenviar" quando o limite for renovado.</p>
                                                    @else
                                                        <p class="text-sm text-red-700 mt-1">{{ $notification->error_message }}</p>
                                                    @endif
                                                </div>
                                            @endif
                                        </div>
                                    </td>
                                </tr>
                        </tbody>
                        @endforeach
                    </table>
                </div>

                <div class="px-4 py-3 border-t">
                    <p class="text-sm text-gray-600 mb-2">
                        Exibindo <span class="font-medium">{{ $notifications->firstItem() }}</span> a <span class="font-medium">{{ $notifications->lastItem() }}</span> de <span class="font-medium">{{ $notifications->total() }}</span> resultados
                    </p>
                    @if($notifications->hasPages())
                        {{ $notifications->links() }}
                    @endif
                </div>
            @else
                <div class="text-center py-12">
                    <svg class="mx-auto h-12 w-12 text-gray-400" fill="none" viewBox="0 0 24 24" stroke="currentColor">
                        <path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M15 17h5l-1.405-1.405A2.032 2.032 0 0118 14.158V11a6.002 6.002 0 00-4-5.659V5a2 2 0 10-4 0v.341C7.67 6.165 6 8.388 6 11v3.159c0 .538-.214 1.055-.595 1.436L4 17h5m6 0v1a3 3 0 11-6 0v-1m6 0H9"/>
                    </svg>
                    <p class="mt-4 text-gray-500">Nenhuma notificação encontrada.</p>
                </div>
            @endif
        </div>

    </div>
</div>
@endsection
