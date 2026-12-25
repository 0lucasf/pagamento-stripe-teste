<?php

namespace App\Support;

/**
 * Catálogo fixo da loja, definido no servidor.
 *
 * O preço nunca vem do navegador: o formulário manda só o slug do produto
 * e o valor cobrado sai daqui, em centavos.
 */
class Catalogo
{
    /**
     * @return array<string, array{nome: string, descricao: string, valor_centavos: int, moeda: string}>
     */
    public static function produtos(): array
    {
        return [
            'camiseta-basica' => [
                'nome' => 'Camiseta básica',
                'descricao' => 'Camiseta de algodão, corte reto, sem estampa.',
                'valor_centavos' => 4990,
                'moeda' => 'brl',
            ],
            'mochila-urbana' => [
                'nome' => 'Mochila urbana',
                'descricao' => 'Mochila com compartimento para notebook de até 15 polegadas.',
                'valor_centavos' => 14990,
                'moeda' => 'brl',
            ],
            'garrafa-termica' => [
                'nome' => 'Garrafa térmica 750 ml',
                'descricao' => 'Garrafa de aço inox que mantém a bebida gelada por horas.',
                'valor_centavos' => 8990,
                'moeda' => 'brl',
            ],
        ];
    }

    /**
     * @return array{nome: string, descricao: string, valor_centavos: int, moeda: string}|null
     */
    public static function buscar(string $slug): ?array
    {
        return self::produtos()[$slug] ?? null;
    }

    public static function formatarPreco(int $valorCentavos): string
    {
        return 'R$ '.number_format($valorCentavos / 100, 2, ',', '.');
    }
}
