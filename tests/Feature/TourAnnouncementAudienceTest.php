<?php

namespace Tests\Feature;

use App\Models\Event;
use App\Models\MarketingOptOut;
use App\Models\Notification;
use App\Participants\TourAnnouncementAudience;
use App\Participants\TourAnnouncementRecipient;
use App\TourAnnouncement\PurchasedHashes;
use App\TourAnnouncement\TourRegions;
use App\TourAnnouncement\TourShow;
use App\TourAnnouncement\TourShows;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\Concerns\FakesTourShows;
use Tests\Concerns\MakesInscriptions;
use Tests\TestCase;

/**
 * Quem recebe a divulgação da turnê e quais shows (spec
 * 2026-12-24-divulgacao-turne-teatros-design, DT2 a DT10). Dados fictícios.
 */
class TourAnnouncementAudienceTest extends TestCase
{
    use FakesTourShows;
    use MakesInscriptions;
    use RefreshDatabase;

    private Event $bh;

    private Event $rio;

    private Event $outro;

    private Event $teste;

    protected function setUp(): void
    {
        parent::setUp();
        $this->travelTo('2026-12-24 12:00:00');

        $this->bh = $this->makeEvent(['city' => 'Belo Horizonte']);
        $this->rio = $this->makeEvent(['city' => 'Rio de Janeiro']);
        $this->outro = $this->makeEvent(['city' => 'Velunora do Norte']);
        $this->teste = $this->makeEvent(['city' => 'Encontro de teste']);

        // Os ids do config são os de produção; aqui, os dos encontros de teste
        config([
            'tour_announcement.by_event' => [$this->bh->id => ['BH'], $this->rio->id => ['RIO', 'BH']],
            'tour_announcement.excluded_events' => [$this->teste->id],
        ]);
    }

    /**
     * @return array{recipients: list<TourAnnouncementRecipient>, excluded: array<string, int>}
     */
    private function build(?array $onSale = null, ?PurchasedHashes $purchased = null): array
    {
        $this->fakeTourApi($onSale);

        return app(TourAnnouncementAudience::class)->build(app(TourShows::class)->available(), $purchased ?? PurchasedHashes::none());
    }

    /**
     * @return array<string, list<string>> e-mail => chaves dos shows, pela ordem do e-mail
     */
    private function showsByEmail(array $result): array
    {
        $map = [];
        foreach ($result['recipients'] as $recipient) {
            $map[$recipient->email] = array_map(fn (TourShow $show) => $show->key, $recipient->shows);
        }
        ksort($map);

        return $map;
    }

    private function other(string $email, string $city, array $overrides = []): void
    {
        $this->makeInscription($this->outro, array_merge(['email' => $email, 'city_neighborhood' => $city], $overrides));
    }

    public function test_pelo_encontro_e_pela_cidade_somados_com_o_mais_perto_primeiro(): void
    {
        // (a) Pelo encontro: o do Rio dá Rio e BH
        $this->makeInscription($this->rio, ['email' => 'ana@example.com', 'city_neighborhood' => 'Bairro Velunora']);
        // (a) e (b) juntos: encontro de BH e mora em São Paulo
        $this->makeInscription($this->bh, ['email' => 'bia@example.com', 'city_neighborhood' => 'Pinheiros, São Paulo']);
        // (b) Só pela cidade, com acento, caixa e espaço sobrando
        $this->other('caio@example.com', '  ÁGUAS   CLARAS - DF ');
        $this->other('dani@example.com', 'Setor Bueno, Goiânia');
        $this->other('edu@example.com', 'Centro, Anápolis');
        // A cidade antes do estado: Campinas é a mais perto
        $this->other('fabi@example.com', 'Cambuí, Campinas, São Paulo');
        $this->other('gabi@example.com', 'Aparecida de Goiânia');

        $result = $this->build();

        // A mais perto primeiro (DT4 e DT16): a cidade digitada, na ordem do
        // texto, e depois o encontro, na ordem do config
        $this->assertSame([
            'ana@example.com' => ['RIO', 'BH'],
            'bia@example.com' => ['SP', 'BH'],
            'caio@example.com' => ['BSB'],
            'dani@example.com' => ['GOIANIA'],
            // Anápolis está nas duas listas: Goiânia, mais perto, vem antes no config
            'edu@example.com' => ['GOIANIA', 'BSB'],
            'fabi@example.com' => ['CAMPINAS', 'SP'],
            'gabi@example.com' => ['GOIANIA'],
        ], $this->showsByEmail($result));
    }

    public function test_cidade_so_como_palavra_inteira_e_sem_os_nomes_ambiguos(): void
    {
        $this->other('lemes@example.com', 'Vila Lemes');
        $this->other('serra@example.com', 'Serra, ES');
        $this->other('gama@example.com', 'Gama');
        $this->other('centro@example.com', 'Centro');
        $this->other('vitoria@example.com', 'Vitória/ES');
        $this->other('leme@example.com', 'Leme');

        $result = $this->build();

        $this->assertSame([
            'leme@example.com' => ['CAMPINAS'],
            'vitoria@example.com' => ['VIX'],
        ], $this->showsByEmail($result));
        $this->assertSame(4, $result['excluded']['no_show_nearby']);
    }

    public function test_uma_pessoa_por_email_com_o_primeiro_nome_da_inscricao_mais_recente(): void
    {
        $this->makeInscription($this->bh, ['email' => 'Maria@Example.com ', 'full_name' => 'Maria Antiga'])
            ->forceFill(['created_at' => now()->subWeek()])->save();
        $this->makeInscription($this->rio, ['email' => 'maria@example.com', 'full_name' => 'MARIANA DA VELUNORA'])
            ->forceFill(['created_at' => now()->subDay()])->save();

        $result = $this->build();

        $this->assertCount(1, $result['recipients']);
        $maria = $result['recipients'][0];
        $this->assertSame('maria@example.com', $maria->email);
        $this->assertSame('Mariana', $maria->name);
        // A inscrição mais recente (o encontro do Rio: Rio e BH) primeiro
        $this->assertSame(['RIO', 'BH'], array_map(fn (TourShow $show) => $show->key, $maria->shows));
        $this->assertSame(\App\Models\Inscription::where('full_name', 'MARIANA DA VELUNORA')->value('id'), $maria->inscriptionId);
    }

    public function test_status_e_encontros_que_entram_e_que_saem(): void
    {
        $this->makeInscription($this->bh, ['email' => 'rejeitada@example.com', 'status' => 'rejeitado']);
        $this->makeInscription($this->bh, ['email' => 'cancelada@example.com', 'status' => 'cancelado']);
        $this->makeInscription($this->bh, ['email' => 'fila@example.com', 'status' => 'fila_de_espera']);
        // Encontro de teste fora, mesmo com cidade que daria show
        $this->makeInscription($this->teste, ['email' => 'teste@example.com', 'city_neighborhood' => 'Belo Horizonte']);
        // Encontro excluído (soft delete) entra
        $excluido = $this->makeEvent(['city' => 'Contagem']);
        $this->makeInscription($excluido, ['email' => 'excluido@example.com', 'city_neighborhood' => 'Contagem']);
        $excluido->delete();
        // Encontro passado entra também
        $passado = $this->makeEvent(['city' => 'Betim', 'date' => now()->subYear(), 'status' => 'finished']);
        $this->makeInscription($passado, ['email' => 'passado@example.com', 'city_neighborhood' => 'Betim']);

        $result = $this->build();

        $this->assertEqualsCanonicalizing(
            ['cancelada@example.com', 'fila@example.com', 'excluido@example.com', 'passado@example.com'],
            array_keys($this->showsByEmail($result))
        );
    }

    public function test_email_invalido_fica_de_fora_e_e_contado(): void
    {
        $this->makeInscription($this->bh, ['email' => 'sem-arroba']);
        $this->makeInscription($this->bh, ['email' => 'joão@example.com']);
        $this->makeInscription($this->bh, ['email' => 'ok@example.com']);

        $result = $this->build();

        $this->assertSame(['ok@example.com'], array_keys($this->showsByEmail($result)));
        $this->assertSame(2, $result['excluded']['invalid_email']);
    }

    public function test_quem_ja_recebeu_e_quem_pediu_para_nao_receber_saem(): void
    {
        foreach (['recebeu', 'falhou', 'exemplo', 'saiu', 'outro'] as $nome) {
            $this->makeInscription($this->bh, ['email' => "{$nome}@example.com"]);
        }
        $this->log(' Recebeu@Example.com', 'sent');
        $this->log('falhou@example.com', 'failed');
        $this->log('exemplo@example.com', 'sent', ['sample' => true]);
        $this->log('outro@example.com', 'sent', [], 'app_announcement');
        MarketingOptOut::record('Saiu@example.com');

        $result = $this->build();

        $this->assertSame(['exemplo@example.com', 'falhou@example.com', 'outro@example.com'], array_keys($this->showsByEmail($result)));
        // Quem falhou vai para o fim da fila
        $this->assertSame('falhou@example.com', end($result['recipients'])->email);
        $this->assertSame(1, $result['excluded']['already_received']);
        $this->assertSame(1, $result['excluded']['opted_out']);
    }

    public function test_show_fora_da_api_sai_do_email_e_quem_fica_sem_show_nao_recebe(): void
    {
        $this->makeInscription($this->rio, ['email' => 'ana@example.com']);
        $this->makeInscription($this->bh, ['email' => 'bia@example.com', 'city_neighborhood' => 'Contagem']);

        // O show de BH esgotou: sai da API
        $result = $this->build(['SP', 'CAMPINAS', 'RIO', 'VIX', 'BSB', 'GOIANIA']);

        $this->assertSame(['ana@example.com' => ['RIO']], $this->showsByEmail($result));
        $this->assertSame(1, $result['excluded']['show_unavailable']);
    }

    public function test_quem_ja_comprou_perde_o_show_e_sem_show_restante_nao_recebe(): void
    {
        $this->makeInscription($this->rio, ['email' => 'ana@example.com']);
        $this->makeInscription($this->bh, ['email' => 'bia@example.com']);
        $this->makeInscription($this->bh, ['email' => 'caio@example.com']);

        $purchased = PurchasedHashes::fromLines([
            'BH;'.hash('sha256', 'ana@example.com'),
            'bh;'.strtoupper(hash('sha256', 'bia@example.com')),
            hash('sha256', 'caio@example.com'),
        ]);

        $result = $this->build(null, $purchased);

        $this->assertSame(['ana@example.com' => ['RIO']], $this->showsByEmail($result));
        $this->assertSame(2, $result['excluded']['already_bought']);
    }

    public function test_excecoes_de_cidade_com_nome_de_bairro_ou_cidade_de_outro_lugar(): void
    {
        $regions = new TourRegions;

        foreach ([
            // "campinas" não conta em Goiânia nem no Setor Campinas
            'Setor Campinas, Goiânia' => ['GOIANIA'],
            'Setor Campinas' => [],
            'Campinas - SP' => ['CAMPINAS'],
            // "São Paulo" como estado depois de outra cidade continua contando
            'Campinas, São Paulo' => ['SP', 'CAMPINAS'],
            // Bairros de BH
            'Bairro São Paulo, Belo Horizonte' => ['BH'],
            'São Bernardo - BH' => [],
            'Santo André, Belo Horizonte' => ['BH'],
            'Santo André - SP' => ['SP'],
            // São Gonçalo do Rio Abaixo (MG)
            'São Gonçalo do Rio Abaixo' => [],
            'São Gonçalo, RJ' => ['RIO'],
            // Espírito Santo do Pinhal (SP)
            'Espírito Santo do Pinhal' => [],
            'Vila Velha, Espírito Santo' => ['VIX'],
            // Santa Bárbara (MG)
            'Santa Bárbara - MG' => [],
            'Santa Bárbara, Minas Gerais' => [],
            "Santa Bárbara d'Oeste" => ['CAMPINAS'],
            // Trindade, bairro de Florianópolis
            'Trindade, Florianópolis' => [],
            'Trindade - SC' => [],
            'Trindade, GO' => ['GOIANIA'],
            // A exceção também é palavra inteira: "sc" não pega "Oscar"
            'Rua Oscar, Trindade' => ['GOIANIA'],
        ] as $city => $expected) {
            $this->assertEqualsCanonicalizing($expected, $regions->showsFor(null, $city), $city);
        }
    }

    public function test_regras_vem_do_config(): void
    {
        config(['tour_announcement.by_city' => ['VIX' => ['velunora do norte']]]);

        $this->assertSame(['VIX'], (new TourRegions)->showsFor(null, 'Velunora do Norte'));
        $this->assertSame(['BH'], (new TourRegions)->showsFor($this->bh->id, null));
        $this->assertSame([], (new TourRegions)->showsFor(null, 'São Paulo'));
    }

    private function log(string $recipient, string $status, array $metadata = [], string $channel = TourAnnouncementAudience::CHANNEL): void
    {
        Notification::create([
            'type' => 'email',
            'channel' => $channel,
            'recipient' => $recipient,
            'subject' => 'A turnê Todo Santo Dia passa perto de você',
            'message' => 'Divulgação da turnê',
            'status' => $status,
            'metadata' => $metadata,
            'sent_at' => $status === 'sent' ? now() : null,
        ]);
    }
}
