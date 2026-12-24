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
}
