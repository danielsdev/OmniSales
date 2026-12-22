# ADR 0001 — Monólito modular

**Estado** · Aceita

## Contexto

Uma compra manual e um pedido da loja seguem as mesmas regras de venda. Gravar cliente, produtos, compra e itens exige uma única transação.

## Decisão

Organizamos o backend em módulos dentro do mesmo processo. [Sales](../../backend/src/Sales) protege as regras da compra e coordena a gravação. [Analytics](../../backend/src/Analytics) calcula os indicadores. [Integration](../../backend/src/Integration) traduz o contrato da loja para o comando de vendas.

O domínio contém PHP puro. A infraestrutura implementa os contratos internos e usa [mapeamentos XML](../../backend/src/Sales/Infrastructure/Persistence/Doctrine/Mapping) para os registros persistidos pelo ORM. O contêiner do Symfony conecta essas partes.

## Consequências

Podemos executar [testes do domínio](../../backend/tests/Unit/Sales) sem kernel ou banco. Os módulos compartilham a implantação e as tabelas, por isso uma mudança de esquema exige revisar escrita e leitura. O [teste de arquitetura](../../backend/tests/Unit/ArchitectureTest.php) verifica as dependências das camadas internas.
