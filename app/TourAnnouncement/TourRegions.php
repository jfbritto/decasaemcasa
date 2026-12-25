<?php

namespace App\TourAnnouncement;

use Illuminate\Support\Str;

/**
 * Quais shows ficam perto de uma inscrição (spec
 * 2026-12-24-divulgacao-turne-teatros-design, DT4): (a) pelo encontro e (b)
 * pela cidade digitada, como palavra inteira, sem acento e sem caixa. Um termo
 * com exceção no config ("campinas", menos com "goiania") não conta quando o
 * texto tem a exceção.
 */
class TourRegions
{
    /** @var array<int, list<string>> */
    private array $byEvent;

    /** @var array<string, list<array{term: string, unless: ?string}>> chave do show => expressões dos termos */
    private array $patterns = [];

    public function __construct()
    {
        $this->byEvent = config('tour_announcement.by_event');
        $exceptions = [];
        foreach (config('tour_announcement.city_exceptions', []) as $term => $unless) {
            $exceptions[self::normalize($term)] = $unless;
        }

        foreach (config('tour_announcement.by_city') as $key => $terms) {
            foreach ($terms as $term) {
                $term = self::normalize($term);
                $this->patterns[$key][] = [
                    'term' => self::wordPattern([$term]),
                    'unless' => isset($exceptions[$term]) ? self::wordPattern($exceptions[$term]) : null,
                ];
            }
        }
    }

    /**
     * As chaves dos shows, sem repetir, a mais perto primeiro: as da cidade
     * digitada, na ordem em que aparecem no texto ("Campinas, São Paulo" dá
     * Campinas e depois SP; empate segue a ordem do by_city), e depois as do
     * encontro, na ordem do by_event. A primeira é o botão do recado (DT16).
     *
     * @return list<string>
     */
    public function showsFor(?int $eventId, ?string $cityNeighborhood): array
    {
        /** @var array<string, int> $byCity chave do show => onde o termo aparece no texto */
        $byCity = [];

        if (is_string($cityNeighborhood) && trim($cityNeighborhood) !== '') {
            $text = self::normalize($cityNeighborhood);

            foreach ($this->patterns as $key => $entries) {
                foreach ($entries as $entry) {
                    if (preg_match($entry['term'], $text, $match, PREG_OFFSET_CAPTURE) === 1
                        && ($entry['unless'] === null || preg_match($entry['unless'], $text) !== 1)) {
                        $byCity[$key] = min($byCity[$key] ?? PHP_INT_MAX, $match[0][1]);
                    }
                }
            }
        }

        // O sort do PHP 8 é estável: no empate fica a ordem do by_city
        asort($byCity);

        return array_values(array_unique([...array_keys($byCity), ...($this->byEvent[$eventId] ?? [])]));
    }

    /**
     * Minúsculas, sem acento e com os espaços repetidos juntados.
     */
    public static function normalize(string $text): string
    {
        return trim(preg_replace('/\s+/', ' ', Str::ascii(mb_strtolower($text))));
    }

    /**
     * Qualquer dos termos como palavra inteira: antes e depois, nada de letra
     * ou número ("leme" não pega "Lemes", "sc" não pega "Oscar").
     *
     * @param  list<string>  $terms
     */
    private static function wordPattern(array $terms): string
    {
        $alternatives = array_map(fn (string $term) => preg_quote(self::normalize($term), '/'), $terms);

        return '/(?<![a-z0-9])(?:'.implode('|', $alternatives).')(?![a-z0-9])/';
    }
}
