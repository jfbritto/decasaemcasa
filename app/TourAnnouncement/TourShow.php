<?php

namespace App\TourAnnouncement;

use Carbon\CarbonImmutable;
use Illuminate\Support\Str;

/**
 * Um show da turnê à venda no TakeTicket, como o e-mail mostra (spec
 * 2026-12-24-divulgacao-turne-teatros-design, DT6, DT7 e DT11).
 */
final class TourShow
{
    public function __construct(
        public readonly string $key,
        public readonly string $slug,
        public readonly string $city,
        public readonly ?string $state,
        public readonly ?string $venue,
        public readonly CarbonImmutable $startsAt,
        public readonly ?string $bannerUrl,
        public readonly string $url,
    ) {}

    /**
     * "Belo Horizonte (MG)".
     */
    public function place(): string
    {
        return filled($this->state) ? "{$this->city} ({$this->state})" : $this->city;
    }

    /**
     * "Terça-feira, 2 de março de 2027, às 21h" (21h30 quando há minutos).
     */
    public function when(): string
    {
        $date = $this->startsAt->locale('pt_BR');
        $hour = $date->format('G').'h'.($date->minute > 0 ? $date->format('i') : '');

        return Str::ucfirst($date->translatedFormat('l, j \d\e F \d\e Y')).", às {$hour}";
    }

    /**
     * Com a data no texto, para a tabela do --dry-run.
     */
    public function shortDate(): string
    {
        return $this->startsAt->format('d/m/Y H\hi');
    }

    /**
     * "em Belo Horizonte", "no Rio de Janeiro" (city_prepositions no config).
     */
    public function inCity(): string
    {
        $key = Str::lower(Str::ascii($this->city));
        $preposition = config('tour_announcement.city_prepositions')[$key] ?? 'em';

        return "{$preposition} {$this->city}";
    }

    /**
     * Só valores simples, para o cache da página /turne (DT16): um objeto no
     * cache deixaria de abrir depois de um deploy que mude a classe.
     *
     * @return array<string, string|null>
     */
    public function toArray(): array
    {
        return [
            'key' => $this->key,
            'slug' => $this->slug,
            'city' => $this->city,
            'state' => $this->state,
            'venue' => $this->venue,
            'starts_at' => $this->startsAt->toIso8601String(),
            'banner_url' => $this->bannerUrl,
            'url' => $this->url,
        ];
    }

    /**
     * @param  array<string, mixed>  $data
     */
    public static function fromArray(array $data): self
    {
        return new self(
            key: (string) $data['key'],
            slug: (string) $data['slug'],
            city: (string) $data['city'],
            state: $data['state'] ?? null,
            venue: $data['venue'] ?? null,
            startsAt: CarbonImmutable::parse((string) $data['starts_at'])->setTimezone(config('tour_announcement.timezone')),
            bannerUrl: $data['banner_url'] ?? null,
            url: (string) $data['url'],
        );
    }
}
