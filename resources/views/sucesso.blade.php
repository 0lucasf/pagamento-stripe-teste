@extends('layouts.app', ['titulo' => 'Compra registrada'])

@section('conteudo')
    <h1>Obrigado!</h1>
    <p class="resumo">
        Você voltou do checkout do Stripe. Atenção: esta página, sozinha, não
        confirma o pagamento — quem confirma é o webhook do Stripe, que avisa
        este servidor de forma assinada. Se o pagamento foi aprovado, o pedido
        muda para "pago" assim que esse aviso chegar.
    </p>

    @if ($pedido)
        <p class="sucesso">
            Pedido nº {{ $pedido->id }} — {{ $pedido->produto_nome }},
            {{ \App\Support\Catalogo::formatarPreco($pedido->valor_centavos) }}.
            Status atual: <strong>{{ $pedido->status }}</strong>.
        </p>
    @endif

    <p><a href="{{ route('loja') }}">Voltar para a loja</a></p>
@endsection
