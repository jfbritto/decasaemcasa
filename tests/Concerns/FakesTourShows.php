<?php

namespace Tests\Concerns;

use Illuminate\Http\Client\Factory;
use Illuminate\Support\Facades\Http;

/**
 * A API pública do TakeTicket nos testes da divulgação da turnê (spec
 * 2026-12-24-divulgacao-turne-teatros-design, DT6). Dados fictícios: os slugs
 * são os do config, e o resto é inventado.
 */
trait FakesTourShows
{
    /**
     * Um evento como a API devolve. A data em UTC: 00:00Z é 21h do dia
     * anterior em Brasília.
     */
    protected function tourEvent(string $key, array $overrides = []): array
    {
        $cities = [
            'BH' => ['Belo Horizonte', 'MG', '2027-03-03'],
            'SP' => ['São Paulo', 'SP', '2027-03-04'],
            'CAMPINAS' => ['Campinas', 'SP', '2027-03-17'],
            'RIO' => ['Rio de Janeiro', 'RJ', '2027-03-18'],
            'VIX' => ['Vitória', 'ES', '2027-03-20'],
            'BSB' => ['Brasília', 'DF', '2027-04-09'],
            'GOIANIA' => ['Goiânia', 'GO', '2027-04-10'],
        ];
        [$city, $state, $day] = $cities[$key];
        $slug = config("tour_announcement.shows.{$key}");

        return array_merge([
            'id' => 100 + array_search($key, array_keys($cities), true),
            'title' => "PRÉ-VENDA {$key} · TURNÊ VELUNORA 2027",
            'slug' => $slug,
            'location' => "Teatro Velunora {$city}",
            'city' => $city,
            'state' => $state,
            'start_date' => "{$day}T00:00:00.000000Z",
            'banner_url' => "https://taketicket.com.br/storage/banners/velunora-{$key}.jpg",
            'status' => 'published',
        ], $overrides);
    }

    /**
     * @param  list<string>|null  $keys  os shows que a API devolve (todos, sem informar)
     * @param  list<array>  $extra  eventos a mais (de outro slug, por exemplo)
     */
    protected function fakeTourApi(?array $keys = null, array $extra = []): void
    {
        $keys ??= array_keys(config('tour_announcement.shows'));
        $data = array_merge(array_map(fn (string $key) => $this->tourEvent($key), $keys), $extra);

        // Um Http::fake() novo por cima de outro não troca a resposta: começa do zero
        Http::swap(new Factory);
        Http::preventStrayRequests();
        Http::fake([
            'taketicket.com.br/api/v1/events*' => Http::response([
                'data' => $data,
                'links' => ['next' => null],
                'meta' => ['total' => count($data)],
            ]),
        ]);
    }
}
