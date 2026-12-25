@extends('layouts.app', ['titulo' => 'Compra cancelada'])

@section('conteudo')
    <h1>Compra cancelada</h1>
    <p class="resumo">
        Você saiu do checkout sem concluir o pagamento, então nada foi
        cobrado. Se quiser, é só escolher o produto de novo na loja.
    </p>

    @if ($pedido)
        <p class="aviso">
            Pedido nº {{ $pedido->id }} — {{ $pedido->produto_nome }}.
            Status atual: <strong>{{ $pedido->status }}</strong>.
        </p>
    @endif

    <p><a href="{{ route('loja') }}">Voltar para a loja</a></p>
@endsection
