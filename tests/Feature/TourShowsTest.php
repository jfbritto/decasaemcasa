<?php

namespace Tests\Feature;

use App\TourAnnouncement\PurchasedHashes;
use App\TourAnnouncement\TourShows;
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

    public function test_segue_a_proxima_pagina(): void
    {
        Http::preventStrayRequests();
        Http::fake([
            'taketicket.com.br/api/v1/events?organizer=ciriguela-sound' => Http::response([
                'data' => [$this->tourEvent('BH')],
                'links' => ['next' => 'https://taketicket.com.br/api/v1/events?organizer=ciriguela-sound&page=2'],
            ]),
            'taketicket.com.br/api/v1/events?organizer=ciriguela-sound&page=2' => Http::response([
                'data' => [$this->tourEvent('SP')],
                'links' => ['next' => null],
            ]),
        ]);

        $this->assertSame(['BH', 'SP'], array_keys(app(TourShows::class)->available()));
    }

    public function test_api_fora_do_ar_ou_sem_json_da_erro(): void
    {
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
