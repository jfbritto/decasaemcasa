<?php

namespace App\Http\Controllers;

use App\Models\MarketingOptOut;
use App\Models\Participant;
use Illuminate\Http\Request;
use Illuminate\View\View;

/**
 * "Não quero mais receber" da divulgação (spec
 * 2026-12-24-divulgacao-turne-teatros-design, DT9). O link é assinado (o
 * middleware signed dá 403 sem a assinatura). O GET só mostra o botão, porque
 * os leitores de link dos provedores abrem os links sozinhos; só o POST grava.
 * O POST não tem CSRF: a assinatura é a credencial, e o List-Unsubscribe-Post
 * dos provedores faz o descadastro de um clique sem cookie.
 */
class MarketingOptOutController extends Controller
{
    public function show(Request $request): View
    {
        $email = $this->email($request);

        return view('marketing.opt-out', [
            'email' => $email,
            'stopped' => MarketingOptOut::contains($email),
            'action' => $request->fullUrl(),
        ]);
    }

    /**
     * Devolve a página de pronto direto, com 200: o descadastro de um clique
     * dos provedores não segue redirecionamento.
     */
    public function store(Request $request): View
    {
        $email = $this->email($request);

        MarketingOptOut::record($email);

        return view('marketing.opt-out', [
            'email' => $email,
            'stopped' => true,
            'action' => $request->fullUrl(),
        ]);
    }

    private function email(Request $request): string
    {
        $email = $request->query('email');

        abort_unless(is_string($email) && filter_var(trim($email), FILTER_VALIDATE_EMAIL) !== false, 404);

        return Participant::normalizeEmail($email);
    }
}
