<?php

namespace Tests\Feature;

use App\Console\Commands\AnnounceTour;
use App\Models\Event as Encontro;
use App\Models\Inscription;
use App\Models\MarketingOptOut;
use App\Models\Notification;
use App\Participants\TourAnnouncementAudience;
use App\Services\NotificationResendService;
use App\Services\NotificationService;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Http\Client\Factory as HttpFactory;
use Illuminate\Mail\Events\MessageSent;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\Event;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Facades\Mail;
use Illuminate\Support\Sleep;
use Symfony\Component\Mailer\Exception\TransportException;
use Symfony\Component\Mailer\SentMessage;
use Symfony\Component\Mailer\Transport\AbstractTransport;
use Symfony\Component\Mime\Email;
use Tests\Concerns\FakesTourShows;
use Tests\Concerns\MakesInscriptions;
use Tests\TestCase;

/**
 * O comando da divulgação da turnê (spec 2026-12-24-divulgacao-turne-teatros-design,
 * DT11 a DT14), no molde do AnnounceAppCommandTest.
 */
class AnnounceTourCommandTest extends TestCase
{
    use FakesTourShows;
    use MakesInscriptions;
    use RefreshDatabase;

    private const SUBJECT = 'Feliz Natal! Seu link especial da pré-venda chegou';

    private Encontro $bh;

    private Encontro $rio;

    protected function setUp(): void
    {
        parent::setUp();
        $this->travelTo('2026-12-24 12:00:00');
        Sleep::fake();

        $this->bh = $this->makeEvent(['city' => 'Belo Horizonte']);
        $this->rio = $this->makeEvent(['city' => 'Rio de Janeiro']);
        // Os ids do config são os de produção: aqui, os dos encontros de teste
        config([
            'tour_announcement.by_event' => [$this->bh->id => ['BH'], $this->rio->id => ['RIO', 'BH']],
            'tour_announcement.excluded_events' => [],
        ]);

        $this->fakeTourApi();
    }

    protected function tearDown(): void
    {
        Sleep::fake(false);
        parent::tearDown();
    }

    private function twoPeople(): void
    {
        $this->makeInscription($this->rio, ['full_name' => 'ana velunora', 'email' => 'ana@example.com']);
        $this->makeInscription($this->bh, ['full_name' => 'Bia Velunora', 'email' => 'bia@example.com', 'city_neighborhood' => 'Savassi, Belo Horizonte']);
    }

    private function sentCount(): int
    {
        return Notification::where('channel', TourAnnouncementAudience::CHANNEL)->where('status', 'sent')->count();
    }

    /**
     * @return list<Email>
     */
    private function messages(): array
    {
        return app('mail.manager')->mailer('array')->getSymfonyTransport()->messages()
            ->map(fn ($sent) => $sent->getOriginalMessage())
            ->values()
            ->all();
    }

    private function hashesFile(array $lines): string
    {
        $path = tempnam(sys_get_temp_dir(), 'hashes-turne-');
        file_put_contents($path, implode("\n", $lines)."\n");

        return $path;
    }

    public function test_dry_run_nao_envia_e_mostra_os_numeros(): void
    {
        $this->twoPeople();
        // Sem show perto
        $this->makeInscription($this->makeEvent(['city' => 'Velunora']), ['email' => 'longe@example.com', 'city_neighborhood' => 'Velunora do Sul']);
        // Pediu para não receber
        $this->makeInscription($this->bh, ['email' => 'saiu@example.com']);
        MarketingOptOut::record('saiu@example.com');

        $this->artisan('inscriptions:announce-tour --dry-run')
            ->expectsTable(['Show', 'Cidade', 'Data', 'No TakeTicket', 'Pessoas que recebem'], [
                ['BH', 'Belo Horizonte (MG)', '02/03/2027 21h00', 'à venda', 2],
                ['SP', 'São Paulo (SP)', '03/03/2027 21h00', 'à venda', 0],
                ['CAMPINAS', 'Campinas (SP)', '16/03/2027 21h00', 'à venda', 0],
                ['RIO', 'Rio de Janeiro (RJ)', '17/03/2027 21h00', 'à venda', 1],
                ['VIX', 'Vitória (ES)', '19/03/2027 21h00', 'à venda', 0],
                ['BSB', 'Brasília (DF)', '08/04/2027 21h00', 'à venda', 0],
                ['GOIANIA', 'Goiânia (GO)', '09/04/2027 21h00', 'à venda', 0],
            ])
            ->expectsOutputToContain('Recebem: 2 pessoa(s).')
            ->expectsOutputToContain('Ficam de fora: 1 sem show perto, 0 já receberam, 1 pediram para não receber, 0 já compraram, 0 sem show à venda agora, 0 com e-mail inválido.')
            ->expectsOutputToContain('Envio pelo mailer "array" (transporte array)')
            ->expectsOutputToContain('Sem --excluir-hashes: quem já comprou também recebe.')
            ->assertSuccessful();

        $this->assertSame(0, Notification::count());
        $this->assertSame([], $this->messages());
        Sleep::assertNeverSlept();
    }

    public function test_dry_run_mostra_o_show_fora_da_api(): void
    {
        $this->fakeTourApi(['SP', 'CAMPINAS', 'RIO', 'VIX', 'BSB', 'GOIANIA']);
        $this->twoPeople();

        $this->artisan('inscriptions:announce-tour --dry-run')
            ->expectsTable(['Show', 'Cidade', 'Data', 'No TakeTicket', 'Pessoas que recebem'], [
                ['SP', 'São Paulo (SP)', '03/03/2027 21h00', 'à venda', 0],
                ['CAMPINAS', 'Campinas (SP)', '16/03/2027 21h00', 'à venda', 0],
                ['RIO', 'Rio de Janeiro (RJ)', '17/03/2027 21h00', 'à venda', 1],
                ['VIX', 'Vitória (ES)', '19/03/2027 21h00', 'à venda', 0],
                ['BSB', 'Brasília (DF)', '08/04/2027 21h00', 'à venda', 0],
                ['GOIANIA', 'Goiânia (GO)', '09/04/2027 21h00', 'à venda', 0],
                ['BH', '', '', 'fora da API', 0],
            ])
            ->expectsOutputToContain('Recebem: 1 pessoa(s).')
            ->expectsOutputToContain('1 sem show à venda agora')
            ->assertSuccessful();
    }

    public function test_envio_confirmado_manda_um_por_pessoa_com_cabecalhos_e_texto_puro_e_nao_repete(): void
    {
        $this->twoPeople();

        $this->artisan('inscriptions:announce-tour --sem-excluir-compradores')
            ->expectsConfirmation('Enviar a divulgação da turnê para 2 pessoa(s)?', 'yes')
            ->expectsOutputToContain('Enviados: 2. Falhas: 0.')
            ->assertSuccessful();

        $this->assertSame(2, $this->sentCount());
        $ana = Notification::where('recipient', 'ana@example.com')->sole();
        $this->assertSame(Inscription::where('email', 'ana@example.com')->value('id'), $ana->metadata['inscription_id']);
        // Na ordem das regras: o encontro do Rio dá Rio e BH, o mais perto primeiro
        $this->assertSame(['RIO', 'BH'], $ana->metadata['shows']);
        $this->assertSame(self::SUBJECT, $ana->subject);
        // Uma pausa de 1 segundo entre os dois envios
        Sleep::assertSequence([Sleep::for(1)->second()]);

        $messages = collect($this->messages())->keyBy(fn (Email $message) => $message->getTo()[0]->getAddress());
        $message = $messages['ana@example.com'];
        $this->assertSame(self::SUBJECT, $message->getSubject());
        $this->assertSame(config('mail.from.address'), $message->getFrom()[0]->getAddress());

        // Descadastro de um clique pelo link assinado (RFC 8058), não pelo mailto
        $unsubscribe = $message->getHeaders()->get('List-Unsubscribe')->getBodyAsString();
        $this->assertMatchesRegularExpression('#^<http://localhost/divulgacao/parar\?email=ana%40example\.com&signature=[0-9a-f]{64}>$#', $unsubscribe);
        $this->assertSame('List-Unsubscribe=One-Click', $message->getHeaders()->get('List-Unsubscribe-Post')->getBodyAsString());
        $this->assertSame('turne-2027-'.hash('sha256', 'ana@example.com'), $message->getHeaders()->get('Resend-Idempotency-Key')->getBodyAsString());
        $this->get(trim($unsubscribe, '<>'))->assertOk()->assertSee('ana@example.com');

        $html = $message->getHtmlBody();
        $text = $message->getTextBody();
        foreach ([$html, $text] as $body) {
            $this->assertStringContainsString('Olá', $body);
            $this->assertStringContainsString('Ana', $body);
            $this->assertStringContainsString('Belo Horizonte (MG)', $body);
            $this->assertStringContainsString('Terça-feira, 2 de março de 2027, às 21h', $body);
            $this->assertStringContainsString('Rio de Janeiro (RJ)', $body);
            $this->assertStringNotContainsString('São Paulo', $body);
            $this->assertStringContainsString('Meia-entrada para quem tem direito, na página do show.', $body);
            $this->assertStringContainsString('Você recebe este e-mail porque se inscreveu no De Casa em Casa.', $body);
            $this->assertStringContainsString('Não quero mais receber', $body);
            $this->assertStringNotContainsString('—', $body);
            $this->assertStringNotContainsString('R$', $body);
        }
        // O texto puro leva o link sem &amp;
        $this->assertStringContainsString('Garantir meu ingresso: https://taketicket.com.br/event/pre-venda-turne-marcos-almeida-2027?utm_source=decasaemcasa&utm_medium=email&utm_campaign=turne-2027', $text);
        $this->assertStringContainsString('href="https://taketicket.com.br/event/pre-venda-rio-turne-marcos-almeida-2027?utm_source=decasaemcasa&amp;utm_medium=email&amp;utm_campaign=turne-2027"', $html);
        $this->assertStringContainsString('alt="Cartaz do show de Marcos Almeida em Belo Horizonte"', $html);
        $this->assertStringContainsString('Olá, <strong>Ana</strong>!', $html);
        $this->assertStringContainsString('Olá, Ana!', $text);
        // O bloco do app some: o assunto é o show
        $this->assertStringNotContainsString('Acompanhe tudo pelo app', $html);

        // Rodar de novo não manda para ninguém
        $this->artisan('inscriptions:announce-tour --sem-excluir-compradores')
            ->expectsOutputToContain('Ninguém para receber.')
            ->assertSuccessful();

        $this->assertSame(2, $this->sentCount());
    }

    public function test_responder_nao_nao_envia(): void
    {
        $this->twoPeople();

        $this->artisan('inscriptions:announce-tour --sem-excluir-compradores')
            ->expectsConfirmation('Enviar a divulgação da turnê para 2 pessoa(s)?', 'no')
            ->expectsOutputToContain('Nada foi enviado.')
            ->assertSuccessful();

        $this->assertSame(0, Notification::count());
    }

    public function test_excluir_hashes_tira_o_show_comprado_e_quem_fica_sem_show(): void
    {
        $this->twoPeople();
        $file = $this->hashesFile([
            // Ana comprou BH: fica só com o Rio
            'BH;'.hash('sha256', 'ana@example.com'),
            // Bia comprou BH, o único dela: não recebe
            'BH;'.hash('sha256', 'bia@example.com'),
        ]);

        $this->artisan("inscriptions:announce-tour --excluir-hashes={$file}")
            ->expectsOutputToContain('Arquivo de quem já comprou: 2 hash(es).')
            ->expectsOutputToContain('1 já compraram')
            ->expectsConfirmation('Enviar a divulgação da turnê para 1 pessoa(s)?', 'yes')
            ->expectsOutputToContain('Enviados: 1. Falhas: 0.')
            ->assertSuccessful();

        $ana = Notification::where('channel', TourAnnouncementAudience::CHANNEL)->sole();
        $this->assertSame('ana@example.com', $ana->recipient);
        $this->assertSame(['RIO'], $ana->metadata['shows']);
        unlink($file);
    }

    public function test_arquivo_de_hashes_invalido_ou_sem_valor_nao_envia(): void
    {
        $this->twoPeople();
        $file = $this->hashesFile(['BH;ana@example.com']);

        $this->artisan("inscriptions:announce-tour --excluir-hashes={$file}")
            ->expectsOutputToContain('e-mail em claro na linha 1')
            ->doesntExpectOutputToContain('ana@example.com')
            ->assertFailed();

        $this->artisan('inscriptions:announce-tour --excluir-hashes')
            ->expectsOutputToContain('Informe o arquivo em --excluir-hashes')
            ->assertFailed();

        $this->artisan('inscriptions:announce-tour --dry-run --excluir-hashes=/caminho/que/nao/existe.txt')
            ->expectsOutputToContain('Não consegui ler o arquivo de hashes')
            ->assertFailed();

        $this->assertSame(0, Notification::count());
        unlink($file);
    }

    public function test_quem_pediu_para_nao_receber_durante_a_rodada_e_pulado(): void
    {
        $this->twoPeople();

        // A lista é montada antes; a outra pessoa sai assim que o primeiro e-mail é entregue
        Event::listen(MessageSent::class, function () {
            MarketingOptOut::record('ana@example.com');
            MarketingOptOut::record('bia@example.com');
        });

        $this->artisan('inscriptions:announce-tour --sem-excluir-compradores')
            ->expectsConfirmation('Enviar a divulgação da turnê para 2 pessoa(s)?', 'yes')
            ->expectsOutputToContain('Enviados: 1. Falhas: 0.')
            ->expectsOutputToContain('Pulados porque receberam ou pediram para não receber durante a rodada: 1.')
            ->assertSuccessful();

        $this->assertSame(1, Notification::count());
    }

    public function test_to_manda_um_exemplo_com_os_sete_shows_que_nao_tira_ninguem_da_lista(): void
    {
        $this->twoPeople();

        $this->artisan('inscriptions:announce-tour --to=Joao.Velunora@Example.com')
            ->expectsOutputToContain('Exemplo enviado para joao.velunora@example.com, com 7 show(s): BH, SP, CAMPINAS, RIO, VIX, BSB, GOIANIA.')
            ->assertSuccessful();

        $sample = Notification::sole();
        $this->assertSame('joao.velunora@example.com', $sample->recipient);
        $this->assertTrue($sample->metadata['sample']);
        $message = $this->messages()[0];
        $this->assertStringContainsString('Olá!', $message->getHtmlBody());
        // O botão do recado (o primeiro show) e os sete cards
        $this->assertSame(8, substr_count($message->getHtmlBody(), 'Garantir meu ingresso'));
        $this->assertStringContainsString('Garantir meu ingresso em Belo Horizonte', $message->getHtmlBody());
        $this->assertStringContainsString('/turne?shows=BH,SP,CAMPINAS,RIO,VIX,BSB,GOIANIA&amp;utm_source=decasaemcasa', $message->getHtmlBody());
        // O exemplo não leva a chave de idempotência: pode ser mandado de novo
        $this->assertFalse($message->getHeaders()->has('Resend-Idempotency-Key'));

        $this->fakeTourApi();
        $this->assertCount(2, app(TourAnnouncementAudience::class)->build(app(\App\TourAnnouncement\TourShows::class)->available(), \App\TourAnnouncement\PurchasedHashes::none())['recipients']);
    }

    public function test_to_invalido_vazio_ou_junto_com_dry_run_nao_envia(): void
    {
        $this->twoPeople();

        $this->artisan('inscriptions:announce-tour --to=nao-e-email')
            ->expectsOutputToContain('E-mail inválido')
            ->assertFailed();

        // --to sem valor não pode cair no envio para todos
        $this->artisan('inscriptions:announce-tour --to')
            ->expectsOutputToContain('E-mail inválido')
            ->assertFailed();

        $this->artisan('inscriptions:announce-tour --to=ana@example.com --dry-run')
            ->expectsOutputToContain('Use uma opção de cada vez')
            ->assertFailed();

        $this->assertSame(0, Notification::count());
    }

    public function test_api_fora_do_ar_ou_sem_show_a_venda_nao_envia(): void
    {
        $this->twoPeople();

        Http::swap(new HttpFactory);
        Http::fake(['taketicket.com.br/*' => Http::response('erro', 500)]);
        $this->artisan('inscriptions:announce-tour --dry-run')
            ->expectsOutputToContain('O TakeTicket não devolveu a lista de shows (HTTP 500). Nada foi enviado.')
            ->assertFailed();

        $this->fakeTourApi([]);
        $this->artisan('inscriptions:announce-tour --to=joao.velunora@example.com')
            ->expectsOutputToContain('Nenhum show da turnê está à venda no TakeTicket agora. Nada foi enviado.')
            ->assertFailed();

        $this->assertSame(0, Notification::count());
    }

    public function test_sem_mailer_ou_em_producao_com_log_ou_sem_https_nao_envia(): void
    {
        $this->twoPeople();

        config(['mail.default' => '']);
        $this->artisan('inscriptions:announce-tour --sem-excluir-compradores')
            ->expectsOutputToContain('MAIL_MAILER vazio')
            ->assertFailed();
        $this->artisan('inscriptions:announce-tour --to=joao.velunora@example.com')
            ->expectsOutputToContain('MAIL_MAILER vazio')
            ->assertFailed();
        // No --dry-run vira aviso
        $this->artisan('inscriptions:announce-tour --dry-run')
            ->expectsOutputToContain('Assim o envio de verdade não roda.')
            ->assertSuccessful();

        $this->app['env'] = 'production';
        config(['mail.default' => 'log', 'app.url' => 'https://decasaemcasa.example']);
        $this->artisan('inscriptions:announce-tour --sem-excluir-compradores')
            ->expectsOutputToContain('não entrega e-mail de verdade')
            ->assertFailed();

        config(['mail.default' => 'array', 'mail.mailers.array.transport' => 'smtp', 'app.url' => 'http://decasaemcasa.example']);
        $this->artisan('inscriptions:announce-tour --to=joao.velunora@example.com')
            ->expectsOutputToContain('O APP_URL precisa começar com https://')
            ->assertFailed();

        $this->assertSame(0, Notification::count());
    }

    public function test_segunda_rodada_ao_mesmo_tempo_e_recusada(): void
    {
        $this->twoPeople();
        $lock = Cache::lock(AnnounceTour::LOCK, 60);
        $lock->get();

        $this->artisan('inscriptions:announce-tour --sem-excluir-compradores')
            ->expectsConfirmation('Enviar a divulgação da turnê para 2 pessoa(s)?', 'yes')
            ->expectsOutputToContain('Já tem um envio da divulgação da turnê em andamento')
            ->expectsOutputToContain('use --liberar-trava')
            ->assertFailed();

        $lock->release();
        $this->assertSame(0, Notification::count());
    }

    public function test_limite_ou_cota_do_provedor_para_na_hora(): void
    {
        $this->twoPeople();
        $this->makeInscription($this->bh, ['email' => 'caio@example.com']);

        // O Resend recusa por limite: o comando para no primeiro erro, sem gastar a cota
        $notifications = $this->mock(NotificationService::class);
        $notifications->shouldReceive('notifyTourAnnouncement')->once()->andReturnUsing(function (string $email) {
            Notification::create([
                'type' => 'email', 'channel' => TourAnnouncementAudience::CHANNEL, 'recipient' => $email,
                'subject' => self::SUBJECT, 'message' => 'x', 'status' => 'failed', 'metadata' => [],
                'error_message' => (new TransportException('Request to the Resend API failed. Reason: Too many requests. You can only make 2 requests per second.'))->getMessage(),
            ]);

            return false;
        });

        // Com --limite, a rodada que parou não diz quantas "ficaram": ficaram mais
        $this->artisan('inscriptions:announce-tour --sem-excluir-compradores --limite=2')
            ->expectsConfirmation('Enviar a divulgação da turnê para 2 pessoa(s)?', 'yes')
            ->expectsOutputToContain('Enviados: 0. Falhas: 1.')
            ->expectsOutputToContain('O provedor de e-mail recusou por limite ou cota. Rode de novo mais tarde')
            ->doesntExpectOutputToContain('Ficaram')
            ->assertFailed();
    }

    public function test_dry_run_mostra_a_situacao_de_cada_show(): void
    {
        $this->fakeTourApi(['BH', 'SP', 'CAMPINAS', 'RIO'], [], [
            'BH' => [$this->tourTicketType(['available' => 0])],
            'CAMPINAS' => [$this->tourTicketType(['sale_end' => '2026-12-20T03:00:00.000000Z'])],
        ]);
        $this->twoPeople();

        $this->artisan('inscriptions:announce-tour --dry-run')
            ->expectsTable(['Show', 'Cidade', 'Data', 'No TakeTicket', 'Pessoas que recebem'], [
                ['BH', 'Belo Horizonte (MG)', '02/03/2027 21h00', 'esgotado', 0],
                ['SP', 'São Paulo (SP)', '03/03/2027 21h00', 'à venda', 0],
                ['CAMPINAS', 'Campinas (SP)', '16/03/2027 21h00', 'fora do período de venda', 0],
                ['RIO', 'Rio de Janeiro (RJ)', '17/03/2027 21h00', 'à venda', 1],
                ['VIX', '', '', 'fora da API', 0],
                ['BSB', '', '', 'fora da API', 0],
                ['GOIANIA', '', '', 'fora da API', 0],
            ])
            // Bia só tinha BH, que esgotou; Ana fica com o Rio
            ->expectsOutputToContain('Recebem: 1 pessoa(s).')
            ->expectsOutputToContain('1 sem show à venda agora')
            ->assertSuccessful();

        // Nenhum à venda: o --dry-run mostra a tabela e avisa; o envio e o --to recusam
        $this->fakeTourApi(['BH'], [], ['BH' => [$this->tourTicketType(['available' => 0])]]);
        $this->artisan('inscriptions:announce-tour --dry-run')
            ->expectsOutputToContain('Nenhum show da turnê está à venda no TakeTicket agora: o envio de verdade não roda.')
            ->assertSuccessful();
        $this->artisan('inscriptions:announce-tour --sem-excluir-compradores')
            ->expectsOutputToContain('Nenhum show da turnê está à venda no TakeTicket agora. Nada foi enviado.')
            ->assertFailed();
        $this->assertSame(0, Notification::count());
    }

    public function test_detalhe_do_show_com_erro_para_sem_enviar(): void
    {
        $this->twoPeople();
        $this->fakeTourApi(null, [], ['SP' => 500]);

        $this->artisan('inscriptions:announce-tour --sem-excluir-compradores')
            ->expectsOutputToContain('O TakeTicket não devolveu os ingressos do show SP (HTTP 500). Nada foi enviado.')
            ->assertFailed();

        $this->assertSame(0, Notification::count());
    }

    public function test_envio_de_verdade_exige_o_arquivo_de_hashes_ou_a_opcao_explicita(): void
    {
        $this->twoPeople();

        $this->artisan('inscriptions:announce-tour')
            ->expectsOutputToContain('Falta o arquivo de quem já comprou: --excluir-hashes=<arquivo>. Para mandar sem ele, inclusive para quem já comprou, use --sem-excluir-compradores. Nada foi enviado.')
            ->assertFailed();

        $file = $this->hashesFile(['BH;'.hash('sha256', 'ana@example.com')]);
        $this->artisan("inscriptions:announce-tour --excluir-hashes={$file} --sem-excluir-compradores")
            ->expectsOutputToContain('Use --excluir-hashes ou --sem-excluir-compradores, não os dois.')
            ->assertFailed();
        unlink($file);

        // O --dry-run e o --to não precisam do arquivo
        $this->artisan('inscriptions:announce-tour --dry-run')->assertSuccessful();
        $this->artisan('inscriptions:announce-tour --to=joao.velunora@example.com')->assertSuccessful();

        $this->assertSame(0, Notification::where('status', 'sent')->whereNull('metadata->sample')->count());
    }

    public function test_limite_manda_so_os_primeiros_e_a_rodada_seguinte_continua(): void
    {
        $this->twoPeople();
        $this->makeInscription($this->bh, ['email' => 'caio@example.com']);

        $this->artisan('inscriptions:announce-tour --sem-excluir-compradores --limite=2')
            ->expectsOutputToContain('Com --limite=2: esta rodada manda para 2 de 3 pessoa(s).')
            ->expectsConfirmation('Enviar a divulgação da turnê para 2 pessoa(s)?', 'yes')
            ->expectsOutputToContain('Enviados: 2. Falhas: 0.')
            ->expectsOutputToContain('Ficaram 1 pessoa(s) para a próxima rodada.')
            ->assertSuccessful();

        $this->assertSame(2, $this->sentCount());

        $this->artisan('inscriptions:announce-tour --sem-excluir-compradores --limite=2')
            ->expectsConfirmation('Enviar a divulgação da turnê para 1 pessoa(s)?', 'yes')
            ->expectsOutputToContain('Enviados: 1. Falhas: 0.')
            ->doesntExpectOutputToContain('Ficaram')
            ->assertSuccessful();

        $this->assertSame(3, $this->sentCount());
        $this->assertSame(3, Notification::distinct()->count('recipient'));

        foreach (['0', 'abc', '-1'] as $invalid) {
            $this->artisan("inscriptions:announce-tour --sem-excluir-compradores --limite={$invalid}")
                ->expectsOutputToContain('O --limite precisa ser um número inteiro maior que zero.')
                ->assertFailed();
        }
    }

    public function test_409_de_idempotencia_do_resend_conta_como_entregue(): void
    {
        $this->twoPeople();
        // O Resend já aceitou estes envios numa rodada que ficou "failed": a mesma
        // chave com conteúdo diferente volta 409 invalid_idempotent_request
        Mail::extend('resend409', fn () => new class extends AbstractTransport
        {
            protected function doSend(SentMessage $message): void
            {
                throw new TransportException('Request to the Resend API failed. Reason: Same idempotency key used with a different request payload. Change your idempotency key or payload.');
            }

            public function __toString(): string
            {
                return 'resend409';
            }
        });
        config(['mail.mailers.resend409' => ['transport' => 'resend409'], 'mail.default' => 'resend409']);

        $this->artisan('inscriptions:announce-tour --sem-excluir-compradores')
            ->expectsConfirmation('Enviar a divulgação da turnê para 2 pessoa(s)?', 'yes')
            ->expectsOutputToContain('Enviados: 2. Falhas: 0.')
            ->assertSuccessful();

        $this->assertSame(2, $this->sentCount());
        $this->assertTrue(Notification::where('recipient', 'ana@example.com')->sole()->metadata['idempotent_replay']);

        // Sem a chave (o exemplo do --to), o mesmo erro é falha de verdade
        $this->artisan('inscriptions:announce-tour --to=joao.velunora@example.com')
            ->expectsOutputToContain('Falha ao enviar o exemplo')
            ->assertFailed();
        $this->assertSame('failed', Notification::where('recipient', 'joao.velunora@example.com')->sole()->status);
    }

    public function test_liberar_trava_de_uma_rodada_que_morreu(): void
    {
        $lock = Cache::lock(AnnounceTour::LOCK, 3600);
        $lock->get();

        $this->artisan('inscriptions:announce-tour --liberar-trava')
            ->expectsOutputToContain('Trava liberada.')
            ->assertSuccessful();

        $this->assertTrue(Cache::lock(AnnounceTour::LOCK, 10)->get());
        $this->assertSame(0, Notification::count());
    }

    public function test_html_no_nome_do_teatro_e_escapado(): void
    {
        $this->fakeTourApi([], [$this->tourEvent('BH', ['location' => '<b>Teatro</b> & <script>alert(1)</script>', 'city' => 'Belo <i>Horizonte</i>'])]);

        $this->artisan('inscriptions:announce-tour --to=joao.velunora@example.com')->assertSuccessful();

        $html = $this->messages()[0]->getHtmlBody();
        $this->assertStringContainsString('&lt;b&gt;Teatro&lt;/b&gt; &amp; &lt;script&gt;alert(1)&lt;/script&gt;', $html);
        $this->assertStringContainsString('Cartaz do show de Marcos Almeida em Belo &lt;i&gt;Horizonte&lt;/i&gt;', $html);
        $this->assertStringNotContainsString('<script>', $html);
        $this->assertStringNotContainsString('<b>Teatro</b>', $html);
    }

    public function test_o_recado_do_marcos_vem_no_topo_com_o_botao_da_regiao_e_o_texto_novo(): void
    {
        $this->twoPeople();

        $this->artisan('inscriptions:announce-tour --sem-excluir-compradores')
            ->expectsConfirmation('Enviar a divulgação da turnê para 2 pessoa(s)?', 'yes')
            ->assertSuccessful();

        $messages = collect($this->messages())->keyBy(fn (Email $message) => $message->getTo()[0]->getAddress());
        // Ana: Rio e BH, nesta ordem (o encontro dela foi no Rio); Bia: só BH
        $ana = $messages['ana@example.com'];
        $html = $ana->getHtmlBody();
        $text = $ana->getTextBody();

        $this->assertSame(self::SUBJECT, $ana->getSubject());
        $this->assertSame(self::SUBJECT, config('tour_announcement.subject'));

        // Pré-cabeçalho escondido, antes de tudo
        $this->assertMatchesRegularExpression('#<body[^>]*>\s*(<!--.*?-->\s*)?<div style="display:none;[^"]*">\s*Um recado do Marcos e o link da turnê Todo Santo Dia perto de você\.#s', $html);

        // A capa linkada para a página com os shows da pessoa, o link de texto e o botão da região
        $page = 'http://localhost/turne?shows=RIO,BH&amp;utm_source=decasaemcasa&amp;utm_medium=email&amp;utm_campaign=turne-2027&amp;utm_content=video-email';
        $this->assertStringContainsString('<a href="'.$page.'" target="_blank" style="text-decoration:none;">', $html);
        $this->assertStringContainsString('src="http://localhost/images/recado-turne-2027.jpg"', $html);
        $this->assertStringContainsString('>Assistir ao recado do Marcos</a>', $html);
        $this->assertMatchesRegularExpression('#href="https://taketicket\.com\.br/event/pre-venda-rio-turne-marcos-almeida-2027\?[^"]+"[^>]*>\s*Garantir meu ingresso no Rio de Janeiro\s*</a>#', $html);

        // A ordem do texto: saudação, recado, capa, botão, convite, links, meia, despedida
        $order = ['Olá, <strong>Ana</strong>!', 'Feliz Natal! Tem um recado do Marcos pra você:', 'recado-turne-2027.jpg', 'Garantir meu ingresso no Rio de Janeiro',
            'Você esteve com a gente nas casas, bem de perto, e por isso fica sabendo em primeira mão: a pré-venda da turnê <strong>Todo Santo Dia</strong> já está liberada, com algumas surpresas para as primeiras vagas.',
            'Estes são os seus links especiais:', 'Rio de Janeiro (RJ)', 'Belo Horizonte (MG)', 'Meia-entrada para quem tem direito, na página do show.',
            'Saudade de vocês. A gente se vê na turnê, se Deus quiser!', 'Um beijo,', 'Marcos Almeida e Equipe De Casa em Casa', 'Não quero mais receber'];
        $this->assertInOrder($order, $html);

        // O texto puro na mesma ordem, com o link do vídeo e o da venda logo depois do recado
        $this->assertInOrder([
            'Olá, Ana!',
            'Feliz Natal! Tem um recado do Marcos pra você:',
            'Assista ao recado do Marcos: http://localhost/turne?shows=RIO,BH&utm_source=decasaemcasa&utm_medium=email&utm_campaign=turne-2027&utm_content=video-email',
            'Garantir meu ingresso no Rio de Janeiro: https://taketicket.com.br/event/pre-venda-rio-turne-marcos-almeida-2027?utm_source=decasaemcasa&utm_medium=email&utm_campaign=turne-2027',
            'Você esteve com a gente nas casas, bem de perto, e por isso fica sabendo em primeira mão',
            'Estes são os seus links especiais:',
            'Garantir meu ingresso: https://taketicket.com.br/event/pre-venda-turne-marcos-almeida-2027',
            'Saudade de vocês. A gente se vê na turnê, se Deus quiser!',
            'Um beijo,',
        ], $text);

        // Bia só tem BH: o link dela é só o de BH, nunca o de outra região
        $bia = $messages['bia@example.com'];
        foreach ([$bia->getHtmlBody(), $bia->getTextBody()] as $body) {
            $this->assertStringContainsString('turne?shows=BH&', $body);
            $this->assertStringContainsString('Garantir meu ingresso em Belo Horizonte', $body);
            $this->assertStringContainsString('Este é o seu link especial:', $body);
            $this->assertStringNotContainsString('pre-venda-rio-turne', $body);
            $this->assertStringNotContainsString('pre-venda-sp-turne', $body);
            $this->assertStringNotContainsString('RIO', $body);
            $this->assertStringNotContainsString('—', $body);
        }
    }

    public function test_bh_nao_recebe_o_link_de_sp_e_quem_e_do_rio_ve_no_rio(): void
    {
        $this->makeInscription($this->bh, ['email' => 'caio@example.com', 'full_name' => 'Caio Velunora', 'city_neighborhood' => 'Savassi']);
        $this->makeInscription($this->rio, ['email' => 'duda@example.com', 'full_name' => 'Duda Velunora', 'city_neighborhood' => 'Tijuca']);

        $this->artisan('inscriptions:announce-tour --sem-excluir-compradores')
            ->expectsConfirmation('Enviar a divulgação da turnê para 2 pessoa(s)?', 'yes')
            ->assertSuccessful();

        $messages = collect($this->messages())->keyBy(fn (Email $message) => $message->getTo()[0]->getAddress());
        $caio = $messages['caio@example.com']->getHtmlBody().$messages['caio@example.com']->getTextBody();
        $this->assertStringContainsString('pre-venda-turne-marcos-almeida-2027?', $caio);
        $this->assertStringNotContainsString('pre-venda-sp-turne', $caio);
        $this->assertStringNotContainsString('São Paulo', $caio);
        $this->assertStringNotContainsString('shows=SP', $caio);

        // O encontro do Rio dá Rio e BH: o botão é o do Rio, o mais perto
        $duda = $messages['duda@example.com']->getHtmlBody();
        $this->assertStringContainsString('Garantir meu ingresso no Rio de Janeiro', $duda);
        $this->assertStringContainsString('turne?shows=RIO,BH&amp;', $duda);
        $this->assertStringNotContainsString('pre-venda-sp-turne', $duda);
    }

    public function test_to_com_shows_manda_a_previa_de_uma_regiao_na_ordem_dada(): void
    {
        $this->artisan('inscriptions:announce-tour --to=joao.velunora@example.com --shows=campinas,SP')
            ->expectsOutputToContain('Exemplo enviado para joao.velunora@example.com, com 2 show(s): CAMPINAS, SP.')
            ->assertSuccessful();

        $html = $this->messages()[0]->getHtmlBody();
        $this->assertStringContainsString('Garantir meu ingresso em Campinas', $html);
        $this->assertStringContainsString('turne?shows=CAMPINAS,SP&amp;', $html);
        $this->assertStringContainsString('Estes são os seus links especiais:', $html);
        $this->assertSame(3, substr_count($html, 'Garantir meu ingresso'));
        $this->assertStringNotContainsString('Belo Horizonte', $html);

        $this->artisan('inscriptions:announce-tour --to=joao.velunora@example.com --shows=BH,XYZ')
            ->expectsOutputToContain('Show desconhecido em --shows: "XYZ".')
            ->assertFailed();

        $this->fakeTourApi(['SP']);
        $this->artisan('inscriptions:announce-tour --to=joao.velunora@example.com --shows=BH')
            ->expectsOutputToContain('O show BH não está à venda no TakeTicket agora.')
            ->assertFailed();

        $this->artisan('inscriptions:announce-tour --dry-run --shows=BH')
            ->expectsOutputToContain('Use --shows só com --to.')
            ->assertFailed();

        $this->assertSame(1, Notification::count());
    }

    /**
     * @param  list<string>  $needles
     */
    private function assertInOrder(array $needles, string $haystack): void
    {
        $offset = 0;
        foreach ($needles as $needle) {
            $position = strpos($haystack, $needle, $offset);
            $this->assertNotFalse($position, "Faltou, ou veio fora de ordem: {$needle}");
            $offset = $position + strlen($needle);
        }
    }

    public function test_o_painel_nao_reenvia_a_divulgacao_da_turne(): void
    {
        // O e-mail depende dos shows à venda e de quem saiu: o reenvio é o comando (DT15)
        $failed = Notification::create([
            'type' => 'email', 'channel' => TourAnnouncementAudience::CHANNEL, 'recipient' => 'ana@example.com',
            'subject' => self::SUBJECT, 'message' => 'x', 'status' => 'failed', 'metadata' => ['inscription_id' => 1],
            'error_message' => 'Connection timed out',
        ]);

        $this->assertFalse(app(NotificationResendService::class)->resend($failed));
        $this->assertSame(1, Notification::count());
        $this->assertSame([], $this->messages());
    }

    public function test_para_depois_de_3_falhas_seguidas_e_a_falha_volta_na_rodada_seguinte(): void
    {
        foreach (['a', 'b', 'c', 'd'] as $nome) {
            $this->makeInscription($this->bh, ['email' => "{$nome}@example.com"]);
        }
        // Mailer que não existe: o sendEmail registra "failed" e devolve false
        config(['mail.default' => 'inexistente']);

        $this->artisan('inscriptions:announce-tour --sem-excluir-compradores')
            ->expectsConfirmation('Enviar a divulgação da turnê para 4 pessoa(s)?', 'yes')
            ->expectsOutputToContain('Enviados: 0. Falhas: 3.')
            ->expectsOutputToContain('Parei depois de 3 falhas seguidas')
            ->assertFailed();

        $this->assertSame(3, Notification::where('status', 'failed')->count());
        Sleep::assertSleptTimes(2);

        // Na rodada seguinte, quem falhou volta (para o fim da fila)
        config(['mail.default' => 'array']);
        $this->artisan('inscriptions:announce-tour --sem-excluir-compradores')
            ->expectsConfirmation('Enviar a divulgação da turnê para 4 pessoa(s)?', 'yes')
            ->expectsOutputToContain('Enviados: 4. Falhas: 0.')
            ->assertSuccessful();
    }
}
