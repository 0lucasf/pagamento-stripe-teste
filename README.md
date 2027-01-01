# pagamento-stripe-teste

[![CI](https://github.com/0lucasf/pagamento-stripe-teste/actions/workflows/ci.yml/badge.svg)](https://github.com/0lucasf/pagamento-stripe-teste/actions/workflows/ci.yml)

Loja mínima em Laravel que cobra pelo checkout hospedado do Stripe, em modo
de teste. Serve para estudar o fluxo completo de pagamento sem lidar com
dado de cartão: o cliente paga na página do Stripe e quem confirma o
pagamento aqui é o webhook assinado, não o retorno do navegador.

![Loja de teste sem as chaves do Stripe configuradas: catálogo com os 3 produtos e o aviso de configuração faltando](docs/screenshot.png)

*Captura real da página inicial rodando localmente, sem chaves configuradas
(dados do catálogo fictício do próprio projeto).*

## Como funciona

1. A página inicial lista 3 produtos de um catálogo fixo definido no
   servidor (`app/Support/Catalogo.php`), com preço em centavos e moeda BRL.
2. Ao clicar em comprar, o formulário manda só o slug do produto. O preço
   nunca vem do cliente: nome, valor e moeda saem do catálogo do servidor.
3. O servidor cria um pedido `pendente` na tabela `pedidos` e pede ao
   Stripe uma Checkout Session (com idempotency key derivada do pedido,
   para uma repetição da chamada não criar cobrança duplicada).
4. O navegador é redirecionado para a URL da sessão, onde o pagamento
   acontece na página hospedada do Stripe.
5. O Stripe avisa o resultado pelo webhook `POST /stripe/webhook`. A
   assinatura é verificada com o SDK oficial
   (`Stripe\Webhook::constructEvent`): `checkout.session.completed` com
   `payment_status` pago marca o pedido como `pago`;
   `checkout.session.expired` marca como `expirado` se ele ainda estava
   pendente. Método assíncrono (boleto) conclui a sessão sem pagar e
   confirma depois: `async_payment_succeeded` marca `pago` e
   `async_payment_failed` cancela o pendente. Evento repetido não quebra
   nem duplica nada.
6. As páginas de sucesso e cancelamento só mostram o status atual do
   pedido, e só pela URL assinada entregue ao Stripe — id enumerado na
   URL não expõe nem cancela pedido de ninguém. Voltar para a página de
   sucesso não confirma pagamento nenhum — a confirmação é o webhook do
   passo 5.

Quantidade é fixa: 1 unidade por compra.

Sem as chaves configuradas, a loja abre normalmente, mostra um aviso de
configuração faltando e a compra responde com uma mensagem amigável, sem
criar pedido órfão.

## Tecnologias

- PHP 8.3
- Laravel 13.49
- stripe/stripe-php 24.0 (SDK oficial)
- SQLite
- Blade + CSS próprio em `public/css`, sem build de front-end
- PHPUnit (testes com gateway fake: a suíte nunca chama a API do Stripe)

## Como rodar

```bash
composer install
cp .env.example .env
php artisan key:generate
touch database/database.sqlite
php artisan migrate
php artisan serve
```

Abra http://localhost:8000. Sem configurar as chaves do Stripe, a página
mostra o catálogo e o aviso de que os pagamentos não estão configurados.

## Configurar as chaves de teste

1. Crie uma conta no Stripe e ligue o **modo de teste** no dashboard.
2. Em Developers > API keys, copie a chave publicável e a secreta de teste
   para o `.env`:

```dotenv
STRIPE_KEY=
STRIPE_SECRET=
STRIPE_WEBHOOK_SECRET=
```

Nunca coloque chave "live" (de produção) neste projeto: ele foi feito para
testar sem dinheiro de verdade. O `.env` fica fora do Git.

3. Para receber o webhook rodando localmente, use a Stripe CLI:

```bash
stripe login
stripe listen --forward-to localhost:8000/stripe/webhook
```

O comando mostra um segredo de assinatura ao iniciar; coloque esse valor
em `STRIPE_WEBHOOK_SECRET` no `.env` e reinicie o `php artisan serve`.

4. Com tudo configurado, compre um produto e pague no checkout com o
   cartão falso de teste da Stripe: **4242 4242 4242 4242**, qualquer
   validade futura e qualquer CVC. O pedido deve mudar para `pago` quando
   o webhook chegar (dá para conferir na tabela `pedidos`).

## Testes

```bash
php artisan test
```

São 26 testes (79 asserções), também rodados no CI do GitHub Actions a
cada push, junto com o `composer audit --locked` das dependências.

Os testes usam um gateway falso (`tests/Fakes/GatewayFake.php`), então não
precisam de chave nenhuma e nunca chamam a API real. Os eventos de webhook
são montados e assinados no próprio teste com um segredo fictício; a
verificação de assinatura executada é a de verdade, feita pelo SDK.

Cobertura principal: catálogo com preços formatados, preço falso mandado
pelo cliente sendo ignorado, produto inválido recusado, compra sem chave
configurada, falha do gateway, webhook válido marcando `pago`, assinatura
inválida respondendo 400, evento repetido idempotente, sessão expirada sem
rebaixar pedido já pago, pagamento assíncrono (boleto) confirmado/falho,
URL de retorno sem assinatura não expondo nem cancelando pedido e evento
desconhecido ignorado com 200.

## Arquitetura e modelagem

- `app/Support/Catalogo.php` — catálogo fixo no servidor (slug, nome, preço
  em centavos, moeda). É a única fonte de preço; o cliente só manda o slug.
- `app/Http/Controllers/LojaController.php` — lista produtos, cria o pedido
  e redireciona para o checkout; páginas de sucesso/cancelamento só leem o
  status.
- `app/Services/GatewayPagamento.php` (interface) e
  `app/Services/StripeGateway.php` (implementação com o SDK oficial) — a
  interface é o que permite trocar o Stripe por um gateway falso nos testes.
- `app/Http/Controllers/StripeWebhookController.php` — recebe o webhook,
  verifica a assinatura com o SDK e atualiza o pedido.
- Tabela `pedidos`: `produto_slug`, `produto_nome`, `valor_centavos`,
  `moeda`, `status` (`pendente`, `pago`, `expirado` ou `cancelado`),
  `stripe_session_id` único e timestamps. O preço é gravado no pedido na
  hora da compra, então mudar o catálogo depois não altera pedido antigo.

Fluxo resumido: navegador → `POST /comprar` (só slug) → pedido `pendente`
→ Checkout Session no Stripe → pagamento na página do Stripe → webhook
assinado → pedido `pago`. O retorno do navegador nunca confirma pagamento.

## Variáveis de ambiente

| Variável | Para quê |
|---|---|
| `APP_KEY` | Chave da aplicação Laravel (`php artisan key:generate`) |
| `DB_CONNECTION` | `sqlite` por padrão |
| `STRIPE_KEY` | Chave publicável de **teste** do Stripe |
| `STRIPE_SECRET` | Chave secreta de **teste** (só no `.env`, nunca no Git) |
| `STRIPE_WEBHOOK_SECRET` | Segredo de assinatura do webhook (Stripe CLI ou dashboard) |

Sem as três variáveis do Stripe a loja abre e mostra o aviso da captura
acima; a compra é recusada com mensagem amigável e nenhum pedido é criado.

## Segurança e tratamento de erros

- Preço, nome e moeda vêm sempre do catálogo do servidor; valor mandado
  pelo cliente é ignorado (tem teste disso).
- Webhook sem assinatura válida (ou sem segredo configurado) responde
  `400` e não muda pedido nenhum. A rota do webhook é a única exceção de
  CSRF, porque quem chama é o Stripe, servidor a servidor — a proteção
  dela é a assinatura.
- Idempotência dos dois lados: idempotency key na criação da sessão e
  evento de webhook repetido não duplica nem rebaixa pedido já pago.
- Limite de requisições: compra `throttle:10,1`, webhook `throttle:60,1`.
- Falha do gateway ao criar a sessão cancela o pedido criado e avisa o
  usuário, sem deixar pedido órfão nem mostrar erro cru.
- Nenhum dado de cartão passa por este servidor: o pagamento acontece na
  página hospedada do Stripe.

## Roteiro manual de conferência

1. Suba o projeto sem chaves: a página lista os 3 produtos com o aviso de
   configuração faltando e comprar não cria pedido.
2. Configure as chaves de teste e o `stripe listen` (passos acima).
3. Compre um produto e pague com `4242 4242 4242 4242`: o webhook chega e
   o pedido vira `pago` na tabela `pedidos`.
4. Repita e cancele no checkout: o pedido fica `cancelado` e nenhum
   pagamento é confirmado pela página de retorno.

## Limitações

- A chamada real à API do Stripe não foi executada no desenvolvimento
  deste projeto, porque não havia chaves de teste disponíveis no ambiente.
  O fluxo foi testado com gateway falso e webhook assinado localmente;
  para ver o checkout de verdade, configure suas chaves de teste como
  acima.
- Sem login, sem carrinho e sem controle de estoque: é uma loja mínima de
  estudo, com quantidade fixa de 1 por compra.
- Sem reembolso, sem nota fiscal e sem envio de e-mail de confirmação.
- SQLite local, pensado para rodar na própria máquina.
- A página de cancelamento marca o pedido pendente como `cancelado`; se o
  cliente ainda pagar pela mesma sessão depois disso, o webhook de
  pagamento concluído marca o pedido como `pago` normalmente.

## Licença e autoria

Projeto de portfólio de Lucas França, licenciado sob a licença MIT —
veja [LICENSE](LICENSE).
