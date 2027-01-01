<?php

namespace App\Http\Controllers;

use App\Models\Pedido;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Log;
use Stripe\Exception\SignatureVerificationException;
use Stripe\Webhook;
use UnexpectedValueException;

/**
 * Recebe os eventos do Stripe.
 *
 * Quem confirma o pagamento é este webhook, com a assinatura verificada
 * pelo SDK — nunca o retorno do navegador para a página de sucesso.
 */
class StripeWebhookController extends Controller
{
    public function __invoke(Request $request): JsonResponse
    {
        $segredo = config('services.stripe.webhook_secret');

        if (! filled($segredo)) {
            Log::warning('Webhook do Stripe recebido sem STRIPE_WEBHOOK_SECRET configurado.');

            return response()->json(['erro' => 'Webhook não configurado.'], 400);
        }

        try {
            $evento = Webhook::constructEvent(
                $request->getContent(),
                $request->header('Stripe-Signature', ''),
                $segredo,
            );
        } catch (SignatureVerificationException|UnexpectedValueException $e) {
            Log::warning('Webhook do Stripe com assinatura inválida.', ['erro' => $e->getMessage()]);

            return response()->json(['erro' => 'Assinatura inválida.'], 400);
        }

        match ($evento->type) {
            'checkout.session.completed' => $this->sessaoConcluida($evento->data->object),
            // Método assíncrono (boleto): a sessão conclui sem pagar e a
            // confirmação/falha chega depois, nestes dois eventos. Sem
            // tratá-los, pedido pago por boleto ficaria pendente para sempre.
            'checkout.session.async_payment_succeeded' => $this->sessaoConcluida($evento->data->object),
            'checkout.session.async_payment_failed' => $this->sessaoPagamentoFalhou($evento->data->object),
            'checkout.session.expired' => $this->sessaoExpirada($evento->data->object),
            default => Log::info('Evento do Stripe ignorado.', ['tipo' => $evento->type]),
        };

        return response()->json(['recebido' => true]);
    }

    private function sessaoConcluida(object $sessao): void
    {
        $pedido = $this->buscarPedido($sessao);

        if ($pedido === null) {
            return;
        }

        // Sessão concluída nem sempre quer dizer pago: método assíncrono
        // (boleto, por exemplo) conclui a sessão antes de o dinheiro cair.
        $statusPagamento = $sessao->payment_status ?? null;

        if (! in_array($statusPagamento, ['paid', 'no_payment_required'], true)) {
            Log::info('Sessão concluída ainda sem pagamento confirmado.', [
                'pedido_id' => $pedido->id,
                'payment_status' => $statusPagamento,
            ]);

            return;
        }

        // Idempotente: o Stripe pode reenviar o mesmo evento, e marcar
        // "pago" de novo não muda nada.
        if ($pedido->status !== Pedido::STATUS_PAGO) {
            $pedido->update(['status' => Pedido::STATUS_PAGO]);
        }
    }

    private function sessaoExpirada(object $sessao): void
    {
        $pedido = $this->buscarPedido($sessao);

        if ($pedido === null) {
            return;
        }

        // Só expira quem ainda estava esperando. Pedido já pago nunca
        // volta para trás por causa de um evento atrasado.
        if ($pedido->status === Pedido::STATUS_PENDENTE) {
            $pedido->update(['status' => Pedido::STATUS_EXPIRADO]);
        }
    }

    private function sessaoPagamentoFalhou(object $sessao): void
    {
        $pedido = $this->buscarPedido($sessao);

        if ($pedido === null) {
            return;
        }

        // Pagamento assíncrono que falhou de vez: cancela quem ainda
        // estava esperando. Pedido já pago nunca volta para trás.
        if ($pedido->status === Pedido::STATUS_PENDENTE) {
            $pedido->update(['status' => Pedido::STATUS_CANCELADO]);
        }
    }

    private function buscarPedido(object $sessao): ?Pedido
    {
        $pedido = null;

        if (! empty($sessao->id)) {
            $pedido = Pedido::where('stripe_session_id', $sessao->id)->first();
        }

        if ($pedido === null && ! empty($sessao->metadata->pedido_id)) {
            $pedido = Pedido::find((int) $sessao->metadata->pedido_id);
        }

        if ($pedido === null) {
            Log::warning('Webhook do Stripe para pedido desconhecido.', [
                'stripe_session_id' => $sessao->id ?? null,
            ]);
        }

        return $pedido;
    }
}
