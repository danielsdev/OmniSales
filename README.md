# Purchase Analytics

Projeto local para o [desafio fullstack da Arctron](https://github.com/ArctronSoftware/vagas/blob/main/desafios/desenvolvedor-fullstack/README.md). O serviço Symfony registra compras no PostgreSQL e ignora reenvios com a mesma referência. O dashboard e as consultas ainda não estão disponíveis.

## Executar

Use Docker com Compose v2 e BuildKit, GNU Make e OpenSSL. O primeiro uso precisa de internet para obter imagens e pacotes. Execute na raiz do repositório.

```sh
make up
make check
make spike
```

- `make up` gera o `.env` local a partir de [`.env.example`](.env.example) se ele ainda não existir, cria segredos aleatórios, instala as dependências dos lockfiles, inicia os serviços e aplica as migrations de desenvolvimento. Para aplicar migrations com os serviços ativos, use `make migrate`. PHP, Composer, PostgreSQL, Node e npm rodam nos contêineres.
- A [página inicial do React](http://127.0.0.1:5173) indica o ambiente de desenvolvimento. O Symfony escuta em `127.0.0.1:8000` e aceita `POST /api/v1/purchases`. A raiz `/` continua sem rota. A API local ainda não tem autenticação. Use somente dados fictícios.
- O PostgreSQL fica disponível somente na rede do Compose. O volume preserva os dados entre execuções de `make down` e `make up`. Guarde o `.env` local enquanto usar esse volume. O PostgreSQL lê as credenciais de inicialização na criação do volume.
- Para trocar as portas antes de subir os serviços, rode `make .env` e ajuste `BACKEND_PORT` ou `FRONTEND_PORT` no arquivo gerado. Não compartilhe esse arquivo.
- `make down` encerra o ambiente. Os servidores PHP e Vite são exclusivos para desenvolvimento local.

## Registrar uma compra

Execute o exemplo duas vezes com os serviços ativos. Na primeira execução a API responde com HTTP 201. Na segunda, responde com HTTP 200 e mantém a compra original, mesmo que os itens ou dados do cliente sejam diferentes.

```sh
curl -i http://127.0.0.1:8000/api/v1/purchases \
  -H 'Content-Type: application/json' --data-binary @- <<'JSON'
{
  "reference": "example-001",
  "purchased_at": "2026-12-21T10:30:00-03:00",
  "total_amount": "18.50",
  "discount_amount": "1.50",
  "customer": {
    "name": "Cliente de Teste",
    "email": "test@example.invalid",
    "cpf": "012.345.678-90"
  },
  "items": [
    {"name": "Caderno", "quantity": 2, "unit_price": "10.00"}
  ],
  "notes": "Retirada na loja"
}
JSON
```

Envie dinheiro em texto decimal, quantidade em número inteiro e data com precisão de segundos e fuso explícito (`Z` ou `±HH:MM`). Somente `notes` pode ser omitido ou nulo. A rota atribui a origem `manual` e rejeita campos desconhecidos.

| HTTP | Resposta ou código de erro |
| --- | --- |
| 201 | `{"status":"created"}` |
| 200 | `{"status":"duplicate"}` |
| 400 | `invalid_json` para JSON malformado |
| 415 | `unsupported_media_type` para formato incompatível |
| 422 | `invalid_purchase` para contrato ou regra de negócio inválida |
| 500 | `processing_failed` para falha interna de gravação |

Os erros seguem o formato `{"error":{"code":"invalid_purchase","message":"Invalid CPF."}}`. O serviço verifica a estrutura, a referência e a data antes de identificar reenvios. Uma referência já aceita dispensa a revalidação do conteúdo comercial.

## Verificar a aplicação

Com os serviços ativos, `make check` executa os quatro alvos abaixo. Use `make unit` para rodar somente as invariantes em PHP, com o autoloader do Composer, sem carregar o kernel do Symfony nem acessar o banco.

| Comando | Cobertura |
| --- | --- |
| `make lint` | Configuração Compose, manifesto e requisitos do Composer, sintaxe PHP, YAML, container Symfony e mapeamentos XML do Doctrine |
| `make analyse` | PHPStan nível 8 no código, nos testes e nas migrations |
| `make test` | Consulta via DBAL no banco de desenvolvimento, criação e migração do banco com sufixo `_test`, testes unitários e de integração no PostgreSQL real |
| `make build` | TypeScript em modo estrito e build do Vite em `frontend/dist` |

Para repetir apenas as disputas de escrita, execute `docker compose exec -T backend php bin/phpunit tests/Functional/ConcurrentPurchaseTest.php` após `make test`. Cada cenário usa um esquema temporário no banco de teste. O processo principal só confirma a transação depois de verificar no PostgreSQL que outro processo PHP está esperando pelo bloqueio. O teste de falha em uma linha da compra provoca intencionalmente um erro 500 e uma mensagem genérica no log.

## Domínio de vendas

O [domínio](backend/src/Sales/Domain) usa PHP 8.4 e fica fora do container do Symfony. Os contratos de repositório descrevem como resolver os IDs de clientes e produtos e inserir uma compra sem substituir uma referência existente. A [migration](backend/migrations/Version20261221000100.php) cria as quatro tabelas e os índices.

O Messenger executa o [handler](backend/src/Sales/Application/Command/ProcessPurchase/ProcessPurchaseHandler.php) de forma síncrona. Uma única transação engloba a resolução de clientes e produtos por DBAL e a gravação da compra e dos itens via ORM com [mapeamento XML](backend/src/Sales/Infrastructure/Persistence/Doctrine/Mapping). As migrations são a fonte do esquema, inclusive para tabelas acessadas por DBAL.

O PostgreSQL resolve colisões de cadastro com `ON CONFLICT DO NOTHING`. Uma consulta separada em `READ COMMITTED` recupera o ID já criado. Os produtos são resolvidos em ordem de chave para evitar aquisições em ordem inversa. A consulta inicial por referência é uma otimização. Se duas compras competirem, somente a violação de `uq_purchases_reference` é traduzida em duplicidade depois do rollback. O adaptador identifica o nome da restrição na primeira linha do erro PostgreSQL recebido via PDO. Erros não reconhecidos seguem o fluxo de falha interna.

### Dinheiro e totais

`Money::fromDecimal('10.25')` recebe BRL em texto com até 17 dígitos inteiros e até duas casas decimais, separadas por ponto. `toDecimal()` sempre devolve duas casas. A extensão [BCMath](https://www.php.net/manual/en/book.bc.php) opera sobre strings com escala explícita. Assim, até `99999999999999999.99` permanece exato sem converter para centavos em um inteiro de 64 bits ou usar ponto flutuante.

- Preço, total de cada linha, subtotal, desconto e total líquido precisam caber na mesma faixa não negativa. O domínio rejeita excesso de casas decimais antes da gravação. Escritas diretas em [`NUMERIC(19,2)`](https://www.postgresql.org/docs/17/datatype-numeric.html) podem arredondar a entrada. A API preserva os valores em texto desde a leitura do JSON.
- Cada compra exige ao menos um item. A quantidade é inteira entre 1 e 2.147.483.647. O subtotal soma quantidade × preço unitário de cada linha, inclusive quando o produto se repete com preços diferentes. Cada linha guarda o preço da venda.
- O total informado deve ser exatamente o subtotal menos o desconto. Desconto integral é permitido. Frete e impostos ficam fora do cálculo. A consistência entre as linhas e o cabeçalho é responsabilidade de `Purchase`.

### Identidade e histórico

| Campo | Decisão adotada |
| --- | --- |
| Referência | Global, de 1 a 128 caracteres, sem controles e sem espaços nas extremidades. Maiúsculas e minúsculas distinguem referências. A restrição `uq_purchases_reference` vale entre todas as origens. |
| Cliente | Nome de 1 a 255 caracteres e e-mail válido de até 254 bytes. CPF com 11 dígitos, com ou sem máscara padrão. São verificados os dois dígitos e rejeitadas sequências repetidas. A chave é o CPF sem máscara. O contrato preserva o primeiro cadastro. |
| Produto | Nome de 1 a 255 caracteres, com espaços internos condensados. A chave em minúsculas preserva acentos. Sem SKU, homônimos podem coincidir e renomeações podem criar outro produto. O contrato preserva a primeira grafia. |
| Compra | Data convertida para UTC e armazenada em `TIMESTAMPTZ`. Observações opcionais com até 2.000 caracteres. A origem começa por letra minúscula e admite até 32 caracteres ASCII entre letras minúsculas, algarismos, hífen e sublinhado. O padrão é `manual`. |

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
