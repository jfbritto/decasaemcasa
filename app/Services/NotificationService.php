<?php

namespace App\Services;

use App\Models\Event;
use App\Models\Inscription;
use App\Models\MarketingOptOut;
use App\Models\Notification;
use App\Models\User;
use App\Notifications\Push\ParticipantPush;
use App\Participants\AppAnnouncementAudience;
use App\Participants\TourAnnouncementAudience;
use App\TourAnnouncement\TourShow;
use App\TourAnnouncement\TourShows;
use Illuminate\Support\Facades\Log;
use Illuminate\Support\Facades\Mail;

class NotificationService
{
    /** O 409 invalid_idempotent_request do Resend, pelo nome ou pela mensagem. */
    private const RESEND_IDEMPOTENT_REPLAY = '/invalid_idempotent_request|idempotency key (?:was |has been )?used with a different (?:request )?payload/i';

    public function __construct(
        private readonly WhatsAppService $whatsAppService,
        // Push do app ao lado do e-mail (spec 2026-11-08-app-mobile-design, AM21 e AM22)
        private readonly ParticipantPush $push,
    ) {}

    /**
     * @param  ?string  $textView  a versão em texto puro, ao lado da view HTML
     * @param  array<string, string>  $headers  cabeçalhos que entram no lugar dos de sempre (o List-Unsubscribe da divulgação, por exemplo)
     */
    public function sendEmail(string $to, string $subject, string $message, ?User $user = null, ?string $channel = null, array $metadata = [], ?string $view = null, array $viewData = [], ?string $textView = null, array $headers = []): bool
    {
        try {
            $mailer = config('mail.default');
            if (empty($mailer)) {
                Log::warning('Mailer não configurado. Email não será enviado.', [
                    'to' => $to,
                    'subject' => $subject,
                ]);
                $this->logNotification('email', $channel ?? 'general', $to, $subject, $message, $user, $metadata, 'skipped', 'Mailer não configurado');

                return true;
            }

            $unsubscribeAddress = config('mail.from.address') ?? 'naoresponda@decasaemcasa.omarcosalmeida.com.br';
            $extraHeaders = $headers;
            $applyHeaders = function ($mail) use ($to, $subject, $unsubscribeAddress, $extraHeaders) {
                $mail->to($to)->subject($subject);
                $headers = $mail->getHeaders();
                $headers->addTextHeader('List-Unsubscribe', "<mailto:{$unsubscribeAddress}?subject=unsubscribe>");
                $headers->addTextHeader('List-Unsubscribe-Post', 'List-Unsubscribe=One-Click');
                $headers->addTextHeader('Auto-Submitted', 'auto-generated');
                $headers->addTextHeader('Precedence', 'bulk');
                foreach ($extraHeaders as $name => $value) {
                    $headers->remove($name);
                    $headers->addTextHeader($name, $value);
                }
            };

            if ($view) {
                Mail::mailer($mailer)->send($textView ? ['html' => $view, 'text' => $textView] : $view, $viewData, $applyHeaders);
            } else {
                Mail::mailer($mailer)->raw($message, $applyHeaders);
            }

            $this->logNotification('email', $channel ?? 'general', $to, $subject, $message, $user, $metadata, 'sent');

            return true;
        } catch (\Throwable $e) {
            // A mesma chave de idempotência com conteúdo diferente em 24 horas: o
            // Resend já aceitou este envio antes (o registro ficou "failed" por um
            // tempo esgotado, por exemplo). Conta como entregue, não como falha.
            if (isset($headers['Resend-Idempotency-Key']) && preg_match(self::RESEND_IDEMPOTENT_REPLAY, $e->getMessage()) === 1) {
                $this->logNotification('email', $channel ?? 'general', $to, $subject, $message, $user, $metadata + ['idempotent_replay' => true], 'sent');

                return true;
            }

            try {
                $this->logNotification('email', $channel ?? 'general', $to, $subject, $message, $user, $metadata, 'failed', $e->getMessage());
            } catch (\Throwable $logError) {
                Log::warning('Falha ao registrar log de notificação: '.$logError->getMessage());
            }
            Log::error('Erro ao enviar email: '.$e->getMessage(), [
                'to' => $to,
                'subject' => $subject,
                'trace' => $e->getTraceAsString(),
            ]);

            return false;
        }
    }

    public function sendWhatsApp(string $to, string $message, ?User $user = null, ?string $channel = null, array $metadata = []): bool
    {
        if (! $this->whatsAppService->isEnabled()) {
            return true;
        }

        try {
            $this->whatsAppService->send($to, $message);

            $this->logNotification('whatsapp', $channel ?? 'general', $to, null, $message, $user, $metadata, 'sent');

            return true;
        } catch (\Throwable $e) {
            try {
                $this->logNotification('whatsapp', $channel ?? 'general', $to, null, $message, $user, $metadata, 'failed', $e->getMessage());
            } catch (\Throwable $logError) {
                Log::warning('Falha ao registrar log de notificação: '.$logError->getMessage());
            }
            Log::error('Erro ao enviar WhatsApp: '.$e->getMessage(), [
                'to' => $to,
                'trace' => $e->getTraceAsString(),
            ]);

            return false;
        }
    }

    // =====================
    // INSCRIÇÕES - De Casa em Casa
    // =====================

    /**
     * Pós-Inscrição (status: pendente)
     */
    public function notifyInscriptionReceived(Inscription $inscription): void
    {
        $this->push->received($inscription);

        $event = $inscription->event;
        $statusUrl = route('inscricao.status', $inscription->token);

        // Email
        $subject = 'Inscrição recebida - De Casa em Casa';
        $message = "Inscrição recebida para {$inscription->full_name} - {$event->city}";

        $this->sendEmail(
            $inscription->email,
            $subject,
            $message,
            null,
            'inscription_received',
            ['inscription_id' => $inscription->id],
            'emails.inscription-received',
            ['inscription' => $inscription, 'event' => $event, 'statusUrl' => $statusUrl]
        );

        // WhatsApp
        $wa = "Olá {$inscription->full_name}! Recebemos sua inscrição para o encontro *De Casa em Casa* em *{$event->city}* ({$event->date->format('d/m/Y')}). ";
        $wa .= "Estamos em fase de curadoria e retornaremos em breve.\n\n";
        $wa .= "Lembrete: cada pessoa deve fazer sua própria inscrição, incluindo crianças e acompanhantes.\n\n";
        $wa .= "Acompanhe aqui: {$statusUrl}";

        $this->sendWhatsApp(
            $inscription->whatsapp,
            $wa,
            null,
            'inscription_received',
            ['inscription_id' => $inscription->id]
        );
    }

    /**
     * Aprovação (status: aprovado)
     */
    public function notifyInscriptionApproved(Inscription $inscription): void
    {
        $this->push->approved($inscription);

        $event = $inscription->event;
        $statusUrl = route('inscricao.status', $inscription->token);

        // Email
        $subject = "Aprovado(a)! Você tem {$inscription->payment_deadline_label} para garantir seu lugar - De Casa em Casa";
        $message = "Participação aprovada para {$inscription->full_name} - {$event->city}";

        $this->sendEmail(
            $inscription->email,
            $subject,
            $message,
            null,
            'inscription_approved',
            ['inscription_id' => $inscription->id],
            'emails.inscription-approved',
            ['inscription' => $inscription, 'event' => $event, 'statusUrl' => $statusUrl]
        );

        // WhatsApp
        $wa = "Olá {$inscription->full_name}! Sua participação no encontro *De Casa em Casa* em *{$event->city}* ({$event->date->format('d/m/Y')}) foi *aprovada*!\n\n";

        $deadlineTime = $inscription->payment_deadline_at?->format('H\hi');
        $deadlineDate = $inscription->payment_deadline_at?->format('d/m');
        $wa .= "⏳ *Atenção:* sua vaga fica reservada por *{$inscription->payment_deadline_label}*".($deadlineTime ? " (até às {$deadlineTime} de {$deadlineDate})" : '').". Se não recebermos seu comprovante nesse prazo, sua inscrição volta automaticamente para a fila de espera e seu lugar é liberado para a próxima pessoa.\n\n";

        $pixKey = config('services.pix.key');
        if ($pixKey) {
            $pixHolder = config('services.pix.holder', 'Marcos Almeida');
            $wa .= "Chave Pix: *{$pixKey}*\nTitular: {$pixHolder}\nValor de referência: *R$ 100,00*\n\n";
        }

        $wa .= "Não consegue contribuir com o valor de referência neste momento? Antes de fazer o Pix, você pode solicitar uma *contribuição social* no link de status, contando brevemente sua situação e o valor que consegue. Nossa equipe analisa e retorna. A vaga só é confirmada após aprovação e envio do comprovante.\n\n";

        $wa .= "Envie seu comprovante (ou solicite a contribuição social) pelo link: {$statusUrl}";

        $this->sendWhatsApp(
            $inscription->whatsapp,
            $wa,
            null,
            'inscription_approved',
            ['inscription_id' => $inscription->id]
        );
    }

    /**
     * Fila de Espera (status: fila_de_espera)
     */
    public function notifyInscriptionWaitlisted(Inscription $inscription): void
    {
        $this->push->waitlisted($inscription);

        $event = $inscription->event;
        $statusUrl = route('inscricao.status', $inscription->token);

        // Email
        $subject = 'Fila de Espera - De Casa em Casa';
        $message = "Fila de espera para {$inscription->full_name} - {$event->city}";

        $this->sendEmail(
            $inscription->email,
            $subject,
            $message,
            null,
            'inscription_waitlisted',
            ['inscription_id' => $inscription->id],
            'emails.inscription-waitlisted',
            ['inscription' => $inscription, 'event' => $event, 'statusUrl' => $statusUrl]
        );

        // WhatsApp
        $wa = "Olá {$inscription->full_name}! As vagas para o encontro *De Casa em Casa* em *{$event->city}* ({$event->date->format('d/m/Y')}) já foram preenchidas. ";
        $wa .= 'Você está na nossa *Fila de Espera* e avisaremos caso surja uma vaga. ';
        $wa .= "Acompanhe aqui: {$statusUrl}";

        $this->sendWhatsApp(
            $inscription->whatsapp,
            $wa,
            null,
            'inscription_waitlisted',
            ['inscription_id' => $inscription->id]
        );
    }

    /**
     * Prazo de pagamento vencido (aprovado -> fila_de_espera)
     */
    public function notifyInscriptionExpired(Inscription $inscription): void
    {
        $this->push->expired($inscription);

        $event = $inscription->event;
        $statusUrl = route('inscricao.status', $inscription->token);

        // Email
        $subject = 'Sua inscrição voltou para a fila de espera - De Casa em Casa';
        $message = "Prazo de pagamento vencido para {$inscription->full_name} - {$event->city}";

        $this->sendEmail(
            $inscription->email,
            $subject,
            $message,
            null,
            'inscription_expired',
            ['inscription_id' => $inscription->id],
            'emails.inscription-expired',
            ['inscription' => $inscription, 'event' => $event, 'statusUrl' => $statusUrl]
        );

        // WhatsApp
        $wa = "Olá {$inscription->full_name}! O prazo de {$inscription->payment_deadline_label} para envio do comprovante do encontro *De Casa em Casa* em *{$event->city}* terminou e sua vaga foi liberada para a próxima pessoa da fila. ";
        $wa .= "Sua inscrição voltou para a *fila de espera*. Se um lugar na sala se abrir, sua participação poderá ser aprovada novamente.\n\n";
        $wa .= "Já fez o Pix e não conseguiu enviar o comprovante a tempo? Nossa equipe pode reativar sua aprovação. Acompanhe aqui: {$statusUrl}";

        $this->sendWhatsApp(
            $inscription->whatsapp,
            $wa,
            null,
            'inscription_expired',
            ['inscription_id' => $inscription->id]
        );
    }

    /**
     * Rejeição (status: rejeitado)
     */
    public function notifyInscriptionRejected(Inscription $inscription): void
    {
        $this->push->rejected($inscription);

        $event = $inscription->event;
        $statusUrl = route('inscricao.status', $inscription->token);

        // Email
        $subject = 'Sobre sua inscrição - De Casa em Casa';
        $message = "Inscrição não aprovada para {$inscription->full_name} - {$event->city}";

        $this->sendEmail(
            $inscription->email,
            $subject,
            $message,
            null,
            'inscription_rejected',
            ['inscription_id' => $inscription->id],
            'emails.inscription-rejected',
            ['inscription' => $inscription, 'event' => $event, 'statusUrl' => $statusUrl]
        );

        // WhatsApp
        $wa = "Olá {$inscription->full_name}! Agradecemos muito o interesse em participar do encontro *De Casa em Casa* em *{$event->city}* ({$event->date->format('d/m/Y')}). ";
        $wa .= 'Infelizmente, não conseguimos incluir sua participação nesta edição. ';
        $wa .= 'Fique de olho nas próximas edições! Abraço da equipe De Casa em Casa.';

        $this->sendWhatsApp(
            $inscription->whatsapp,
            $wa,
            null,
            'inscription_rejected',
            ['inscription_id' => $inscription->id]
        );
    }

    /**
     * Cancelamento pelo participante (status: cancelado)
     */
    public function notifyInscriptionCancelledByAdmin(Inscription $inscription): void
    {
        $this->push->cancelledByAdmin($inscription);

        $event = $inscription->event;

        $subject = 'Inscrição cancelada - De Casa em Casa';
        $message = "Inscrição cancelada pelo admin para {$inscription->full_name} - {$event->city}";

        $this->sendEmail(
            $inscription->email,
            $subject,
            $message,
            null,
            'inscription_cancelled_by_admin',
            ['inscription_id' => $inscription->id],
            'emails.inscription-cancelled-by-admin',
            ['inscription' => $inscription, 'event' => $event]
        );

        $wa = "Olá {$inscription->full_name}! Sua inscrição para o encontro *De Casa em Casa* em *{$event->city}* ({$event->date->format('d/m/Y')}) foi cancelada. ";
        $wa .= 'Em caso de dúvidas, entre em contato conosco. Abraço da equipe De Casa em Casa.';

        $this->sendWhatsApp(
            $inscription->whatsapp,
            $wa,
            null,
            'inscription_cancelled_by_admin',
            ['inscription_id' => $inscription->id]
        );
    }

    public function notifyInscriptionCancelled(Inscription $inscription): void
    {
        $this->push->cancelledByParticipant($inscription);

        $event = $inscription->event;

        // Email
        $subject = 'Inscrição cancelada - De Casa em Casa';
        $message = "Inscrição cancelada por {$inscription->full_name} - {$event->city}";

        $this->sendEmail(
            $inscription->email,
            $subject,
            $message,
            null,
            'inscription_cancelled',
            ['inscription_id' => $inscription->id],
            'emails.inscription-cancelled',
            ['inscription' => $inscription, 'event' => $event]
        );

        // WhatsApp
        $wa = "Olá {$inscription->full_name}! Sua inscrição para o encontro *De Casa em Casa* em *{$event->city}* ({$event->date->format('d/m/Y')}) foi cancelada conforme solicitado. ";
        $wa .= 'Esperamos te ver em uma próxima edição! Abraço da equipe De Casa em Casa.';

        $this->sendWhatsApp(
            $inscription->whatsapp,
            $wa,
            null,
            'inscription_cancelled',
            ['inscription_id' => $inscription->id]
        );
    }

    /**
     * Confirmação (status: confirmado) — inclui endereço!
     */
    public function notifyInscriptionConfirmed(Inscription $inscription): void
    {
        $this->push->confirmed($inscription);

        $inscription->load('event');
        $event = $inscription->event;
        $statusUrl = route('inscricao.status', $inscription->token);

        // Email
        $subject = 'Confirmado! Prepare o coração - De Casa em Casa';
        $message = "Confirmação para {$inscription->full_name} - {$event->city}";

        $this->sendEmail(
            $inscription->email,
            $subject,
            $message,
            null,
            'inscription_confirmed',
            ['inscription_id' => $inscription->id],
            'emails.inscription-confirmed',
            ['inscription' => $inscription, 'event' => $event, 'statusUrl' => $statusUrl]
        );

        // WhatsApp
        $wa = "Olá {$inscription->full_name}! Você está *confirmado(a)* no encontro *De Casa em Casa*!\n\n";
        if ($event->full_address) {
            $wa .= "Endereço: {$event->full_address}\n";
        }
        if ($event->arrival_time) {
            $wa .= "Horário: {$event->arrival_time}\n";
        }
        $wa .= "Data: {$event->date->format('d/m/Y')}\n\n";
        if ($event->full_address) {
            $wa .= "⚠️ *IMPORTANTE:* Não divulgue este endereço. Não compartilhe em grupos. Este encontro é secreto. Somente pessoas com nome na lista poderão entrar.\n\n";
        }
        $wa .= "Prepare o coração! Detalhes: {$statusUrl}";

        $this->sendWhatsApp(
            $inscription->whatsapp,
            $wa,
            null,
            'inscription_confirmed',
            ['inscription_id' => $inscription->id]
        );
    }

    /**
     * Solicitação de contribuição social — recebida (confirmação para o participante)
     */
    public function notifySocialRequestSubmitted(Inscription $inscription): void
    {
        $this->push->socialSubmitted($inscription);

        $event = $inscription->event;
        $statusUrl = route('inscricao.status', $inscription->token);

        $subject = 'Recebemos sua solicitação - De Casa em Casa';
        $message = "Solicitação de contribuição social recebida de {$inscription->full_name} - {$event->city}";

        $this->sendEmail(
            $inscription->email,
            $subject,
            $message,
            null,
            'social_request_submitted',
            ['inscription_id' => $inscription->id],
            'emails.social-request-submitted',
            ['inscription' => $inscription, 'event' => $event, 'statusUrl' => $statusUrl]
        );

        $wa = "Olá {$inscription->full_name}! Recebemos sua *solicitação de contribuição social* para o encontro *De Casa em Casa* em *{$event->city}* ({$event->date->format('d/m/Y')}).\n\n";
        $wa .= "Nossa equipe vai analisar e logo retornaremos. Lembre-se: a vaga só é confirmada após a aprovação da solicitação *e* o envio do comprovante.\n\n";
        $wa .= "Acompanhe aqui: {$statusUrl}";

        $this->sendWhatsApp(
            $inscription->whatsapp,
            $wa,
            null,
            'social_request_submitted',
            ['inscription_id' => $inscription->id]
        );
    }

    /**
     * Solicitação de contribuição social — aprovada
     */
    public function notifySocialRequestApproved(Inscription $inscription): void
    {
        $this->push->socialApproved($inscription);

        $event = $inscription->event;
        $statusUrl = route('inscricao.status', $inscription->token);
        $amountFormatted = 'R$ '.number_format((float) $inscription->social_request_amount, 2, ',', '.');

        $subject = 'Solicitação de contribuição social aprovada - De Casa em Casa';
        $message = "Solicitação social aprovada para {$inscription->full_name} - {$event->city} - {$amountFormatted}";

        $this->sendEmail(
            $inscription->email,
            $subject,
            $message,
            null,
            'social_request_approved',
            ['inscription_id' => $inscription->id],
            'emails.social-request-approved',
            ['inscription' => $inscription, 'event' => $event, 'statusUrl' => $statusUrl, 'amountFormatted' => $amountFormatted]
        );

        $wa = "Olá {$inscription->full_name}! Sua *solicitação de contribuição social* para o encontro *De Casa em Casa* em *{$event->city}* foi *aprovada*!\n\n";
        $wa .= "Valor combinado: *{$amountFormatted}*\n\n";

        $pixKey = config('services.pix.key');
        if ($pixKey) {
            $pixHolder = config('services.pix.holder', 'Marcos Almeida');
            $wa .= "Chave Pix: *{$pixKey}*\nTitular: {$pixHolder}\n\n";
        }

        if ($inscription->social_request_admin_message) {
            $wa .= "Mensagem da equipe: {$inscription->social_request_admin_message}\n\n";
        }

        $wa .= "Após o pagamento, envie o comprovante pelo link para garantir sua vaga: {$statusUrl}";

        $this->sendWhatsApp(
            $inscription->whatsapp,
            $wa,
            null,
            'social_request_approved',
            ['inscription_id' => $inscription->id]
        );
    }

    /**
     * Solicitação de contribuição social — rejeitada
     */
    public function notifySocialRequestRejected(Inscription $inscription): void
    {
        $this->push->socialRejected($inscription);

        $event = $inscription->event;
        $statusUrl = route('inscricao.status', $inscription->token);

        $subject = 'Sobre sua solicitação - De Casa em Casa';
        $message = "Solicitação social não aprovada para {$inscription->full_name} - {$event->city}";

        $this->sendEmail(
            $inscription->email,
            $subject,
            $message,
            null,
            'social_request_rejected',
            ['inscription_id' => $inscription->id],
            'emails.social-request-rejected',
            ['inscription' => $inscription, 'event' => $event, 'statusUrl' => $statusUrl]
        );

        $wa = "Olá {$inscription->full_name}! Sobre sua solicitação de contribuição social para o encontro *De Casa em Casa* em *{$event->city}*: ";
        $wa .= "infelizmente não conseguimos aprová-la nesta edição.\n\n";

        if ($inscription->social_request_admin_message) {
            $wa .= "Mensagem da equipe: {$inscription->social_request_admin_message}\n\n";
        }

        $wa .= "Se ainda quiser participar, contribua com o valor que conseguir dentro da referência de R$ 100,00 e envie o comprovante: {$statusUrl}";

        $this->sendWhatsApp(
            $inscription->whatsapp,
            $wa,
            null,
            'social_request_rejected',
            ['inscription_id' => $inscription->id]
        );
    }

    /**
     * Notificar migração de evento
     */
    public function notifyInscriptionMigrated(Inscription $inscription, Event $destinationEvent, string $originEventName): void
    {
        $this->push->migrated($inscription, $destinationEvent);

        $statusUrl = route('inscricao.status', $inscription->token);

        $subject = 'Sua inscrição foi transferida - De Casa em Casa';
        $message = "Transferência de {$inscription->full_name} de {$originEventName} para {$destinationEvent->city}";

        $this->sendEmail(
            $inscription->email,
            $subject,
            $message,
            null,
            'inscription_migrated',
            ['inscription_id' => $inscription->id],
            'emails.inscription-migrated',
            ['inscription' => $inscription, 'destinationEvent' => $destinationEvent, 'originEventName' => $originEventName, 'statusUrl' => $statusUrl]
        );
    }

    /**
     * Notificar que o evento está esgotado
     */
    public function notifyEventFull(Inscription $inscription): void
    {
        $this->push->eventFull($inscription);

        $event = $inscription->event;
        $statusUrl = route('inscricao.status', $inscription->token);

        $subject = 'Vagas esgotadas - De Casa em Casa';
        $message = "Vagas esgotadas para {$inscription->full_name} - {$event->city}";

        $this->sendEmail(
            $inscription->email,
            $subject,
            $message,
            null,
            'event_full',
            ['inscription_id' => $inscription->id],
            'emails.inscription-event-full',
            ['inscription' => $inscription, 'event' => $event, 'statusUrl' => $statusUrl]
        );

        $wa = "Olá {$inscription->full_name}! Recebemos sua inscrição para o encontro *De Casa em Casa* em *{$event->city}* ({$event->date->format('d/m/Y')}). ";
        $wa .= "No momento, as vagas foram preenchidas. Caso haja alguma desistência, entraremos em contato. ";
        $wa .= "Fique de olho nas próximas edições! Acompanhe: {$statusUrl}";

        $this->sendWhatsApp(
            $inscription->whatsapp,
            $wa,
            null,
            'event_full',
            ['inscription_id' => $inscription->id]
        );
    }

    /**
     * Mensagem personalizada para confirmados
     */
    public function notifyCustomMessage(Inscription $inscription, string $subject, string $body): void
    {
        $this->push->customMessage($inscription, $subject, $body);

        $event = $inscription->event;

        $this->sendEmail(
            $inscription->email,
            $subject,
            $body,
            null,
            'custom_message',
            ['inscription_id' => $inscription->id],
            'emails.inscription-custom-message',
            ['inscription' => $inscription, 'event' => $event, 'body' => $body, 'subject' => $subject]
        );
    }

    /**
     * O e-mail de divulgação do app (spec 2026-11-12-email-divulgacao-app-design,
     * DA6 e DA7). Só e-mail: quem recebe ainda não tem o app.
     */
    public function notifyAppAnnouncement(string $email, ?string $name, array $metadata = []): bool
    {
        return $this->sendEmail(
            $email,
            'O De Casa em Casa agora tem app',
            'Aviso do app para '.(filled($name) ? $name : $email),
            null,
            AppAnnouncementAudience::CHANNEL,
            $metadata,
            'emails.app-announcement',
            ['name' => $name, 'email' => $email]
        );
    }

    /**
     * A divulgação da turnê nos teatros (spec 2026-12-24-divulgacao-turne-teatros-design,
     * DT11 e DT12). O List-Unsubscribe leva o link assinado de "Não quero mais
     * receber", que o List-Unsubscribe-Post usa para o descadastro de um clique.
     * A chave de idempotência faz o Resend descartar, por 24 horas, um segundo
     * envio para a mesma pessoa (uma nova tentativa depois de um tempo esgotado
     * que o Resend aceitou, por exemplo).
     *
     * @param  list<TourShow>  $shows
     */
    public function notifyTourAnnouncement(string $email, ?string $name, array $shows, array $metadata = []): bool
    {
        $unsubscribeUrl = MarketingOptOut::unsubscribeUrl($email);
        $headers = ['List-Unsubscribe' => "<{$unsubscribeUrl}>"];

        if (empty($metadata['sample'])) {
            $headers['Resend-Idempotency-Key'] = 'turne-2027-'.hash('sha256', $email);
        }

        // A capa do recado do Marcos leva à página com os shows desta pessoa (DT16)
        $keys = array_map(fn (TourShow $show) => $show->key, $shows);
        $videoPageUrl = TourShows::pageUrl($keys, 'video-email');

        return $this->sendEmail(
            $email,
            config('tour_announcement.subject'),
            'Divulgação da turnê para '.(filled($name) ? $name : $email).': '.implode(', ', $keys),
            null,
            TourAnnouncementAudience::CHANNEL,
            $metadata,
            'emails.tour-announcement',
            [
                'name' => $name,
                'shows' => array_values($shows),
                'unsubscribeUrl' => $unsubscribeUrl,
                'videoPageUrl' => $videoPageUrl,
                'coverUrl' => asset(config('tour_announcement.video_cover')),
            ],
            'emails.tour-announcement-text',
            $headers
        );
    }

    /**
     * O aviso do app do lembrete de comprovante, que o painel e o comando
     * inscriptions:send-payment-reminders mandam por e-mail direto (AM45).
     */
    public function pushPaymentReminder(Inscription $inscription): void
    {
        $this->push->paymentReminder($inscription);
    }

    private function logNotification(string $type, string $channel, string $recipient, ?string $subject, string $message, ?User $user, array $metadata, string $status, ?string $errorMessage = null): void
    {
        try {
            Notification::create([
                'user_id' => $user?->id,
                'type' => $type,
                'channel' => $channel,
                'recipient' => $recipient,
                'subject' => $subject,
                'message' => $message,
                'status' => $status,
                'error_message' => $errorMessage,
                'metadata' => $metadata,
                'sent_at' => $status === 'sent' ? now() : null,
            ]);
        } catch (\Throwable $e) {
            Log::warning("Falha ao salvar log de notificação ({$type}/{$channel}): ".$e->getMessage());
        }
    }
}
