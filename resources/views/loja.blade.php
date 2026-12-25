@extends('layouts.app', ['titulo' => 'Loja de teste — pagamento com Stripe'])

@section('conteudo')
    <h1>Loja de teste</h1>
    <p class="resumo">
        Escolha um produto e pague na página hospedada do Stripe, em modo de
        teste. Nenhum dado de cartão passa por este servidor.
    </p>

    @unless ($pagamentoConfigurado)
        <p class="aviso">
            Os pagamentos ainda não foram configurados neste servidor: falta
            definir as chaves de teste do Stripe no arquivo <code>.env</code>
            (veja o README do projeto). Dá para ver o catálogo, mas a compra
            só funciona depois dessa configuração.
        </p>
    @endunless

    @if (session('erro'))
        <p class="erro-caixa">{{ session('erro') }}</p>
    @endif

    <div class="produtos">
        @foreach ($produtos as $slug => $produto)
            <article class="produto">
                <h2>{{ $produto['nome'] }}</h2>
                <p class="descricao">{{ $produto['descricao'] }}</p>
                <p class="preco">{{ \App\Support\Catalogo::formatarPreco($produto['valor_centavos']) }}</p>
                <form method="post" action="{{ route('comprar') }}">
                    @csrf
                    <input type="hidden" name="produto" value="{{ $slug }}">
                    <button type="submit">Comprar</button>
                </form>
            </article>
        @endforeach
    </div>

    <p class="dica">
        Quantidade fixa de 1 por compra. No checkout de teste, use o cartão
        falso 4242 4242 4242 4242, qualquer validade futura e qualquer CVC.
    </p>
@endsection
