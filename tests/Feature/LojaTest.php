<?php

namespace Tests\Feature;

use App\Models\Pedido;
use App\Services\GatewayPagamento;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\URL;
use Tests\Fakes\GatewayFake;
use Tests\TestCase;

class LojaTest extends TestCase
{
    use RefreshDatabase;

    private function usarGatewayFake(bool $configurado = true, bool $falhar = false): GatewayFake
    {
        $fake = new GatewayFake($configurado, $falhar);
        $this->app->instance(GatewayPagamento::class, $fake);

        return $fake;
    }

    public function test_pagina_lista_os_produtos_com_preco_formatado(): void
    {
        $this->usarGatewayFake();

        $this->get('/')
            ->assertOk()
            ->assertSee('Camiseta básica')
            ->assertSee('R$ 49,90')
            ->assertSee('Mochila urbana')
            ->assertSee('R$ 149,90')
            ->assertSee('Garrafa térmica 750 ml')
            ->assertSee('R$ 89,90');
    }

    public function test_pagina_avisa_quando_o_pagamento_nao_esta_configurado(): void
    {
        $this->usarGatewayFake(configurado: false);

        $this->get('/')
            ->assertOk()
            ->assertSee('ainda não foram configurados');
    }

    public function test_compra_cria_pedido_pendente_e_redireciona_para_o_checkout(): void
    {
        $fake = $this->usarGatewayFake();

        $resposta = $this->post('/comprar', ['produto' => 'camiseta-basica']);

        $pedido = Pedido::sole();
        $resposta->assertRedirect('https://checkout.stripe.com/c/pay/cs_test_fake_'.$pedido->id);

        $this->assertSame('camiseta-basica', $pedido->produto_slug);
        $this->assertSame(4990, $pedido->valor_centavos);
        $this->assertSame('brl', $pedido->moeda);
        $this->assertSame(Pedido::STATUS_PENDENTE, $pedido->status);
        $this->assertSame('cs_test_fake_'.$pedido->id, $pedido->stripe_session_id);
        $this->assertSame(4990, $fake->ultimoProduto['valor_centavos']);
    }

    public function test_preco_mandado_pelo_cliente_e_ignorado(): void
    {
        $fake = $this->usarGatewayFake();

        // Tentativa de pagar 1 centavo por um produto de R$ 149,90.
        $this->post('/comprar', [
            'produto' => 'mochila-urbana',
            'valor_centavos' => 1,
            'preco' => 0.01,
            'unit_amount' => 1,
        ])->assertRedirect();

        $pedido = Pedido::sole();
        $this->assertSame(14990, $pedido->valor_centavos);
        $this->assertSame(14990, $fake->ultimoProduto['valor_centavos']);
    }

    public function test_produto_inexistente_e_recusado_sem_criar_pedido(): void
    {
        $this->usarGatewayFake();

        $this->post('/comprar', ['produto' => 'produto-que-nao-existe'])
            ->assertNotFound();

        $this->assertSame(0, Pedido::count());
    }

    public function test_compra_sem_produto_e_recusada_na_validacao(): void
    {
        $this->usarGatewayFake();

        $this->from('/')->post('/comprar', [])
            ->assertRedirect('/')
            ->assertSessionHasErrors('produto');

        $this->assertSame(0, Pedido::count());
    }

    public function test_sem_chave_configurada_nao_cria_pedido_e_avisa(): void
    {
        $this->usarGatewayFake(configurado: false);

        $this->from('/')->post('/comprar', ['produto' => 'camiseta-basica'])
            ->assertRedirect('/')
            ->assertSessionHas('erro');

        $this->assertSame(0, Pedido::count());
    }

    public function test_falha_no_gateway_cancela_o_pedido_e_avisa_sem_quebrar(): void
    {
        $this->usarGatewayFake(falhar: true);

        $this->from('/')->post('/comprar', ['produto' => 'garrafa-termica'])
            ->assertRedirect('/')
            ->assertSessionHas('erro');

        $pedido = Pedido::sole();
        $this->assertSame(Pedido::STATUS_CANCELADO, $pedido->status);
        $this->assertNull($pedido->stripe_session_id);
    }

    public function test_pagina_de_sucesso_mostra_status_sem_afirmar_pagamento(): void
    {
        $pedido = Pedido::create([
            'produto_slug' => 'camiseta-basica',
            'produto_nome' => 'Camiseta básica',
            'valor_centavos' => 4990,
            'moeda' => 'brl',
            'status' => Pedido::STATUS_PENDENTE,
            'stripe_session_id' => 'cs_test_fake_sucesso',
        ]);

        $this->get(URL::signedRoute('compra.sucesso', ['pedido' => $pedido->id]))
            ->assertOk()
            ->assertSee('quem confirma é o webhook')
            ->assertSee('pendente');

        // Sem pedido na URL também responde, sem quebrar.
        $this->get('/compra/sucesso')->assertOk();
        $this->get('/compra/sucesso?pedido=99999')->assertOk();
    }

    public function test_pagina_de_cancelamento_marca_pedido_pendente_como_cancelado(): void
    {
        $pedido = Pedido::create([
            'produto_slug' => 'camiseta-basica',
            'produto_nome' => 'Camiseta básica',
            'valor_centavos' => 4990,
            'moeda' => 'brl',
            'status' => Pedido::STATUS_PENDENTE,
            'stripe_session_id' => 'cs_test_fake_cancelada',
        ]);

        $this->get(URL::signedRoute('compra.cancelada', ['pedido' => $pedido->id]))
            ->assertOk()
            ->assertSee('Compra cancelada');

        $this->assertSame(Pedido::STATUS_CANCELADO, $pedido->fresh()->status);
    }

    public function test_cancelamento_nao_rebaixa_pedido_ja_pago(): void
    {
        $pedido = Pedido::create([
            'produto_slug' => 'camiseta-basica',
            'produto_nome' => 'Camiseta básica',
            'valor_centavos' => 4990,
            'moeda' => 'brl',
            'status' => Pedido::STATUS_PAGO,
            'stripe_session_id' => 'cs_test_fake_pago',
        ]);

        $this->get(URL::signedRoute('compra.cancelada', ['pedido' => $pedido->id]))->assertOk();

        $this->assertSame(Pedido::STATUS_PAGO, $pedido->fresh()->status);
    }

    public function test_url_sem_assinatura_nao_expoe_nem_cancela_pedido(): void
    {
        $pedido = Pedido::create([
            'produto_slug' => 'camiseta-basica',
            'produto_nome' => 'Camiseta básica',
            'valor_centavos' => 4990,
            'moeda' => 'brl',
            'status' => Pedido::STATUS_PENDENTE,
            'stripe_session_id' => 'cs_test_fake_sem_assinatura',
        ]);

        // Id enumerado na URL, sem a assinatura entregue ao Stripe:
        // não mostra o pedido e não cancela a compra de ninguém.
        $this->get('/compra/sucesso?pedido='.$pedido->id)
            ->assertOk()->assertDontSee('Camiseta básica');
        $this->get('/compra/cancelada?pedido='.$pedido->id)->assertOk();
        $this->assertSame(Pedido::STATUS_PENDENTE, $pedido->fresh()->status);
    }
}
