<?php

namespace Tests\Concerns;

use Illuminate\Http\Client\Factory;
use Illuminate\Http\Client\Request;
use Illuminate\Support\Facades\Http;

/**
 * A API pública do TakeTicket nos testes da divulgação da turnê (spec
 * 2026-12-24-divulgacao-turne-teatros-design, DT6): a lista e o detalhe de
 * cada show. Dados fictícios: os slugs são os do config, e o resto é inventado.
 */
trait FakesTourShows
{
    private const TOUR_CITIES = [
        'BH' => ['Belo Horizonte', 'MG', '2027-03-03'],
        'SP' => ['São Paulo', 'SP', '2027-03-04'],
        'CAMPINAS' => ['Campinas', 'SP', '2027-03-17'],
        'RIO' => ['Rio de Janeiro', 'RJ', '2027-03-18'],
        'VIX' => ['Vitória', 'ES', '2027-03-20'],
        'BSB' => ['Brasília', 'DF', '2027-04-09'],
        'GOIANIA' => ['Goiânia', 'GO', '2027-04-10'],
    ];

    /**
     * Um evento como a lista devolve. A data em UTC: 00:00Z é 21h do dia
     * anterior em Brasília.
     */
    protected function tourEvent(string $key, array $overrides = []): array
    {
        [$city, $state, $day] = self::TOUR_CITIES[$key];

        return array_merge([
            'id' => 100 + array_search($key, array_keys(self::TOUR_CITIES), true),
            'title' => "PRÉ-VENDA {$key} · TURNÊ VELUNORA 2027",
            'slug' => config("tour_announcement.shows.{$key}"),
            'location' => "Teatro Velunora {$city}",
            'city' => $city,
            'state' => $state,
            'start_date' => "{$day}T00:00:00.000000Z",
            'banner_url' => "https://taketicket.com.br/storage/banners/velunora-{$key}.jpg",
            'status' => 'published',
        ], $overrides);
    }

    /**
     * Um tipo de ingresso como o detalhe devolve, à venda de 01/12/2026 a 28/02/2027.
     */
    protected function tourTicketType(array $overrides = []): array
    {
        return array_merge([
            'id' => 1,
            'name' => 'Inteira',
            'price' => '120.00',
            'quantity' => 100,
            'available' => 40,
            'sale_start' => '2026-12-01T03:00:00.000000Z',
            'sale_end' => '2027-02-28T03:00:00.000000Z',
            'is_half_price' => false,
            'service_fee' => 9.6,
        ], $overrides);
    }

    /**
     * @param  list<string>|null  $keys  os shows que a lista devolve (todos, sem informar)
     * @param  list<array>  $extra  eventos a mais na lista (de outro slug, por exemplo)
     * @param  array<string, list<array>|int>  $ticketTypes  por chave: os tipos do detalhe, ou um status HTTP de erro
     */
    protected function fakeTourApi(?array $keys = null, array $extra = [], array $ticketTypes = []): void
    {
        $keys ??= array_keys(config('tour_announcement.shows'));
        $data = array_merge(array_map(fn (string $key) => $this->tourEvent($key), $keys), $extra);
        $events = collect($data)->keyBy('slug');
        $keyBySlug = array_flip(config('tour_announcement.shows'));

        // Um Http::fake() novo por cima de outro não troca a resposta: começa do zero
        Http::swap(new Factory);
        Http::preventStrayRequests();
        Http::fake([
            // O detalhe antes da lista: o padrão da lista também casaria com ele
            'taketicket.com.br/api/v1/events/*' => function (Request $request) use ($events, $keyBySlug, $ticketTypes) {
                $slug = rawurldecode(basename(parse_url($request->url(), PHP_URL_PATH)));
                $key = $keyBySlug[$slug] ?? null;
                $types = $key !== null ? ($ticketTypes[$key] ?? [$this->tourTicketType()]) : null;

                if (! $events->has($slug) || is_int($types)) {
                    return Http::response(['message' => 'Event not found'], is_int($types) ? $types : 404);
                }

                return Http::response($events[$slug] + ['ticket_types' => $types, 'custom_fields' => []]);
            },
            'taketicket.com.br/api/v1/events?*' => Http::response([
                'data' => $data,
                'links' => ['next' => null],
                'meta' => ['total' => count($data), 'per_page' => 15],
            ]),
        ]);
    }
}
