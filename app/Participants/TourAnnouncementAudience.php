<?php

namespace App\Participants;

use App\Models\Inscription;
use App\Models\MarketingOptOut;
use App\Models\Notification;
use App\Models\Participant;
use App\TourAnnouncement\PurchasedHashes;
use App\TourAnnouncement\TourRegions;
use App\TourAnnouncement\TourShow;
use Illuminate\Support\Str;

/**
 * Quem recebe a divulgação da turnê e quais shows (spec
 * 2026-12-24-divulgacao-turne-teatros-design, DT2 a DT10). Só leitura.
 */
class TourAnnouncementAudience
{
    public const CHANNEL = 'tour_announcement';

    public function __construct(private readonly TourRegions $regions) {}

    /**
     * Cada pessoa entra numa só contagem, nesta ordem: e-mail inválido, sem show
     * perto, pediram para não receber, já receberam, sem show à venda agora, já
     * compraram.
     *
     * @param  array<string, TourShow>  $shows  os shows à venda agora, pela chave
     * @return array{
     *     recipients: list<TourAnnouncementRecipient>,
     *     excluded: array{invalid_email: int, no_show_nearby: int, opted_out: int, already_received: int, show_unavailable: int, already_bought: int}
     * }
     */
    public function build(array $shows, PurchasedHashes $purchased): array
    {
        // Qualquer status menos rejeitado, inclusive de encontro excluído; sem os de teste (DT2)
        $byEmail = Inscription::query()
            ->where('status', '!=', 'rejeitado')
            ->whereNotIn('event_id', config('tour_announcement.excluded_events'))
            ->orderByDesc('created_at')
            ->orderByDesc('id')
            ->get(['id', 'event_id', 'full_name', 'email', 'city_neighborhood', 'created_at'])
            ->filter(fn (Inscription $inscription) => is_string($inscription->email) && trim($inscription->email) !== '')
            ->groupBy(fn (Inscription $inscription) => Participant::normalizeEmail($inscription->email));

        $optedOut = MarketingOptOut::emailSet();
        $log = $this->announcementLog();

        $recipients = [];
        $excluded = ['invalid_email' => 0, 'no_show_nearby' => 0, 'opted_out' => 0, 'already_received' => 0, 'show_unavailable' => 0, 'already_bought' => 0];

        foreach ($byEmail as $email => $inscriptions) {
            $email = (string) $email;

            if (filter_var($email, FILTER_VALIDATE_EMAIL) === false) {
                $excluded['invalid_email']++;

                continue;
            }

            // A soma das duas regras em todas as inscrições da pessoa (DT4)
            $nearby = $inscriptions
                ->flatMap(fn (Inscription $inscription) => $this->regions->showsFor($inscription->event_id, $inscription->city_neighborhood))
                ->unique()
                ->values()
                ->all();

            if ($nearby === []) {
                $excluded['no_show_nearby']++;

                continue;
            }
            if (isset($optedOut[$email])) {
                $excluded['opted_out']++;

                continue;
            }
            if (isset($log['sent'][$email])) {
                $excluded['already_received']++;

                continue;
            }

            $onSale = array_values(array_filter($nearby, fn (string $key) => isset($shows[$key])));

            if ($onSale === []) {
                $excluded['show_unavailable']++;

                continue;
            }

            $notBought = array_values(array_filter($onSale, fn (string $key) => ! $purchased->bought($key, $email)));

            if ($notBought === []) {
                $excluded['already_bought']++;

                continue;
            }

            // Na ordem das regras, a mais perto primeiro (DT4): o botão do recado leva ao primeiro (DT16)
            $personShows = array_map(fn (string $key) => $shows[$key], $notBought);

            $latest = $inscriptions->first();
            $recipients[] = new TourAnnouncementRecipient(
                email: $email,
                name: self::firstName($latest->full_name),
                inscriptionId: $latest->id,
                shows: $personShows,
            );
        }

        // Quem já falhou vai para o fim, como na DA10. O usort é estável.
        usort($recipients, fn (TourAnnouncementRecipient $a, TourAnnouncementRecipient $b) => isset($log['failed'][$a->email]) <=> isset($log['failed'][$b->email]));

        return ['recipients' => $recipients, 'excluded' => $excluded];
    }

    /**
     * "MARIA DA SILVA" e "maria" viram "Maria".
     */
    public static function firstName(?string $fullName): ?string
    {
        $first = Str::of((string) $fullName)->squish()->explode(' ')->first();

        return filled($first) ? mb_convert_case(mb_strtolower($first), MB_CASE_TITLE) : null;
    }

    /**
     * Já recebeu de verdade (DT10): o exemplo do --to não conta.
     */
    public static function alreadySent(string $email): bool
    {
        return Notification::query()
            ->where('type', 'email')
            ->where('channel', self::CHANNEL)
            ->where('status', 'sent')
            ->where('recipient', $email)
            ->get(['recipient', 'metadata'])
            ->contains(fn (Notification $notification) => empty($notification->metadata['sample'])
                && Participant::normalizeEmail($notification->recipient) === $email);
    }

    /**
     * Os e-mails que já receberam de verdade e os que já falharam. A comparação
     * é no PHP: a collation de notifications.recipient ignora acento.
     *
     * @return array{sent: array<string, true>, failed: array<string, true>}
     */
    private function announcementLog(): array
    {
        $log = ['sent' => [], 'failed' => []];

        Notification::query()
            ->where('type', 'email')
            ->where('channel', self::CHANNEL)
            ->whereIn('status', ['sent', 'failed'])
            ->get(['recipient', 'status', 'metadata'])
            ->reject(fn (Notification $notification) => ! empty($notification->metadata['sample']))
            ->each(function (Notification $notification) use (&$log) {
                $log[$notification->status][Participant::normalizeEmail($notification->recipient)] = true;
            });

        return $log;
    }
}
