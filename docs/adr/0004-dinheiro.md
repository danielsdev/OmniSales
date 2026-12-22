# ADR 0004 — Precisão monetária de ponta a ponta

**Estado** · Aceita

## Contexto

Uma compra deve fechar exatamente em centavos. O maior valor de `NUMERIC(19,2)`, convertido em centavos, excede o limite de um inteiro assinado de 64 bits. Somas de várias compras podem ultrapassar até o limite de uma compra.

## Decisão

A API recebe e devolve valores em texto decimal. [Money](../../backend/src/Sales/Domain/ValueObject/Money.php) valida valores em BRL, não negativos e com até duas casas, e usa BCMath para comparar, somar, subtrair e multiplicar. O PostgreSQL persiste valores em `NUMERIC(19,2)`. O [frontend](../../frontend/src/format.ts) calcula em centavos com `BigInt`.

Os [indicadores](../../backend/src/Analytics/Infrastructure/Persistence/DbalPurchaseMetrics.php) preservam a soma em decimal sem aplicar o limite de uma venda. Calculamos a média com três casas e arredondamos para duas uma única vez, com meio centavo para cima.

## Consequências

Clientes da API precisam preservar as strings monetárias. Um subtotal de R$ 10,00 para três unidades iguais é rejeitado se a loja exigir a reconstrução de um preço unitário exato. Os [testes de Money](../../backend/tests/Unit/Sales/MoneyTest.php) cobrem a faixa e a precisão.
