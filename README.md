# Purchase Analytics

Projeto local para o [desafio fullstack da Arctron](https://github.com/ArctronSoftware/vagas/blob/main/desafios/desenvolvedor-fullstack/README.md). O serviço Symfony registra compras manuais e do [WooCommerce](#integrar-o-woocommerce) no PostgreSQL, ignora referências repetidas e oferece consultas e indicadores ao [dashboard React](#explorar-o-dashboard).

## Executar

Use Docker com Compose e BuildKit, GNU Make e OpenSSL. O teste isolado requer suporte a `!reset` no Compose, verificado na versão 5.5.0. O primeiro uso precisa de internet para obter imagens e pacotes. Execute na raiz do repositório.

```sh
make up
make check
make spike
```

- `make up` gera o `.env` local a partir de [`.env.example`](.env.example) se ele ainda não existir, cria segredos aleatórios, instala as dependências dos lockfiles, inicia os serviços e aplica as migrations de desenvolvimento. Para aplicar migrations com os serviços ativos, use `make migrate`. PHP, Composer, PostgreSQL, Node e npm rodam nos contêineres.
- Abra o [dashboard](http://127.0.0.1:5173). A API Symfony escuta em `127.0.0.1:8000/api/v1`. A raiz `/` do backend continua sem rota. A assinatura protege a ingestão do WooCommerce. As demais rotas locais ainda não têm autenticação. Use somente dados fictícios.
- O PostgreSQL fica disponível somente na rede do Compose. O volume preserva os dados entre execuções de `make down` e `make up`. Guarde o `.env` local enquanto usar esse volume. O PostgreSQL lê as credenciais de inicialização na criação do volume.
- Para trocar as portas antes de subir os serviços, rode `make .env` e ajuste `BACKEND_PORT` ou `FRONTEND_PORT` no arquivo gerado. Não compartilhe esse arquivo.
- `make down` encerra o ambiente. Os servidores PHP e Vite são exclusivos para desenvolvimento local.

## Explorar o dashboard

Uma instalação nova começa sem compras. Com os serviços ativos, execute `make woocommerce` para receber um pedido da loja e conferir a referência impressa na tela de compras. Para exercitar os rankings e a paginação, `make demo` envia [24 compras fictícias](frontend/tests/demo.mjs) pela API. Essa carga é opcional, grava no banco de desenvolvimento e mantém a primeira versão de cada referência `DEMO-1025` a `DEMO-1048`. Repetir o comando preserva as compras e datas originais.

| Tela | Como usar |
| --- | --- |
| [Visão geral](http://127.0.0.1:5173/#visao-geral) | Confira os totais e médias, a participação dos produtos no valor bruto, os cinco principais clientes por valor líquido e as cinco compras mais recentes. Com mais de cinco produtos, a legenda agrupa os que vêm após o quarto em “Outros”. |
| [Compras](http://127.0.0.1:5173/#compras) | Busque por nome do cliente, ordene por referência, data, desconto ou total e escolha a quantidade por página. Selecione uma compra para ver a origem, os itens, os valores e as observações. “Mostrar dados” revela o CPF e o e-mail. Escape fecha o painel. |
| [Clientes](http://127.0.0.1:5173/#clientes) | Compare quantidade, total líquido e média por compra de cada cliente. |
| [Produtos](http://127.0.0.1:5173/#produtos) | Compare compras distintas, unidades, valor bruto e média por compra de cada produto. |

**Filtros** combina referência exata, nome, e-mail, CPF, período e limites de valor líquido. Informe valores como `1.499,90` ou `1499.90`. Os dias seguem UTC e incluem as duas datas. A busca por nome aguarda 350 ms depois da digitação. Os filtros valem para todas as telas, ficam em memória e são descartados ao recarregar a página. A preferência de tema fica no navegador.

O [frontend](frontend/src/App.tsx) usa React, TypeScript, Tailwind CSS, ícones Lucide e fonte Inter local. O TanStack Query cancela consultas obsoletas e atualiza as telas abertas a cada 60 segundos em primeiro plano. Use **Atualizar** para consultar imediatamente. A paginação e a ordenação de compras ficam no servidor. Os valores monetários chegam em texto e os cálculos em centavos usam `BigInt`. O gráfico em SVG usa as proporções dos totais por produto.

O Vite encaminha `/api/v1/` para o backend pela rede do Compose. A aplicação remove a consulta da mensagem de erro do proxy local. Os filtros ainda trafegam na URL das requisições HTTP. Para servir o build, encaminhe esse caminho na mesma origem e proteja o acesso à API antes de qualquer exposição pública. A ocultação visual dos dados no detalhe não controla permissões.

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

## Consultar compras

Depois de registrar o exemplo, execute as consultas abaixo. Para o detalhe, use o `id` devolvido na listagem.

```sh
api=http://127.0.0.1:8000/api/v1
curl -sS "$api/purchases?reference=example-001"
curl -sS "$api/purchases?date_from=2026-12-01&date_to=2026-12-31&min_amount=10&max_amount=20&page=1&per_page=10&sort=-total_amount"
curl -sS "$api/purchases/1"
curl -sS "$api/analytics/summary?reference=example-001"
curl -sS "$api/analytics/customers?date_from=2026-12-01"
curl -sS "$api/analytics/products?date_from=2026-12-01"
```

`GET /purchases` retorna `data` com uma linha por compra e `meta` com `page`, `per_page`, `total` e `total_pages`. Uma página além do fim mantém a contagem e devolve uma lista vazia. O padrão é a primeira página com 20 compras. Use `page` de 1 a 2.147.483.647 e `per_page` de 1 a 100. O parâmetro `sort` aceita `purchased_at`, `total_amount`, `discount_amount` ou `reference`. O prefixo `-` inverte a ordem. O padrão é `-purchased_at`, com desempate por ID na mesma direção.

`GET /purchases/{id}` retorna a compra em `data`, com cliente, observações, origem, itens na ordem de registro, preços históricos e valor de cada linha. ID inválido ou inexistente retorna HTTP 404 com `purchase_not_found`. Os dados de contato e o CPF só aparecem no detalhe. As respostas de leitura usam `Cache-Control: private, no-store`. Parâmetros de URL podem ficar no histórico do navegador ou em logs de proxies. Não exponha o serviço local publicamente.

Os filtros abaixo se combinam por **E** na listagem e nas três rotas de indicadores. Paginação e ordenação valem apenas para a listagem. Filtros desconhecidos, vazios, malformados ou intervalos invertidos retornam HTTP 422 com `invalid_query`.

| Parâmetros | Critério |
| --- | --- |
| `reference` | Correspondência exata, diferenciando maiúsculas de minúsculas |
| `customer_name`, `customer_email` | Trecho literal sem distinção de caixa. `%` e `_` não são curingas |
| `customer_cpf` | CPF completo válido com ou sem máscara |
| `date_from`, `date_to` | Dias UTC em `YYYY-MM-DD`, ambos inclusivos. O limite superior exclui a meia-noite do dia seguinte |
| `min_amount`, `max_amount` | Valor líquido em BRL, com limites inclusivos e até duas casas decimais |

## Indicadores

As consultas usam DBAL e projeções SQL. No resumo, os valores das compras e os dos itens são agregados separadamente para que o número de linhas de uma compra não multiplique seu total. Os valores monetários são strings com duas casas. As médias usam BCMath e arredondam meio centavo para cima. Sem compras, o resumo traz zeros e os agrupamentos devolvem listas vazias.

| Rota GET | Campo em `data` | Cálculo |
| --- | --- | --- |
| `/analytics/summary` | `purchase_count` | Número de compras |
| | `total_amount` | Soma dos valores líquidos |
| | `average_amount` | Total líquido dividido pelo número de compras |
| | `total_discount` | Soma dos descontos |
| | `average_discount` | Descontos divididos pelo número de compras, incluindo as sem desconto |
| | `total_product_amount` | Soma de quantidade × preço unitário antes do desconto |
| | `average_unit_price` | Valor bruto dos produtos dividido por `units_sold`, o total de unidades |
| `/analytics/customers` | `total_amount` | Soma líquida por cliente |
| | `average_amount` | Total do cliente dividido pelo número de compras dele |
| `/analytics/products` | `total_amount` | Valor bruto por produto, sem rateio de desconto |
| | `average_amount` | Total do produto dividido pelo número de compras distintas que o contêm |

Os agrupamentos retornam todos os grupos que atendem aos filtros, em ordem decrescente de total e crescente de ID no empate. Cada grupo inclui ID, nome e `purchase_count`. Produtos também incluem `units_sold`. Com apenas a compra `example-001`, o resumo mostra uma compra, líquido de `18.50`, desconto de `1.50`, bruto de `20.00` e preço unitário médio de `10.00`.

## Verificar a aplicação

Com os serviços ativos, `make check` executa os quatro alvos abaixo. Use `make unit` para rodar somente as invariantes em PHP, com o autoloader do Composer, sem carregar o kernel do Symfony nem acessar o banco.

| Comando | Cobertura |
| --- | --- |
| `make lint` | Configuração Compose, manifesto e requisitos do Composer, sintaxe PHP, YAML, container Symfony e mapeamentos XML do Doctrine |
| `make analyse` | PHPStan nível 8 no código, nos testes e nas migrations |
| `make test` | Consulta via DBAL no banco de desenvolvimento, criação e migração do banco com sufixo `_test`, PHPUnit com PostgreSQL real e testes do frontend no Node |
| `make build` | TypeScript em modo estrito e build do Vite em `frontend/dist` |

Para testar apenas o frontend, use `docker compose exec -T frontend npm test`. O executor do Node cobre [formatação, filtros e gráfico](frontend/tests/dashboard.test.mjs) e [renderização de componentes](frontend/tests/views.test.mjs). Para conferir a navegação, use `make demo`, busque `DEMO-1048` por referência e verifique uma única compra de R$ 1.499,00. Limpe os filtros e avance para a segunda página de compras.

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

## Integrar o WooCommerce

### Criar um pedido e conferir o reenvio

`make woocommerce` cria um pedido real com dados fictícios e o mantém disponível na API de desenvolvimento. A [loja](docker/woocommerce/order.php) usa WordPress 7.2, WooCommerce 11.4.1 e MariaDB 11.4. A aplicação continua usando somente o PostgreSQL. O [Compose da loja](docker/woocommerce/compose.yaml) não publica portas e restringe a comunicação com o Symfony à rede interna do teste.

```sh
make woocommerce
```

1. Na primeira execução, o comando instala a loja e configura o campo obrigatório de CPF no pedido. Se o `.env` local for de uma versão anterior, o comando acrescenta os segredos ausentes da integração sem substituir valores existentes.
2. A loja ativa um webhook `order.created` da API v3. O WordPress permite a entrega privada especificamente em `http://backend:8000/api/v1/webhooks/woocommerce`. O ping de ativação recebe HTTP 204.
3. A API PHP do WooCommerce salva um pedido `processing` com duas unidades de R$ 10,00 e uma linha com total líquido de R$ 18,50. O próprio WooCommerce calcula o desconto e entrega o evento no encerramento da execução, sem depender do cron.
4. O script exige HTTP 201, reenvia o mesmo pedido com `WC_Webhook::deliver` e exige HTTP 200 com `duplicate`. Em seguida confere listagem, detalhe e resumo por referência. Qualquer divergência faz o comando falhar.

Exemplo de uma execução bem-sucedida com o pedido 11

```text
Activation ping accepted.
WooCommerce 11.4.1 order.created: HTTP 201 created.
Redelivery: HTTP 200 duplicate.
woocommerce:local:11 verified: 1 purchase, 2 units, BRL 20.00 gross, 1.50 discount, 18.50 net.
```

Consulte a referência impressa pelo comando. O ID pode variar.

```sh
api=http://127.0.0.1:8000/api/v1
ref=woocommerce:local:11
curl -sS "$api/purchases?reference=$ref"
curl -sS "$api/analytics/summary?reference=$ref"
curl -sS "$api/analytics/customers?reference=$ref"
curl -sS "$api/analytics/products?reference=$ref"
```

Cada nova execução de `make woocommerce` cria **outro pedido** e já testa o reenvio dele. O webhook temporário e os contêineres da loja são removidos ao final. O volume `woocommerce_data` preserva os IDs da loja, e `postgres_data` preserva as compras. Mantenha o `.env` e os volumes juntos. Se criar uma loja independente com IDs reiniciados e mantiver as compras anteriores, escolha outro identificador de loja.

Para testar sem inserir compras no banco local, use `make spike`. Ele executa o mesmo fluxo em um [projeto descartável](docker/woocommerce/isolated.yaml) com Symfony, migrations e os dois bancos em redes internas, sem portas publicadas. Ao terminar, remove o projeto e seus volumes. Ambos os comandos instalam as dependências PHP se o autoloader estiver ausente. A demonstração cobre o fluxo síncrono via API PHP da loja. O checkout visual, a entrega assíncrona e a exibição no dashboard ficam fora deste teste.

### Contrato do webhook

Para configurar uma loja de teste própria em rede privada, use uma instalação da API por loja. Defina `WOOCOMMERCE_STORE_ID` e `WOOCOMMERCE_WEBHOOK_SECRET` no `.env` da raiz e recrie o backend com `make up`. Use um segredo aleatório e exclusivo. O identificador padrão é `local`, com 1 a 64 caracteres entre letras minúsculas ASCII, dígitos, hífen e sublinhado.

- Registre o [campo de checkout](https://developer.woocommerce.com/docs/block-development/extensible-blocks/cart-and-checkout-blocks/additional-checkout-fields/) `arctron/cpf` na localização `order`, conforme o exemplo da loja. O pedido precisa trazer exatamente uma entrada `_wc_other/arctron/cpf` em `meta_data`.
- Em [WooCommerce → Configurações → Avançado → Webhooks](https://woocommerce.com/document/webhooks/), crie dois webhooks ativos para pedido criado e pedido atualizado. Selecione a API v3, informe o mesmo segredo nos dois e configure uma URL acessível à loja com o caminho `/api/v1/webhooks/woocommerce`. Use somente dados fictícios e mantenha a API de desenvolvimento fora da internet.
- O [controller](backend/src/Integration/WooCommerce/WooCommerceWebhookController.php) valida o [HMAC-SHA256 em Base64](https://developer.woocommerce.com/docs/apis/rest-api/v3/webhooks/) de `X-WC-Webhook-Signature` sobre os bytes originais com `hash_equals` antes de interpretar o JSON. Somente o formulário de ativação `webhook_id=<inteiro positivo>` dispensa assinatura e nunca dispara uma compra.
- O [mapper](backend/src/Integration/WooCommerce/WooCommercePurchaseMapper.php) lê o [pedido v3](https://developer.woocommerce.com/docs/apis/rest-api/v3/orders/), usa o ID interno na referência `woocommerce:<loja>:<id>`, converte `date_created_gmt` em UTC e lê nome e e-mail de `billing`, CPF dos metadados e observações de `customer_note`. A origem é `woocommerce`.
- O preço unitário bruto é `line_items[].subtotal / quantity`. A divisão deve ser exata em centavos. O preço líquido da linha já pode incluir desconto. O domínio subtrai `discount_total` uma vez e compara o resultado com `total`. Aceitamos BRL, frete e tributos zerados, sem taxas adicionais ou reembolsos. Valores monetários chegam como texto decimal.
- Os tópicos aceitos são `order.created` e `order.updated`. Pedidos em `processing` ou `completed` seguem pelo mesmo comando, transação e restrição de unicidade da compra manual. Um pedido pendente pode entrar por atualização. A primeira versão aceita permanece imutável, inclusive após mudanças de status e cancelamentos.

| HTTP | Resultado |
| --- | --- |
| 201 | `created` para a primeira versão aceita |
| 200 | `duplicate` para referência já gravada após o mapeamento ou `ignored` para status inelegível |
| 204 | Ping de ativação sem gravação |
| 400 / 415 | JSON malformado ou tipo de conteúdo incompatível |
| 401 | Assinatura ausente ou inválida |
| 422 | Tópico, dados ou condições comerciais incompatíveis |
| 500 / 503 | Falha interna de processamento ou segredo ausente |
