<?php

namespace App\TourAnnouncement;

/**
 * Os shows da turnê como o TakeTicket diz agora (spec
 * 2026-12-24-divulgacao-turne-teatros-design, DT6): os que estão à venda e a
 * situação de cada chave do config, para o --dry-run.
 */
final class TourCatalog
{
    public const ON_SALE = 'à venda';

    public const SOLD_OUT = 'esgotado';

    public const OUT_OF_SALE = 'fora do período de venda';

    public const NO_FUTURE_DATE = 'sem data futura';

    public const NOT_LISTED = 'fora da API';

    /**
     * @param  array<string, TourShow>  $onSale  os que entram no e-mail, na ordem da data
     * @param  array<string, TourShow>  $listed  todos os que a lista devolveu com data futura, na ordem da data
     * @param  array<string, string>  $statuses  chave do config => situação
     */
    public function __construct(
        public readonly array $onSale,
        public readonly array $listed,
        public readonly array $statuses,
    ) {}
}
