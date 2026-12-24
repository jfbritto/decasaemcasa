<?php

namespace App\TourAnnouncement;

use Carbon\CarbonImmutable;
use Illuminate\Support\Facades\Http;
use RuntimeException;
use Throwable;

/**
 * Os shows da turnê à venda agora, lidos da API pública do TakeTicket na hora
 * do disparo (spec 2026-12-24-divulgacao-turne-teatros-design, DT6 e DT7).
 * Show que não vem na API, sem data ou com a data no passado fica de fora.
 */
class TourShows
{
    private const MAX_PAGES = 10;

    /**
     * Os shows à venda, pela chave do config, na ordem da data.
     *
     * @return array<string, TourShow>
     *
     * @throws RuntimeException quando a API não responde ou não devolve JSON
     */
    public function available(): array
    {
        $keyBySlug = array_flip(config('tour_announcement.shows'));
        $timezone = config('tour_announcement.timezone');
        $shows = [];

        foreach ($this->events() as $event) {
            $slug = is_array($event) ? ($event['slug'] ?? null) : null;

            if (! is_string($slug) || ! isset($keyBySlug[$slug]) || ! is_string($event['start_date'] ?? null) || ! is_string($event['city'] ?? null)) {
                continue;
            }

            try {
                $startsAt = CarbonImmutable::parse($event['start_date'])->setTimezone($timezone);
            } catch (Throwable) {
                continue;
            }

            if ($startsAt->lessThanOrEqualTo(now())) {
                continue;
            }

            $key = $keyBySlug[$slug];
            $shows[$key] = new TourShow(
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

        uasort($shows, fn (TourShow $a, TourShow $b) => $a->startsAt <=> $b->startsAt);

        return $shows;
    }

    /**
     * O link do show com o UTM da campanha (DT7).
     */
    public static function link(string $slug): string
    {
        $base = str_replace('{slug}', rawurlencode($slug), config('tour_announcement.event_url'));

        return $base.'?'.http_build_query(config('tour_announcement.utm'));
    }

    /**
     * @return list<mixed>
     */
    private function events(): array
    {
        $events = [];
        $url = config('tour_announcement.api_url');

        for ($page = 0; $page < self::MAX_PAGES && is_string($url) && $url !== ''; $page++) {
            try {
                $response = Http::acceptJson()->timeout(20)->get($url);
            } catch (Throwable $e) {
                throw new RuntimeException('Não consegui falar com o TakeTicket: '.$e->getMessage(), previous: $e);
            }

            $body = $response->json();

            if (! $response->successful() || ! is_array($body) || ! is_array($body['data'] ?? null)) {
                throw new RuntimeException("O TakeTicket não devolveu a lista de shows (HTTP {$response->status()}).");
            }

            array_push($events, ...array_values($body['data']));
            $url = $body['links']['next'] ?? null;
        }

        return $events;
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
