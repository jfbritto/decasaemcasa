<?php

namespace Tests\Feature;

use App\Http\Middleware\VerifyCsrfToken;
use App\Models\MarketingOptOut;
use App\Participants\AppAnnouncementAudience;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Route;
use Illuminate\Support\Facades\URL;
use Tests\Concerns\MakesInscriptions;
use Tests\TestCase;

/**
 * "Não quero mais receber" da divulgação (spec
 * 2026-12-24-divulgacao-turne-teatros-design, DT9).
 */
class MarketingOptOutTest extends TestCase
{
    use MakesInscriptions;
    use RefreshDatabase;

    private function link(string $email = 'maria@example.com'): string
    {
        return URL::signedRoute('divulgacao.parar', ['email' => $email]);
    }

    public function test_get_mostra_o_botao_e_nao_grava(): void
    {
        $this->get($this->link())
            ->assertOk()
            ->assertSee('Não quer mais receber?')
            ->assertSee('maria@example.com')
            ->assertSee('Não quero mais receber');

        $this->assertSame(0, MarketingOptOut::count());
    }

    public function test_post_grava_uma_vez_sem_csrf_e_responde_200(): void
    {
        // O botão da página e o List-Unsubscribe-Post dos provedores, sem cookie nem token
        $this->post($this->link(' Maria@Example.com'), ['List-Unsubscribe' => 'One-Click'])
            ->assertOk()
            ->assertSee('Pronto')
            ->assertSee('maria@example.com');

        $optOut = MarketingOptOut::sole();
        $this->assertSame('maria@example.com', $optOut->email);
        $firstDate = $optOut->opted_out_at;

        $this->travel(1)->days();
        $this->post($this->link())->assertOk();

        $this->assertSame(1, MarketingOptOut::count());
        $this->assertTrue($firstDate->equalTo(MarketingOptOut::sole()->opted_out_at));

        // Depois de sair, o GET mostra que já saiu
        $this->get($this->link())->assertOk()->assertSee('Pronto')->assertDontSee('Não quer mais receber?');
    }

    public function test_o_post_nao_passa_pelo_csrf_e_os_dois_exigem_assinatura(): void
    {
        // Nos testes o Laravel não confere o CSRF: a prova é a rota tirar o middleware
        $post = Route::getRoutes()->getByName('divulgacao.parar.confirmar');
        $this->assertContains(VerifyCsrfToken::class, $post->excludedMiddleware());
        $this->assertContains('signed', $post->gatherMiddleware());
        $this->assertContains('signed', Route::getRoutes()->getByName('divulgacao.parar')->gatherMiddleware());
        $this->assertSame($post->uri(), Route::getRoutes()->getByName('divulgacao.parar')->uri());
        // Sem limite por IP no POST: o um clique de muita gente vem dos mesmos servidores
        $this->assertEmpty(array_filter($post->gatherMiddleware(), fn ($middleware) => str_starts_with((string) $middleware, 'throttle')));
    }

    public function test_assinatura_invalida_ou_ausente_da_403(): void
    {
        $adulterado = str_replace('maria%40example.com', 'outra%40example.com', $this->link());

        $this->get($adulterado)->assertForbidden();
        $this->post($adulterado)->assertForbidden();
        $this->get('/divulgacao/parar?email=maria%40example.com')->assertForbidden();
        $this->post('/divulgacao/parar?email=maria%40example.com')->assertForbidden();

        $this->assertSame(0, MarketingOptOut::count());
    }

    public function test_email_invalido_no_link_da_404(): void
    {
        $this->get($this->link('nao-e-email'))->assertNotFound();
        $this->post($this->link('nao-e-email'))->assertNotFound();

        $this->assertSame(0, MarketingOptOut::count());
    }

    public function test_acento_nao_se_confunde(): void
    {
        MarketingOptOut::record('joão@example.com');

        $this->assertTrue(MarketingOptOut::contains('JOÃO@example.com'));
        $this->assertFalse(MarketingOptOut::contains('joao@example.com'));
    }

    public function test_a_divulgacao_do_app_tambem_respeita(): void
    {
        $event = $this->makeEvent(['date' => now()->addWeek()]);
        $this->makeInscription($event, ['email' => 'maria@example.com']);
        $this->makeInscription($event, ['email' => 'joao@example.com']);
        MarketingOptOut::record('maria@example.com');

        $result = app(AppAnnouncementAudience::class)->build();

        $this->assertSame(['joao@example.com'], array_map(fn ($recipient) => $recipient->email, $result['recipients']));
        $this->assertSame(1, $result['excluded']['opted_out']);
    }
}
