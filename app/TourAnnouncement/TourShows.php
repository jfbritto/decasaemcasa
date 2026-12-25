<?php

namespace App\TourAnnouncement;

use Carbon\CarbonImmutable;
use Illuminate\Http\Client\Response;
use Illuminate\Support\Facades\Http;
use RuntimeException;
use Throwable;

/**
 * Os shows da turnê à venda agora, lidos da API pública do TakeTicket na hora
 * do disparo (spec 2026-12-24-divulgacao-turne-teatros-design, DT6 e DT7).
 *
 * A lista (GET /api/v1/events) traz todo evento publicado e futuro, sem olhar
 * o estoque nem as datas de venda. Por isso cada show da lista é conferido no
 * detalhe (GET /api/v1/events/{slug}): só está à venda com algum tipo de
 * ingresso com "available" maior que zero e agora entre "sale_start" e
 * "sale_end", a mesma regra do TicketType::isOnSale do TakeTicket.
 */
class TourShows
{
    private const MAX_PAGES = 10;

    /** Segundos de espera por cada resposta do TakeTicket. */
    private int $timeout = 20;

    /**
     * Uma cópia que espera menos por resposta: a página /turne não pode
     * segurar quem a abriu (DT16).
     */
    public function withTimeout(int $seconds): static
    {
        $copy = clone $this;
        $copy->timeout = $seconds;

        return $copy;
    }

    /**
     * Os shows à venda, pela chave do config, na ordem da data.
     *
     * @return array<string, TourShow>
     *
     * @throws RuntimeException quando a lista ou um detalhe não vem como esperado
     */
    public function available(): array
    {
        return $this->catalog()->onSale;
    }

    /**
     * @throws RuntimeException quando a lista ou um detalhe não vem como esperado
     */
    public function catalog(): TourCatalog
    {
        $keyBySlug = array_flip(config('tour_announcement.shows'));
        $timezone = config('tour_announcement.timezone');
        $statuses = array_fill_keys(array_keys(config('tour_announcement.shows')), TourCatalog::NOT_LISTED);
        $listed = [];

        foreach ($this->events() as $event) {
            $slug = is_array($event) ? ($event['slug'] ?? null) : null;

            if (! is_string($slug) || ! isset($keyBySlug[$slug]) || ! is_string($event['city'] ?? null)) {
                continue;
            }

            $key = $keyBySlug[$slug];
            $startsAt = self::date($event['start_date'] ?? null, $timezone);

            if ($startsAt === null || $startsAt->lessThanOrEqualTo(now())) {
                $statuses[$key] = TourCatalog::NO_FUTURE_DATE;

                continue;
            }

            $listed[$key] = new TourShow(
                key: $key,
                slug: $slug,
                city: trim($event['city']),
                state: self::text($event['state'] ?? null),
                venue: self::venue($event['location'] ?? null),
                startsAt: $startsAt,
                bannerUrl: self::https($event['banner_url'] ?? null),
                url: self::link($slug),
            );
        }

        uasort($listed, fn (TourShow $a, TourShow $b) => $a->startsAt <=> $b->startsAt);

        $onSale = [];
        foreach ($listed as $key => $show) {
            $statuses[$key] = $this->saleStatus($show);

            if ($statuses[$key] === TourCatalog::ON_SALE) {
                $onSale[$key] = $show;
            }
        }

        return new TourCatalog($onSale, $listed, $statuses);
    }

    /**
     * O link do show com o UTM da campanha (DT7); o "utm_content" diz de onde
     * veio o clique quando não é o e-mail (a página do vídeo, DT16).
     */
    public static function link(string $slug, ?string $content = null): string
    {
        $base = str_replace('{slug}', rawurlencode($slug), config('tour_announcement.event_url'));

        return $base.'?'.http_build_query(self::utm($content));
    }

    /**
     * A página do recado do Marcos com os shows da pessoa (DT16): só as chaves
     * do config na URL, nada pessoal. "shows=BH,SP" com as vírgulas à vista.
     *
     * @param  list<string>  $keys
     */
    public static function pageUrl(array $keys, string $content): string
    {
        $keys = array_values(array_filter($keys, fn (string $key) => isset(config('tour_announcement.shows')[$key])));
        $query = ($keys !== [] ? 'shows='.implode(',', array_map('rawurlencode', $keys)).'&' : '').http_build_query(self::utm($content));

        return url(route('turne', [], false)).'?'.$query;
    }

    /**
     * A página da Ciriguela no TakeTicket, com o UTM.
     */
    public static function organizerLink(string $content): string
    {
        return config('tour_announcement.organizer_url').'?'.http_build_query(self::utm($content));
    }

    /**
     * @return array<string, string>
     */
    private static function utm(?string $content): array
    {
        return config('tour_announcement.utm') + ($content !== null ? ['utm_content' => $content] : []);
    }

    /**
     * À venda, esgotado ou fora do período de venda, pelo detalhe do show.
     */
    private function saleStatus(TourShow $show): string
    {
        $url = str_replace('{slug}', rawurlencode($show->slug), config('tour_announcement.api_event_url'));
        $body = $this->json($url, "os ingressos do show {$show->key}");

        if (($body['slug'] ?? null) !== $show->slug || ! is_array($body['ticket_types'] ?? null)) {
            throw new RuntimeException("O TakeTicket não devolveu os ingressos do show {$show->key} como esperado.");
        }

        $windowOpen = false;

        foreach ($body['ticket_types'] as $type) {
            $start = self::date(is_array($type) ? ($type['sale_start'] ?? null) : null, 'UTC');
            $end = self::date(is_array($type) ? ($type['sale_end'] ?? null) : null, 'UTC');

            if ($start === null || $end === null || ! now()->between($start, $end)) {
                continue;
            }

            $windowOpen = true;

            if (is_numeric($type['available'] ?? null) && (int) $type['available'] > 0) {
                return TourCatalog::ON_SALE;
            }
        }

        return $windowOpen ? TourCatalog::SOLD_OUT : TourCatalog::OUT_OF_SALE;
    }

    /**
     * Todas as páginas da lista. O "links.next" do TakeTicket perde o filtro
     * da organizadora (o paginate não leva a query adiante), então a página
     * seguinte é pedida no endereço do config, só trocando o "page".
     *
     * @return list<mixed>
     */
    private function events(): array
    {
        $events = [];
        $base = config('tour_announcement.api_url');
        $url = $base;

        for ($page = 1; $page <= self::MAX_PAGES && $url !== null; $page++) {
            $body = $this->json($url, 'a lista de shows');

            if (! is_array($body['data'] ?? null)) {
                throw new RuntimeException('O TakeTicket não devolveu a lista de shows como esperado.');
            }

            array_push($events, ...array_values($body['data']));

            $next = $body['links']['next'] ?? null;
            parse_str((string) parse_url(is_string($next) ? $next : '', PHP_URL_QUERY), $nextQuery);
            $url = isset($nextQuery['page']) && ctype_digit((string) $nextQuery['page']) && (int) $nextQuery['page'] > $page
                ? self::withPage($base, (int) $nextQuery['page'])
                : null;
        }

        return $events;
    }

    /**
     * @return array<mixed>
     */
    private function json(string $url, string $what): array
    {
        try {
            /** @var Response $response */
            $response = Http::acceptJson()->connectTimeout(min(10, $this->timeout))->timeout($this->timeout)->get($url);
        } catch (Throwable $e) {
            throw new RuntimeException("Não consegui ler {$what} no TakeTicket: ".$e->getMessage(), previous: $e);
        }

        $body = $response->json();

        if (! $response->successful() || ! is_array($body)) {
            throw new RuntimeException("O TakeTicket não devolveu {$what} (HTTP {$response->status()}).");
        }

        return $body;
    }

    private static function withPage(string $url, int $page): string
    {
        $parts = parse_url($url);
        parse_str($parts['query'] ?? '', $query);
        $query['page'] = $page;

        return strtok($url, '?').'?'.http_build_query($query);
    }

    private static function date(mixed $value, string $timezone): ?CarbonImmutable
    {
        if (! is_string($value) || trim($value) === '') {
            return null;
        }

        try {
            return CarbonImmutable::parse($value)->setTimezone($timezone);
        } catch (Throwable) {
            return null;
        }
    }

    private static function text(mixed $value): ?string
    {
        return is_string($value) && trim($value) !== '' ? trim($value) : null;
    }

    /**
     * O nome do teatro sem travessão (o e-mail não usa): "Teatro Glória – Centro
     * Cultural" vira "Teatro Glória, Centro Cultural".
     */
    private static function venue(mixed $value): ?string
    {
        $venue = self::text($value);

        return $venue === null ? null : preg_replace('/\s*[\x{2013}\x{2014}]\s*/u', ', ', $venue);
    }

    private static function https(mixed $value): ?string
    {
        $url = self::text($value);

        return $url !== null && str_starts_with($url, 'https://') ? $url : null;
    }
}
