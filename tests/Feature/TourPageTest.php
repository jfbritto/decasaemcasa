<?php

namespace Tests\Feature;

use App\TourAnnouncement\TourPageShows;
use Illuminate\Http\Client\Factory;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\Http;
use Tests\Concerns\FakesTourShows;
use Tests\TestCase;

/**
 * A página do recado do Marcos (spec 2026-12-24-divulgacao-turne-teatros-design, DT16).
 */
class TourPageTest extends TestCase
{
    use FakesTourShows;

    protected function setUp(): void
    {
        parent::setUp();
        $this->travelTo('2026-12-24 12:00:00');
        Cache::forget(TourPageShows::CACHE_KEY);
    }

    public function test_responde_200_com_o_video_e_os_shows_a_venda(): void
    {
        $this->fakeTourApi();

        $response = $this->get('/turne')
            ->assertOk()
            ->assertHeader('X-Robots-Tag', 'noindex, nofollow')
            ->assertSee('<meta name="robots" content="noindex, nofollow">', false)
            ->assertSee('Um recado do Marcos')
            ->assertSee('<video class="block w-full h-auto" controls playsinline preload="metadata" poster="http://localhost/images/recado-turne-2027-poster.jpg"', false)
            ->assertSee('<source src="http://localhost/videos/recado-turne-2027.mp4" type="video/mp4">', false)
            ->assertSee('Os shows à venda')
            ->assertSeeInOrder(['Belo Horizonte (MG)', 'São Paulo (SP)', 'Campinas (SP)', 'Rio de Janeiro (RJ)', 'Vitória (ES)', 'Brasília (DF)', 'Goiânia (GO)'])
            ->assertSee('href="https://taketicket.com.br/event/pre-venda-turne-marcos-almeida-2027?utm_source=decasaemcasa&amp;utm_medium=email&amp;utm_campaign=turne-2027&amp;utm_content=pagina-video"', false)
            ->assertSee('Meia-entrada para quem tem direito, na página do show.');

        $html = $response->getContent();
        $this->assertSame(7, substr_count($html, 'Garantir meu ingresso'));
        // Sem formulário, sem login, sem preço
        $this->assertStringNotContainsString('<form', $html);
        $this->assertStringNotContainsString('R$', $html);
        $this->assertStringNotContainsString('—', strip_tags(explode('<body', $html)[1]));

        // Os arquivos que a página e o e-mail usam estão no repositório
        $this->assertFileExists(public_path(config('tour_announcement.video')));
        $this->assertFileExists(public_path(config('tour_announcement.video_poster')));
        $this->assertFileExists(public_path(config('tour_announcement.video_cover')));
    }

    public function test_mostra_so_os_shows_pedidos_na_ordem_pedida_e_so_os_a_venda(): void
    {
        $this->fakeTourApi(null, [], ['CAMPINAS' => [$this->tourTicketType(['available' => 0])]]);

        $this->get('/turne?shows=sp,BH')
            ->assertOk()
            ->assertSee('Estes são os seus links especiais')
            ->assertSeeInOrder(['São Paulo (SP)', 'Belo Horizonte (MG)'])
            ->assertDontSee('Rio de Janeiro')
            ->assertDontSee('Campinas (SP)');

        $this->get('/turne?shows=BH')
            ->assertOk()
            ->assertSee('Este é o seu link especial')
            ->assertSee('Belo Horizonte (MG)')
            ->assertDontSee('São Paulo')
            ->assertDontSee('pre-venda-sp-turne');

        // Campinas esgotou: sai mesmo pedido
        $this->get('/turne?shows=BH,CAMPINAS')
            ->assertOk()
            ->assertSee('Este é o seu link especial')
            ->assertDontSee('Campinas (SP)');

        // Só Campinas, que esgotou: o caminho é a página da Ciriguela no TakeTicket
        $this->get('/turne?shows=CAMPINAS')
            ->assertOk()
            ->assertSee('Este show não está à venda agora.')
            ->assertSee('href="https://taketicket.com.br/organizador/ciriguela-sound?utm_source=decasaemcasa&amp;utm_medium=email&amp;utm_campaign=turne-2027&amp;utm_content=pagina-video"', false)
            ->assertDontSee('Garantir meu ingresso');
    }

    public function test_sem_shows_ou_com_chave_invalida_mostra_todos_os_a_venda(): void
    {
        $this->fakeTourApi(['BH', 'SP']);

        foreach (['/turne', '/turne?shows=', '/turne?shows=XYZ', '/turne?shows=xyz,,', '/turne?shows[]=BH', '/turne?shows=<b>BH</b>'] as $url) {
            $this->get($url)
                ->assertOk()
                ->assertSee('Os shows à venda')
                ->assertSeeInOrder(['Belo Horizonte (MG)', 'São Paulo (SP)'])
                ->assertDontSee('<b>BH</b>', false);
        }
    }

    public function test_com_a_api_fora_mostra_o_video_e_o_link_da_ciriguela_sem_erro(): void
    {
        Http::swap(new Factory);
        Http::preventStrayRequests();
        Http::fake(['taketicket.com.br/*' => Http::response('erro', 500)]);

        foreach (['/turne', '/turne?shows=BH'] as $url) {
            $this->get($url)
                ->assertOk()
                ->assertSee('videos/recado-turne-2027.mp4')
                ->assertSee('Os ingressos da turnê estão no TakeTicket.')
                ->assertSee('Ver os shows da turnê')
                ->assertSee('https://taketicket.com.br/organizador/ciriguela-sound?utm_source=decasaemcasa', false)
                ->assertDontSee('Garantir meu ingresso')
                ->assertDontSee('Belo Horizonte (MG)');
        }

        // A falha fica guardada um minuto: a segunda visita não insiste
        Http::assertSentCount(1);

        // Depois do minuto, tenta de novo; o TakeTicket voltou
        $this->travel(TourPageShows::FAILURE_TTL + 1)->seconds();
        $this->fakeTourApi(['BH']);
        $this->get('/turne')->assertOk()->assertSee('Belo Horizonte (MG)');
    }

    public function test_a_lista_fica_guardada_alguns_minutos(): void
    {
        $this->fakeTourApi(['BH', 'SP']);

        $this->get('/turne')->assertOk()->assertSee('São Paulo (SP)');
        // A lista e o detalhe dos dois shows
        Http::assertSentCount(3);

        // SP esgotou, mas a página ainda usa o que guardou
        $this->fakeTourApi(['BH', 'SP'], [], ['SP' => [$this->tourTicketType(['available' => 0])]]);
        $this->get('/turne?shows=BH,SP')->assertOk()->assertSee('São Paulo (SP)');
        Http::assertSentCount(0);

        // Passado o tempo, lê de novo e SP sai
        $this->travel(TourPageShows::TTL + 1)->seconds();
        $this->get('/turne?shows=BH,SP')->assertOk()->assertDontSee('São Paulo (SP)')->assertSee('Belo Horizonte (MG)');
        Http::assertSentCount(3);
    }

    public function test_o_cache_so_guarda_valores_simples(): void
    {
        $this->fakeTourApi(['BH']);
        $this->get('/turne')->assertOk();

        $cached = Cache::get(TourPageShows::CACHE_KEY);
        $this->assertSame(['key', 'slug', 'city', 'state', 'venue', 'starts_at', 'banner_url', 'url'], array_keys($cached['shows']['BH']));
        $this->assertSame('Terça-feira, 2 de março de 2027, às 21h', app(TourPageShows::class)->onSale()['BH']->when());

        // Algo estranho no cache é lido de novo do TakeTicket, sem erro
        Cache::put(TourPageShows::CACHE_KEY, ['shows' => [['key' => 'BH']]], 300);
        $this->get('/turne')->assertOk()->assertSee('Belo Horizonte (MG)');
    }
}
