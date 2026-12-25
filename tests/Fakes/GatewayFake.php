<?php

namespace Tests\Fakes;

use App\Models\Pedido;
use App\Services\GatewayPagamento;
use RuntimeException;

/**
 * Gateway falso para os testes: nunca chama a API do Stripe.
 * Guarda o que recebeu para o teste conferir preço e produto.
 */
class GatewayFake implements GatewayPagamento
{
    public ?Pedido $ultimoPedido = null;

    public ?array $ultimoProduto = null;

    public function __construct(
        private bool $configurado = true,
        private bool $falhar = false,
    ) {}

    public function configurado(): bool
    {
        return $this->configurado;
    }

    public function criarSessaoCheckout(Pedido $pedido, array $produto): array
    {
        $this->ultimoPedido = $pedido;
        $this->ultimoProduto = $produto;

        if ($this->falhar) {
            throw new RuntimeException('Falha simulada do gateway.');
        }

        return [
            'id' => 'cs_test_fake_'.$pedido->id,
            'url' => 'https://checkout.stripe.com/c/pay/cs_test_fake_'.$pedido->id,
        ];
    }
}
