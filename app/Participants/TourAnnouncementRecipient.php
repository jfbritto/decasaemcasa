<?php

namespace App\Participants;

use App\TourAnnouncement\TourShow;

/**
 * Uma pessoa da divulgação da turnê: o e-mail normalizado, o primeiro nome e a
 * inscrição mais recente, e os shows perto dela, na ordem da data.
 */
final class TourAnnouncementRecipient
{
    /**
     * @param  list<TourShow>  $shows
     */
    public function __construct(
        public readonly string $email,
        public readonly ?string $name,
        public readonly int $inscriptionId,
        public readonly array $shows,
    ) {}
}
