<?php

/*
 * Quem já comprou cada show da turnê, para o --excluir-hashes do
 * inscriptions:announce-tour (spec
 * docs/superpowers/specs/2026-12-24-divulgacao-turne-teatros-design.md, DT8).
 *
 * Roda NO SERVIDOR DO TAKETICKET, como www-data, com o PHP 8.4 de lá. Só lê:
 * tudo acontece numa transação READ ONLY do MySQL, desfeita no fim. Imprime
 * só "CHAVE;sha256(e-mail normalizado)", uma linha por pessoa e show, sem
 * nenhum e-mail em claro. O resumo (linhas por show) vai para o stderr.
 *
 * Quem conta como comprou: o dono da conta de um pedido pago e cada
 * participante de um ingresso válido ou já usado, dos 7 eventos da turnê da
 * organizadora ciriguela-sound. Pedido estornado (cancelled) não conta.
 *
 * Do Mac, na raiz do repositório do De Casa em Casa (o arquivo chega direto no
 * Mac, sem cópia no servidor):
 *
 *   ssh helpflux 'sudo -u www-data -H php8.4 -- /var/www/taketicket' \
 *     < scripts/taketicket-hashes-de-quem-comprou.php > ~/hashes-turne.txt
 */

// As mesmas chaves e slugs de config/tour_announcement.php do De Casa em Casa
const TOUR_SHOWS = [
    'BH' => 'pre-venda-turne-marcos-almeida-2027',
    'SP' => 'pre-venda-sp-turne-marcos-almeida-2027',
    'CAMPINAS' => 'pre-venda-campinas-turne-marcos-almeida-2027',
    'RIO' => 'pre-venda-rio-turne-marcos-almeida-2027',
    'VIX' => 'pre-venda-vix-turne-marcos-almeida-2027',
    'BSB' => 'pre-venda-bsb-turne-marcos-almeida-2027',
    'GOIANIA' => 'pre-venda-goiania-turne-marcos-almeida-2027',
];

const TOUR_ORGANIZER = 'ciriguela-sound';

function stop(string $message): never
{
    fwrite(STDERR, $message.PHP_EOL);
    exit(1);
}

$base = rtrim($argv[1] ?? '/var/www/taketicket', '/');

if (! is_file("{$base}/artisan") || ! is_file("{$base}/vendor/autoload.php")) {
    stop("Não achei o TakeTicket em {$base}.");
}

require "{$base}/vendor/autoload.php";
$app = require "{$base}/bootstrap/app.php";
$app->make(Illuminate\Contracts\Console\Kernel::class)->bootstrap();

$db = Illuminate\Support\Facades\DB::connection();
$db->unprepared('START TRANSACTION READ ONLY');

$lines = [];
$perShow = array_fill_keys(array_keys(TOUR_SHOWS), 0);

try {
    $organizerId = $db->table('organizers')->where('slug', TOUR_ORGANIZER)->value('id');

    if ($organizerId === null) {
        stop('Não achei a organizadora '.TOUR_ORGANIZER.'. Nada foi impresso.');
    }

    $keyByEventId = [];
    foreach ($db->table('events')->where('organizer_id', $organizerId)->whereIn('slug', array_values(TOUR_SHOWS))->get(['id', 'slug']) as $event) {
        $keyByEventId[(int) $event->id] = array_search($event->slug, TOUR_SHOWS, true);
    }

    foreach (array_diff(array_keys(TOUR_SHOWS), $keyByEventId) as $missing) {
        fwrite(STDERR, "Aviso: o evento de {$missing} não está no TakeTicket.".PHP_EOL);
    }

    $eventIds = array_keys($keyByEventId);

    $buyers = $db->table('orders')
        ->join('users', 'users.id', '=', 'orders.user_id')
        ->whereIn('orders.event_id', $eventIds)
        ->where('orders.status', 'paid')
        ->select(['orders.event_id', 'users.email'])
        ->get();

    $participants = $db->table('tickets')
        ->join('participants', 'participants.ticket_id', '=', 'tickets.id')
        ->whereIn('tickets.event_id', $eventIds)
        ->whereIn('tickets.status', ['valid', 'used'])
        ->select(['tickets.event_id', 'participants.email'])
        ->get();

    foreach ([$buyers, $participants] as $rows) {
        foreach ($rows as $row) {
            // A mesma normalização do De Casa em Casa: mb_strtolower(trim())
            $email = mb_strtolower(trim((string) $row->email));

            if ($email === '' || ! str_contains($email, '@')) {
                continue;
            }

            $lines[$keyByEventId[(int) $row->event_id].';'.hash('sha256', $email)] = true;
        }
    }
} finally {
    $db->unprepared('ROLLBACK');
}

$lines = array_keys($lines);
sort($lines);

foreach ($lines as $line) {
    echo $line, PHP_EOL;
    $perShow[strstr($line, ';', true)]++;
}

$summary = [];
foreach ($perShow as $key => $count) {
    $summary[] = "{$key} {$count}";
}
fwrite(STDERR, count($lines).' linha(s): '.implode(', ', $summary).'.'.PHP_EOL);
