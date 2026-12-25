<?php

namespace App\Http\Controllers;

use App\TourAnnouncement\TourPageShows;
use App\TourAnnouncement\TourShow;
use App\TourAnnouncement\TourShows;
use Illuminate\Http\Request;
use Illuminate\Http\Response;

/**
 * A página do recado do Marcos (spec 2026-12-24-divulgacao-turne-teatros-design,
 * DT16): o vídeo e os shows à venda da pessoa ("?shows=BH,SP", só chaves do
 * config). Pública, sem login, sem formulário e sem dado pessoal. Fora dos
 * buscadores: é a página de uma campanha por e-mail.
 */
class TourPageController extends Controller
{
    private const UTM_CONTENT = 'pagina-video';

    public function __invoke(Request $request, TourPageShows $pageShows): Response
    {
        $onSale = $pageShows->onSale();
        $keys = TourPageShows::keysFrom($request->query('shows'));
        $shows = $onSale === null ? null : array_values(TourPageShows::only($onSale, $keys));

        return response()
            ->view('marketing.tour', [
                'shows' => $shows,
                'links' => $shows === null ? [] : array_combine(
                    array_map(fn (TourShow $show) => $show->key, $shows),
                    array_map(fn (TourShow $show) => TourShows::link($show->slug, self::UTM_CONTENT), $shows),
                ),
                'forPerson' => $keys !== [],
                'organizerUrl' => TourShows::organizerLink(self::UTM_CONTENT),
                'videoUrl' => asset(config('tour_announcement.video')),
                'posterUrl' => asset(config('tour_announcement.video_poster')),
            ])
            ->header('X-Robots-Tag', 'noindex, nofollow');
    }
}
