<?php

namespace App\TourAnnouncement;

use Illuminate\Support\Str;

/**
 * Quais shows ficam perto de uma inscrição (spec
 * 2026-12-24-divulgacao-turne-teatros-design, DT4): (a) pelo encontro e (b)
 * pela cidade digitada, como palavra inteira, sem acento e sem caixa.
 */
class TourRegions
{
    /** @var array<int, list<string>> */
    private array $byEvent;

    /** @var array<string, string> chave do show => expressão regular dos termos */
    private array $patterns = [];

    public function __construct()
    {
        $this->byEvent = config('tour_announcement.by_event');

        foreach (config('tour_announcement.by_city') as $key => $terms) {
            $alternatives = array_map(fn (string $term) => preg_quote(self::normalize($term), '/'), $terms);
            // Antes e depois do termo, nada de letra ou número: "leme" não pega "Lemes"
            $this->patterns[$key] = '/(?<![a-z0-9])(?:'.implode('|', $alternatives).')(?![a-z0-9])/';
        }
    }

    /**
     * @return list<string> as chaves dos shows, sem repetir
     */
    public function showsFor(?int $eventId, ?string $cityNeighborhood): array
    {
        $keys = $this->byEvent[$eventId] ?? [];

        if (is_string($cityNeighborhood) && trim($cityNeighborhood) !== '') {
            $text = self::normalize($cityNeighborhood);

            foreach ($this->patterns as $key => $pattern) {
                if (preg_match($pattern, $text) === 1) {
                    $keys[] = $key;
                }
            }
        }

        return array_values(array_unique($keys));
    }

    /**
     * Minúsculas, sem acento e com os espaços repetidos juntados.
     */
    public static function normalize(string $text): string
    {
        return trim(preg_replace('/\s+/', ' ', Str::ascii(mb_strtolower($text))));
    }
}
