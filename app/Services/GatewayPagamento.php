<?php

namespace App\Services;

use App\Models\Pedido;

/**
 * Contrato do gateway de pagamento.
 *
 * A implementação de verdade fala com o Stripe; nos testes entra um fake,
 * para a suíte nunca chamar a API real.
 */
interface GatewayPagamento
{
    public function configurado(): bool;

    /**
     * Cria a sessão de checkout hospedado para o pedido.
     *
     * @param  array{nome: string, descricao: string, valor_centavos: int, moeda: string}  $produto
     * @return array{id: string, url: string}
     */
    public function criarSessaoCheckout(Pedido $pedido, array $produto): array;
}
