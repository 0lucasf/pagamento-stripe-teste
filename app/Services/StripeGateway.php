<?php

namespace App\Services;

use App\Models\Pedido;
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
            'success_url' => route('compra.sucesso', ['pedido' => $pedido->id]),
            'cancel_url' => route('compra.cancelada', ['pedido' => $pedido->id]),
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
