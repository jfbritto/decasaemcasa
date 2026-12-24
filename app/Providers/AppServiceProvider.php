<?php

namespace App\Providers;

use App\Services\AdminPeriodFilter;
use App\Services\WhatsAppService;
use GuzzleHttp\Client as GuzzleClient;
use Illuminate\Auth\Notifications\ResetPassword;
use Illuminate\Http\Resources\Json\JsonResource;
use Illuminate\Support\Facades\Route;
use Illuminate\Support\Facades\View;
use Illuminate\Support\ServiceProvider;
use Resend\Client as ResendClient;
use Resend\Contracts\Client as ResendClientContract;
use Resend\Laravel\Exceptions\ApiKeyIsMissing;
use Resend\Transporters\HttpTransporter;
use Resend\ValueObjects\ApiKey;
use Resend\ValueObjects\Transporter\BaseUri;
use Resend\ValueObjects\Transporter\Headers;

class AppServiceProvider extends ServiceProvider
{
    /** Segundos de espera por uma resposta da API do Resend. */
    public const RESEND_TIMEOUT = 30;

    public function register(): void
    {
        $this->app->singleton(WhatsAppService::class);
        $this->app->singleton(AdminPeriodFilter::class);

        // O cliente do Resend com tempo limite: o do pacote usa um Guzzle sem
        // timeout, e uma chamada presa seguraria o envio em massa (e a trava
        // dele) para sempre (spec 2026-12-24-divulgacao-turne-teatros-design, DT14).
        // Os providers do app registram depois dos pacotes, então este vence.
        $this->app->singleton(ResendClientContract::class, static function (): ResendClient {
            $apiKey = config('resend.api_key') ?? config('services.resend.key');

            if (! is_string($apiKey)) {
                throw ApiKeyIsMissing::create();
            }

            return new ResendClient(new HttpTransporter(
                new GuzzleClient(['timeout' => self::RESEND_TIMEOUT, 'connect_timeout' => 10]),
                BaseUri::from(getenv('RESEND_BASE_URL') ?: 'api.resend.com'),
                Headers::withAuthorization(ApiKey::from($apiKey)),
            ));
        });
    }

    public function boot(): void
    {
        Route::pattern('id', '[0-9]+');

        // API do app: recurso único sem "data" (spec 2026-11-08-app-mobile-design, AM9).
        JsonResource::withoutWrapping();

        // Usar notificação customizada para reset de senha
        ResetPassword::createUrlUsing(function ($user, string $token) {
            return url(route('password.reset', [
                'token' => $token,
                'email' => $user->getEmailForPasswordReset(),
            ], false));
        });

        // Compartilhar AdminPeriodFilter com o layout principal quando estiver em rotas /admin
        View::composer('layouts.app', function ($view) {
            if (request()->is('admin') || request()->is('admin/*')) {
                $view->with('adminPeriodFilter', app(AdminPeriodFilter::class));
            }
        });
    }
}
