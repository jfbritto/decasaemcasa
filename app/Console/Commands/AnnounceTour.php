<?php

namespace App\Console\Commands;

use App\Models\MarketingOptOut;
use App\Models\Notification;
use App\Models\Participant;
use App\Participants\TourAnnouncementAudience;
use App\Participants\TourAnnouncementRecipient;
use App\Services\NotificationService;
use App\TourAnnouncement\PurchasedHashes;
use App\TourAnnouncement\TourCatalog;
use App\TourAnnouncement\TourShow;
use App\TourAnnouncement\TourShows;
use Illuminate\Console\Command;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Sleep;
use InvalidArgumentException;
use RuntimeException;

/**
 * Divulgação da turnê nos teatros por e-mail (spec
 * 2026-12-24-divulgacao-turne-teatros-design, DT13 e DT14), no molde do
 * inscriptions:announce-app. Disparo único, rodado à mão no servidor. Rodar de
 * novo só manda para quem ainda não recebeu.
 */
class AnnounceTour extends Command
{
    protected $signature = 'inscriptions:announce-tour
        {--to= : Manda um exemplo só para este e-mail, com todos os shows à venda}
        {--shows= : Com --to, só estes shows, na ordem dada (chaves do config separadas por vírgula, como BH ou SP,CAMPINAS)}
        {--dry-run : Mostra quem recebe, sem enviar nada}
        {--excluir-hashes= : Arquivo com os hashes de quem já comprou (CHAVE;sha256 ou sha256 por linha), obrigatório no envio}
        {--sem-excluir-compradores : Manda sem o arquivo de hashes, inclusive para quem já comprou}
        {--limite= : Manda só para as N primeiras pessoas da rodada; rodar de novo continua de onde parou}
        {--liberar-trava : Libera a trava de uma rodada que morreu no meio (SSH caiu) e não envia nada}';

    protected $description = 'Manda a divulgação dos shows da turnê perto de cada pessoa que se inscreveu no De Casa em Casa';

    private const MAX_CONSECUTIVE_FAILURES = 3;

    /** Erro do provedor que pede para esperar: limite por segundo (429) ou cota. */
    private const LIMIT_ERROR = '/\b429\b|too many requests|rate.?limit|quota/i';

    public const LOCK = 'inscriptions:announce-tour';

    public function handle(TourShows $tourShows, TourAnnouncementAudience $audience, NotificationService $notifications): int
    {
        if ($this->option('liberar-trava')) {
            Cache::lock(self::LOCK)->forceRelease();
            $this->info('Trava liberada. Confira antes que nenhuma rodada está rodando em outra sessão. Nada foi enviado.');

            return self::SUCCESS;
        }

        // "--to" sem valor chega como null: não pode cair no envio para todos
        $sample = $this->input->hasParameterOption('--to');
        $dryRun = (bool) $this->option('dry-run');

        if ($sample && $dryRun) {
            $this->error('Use uma opção de cada vez: --to ou --dry-run. Nada foi enviado.');

            return self::FAILURE;
        }

        if ($this->input->hasParameterOption('--shows') && ! $sample) {
            $this->error('Use --shows só com --to. Nada foi enviado.');

            return self::FAILURE;
        }

        $hashesPath = $this->option('excluir-hashes');
        if ($this->input->hasParameterOption('--excluir-hashes') && blank($hashesPath)) {
            $this->error('Informe o arquivo em --excluir-hashes. Nada foi enviado.');

            return self::FAILURE;
        }

        $withoutBuyers = (bool) $this->option('sem-excluir-compradores');
        if ($withoutBuyers && filled($hashesPath)) {
            $this->error('Use --excluir-hashes ou --sem-excluir-compradores, não os dois. Nada foi enviado.');

            return self::FAILURE;
        }

        // No envio de verdade, quem já comprou só recebe se isso for dito com todas as letras
        if (! $sample && ! $dryRun && blank($hashesPath) && ! $withoutBuyers) {
            $this->error('Falta o arquivo de quem já comprou: --excluir-hashes=<arquivo>. Para mandar sem ele, inclusive para quem já comprou, use --sem-excluir-compradores. Nada foi enviado.');

            return self::FAILURE;
        }

        $limit = $this->option('limite');
        if ($this->input->hasParameterOption('--limite') && (! is_string($limit) || ! ctype_digit($limit) || (int) $limit < 1)) {
            $this->error('O --limite precisa ser um número inteiro maior que zero. Nada foi enviado.');

            return self::FAILURE;
        }
        $limit = is_string($limit) ? (int) $limit : null;

        $problem = $this->sendingProblem();

        try {
            $catalog = $tourShows->catalog();
        } catch (RuntimeException $e) {
            $this->error($e->getMessage().' Nada foi enviado.');

            return self::FAILURE;
        }

        $shows = $catalog->onSale;

        // No --dry-run a tabela mostra a situação de cada show mesmo sem nenhum à venda
        if ($shows === [] && ! $dryRun) {
            $this->error('Nenhum show da turnê está à venda no TakeTicket agora. Nada foi enviado.');

            return self::FAILURE;
        }

        if ($sample) {
            return $this->sendSample((string) $this->option('to'), $problem, $shows, $notifications);
        }

        try {
            $purchased = filled($hashesPath) ? PurchasedHashes::fromFile((string) $hashesPath) : PurchasedHashes::none();
        } catch (InvalidArgumentException $e) {
            $this->error($e->getMessage().' Nada foi enviado.');

            return self::FAILURE;
        }

        $result = $audience->build($shows, $purchased);
        $this->report($catalog, $result);

        if (filled($hashesPath)) {
            $this->line("Arquivo de quem já comprou: {$purchased->count()} hash(es).");
        } else {
            $this->warn('Sem --excluir-hashes: quem já comprou também recebe.');
        }

        if ($dryRun) {
            if ($shows === []) {
                $this->warn('Nenhum show da turnê está à venda no TakeTicket agora: o envio de verdade não roda.');
            }
            if ($problem !== null) {
                $this->warn($problem.' Assim o envio de verdade não roda.');
            }

            return self::SUCCESS;
        }

        if ($problem !== null) {
            $this->error($problem.' Nada foi enviado.');

            return self::FAILURE;
        }

        $recipients = $result['recipients'];

        if ($recipients === []) {
            $this->info('Ninguém para receber.');

            return self::SUCCESS;
        }

        // Só os N primeiros: quem receber sai da lista, e a próxima rodada continua dali
        $left = 0;
        if ($limit !== null && $limit < count($recipients)) {
            $left = count($recipients) - $limit;
            $recipients = array_slice($recipients, 0, $limit);
            $this->line("Com --limite={$limit}: esta rodada manda para {$limit} de ".($limit + $left).' pessoa(s).');
        }

        if (! $this->confirm('Enviar a divulgação da turnê para '.count($recipients).' pessoa(s)?', false)) {
            $this->info('Nada foi enviado.');

            return self::SUCCESS;
        }

        // Duas rodadas ao mesmo tempo mandariam em dobro. A trava dura o tempo
        // estimado da rodada, e no mínimo 1 hora.
        $lock = Cache::lock(self::LOCK, max(3600, count($recipients) * 3));

        if (! $lock->get()) {
            $this->error('Já tem um envio da divulgação da turnê em andamento. Espere ele terminar. Nada foi enviado.');
            $this->line('Se a rodada anterior morreu no meio (o SSH caiu), confira que nenhuma outra está rodando e use --liberar-trava.');

            return self::FAILURE;
        }

        try {
            $code = $this->sendAll($recipients, $notifications);
        } finally {
            $lock->release();
        }

        if ($left > 0 && $code === self::SUCCESS) {
            $this->line("Ficaram {$left} pessoa(s) para a próxima rodada. Rode de novo (com ou sem --limite) para continuar.");
        }

        return $code;
    }

    /**
     * Sem mailer o sendEmail só registra "skipped"; com "log" ou "array" em
     * produção todos ficariam como recebidos sem receber nada; o link de "Não
     * quero mais receber" sai do APP_URL (DT14).
     */
    private function sendingProblem(): ?string
    {
        $mailer = config('mail.default');

        if (blank($mailer)) {
            return 'O envio de e-mail não está configurado (MAIL_MAILER vazio).';
        }

        if (! app()->environment('production')) {
            return null;
        }

        $transport = config("mail.mailers.{$mailer}.transport");
        if (in_array($transport, ['log', 'array'], true)) {
            return "O mailer \"{$mailer}\" não entrega e-mail de verdade (MAIL_MAILER).";
        }

        if (! str_starts_with((string) config('app.url'), 'https://')) {
            return 'O APP_URL precisa começar com https://, porque o link de "Não quero mais receber" sai dele.';
        }

        return null;
    }

    /**
     * @param  array<string, TourShow>  $shows
     */
    private function sendSample(string $to, ?string $problem, array $shows, NotificationService $notifications): int
    {
        if (filter_var(trim($to), FILTER_VALIDATE_EMAIL) === false) {
            $this->error('E-mail inválido em --to'.($to !== '' ? ": {$to}" : '').'. Nada foi enviado.');

            return self::FAILURE;
        }

        if ($problem !== null) {
            $this->error($problem.' Nada foi enviado.');

            return self::FAILURE;
        }

        // --shows: a prévia como uma pessoa de uma região recebe, na ordem dada
        if ($this->input->hasParameterOption('--shows')) {
            $keys = array_map(fn (string $key) => strtoupper(trim($key)), explode(',', (string) $this->option('shows')));
            $known = config('tour_announcement.shows');

            foreach ($keys as $key) {
                if (! isset($known[$key])) {
                    $this->error('Show desconhecido em --shows: "'.$key.'". As chaves são: '.implode(', ', array_keys($known)).'. Nada foi enviado.');

                    return self::FAILURE;
                }
                if (! isset($shows[$key])) {
                    $this->error("O show {$key} não está à venda no TakeTicket agora. Nada foi enviado.");

                    return self::FAILURE;
                }
            }

            $shows = array_intersect_key(array_replace(array_flip($keys), $shows), array_flip($keys));
        }

        $email = Participant::normalizeEmail($to);
        $metadata = ['sample' => true, 'shows' => array_keys($shows)];

        if (! $notifications->notifyTourAnnouncement($email, null, array_values($shows), $metadata)) {
            $this->error("Falha ao enviar o exemplo para {$email}. O erro está em Notificações, no painel.");

            return self::FAILURE;
        }

        $this->info("Exemplo enviado para {$email}, com ".count($shows).' show(s): '.implode(', ', array_keys($shows)).'.');

        return self::SUCCESS;
    }

    /**
     * @param  array{recipients: list<TourAnnouncementRecipient>, excluded: array<string, int>}  $result
     */
    private function report(TourCatalog $catalog, array $result): void
    {
        $people = array_fill_keys(array_keys(config('tour_announcement.shows')), 0);
        foreach ($result['recipients'] as $recipient) {
            foreach ($recipient->shows as $show) {
                $people[$show->key]++;
            }
        }

        $rows = [];
        foreach ($catalog->listed as $key => $show) {
            $rows[] = [$key, $show->place(), $show->shortDate(), $catalog->statuses[$key], $people[$key]];
        }
        foreach ($catalog->statuses as $key => $status) {
            if (! isset($catalog->listed[$key])) {
                $rows[] = [$key, '', '', $status, 0];
            }
        }

        $this->table(['Show', 'Cidade', 'Data', 'No TakeTicket', 'Pessoas que recebem'], $rows);

        $excluded = $result['excluded'];
        $this->line('Recebem: '.count($result['recipients']).' pessoa(s).');
        $this->line("Ficam de fora: {$excluded['no_show_nearby']} sem show perto, {$excluded['already_received']} já receberam, {$excluded['opted_out']} pediram para não receber, {$excluded['already_bought']} já compraram, {$excluded['show_unavailable']} sem show à venda agora, {$excluded['invalid_email']} com e-mail inválido.");
        $this->line($this->mailerDescription());
    }

    /**
     * O provedor de envio, para conferir antes do disparo. Nunca a senha.
     */
    private function mailerDescription(): string
    {
        $mailer = (string) config('mail.default');
        $transport = (string) config("mail.mailers.{$mailer}.transport");
        $host = config("mail.mailers.{$mailer}.host");

        return "Envio pelo mailer \"{$mailer}\" (transporte {$transport}".(filled($host) ? ", servidor {$host}" : '').'), de '.config('mail.from.address').'.';
    }

    /**
     * @param  list<TourAnnouncementRecipient>  $recipients
     */
    private function sendAll(array $recipients, NotificationService $notifications): int
    {
        $sent = 0;
        $failed = 0;
        $skipped = 0;
        $consecutiveFailures = 0;
        $stopReason = null;

        $bar = $this->output->createProgressBar(count($recipients));
        $bar->start();

        foreach ($recipients as $recipient) {
            // Pode ter recebido ou pedido para sair depois da lista montada
            if (TourAnnouncementAudience::alreadySent($recipient->email) || MarketingOptOut::contains($recipient->email)) {
                $skipped++;
                $bar->advance();

                continue;
            }

            // Folga para o limite por segundo do provedor de e-mail
            if ($sent + $failed > 0) {
                Sleep::for(1)->second();
            }

            $ok = $notifications->notifyTourAnnouncement($recipient->email, $recipient->name, $recipient->shows, [
                'inscription_id' => $recipient->inscriptionId,
                'shows' => array_map(fn (TourShow $show) => $show->key, $recipient->shows),
            ]);

            $bar->advance();

            if ($ok) {
                $sent++;
                $consecutiveFailures = 0;

                continue;
            }

            $failed++;
            $consecutiveFailures++;

            if ($this->isLimitError($recipient->email)) {
                $stopReason = 'O provedor de e-mail recusou por limite ou cota.';

                break;
            }

            if ($consecutiveFailures >= self::MAX_CONSECUTIVE_FAILURES) {
                $stopReason = 'Parei depois de '.self::MAX_CONSECUTIVE_FAILURES.' falhas seguidas, o que costuma ser cota ou limite do provedor de e-mail.';

                break;
            }
        }

        $bar->finish();
        $this->newLine(2);

        $this->info("Enviados: {$sent}. Falhas: {$failed}.");

        if ($skipped > 0) {
            $this->line("Pulados porque receberam ou pediram para não receber durante a rodada: {$skipped}.");
        }

        if ($stopReason !== null) {
            $this->warn($stopReason.' Rode de novo mais tarde: só quem não recebeu volta para a lista.');
        } elseif ($failed > 0) {
            $this->warn('Rode de novo para tentar quem falhou: só quem não recebeu volta para a lista.');
        }

        return $failed > 0 ? self::FAILURE : self::SUCCESS;
    }

    /**
     * A falha que acabou de ser registrada foi limite (429) ou cota do provedor?
     */
    private function isLimitError(string $email): bool
    {
        $error = Notification::query()
            ->where('type', 'email')
            ->where('channel', TourAnnouncementAudience::CHANNEL)
            ->where('status', 'failed')
            ->where('recipient', $email)
            ->latest('id')
            ->value('error_message');

        return is_string($error) && preg_match(self::LIMIT_ERROR, $error) === 1;
    }
}
