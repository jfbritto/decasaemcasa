<?php

namespace App\TourAnnouncement;

use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\Log;
use Throwable;

/**
 * Os shows à venda para a página do recado do Marcos (spec
 * 2026-12-24-divulgacao-turne-teatros-design, DT16): a mesma regra do e-mail
 * (TourShows), com cache curto para não ler o TakeTicket a cada visita e sem
 * deixar a página cair quando ele não responde.
 */
class TourPageShows
{
    public const CACHE_KEY = 'tour_announcement:page_shows';

    /** Quanto tempo a lista lida fica guardada. */
    public const TTL = 300;

    /** Quanto tempo uma falha do TakeTicket fica guardada, para não insistir a cada visita. */
    public const FAILURE_TTL = 60;

    /** Segundos de espera por cada resposta do TakeTicket. */
    private const TIMEOUT = 5;

    public function __construct(private readonly TourShows $tourShows) {}

    /**
     * Os shows à venda, pela chave do config, na ordem da data; null quando o
     * TakeTicket não pôde ser lido.
     *
     * @return array<string, TourShow>|null
     */
    public function onSale(): ?array
    {
        $cached = $this->fromCache();
        if ($cached !== false) {
            return $cached;
        }

        try {
            $shows = $this->tourShows->withTimeout(self::TIMEOUT)->available();
        } catch (Throwable $e) {
            Log::warning('Página /turne sem os shows: o TakeTicket não respondeu como esperado.', ['error' => $e->getMessage()]);
            Cache::put(self::CACHE_KEY, ['shows' => null], self::FAILURE_TTL);

            return null;
        }

        Cache::put(self::CACHE_KEY, ['shows' => array_map(fn (TourShow $show) => $show->toArray(), $shows)], self::TTL);

        return $shows;
    }

    /**
     * Só as chaves pedidas que estão à venda, na ordem pedida (a mais perto da
     * pessoa primeiro); sem chave válida, todos os à venda.
     *
     * @param  array<string, TourShow>  $onSale
     * @param  list<string>  $keys
     * @return array<string, TourShow>
     */
    public static function only(array $onSale, array $keys): array
    {
        if ($keys === []) {
            return $onSale;
        }

        $shows = [];
        foreach ($keys as $key) {
            if (isset($onSale[$key])) {
                $shows[$key] = $onSale[$key];
            }
        }

        return $shows;
    }

    /**
     * As chaves do config que vieram em "shows=BH,SP"; o resto é ignorado.
     *
     * @return list<string>
     */
    public static function keysFrom(mixed $value): array
    {
        if (! is_string($value) || $value === '') {
            return [];
        }

        $known = config('tour_announcement.shows');
        $keys = array_map(fn (string $key) => strtoupper(trim($key)), explode(',', $value));

        return array_values(array_unique(array_filter($keys, fn (string $key) => isset($known[$key]))));
    }

    /**
     * @return array<string, TourShow>|null|false false quando não há nada guardado que sirva
     */
    private function fromCache(): array|null|false
    {
        $cached = Cache::get(self::CACHE_KEY);

        if (! is_array($cached) || ! array_key_exists('shows', $cached)) {
            return false;
        }
        if ($cached['shows'] === null) {
            return null;
        }

        try {
            $shows = [];
            foreach ($cached['shows'] as $data) {
                $show = TourShow::fromArray($data);
                $shows[$show->key] = $show;
            }

            return $shows;
        } catch (Throwable) {
            return false;
        }
    }
}
