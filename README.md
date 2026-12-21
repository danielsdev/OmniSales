# Purchase Analytics

Projeto local para o [desafio fullstack da Arctron](https://github.com/ArctronSoftware/vagas/blob/main/desafios/desenvolvedor-fullstack/README.md). A Fase 1 cobre o ambiente Symfony, React e PostgreSQL e uma prova de entrega do WooCommerce.

## Executar

Use Docker com Compose v2 e BuildKit, GNU Make e OpenSSL. O primeiro uso precisa de internet para obter imagens e pacotes. Execute na raiz do repositório.

```sh
make up
make check
make spike
```

- `make up` gera o `.env` local a partir de [`.env.example`](.env.example) se ele ainda não existir, cria segredos aleatórios, instala as dependências dos lockfiles e inicia os serviços. PHP, Composer, PostgreSQL, Node e npm rodam nos contêineres.
- A [página inicial do React](http://127.0.0.1:5173) indica o ambiente de desenvolvimento. O Symfony escuta em `127.0.0.1:8000`. A raiz `/` retorna HTTP 404 nesta fase, pois ainda não há rotas da API. Confira o kernel com `docker compose exec backend php bin/console about`.
- O PostgreSQL fica disponível somente na rede do Compose. O volume preserva os dados entre execuções de `make down` e `make up`. Guarde o `.env` local enquanto usar esse volume. O PostgreSQL lê as credenciais de inicialização na criação do volume.
- Para trocar as portas antes de subir os serviços, rode `make .env` e ajuste `BACKEND_PORT` ou `FRONTEND_PORT` no arquivo gerado. Não compartilhe esse arquivo.
- `make down` encerra o ambiente. Os servidores PHP e Vite são exclusivos para desenvolvimento local.

## Verificar a aplicação

Com os serviços ativos, `make check` executa os quatro alvos abaixo.

| Comando | Cobertura |
| --- | --- |
| `make lint` | Configuração Compose, manifesto e requisitos do Composer, sintaxe PHP, YAML e injeção de dependências do Symfony |
| `make analyse` | PHPStan nível 8 no código e nos testes |
| `make test` | Consulta via DBAL no banco de desenvolvimento, criação do banco com sufixo `_test`, teste de integração no PostgreSQL real |
| `make build` | TypeScript em modo estrito e build do Vite em `frontend/dist` |

## Verificar o webhook do WooCommerce

`make spike` funciona independentemente de `make up`. O comando cria um projeto Compose descartável com WordPress 7.2, WooCommerce 11.4.1, MariaDB 11.4 e um receptor de teste. A rede é interna, sem portas publicadas. O MariaDB pertence somente à loja. Ao terminar, o comando remove os contêineres, o armazenamento temporário e a rede do teste.

1. A [loja](docker/woocommerce/order.php) registra o [campo adicional de checkout](https://developer.woocommerce.com/docs/block-development/extensible-blocks/cart-and-checkout-blocks/additional-checkout-fields/) `arctron/cpf` no pedido e ativa o [webhook](https://developer.woocommerce.com/docs/apis/rest-api/v3/webhooks/) `order.created`. O ping de ativação é um formulário com `webhook_id`.
2. O script cria um produto e um pedido real pelo PHP do WooCommerce, com dados fictícios. Para dispensar o cron, a loja entrega o evento no encerramento da execução. A configuração do teste libera apenas a URL interna do receptor para essa entrega.
3. O [receptor](docker/woocommerce/receiver.php) confere a assinatura HMAC-SHA256 sobre o corpo original, o tópico, o status `processing`, a quantidade e o valor enviado em `meta_data` na chave `_wc_other/arctron/cpf`. A loja confere o ID devolvido. Nenhum corpo é registrado.

Uma execução bem-sucedida imprime as duas linhas abaixo e termina com código zero.

```text
Activation ping accepted.
WooCommerce 11.4.1 order.created verified (signature, status, quantity, CPF metadata).
```

O CPF fictício serve apenas para verificar o transporte do campo. A prova não exercita a interface de checkout, a validação dos dígitos, a entrega assíncrona, a ingestão pelo Symfony ou a deduplicação. A chave observada pertence a esta configuração da loja. A integração com a aplicação está prevista na Fase 5.
