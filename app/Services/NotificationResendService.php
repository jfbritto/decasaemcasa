<?php

namespace App\Services;

use App\Models\Inscription;
use App\Models\Notification;
use App\Participants\AppAnnouncementAudience;
use App\Participants\TourAnnouncementAudience;
use Illuminate\Support\Facades\Log;

class NotificationResendService
{
    public function __construct(
        private readonly NotificationService $notificationService
    ) {}

    /**
     * Reenvia uma notificação. Retorna true em caso de sucesso.
     */
    public function resend(Notification $notification): bool
    {
        if ($notification->type === 'email') {
            return $this->resendEmail($notification);
        }

        if ($notification->type === 'whatsapp') {
            return $this->resendWhatsApp($notification);
        }

        return false;
    }

    private function resendEmail(Notification $notification): bool
    {
        // A divulgação da turnê depende dos shows à venda na hora e de quem pediu
        // para não receber: rodar o comando de novo é o reenvio (spec
        // 2026-12-24-divulgacao-turne-teatros-design, DT15)
        if ($notification->channel === TourAnnouncementAudience::CHANNEL) {
            Log::warning('Reenvio da divulgação da turnê recusado: rode o inscriptions:announce-tour de novo', [
                'notification_id' => $notification->id,
            ]);

            return false;
        }

        $inscriptionId = $notification->metadata['inscription_id'] ?? null;
        $inscription = $inscriptionId
            ? Inscription::with(['event' => fn ($q) => $q->withTrashed()])->find($inscriptionId)
            : null;

        if ($notification->channel === 'inscription_approved' && $inscription) {
            // Reenviar aprovação só faz sentido para quem ainda aguarda pagamento;
            // para os demais o copy de urgência seria falso
            if (! $inscription->isApproved() || $inscription->payment_proof) {
                Log::warning('Reenvio de aprovação ignorado: inscrição não está mais aguardando pagamento', [
                    'notification_id' => $notification->id,
                    'inscription_id' => $inscription->id,
                    'status' => $inscription->status,
                ]);

                return false;
            }

            // Prazo venceu sem a pessoa ter sido avisada (envio original falhou):
            // reinicia para que o e-mail reenviado carregue um prazo real
            if (! $inscription->payment_deadline_at || $inscription->payment_deadline_at->isPast()) {
                $inscription->startPaymentDeadline();
                $inscription->save();
            }
        }

        $viewMap = [
            'inscription_received' => 'emails.inscription-received',
            'inscription_approved' => 'emails.inscription-approved',
            'inscription_waitlisted' => 'emails.inscription-waitlisted',
            'inscription_expired' => 'emails.inscription-expired',
            'inscription_confirmed' => 'emails.inscription-confirmed',
            'inscription_rejected' => 'emails.inscription-rejected',
            'inscription_cancelled' => 'emails.inscription-cancelled',
            'payment_reminder' => 'emails.payment-reminder',
            'social_request_submitted' => 'emails.social-request-submitted',
            'social_request_approved' => 'emails.social-request-approved',
            'social_request_rejected' => 'emails.social-request-rejected',
        ];

        $view = null;
        $viewData = [];

        if ($notification->channel === AppAnnouncementAudience::CHANNEL) {
            // A divulgação do app não depende de encontro (spec 2026-11-12-email-divulgacao-app-design, DA11)
            $view = 'emails.app-announcement';
            $viewData = ['name' => $inscription?->full_name, 'email' => $notification->recipient];
        } elseif ($inscription && $inscription->event && isset($viewMap[$notification->channel])) {
            $view = $viewMap[$notification->channel];
            $viewData = [
                'inscription' => $inscription,
                'event' => $inscription->event,
                'statusUrl' => route('inscricao.status', $inscription->token),
            ];
            if ($notification->channel === 'social_request_approved') {
                $viewData['amountFormatted'] = 'R$ '.number_format((float) $inscription->social_request_amount, 2, ',', '.');
            }
        } elseif ($notification->channel !== 'general') {
            Log::warning('Reenvio sem template HTML', [
                'notification_id' => $notification->id,
                'channel' => $notification->channel,
                'inscription_exists' => (bool) $inscription,
                'event_exists' => $inscription ? (bool) $inscription->event : false,
            ]);
        }

        $resendMetadata = array_merge($notification->metadata ?? [], [
            'resent_from' => $notification->id,
            'template_used' => $view !== null,
        ]);

        return $this->notificationService->sendEmail(
            $notification->recipient,
            $notification->subject ?? 'De Casa em Casa',
            $notification->message,
            null,
            $notification->channel,
            $resendMetadata,
            $view,
            $viewData
        );
    }

    private function resendWhatsApp(Notification $notification): bool
    {
        if ($notification->channel === 'inscription_approved') {
            $inscription = Inscription::find($notification->metadata['inscription_id'] ?? null);

            // Texto do WhatsApp é reenviado verbatim: com prazo vencido/ausente ele
            // avisaria "errado" e ainda armaria o guard do cron, expirando a pessoa
            // no minuto seguinte sem janela real
            if ($inscription && (
                ! $inscription->isApproved()
                || $inscription->payment_proof
                || ! $inscription->payment_deadline_at
                || $inscription->payment_deadline_at->isPast()
            )) {
                Log::warning('Reenvio de aprovação via WhatsApp ignorado: mensagem com prazo obsoleto', [
                    'notification_id' => $notification->id,
                    'inscription_id' => $inscription->id,
                    'status' => $inscription->status,
                ]);

                return false;
            }
        }

        return $this->notificationService->sendWhatsApp(
            $notification->recipient,
            $notification->message,
            null,
            $notification->channel,
            $notification->metadata ?? []
        );
    }
}
