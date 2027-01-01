<?php

namespace App\Http\Controllers;

use App\Models\Pedido;
use App\Services\GatewayPagamento;
use App\Support\Catalogo;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Log;
use Illuminate\View\View;
use Throwable;

class LojaController extends Controller
{
    public function index(GatewayPagamento $gateway): View
    {
        return view('loja', [
            'produtos' => Catalogo::produtos(),
            'pagamentoConfigurado' => $gateway->configurado(),
        ]);
    }

    public function comprar(Request $request, GatewayPagamento $gateway): RedirectResponse
    {
        $dados = $request->validate([
            'produto' => ['required', 'string', 'max:100'],
        ]);

        // Só o slug vem do cliente. Nome, preço e moeda saem do catálogo
        // do servidor, então mandar um preço falso no POST não muda nada.
        $produto = Catalogo::buscar($dados['produto']);

        if ($produto === null) {
            abort(404, 'Produto não encontrado.');
        }

        if (! $gateway->configurado()) {
            // Sem chave não há como cobrar, então nem cria o pedido.
            return back()->with('erro', 'Os pagamentos ainda não foram configurados neste servidor. Tente de novo mais tarde.');
        }

        $pedido = Pedido::create([
            'produto_slug' => $dados['produto'],
            'produto_nome' => $produto['nome'],
            'valor_centavos' => $produto['valor_centavos'],
            'moeda' => $produto['moeda'],
            'status' => Pedido::STATUS_PENDENTE,
        ]);

        try {
            $sessao = $gateway->criarSessaoCheckout($pedido, $produto);
        } catch (Throwable $e) {
            Log::error('Falha ao criar sessão de checkout no Stripe.', [
                'pedido_id' => $pedido->id,
                'erro' => $e->getMessage(),
            ]);

            $pedido->update(['status' => Pedido::STATUS_CANCELADO]);

            return back()->with('erro', 'Não foi possível iniciar o pagamento agora. Tente de novo em alguns instantes.');
        }

        $pedido->update(['stripe_session_id' => $sessao['id']]);

        return redirect()->away($sessao['url']);
    }

    public function sucesso(Request $request): View
    {
        return view('sucesso', [
            'pedido' => $this->pedidoDaUrl($request),
        ]);
    }

    public function cancelada(Request $request): View
    {
        $pedido = $this->pedidoDaUrl($request);

        if ($pedido !== null && $pedido->status === Pedido::STATUS_PENDENTE) {
            $pedido->update(['status' => Pedido::STATUS_CANCELADO]);
        }

        return view('cancelada', ['pedido' => $pedido]);
    }

    private function pedidoDaUrl(Request $request): ?Pedido
    {
        // Só a URL assinada que foi entregue ao Stripe identifica o
        // pedido. Id chutado/enumerado na URL não mostra status nem
        // cancela compra de outra pessoa.
        if (! $request->hasValidSignature()) {
            return null;
        }

        $id = $request->query('pedido');

        if (! is_numeric($id)) {
            return null;
        }

        return Pedido::find((int) $id);
    }
}
