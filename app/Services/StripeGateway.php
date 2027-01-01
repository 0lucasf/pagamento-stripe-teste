<?php

namespace App\Services;

use App\Models\Pedido;
use Illuminate\Support\Facades\URL;
use RuntimeException;
use Stripe\StripeClient;

class StripeGateway implements GatewayPagamento
{
    public function configurado(): bool
    {
        return filled(config('services.stripe.secret'));
    }

    public function criarSessaoCheckout(Pedido $pedido, array $produto): array
    {
        if (! $this->configurado()) {
            throw new RuntimeException('STRIPE_SECRET não configurada no .env.');
        }

        $stripe = new StripeClient(config('services.stripe.secret'));

        $sessao = $stripe->checkout->sessions->create([
            'mode' => 'payment',
            'line_items' => [[
                'quantity' => 1,
                'price_data' => [
                    'currency' => $produto['moeda'],
                    'unit_amount' => $produto['valor_centavos'],
                    'product_data' => [
                        'name' => $produto['nome'],
                        'description' => $produto['descricao'],
                    ],
                ],
            ]],
            // URLs assinadas: só quem volta do checkout deste pedido
            // consegue ver o status ou cancelar. Sem assinatura, o id
            // sequencial na URL não expõe nem cancela pedido de ninguém.
            'success_url' => URL::signedRoute('compra.sucesso', ['pedido' => $pedido->id]),
            'cancel_url' => URL::signedRoute('compra.cancelada', ['pedido' => $pedido->id]),
            'metadata' => [
                'pedido_id' => (string) $pedido->id,
                'produto_slug' => $pedido->produto_slug,
            ],
        ], [
            // Se a chamada repetir (timeout, retry), o Stripe devolve a
            // mesma sessão em vez de criar outra cobrança para o pedido.
            'idempotency_key' => 'pedido-'.$pedido->id.'-checkout',
        ]);

        return ['id' => $sessao->id, 'url' => $sessao->url];
    }
}
