<?php

namespace Tests\Feature;

use App\TourAnnouncement\PurchasedHashes;
use App\TourAnnouncement\TourCatalog;
use App\TourAnnouncement\TourShows;
use Illuminate\Http\Client\Factory as HttpFactory;
use Illuminate\Http\Client\Request;
use Illuminate\Support\Facades\Http;
use InvalidArgumentException;
use RuntimeException;
use Tests\Concerns\FakesTourShows;
use Tests\TestCase;

/**
 * Os shows lidos da API pública do TakeTicket (DT6 e DT7) e o arquivo de quem
 * já comprou (DT8), da spec 2026-12-24-divulgacao-turne-teatros-design.
 */
class TourShowsTest extends TestCase
{
    use FakesTourShows;

    protected function setUp(): void
    {
        parent::setUp();
        $this->travelTo('2026-12-24 12:00:00');
    }

    public function test_le_os_shows_da_api_na_ordem_da_data_com_a_hora_de_brasilia(): void
    {
        $this->fakeTourApi(['GOIANIA', 'BH']);

        $shows = app(TourShows::class)->available();

        $this->assertSame(['BH', 'GOIANIA'], array_keys($shows));
        $bh = $shows['BH'];
        $this->assertSame('pre-venda-turne-marcos-almeida-2027', $bh->slug);
        $this->assertSame('Belo Horizonte (MG)', $bh->place());
        // 2027-03-03T00:00Z é 2 de março, 21h, em Brasília
        $this->assertSame('Terça-feira, 2 de março de 2027, às 21h', $bh->when());
        $this->assertSame('Teatro Velunora Belo Horizonte', $bh->venue);
        $this->assertSame('https://taketicket.com.br/storage/banners/velunora-BH.jpg', $bh->bannerUrl);
        $this->assertSame(
            'https://taketicket.com.br/event/pre-venda-turne-marcos-almeida-2027?utm_source=decasaemcasa&utm_medium=email&utm_campaign=turne-2027',
            $bh->url
        );

        Http::assertSent(fn (Request $request) => $request->url() === 'https://taketicket.com.br/api/v1/events?organizer=ciriguela-sound');
    }

    public function test_show_ausente_de_outro_slug_passado_ou_sem_data_fica_de_fora(): void
    {
        $this->fakeTourApi(['SP', 'RIO'], [
            $this->tourEvent('BH', ['start_date' => '2026-12-01T00:00:00.000000Z']),
            $this->tourEvent('VIX', ['start_date' => null]),
            $this->tourEvent('BSB', ['slug' => 'outro-evento-velunora']),
        ]);

        $this->assertSame(['SP', 'RIO'], array_keys(app(TourShows::class)->available()));
    }

    public function test_hora_com_minutos_teatro_sem_travessao_e_banner_que_nao_e_https(): void
    {
        $this->fakeTourApi([], [
            $this->tourEvent('VIX', [
                'start_date' => '2027-03-20T22:30:00.000000Z',
                'location' => 'Teatro Velunora – Centro Cultural',
                'banner_url' => 'http://inseguro.example/banner.jpg',
            ]),
        ]);

        $vix = app(TourShows::class)->available()['VIX'];

        $this->assertSame('Sábado, 20 de março de 2027, às 19h30', $vix->when());
        $this->assertSame('Teatro Velunora, Centro Cultural', $vix->venue);
        $this->assertNull($vix->bannerUrl);
    }

    public function test_segue_a_proxima_pagina_repondo_a_organizadora(): void
    {
        // O "links.next" do TakeTicket vem sem o organizer (o paginate não leva a query)
        Http::preventStrayRequests();
        Http::fake([
            'taketicket.com.br/api/v1/events/*' => fn (Request $request) => Http::response(
                ['slug' => basename(parse_url($request->url(), PHP_URL_PATH)), 'ticket_types' => [$this->tourTicketType()]]
            ),
            'taketicket.com.br/api/v1/events?organizer=ciriguela-sound&page=2' => Http::response([
                'data' => [$this->tourEvent('SP')],
                'links' => ['next' => null],
            ]),
            'taketicket.com.br/api/v1/events?organizer=ciriguela-sound' => Http::response([
                'data' => [$this->tourEvent('BH')],
                'links' => ['next' => 'https://taketicket.com.br/api/v1/events?page=2'],
            ]),
        ]);

        $this->assertSame(['BH', 'SP'], array_keys(app(TourShows::class)->available()));
        Http::assertSent(fn (Request $request) => $request->url() === 'https://taketicket.com.br/api/v1/events?organizer=ciriguela-sound&page=2');
        Http::assertNotSent(fn (Request $request) => $request->url() === 'https://taketicket.com.br/api/v1/events?page=2');
    }

    public function test_esgotado_ou_fora_do_periodo_de_venda_sai_e_a_situacao_de_cada_show_fica_no_catalogo(): void
    {
        $this->fakeTourApi(['BH', 'SP', 'CAMPINAS', 'RIO', 'VIX'], [], [
            // Esgotado: dentro do período, sem ingresso
            'SP' => [$this->tourTicketType(['available' => 0])],
            // O lote acabou e o próximo ainda não abriu
            'CAMPINAS' => [
                $this->tourTicketType(['sale_end' => '2026-12-20T03:00:00.000000Z']),
                $this->tourTicketType(['sale_start' => '2027-01-10T03:00:00.000000Z']),
            ],
            // Meia esgotada, inteira à venda: está à venda
            'RIO' => [$this->tourTicketType(['available' => 0, 'is_half_price' => true]), $this->tourTicketType()],
            // Sem nenhum tipo de ingresso
            'VIX' => [],
        ]);

        $catalog = app(TourShows::class)->catalog();

        $this->assertSame(['BH', 'RIO'], array_keys($catalog->onSale));
        $this->assertSame([
            'BH' => TourCatalog::ON_SALE,
            'SP' => TourCatalog::SOLD_OUT,
            'CAMPINAS' => TourCatalog::OUT_OF_SALE,
            'RIO' => TourCatalog::ON_SALE,
            'VIX' => TourCatalog::OUT_OF_SALE,
            'BSB' => TourCatalog::NOT_LISTED,
            'GOIANIA' => TourCatalog::NOT_LISTED,
        ], $catalog->statuses);
        $this->assertSame(['BH', 'SP', 'CAMPINAS', 'RIO', 'VIX'], array_keys($catalog->listed));
    }

    public function test_detalhe_com_erro_ou_estranho_da_erro(): void
    {
        foreach ([500, 404] as $status) {
            $this->fakeTourApi(['BH', 'SP'], [], ['SP' => $status]);

            try {
                app(TourShows::class)->catalog();
                $this->fail("O detalhe com HTTP {$status} devia dar erro.");
            } catch (RuntimeException $e) {
                $this->assertSame("O TakeTicket não devolveu os ingressos do show SP (HTTP {$status}).", $e->getMessage());
            }
        }

        // Detalhe sem ticket_types ou de outro slug
        Http::swap(new HttpFactory);
        Http::fake([
            'taketicket.com.br/api/v1/events/*' => Http::response(['slug' => 'outro-evento-velunora', 'ticket_types' => []]),
            'taketicket.com.br/api/v1/events?*' => Http::response(['data' => [$this->tourEvent('BH')], 'links' => ['next' => null]]),
        ]);

        $this->expectExceptionMessage('O TakeTicket não devolveu os ingressos do show BH como esperado.');
        app(TourShows::class)->catalog();
    }

    public function test_api_fora_do_ar_ou_sem_json_da_erro(): void
    {
        Http::swap(new HttpFactory);
        Http::preventStrayRequests();
        Http::fake(['taketicket.com.br/*' => Http::sequence()->push('erro', 500)->push('<html>', 200)]);

        foreach ([1, 2] as $attempt) {
            try {
                app(TourShows::class)->available();
                $this->fail("A rodada {$attempt} devia dar erro.");
            } catch (RuntimeException $e) {
                $this->assertStringContainsString('O TakeTicket não devolveu a lista de shows', $e->getMessage());
            }
        }
    }

    public function test_arquivo_de_hashes_por_show_e_de_todos(): void
    {
        $ana = hash('sha256', 'ana@example.com');
        $bia = hash('sha256', 'bia@example.com');

        $hashes = PurchasedHashes::fromLines([
            '# gerado no TakeTicket',
            '',
            "BH;{$ana}",
            " goiania ; {$ana}\r",
            strtoupper($bia),
        ]);

        // O e-mail é normalizado antes do hash
        $this->assertTrue($hashes->bought('BH', ' Ana@Example.com'));
        $this->assertTrue($hashes->bought('GOIANIA', 'ana@example.com'));
        $this->assertFalse($hashes->bought('SP', 'ana@example.com'));
        $this->assertTrue($hashes->bought('SP', 'bia@example.com'));
        $this->assertFalse($hashes->bought('BH', 'caio@example.com'));
        $this->assertSame(3, $hashes->count());
    }

    public function test_arquivo_de_hashes_com_email_em_claro_ou_fora_do_formato_e_recusado_sem_mostrar_a_linha(): void
    {
        $hash = hash('sha256', 'ana@example.com');

        $cases = [
            [["BH;{$hash}", 'BH;ana@example.com'], 'e-mail em claro na linha 2'],
            [['BH;123'], 'linha 1 do arquivo de hashes não tem um sha256 válido'],
            [["PARIS;{$hash}"], 'linha 1 do arquivo de hashes tem uma chave de show que não existe'],
            [["BH;SP;{$hash}"], 'linha 1 do arquivo de hashes está fora do formato'],
        ];

        foreach ($cases as [$lines, $message]) {
            try {
                PurchasedHashes::fromLines($lines);
                $this->fail("Devia recusar: {$message}");
            } catch (InvalidArgumentException $e) {
                $this->assertStringContainsString($message, $e->getMessage());
                $this->assertStringNotContainsString('ana@example.com', $e->getMessage());
            }
        }

        $this->expectException(InvalidArgumentException::class);
        PurchasedHashes::fromFile('/caminho/que/nao/existe.txt');
    }
}
