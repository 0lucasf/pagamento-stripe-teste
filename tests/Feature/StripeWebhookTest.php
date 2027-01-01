<?php

namespace Tests\Feature;

use App\Models\Pedido;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Testing\TestResponse;
use Tests\TestCase;

/**
 * Os eventos aqui são montados e assinados no próprio teste, com um
 * segredo fictício que só existe neste arquivo. A verificação de
 * assinatura é a de verdade, feita pelo SDK do Stripe.
 */
class StripeWebhookTest extends TestCase
{
    use RefreshDatabase;

    private string $segredoFicticio = 'whsec_teste_ficticio_so_para_a_suite';

    protected function setUp(): void
    {
        parent::setUp();

        config(['services.stripe.webhook_secret' => $this->segredoFicticio]);
    }

    private function criarPedido(string $status = Pedido::STATUS_PENDENTE, string $sessao = 'cs_test_fake_webhook'): Pedido
    {
        return Pedido::create([
            'produto_slug' => 'camiseta-basica',
            'produto_nome' => 'Camiseta básica',
            'valor_centavos' => 4990,
            'moeda' => 'brl',
            'status' => $status,
            'stripe_session_id' => $sessao,
        ]);
    }

    private function payloadEvento(string $tipo, array $sessao): string
    {
        return json_encode([
            'id' => 'evt_teste_'.uniqid(),
            'object' => 'event',
            'type' => $tipo,
            'data' => ['object' => $sessao],
        ]);
    }

    private function assinar(string $payload, ?string $segredo = null): string
    {
        $timestamp = time();
        $assinatura = hash_hmac('sha256', $timestamp.'.'.$payload, $segredo ?? $this->segredoFicticio);

        return 't='.$timestamp.',v1='.$assinatura;
    }

    private function enviarWebhook(string $payload, ?string $assinatura = null): TestResponse
    {
        return $this->call('POST', '/stripe/webhook', [], [], [], [
            'HTTP_STRIPE_SIGNATURE' => $assinatura ?? $this->assinar($payload),
            'CONTENT_TYPE' => 'application/json',
        ], $payload);
    }

    public function test_checkout_concluido_e_pago_marca_o_pedido_como_pago(): void
    {
        $pedido = $this->criarPedido();

        $payload = $this->payloadEvento('checkout.session.completed', [
            'id' => 'cs_test_fake_webhook',
            'payment_status' => 'paid',
            'metadata' => ['pedido_id' => (string) $pedido->id],
        ]);

        $this->enviarWebhook($payload)->assertOk();

        $this->assertSame(Pedido::STATUS_PAGO, $pedido->fresh()->status);
    }

    public function test_assinatura_invalida_responde_400_e_nao_marca_pago(): void
    {
        $pedido = $this->criarPedido();

        $payload = $this->payloadEvento('checkout.session.completed', [
            'id' => 'cs_test_fake_webhook',
            'payment_status' => 'paid',
        ]);

        // Assinado com outro segredo: é assim que um webhook forjado chega.
        $this->enviarWebhook($payload, $this->assinar($payload, 'whsec_outro_segredo_ficticio'))
            ->assertStatus(400);

        $this->assertSame(Pedido::STATUS_PENDENTE, $pedido->fresh()->status);
    }

    public function test_sem_assinatura_responde_400(): void
    {
        $pedido = $this->criarPedido();

        $payload = $this->payloadEvento('checkout.session.completed', [
            'id' => 'cs_test_fake_webhook',
            'payment_status' => 'paid',
        ]);

        $this->enviarWebhook($payload, '')->assertStatus(400);

        $this->assertSame(Pedido::STATUS_PENDENTE, $pedido->fresh()->status);
    }

    public function test_evento_repetido_e_idempotente(): void
    {
        $pedido = $this->criarPedido();

        $payload = $this->payloadEvento('checkout.session.completed', [
            'id' => 'cs_test_fake_webhook',
            'payment_status' => 'paid',
        ]);

        // O Stripe reenvia eventos quando não recebe 200 a tempo.
        $this->enviarWebhook($payload)->assertOk();
        $this->enviarWebhook($payload)->assertOk();

        $this->assertSame(Pedido::STATUS_PAGO, $pedido->fresh()->status);
        $this->assertSame(1, Pedido::count());
    }

    public function test_sessao_expirada_marca_o_pedido_como_expirado(): void
    {
        $pedido = $this->criarPedido();

        $payload = $this->payloadEvento('checkout.session.expired', [
            'id' => 'cs_test_fake_webhook',
        ]);

        $this->enviarWebhook($payload)->assertOk();

        $this->assertSame(Pedido::STATUS_EXPIRADO, $pedido->fresh()->status);
    }

    public function test_sessao_expirada_nao_rebaixa_pedido_ja_pago(): void
    {
        $pedido = $this->criarPedido(status: Pedido::STATUS_PAGO);

        $payload = $this->payloadEvento('checkout.session.expired', [
            'id' => 'cs_test_fake_webhook',
        ]);

        $this->enviarWebhook($payload)->assertOk();

        $this->assertSame(Pedido::STATUS_PAGO, $pedido->fresh()->status);
    }

    public function test_sessao_concluida_sem_pagamento_confirmado_nao_marca_pago(): void
    {
        $pedido = $this->criarPedido();

        // Método assíncrono: a sessão conclui, mas o dinheiro ainda não caiu.
        $payload = $this->payloadEvento('checkout.session.completed', [
            'id' => 'cs_test_fake_webhook',
            'payment_status' => 'unpaid',
        ]);

        $this->enviarWebhook($payload)->assertOk();

        $this->assertSame(Pedido::STATUS_PENDENTE, $pedido->fresh()->status);
    }

    public function test_evento_desconhecido_e_ignorado_com_200(): void
    {
        $payload = $this->payloadEvento('payment_intent.created', [
            'id' => 'pi_teste_fake',
        ]);

        $this->enviarWebhook($payload)->assertOk();
    }

    public function test_pedido_desconhecido_nao_quebra_o_webhook(): void
    {
        $payload = $this->payloadEvento('checkout.session.completed', [
            'id' => 'cs_test_sessao_que_nao_existe_aqui',
            'payment_status' => 'paid',
            'metadata' => ['pedido_id' => '99999'],
        ]);

        $this->enviarWebhook($payload)->assertOk();
        $this->assertSame(0, Pedido::count());
    }

    public function test_sem_segredo_configurado_responde_400(): void
    {
        config(['services.stripe.webhook_secret' => null]);
        $pedido = $this->criarPedido();

        $payload = $this->payloadEvento('checkout.session.completed', [
            'id' => 'cs_test_fake_webhook',
            'payment_status' => 'paid',
        ]);

        $this->enviarWebhook($payload)->assertStatus(400);

        $this->assertSame(Pedido::STATUS_PENDENTE, $pedido->fresh()->status);
    }

    public function test_pagamento_assincrono_confirmado_marca_pago(): void
    {
        // Boleto: a sessão conclui com payment_status unpaid e a
        // confirmação chega depois, no async_payment_succeeded.
        $pedido = $this->criarPedido(sessao: 'cs_test_fake_boleto');

        $payload = $this->payloadEvento('checkout.session.completed', [
            'id' => 'cs_test_fake_boleto',
            'payment_status' => 'unpaid',
            'metadata' => ['pedido_id' => (string) $pedido->id],
        ]);
        $this->enviarWebhook($payload)->assertOk();
        $this->assertSame(Pedido::STATUS_PENDENTE, $pedido->fresh()->status);

        $payload = $this->payloadEvento('checkout.session.async_payment_succeeded', [
            'id' => 'cs_test_fake_boleto',
            'payment_status' => 'paid',
            'metadata' => ['pedido_id' => (string) $pedido->id],
        ]);
        $this->enviarWebhook($payload)->assertOk();
        $this->assertSame(Pedido::STATUS_PAGO, $pedido->fresh()->status);
    }

    public function test_pagamento_assincrono_que_falha_cancela_pendente(): void
    {
        $pedido = $this->criarPedido(sessao: 'cs_test_fake_boleto_falhou');

        $payload = $this->payloadEvento('checkout.session.async_payment_failed', [
            'id' => 'cs_test_fake_boleto_falhou',
            'payment_status' => 'unpaid',
            'metadata' => ['pedido_id' => (string) $pedido->id],
        ]);
        $this->enviarWebhook($payload)->assertOk();

        $this->assertSame(Pedido::STATUS_CANCELADO, $pedido->fresh()->status);
    }
}
