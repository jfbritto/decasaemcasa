<?php

namespace Tests\Feature;

use App\Providers\AppServiceProvider;
use Resend\Client as ResendClient;
use Resend\Contracts\Client as ResendClientContract;
use Resend\Transporters\HttpTransporter;
use Tests\TestCase;

/**
 * O cliente do Resend com tempo limite (spec
 * 2026-12-24-divulgacao-turne-teatros-design, DT14): sem ele, uma chamada
 * presa seguraria o envio e a trava do comando para sempre.
 */
class ResendClientTimeoutTest extends TestCase
{
    public function test_o_cliente_do_resend_espera_no_maximo_30_segundos(): void
    {
        config(['resend.api_key' => 're_teste_velunora']);
        $this->app->forgetInstance(ResendClientContract::class);
        $this->app->forgetInstance('resend');

        $client = $this->app->make('resend');
        $this->assertInstanceOf(ResendClient::class, $client);
        $this->assertSame($client, $this->app->make(ResendClientContract::class));

        $transporter = $this->property($client, 'transporter');
        $this->assertInstanceOf(HttpTransporter::class, $transporter);
        $guzzle = $this->property($transporter, 'client');

        $this->assertSame(AppServiceProvider::RESEND_TIMEOUT, $guzzle->getConfig('timeout'));
        $this->assertSame(30, $guzzle->getConfig('timeout'));
        $this->assertSame(10, $guzzle->getConfig('connect_timeout'));
    }

    private function property(object $object, string $name): mixed
    {
        $property = new \ReflectionProperty($object, $name);

        return $property->getValue($object);
    }
}
