# ADR 0005 — Idempotência por referência global

**Estado** · Aceita

## Contexto

Dois processos podem receber a mesma referência antes que qualquer um confirme a compra. Também podem registrar compras diferentes com o mesmo cliente ou os mesmos produtos.

## Decisão

A [restrição única](../../backend/migrations/Version20261221000100.php) `uq_purchases_reference` garante que a primeira compra confirmada prevaleça. Uma consulta prévia evita trabalho em reenvios comuns. Em uma disputa, o [repositório](../../backend/src/Sales/Infrastructure/Persistence/Doctrine/Repository/DoctrinePurchaseRepository.php) identifica a violação dessa restrição e o [handler](../../backend/src/Sales/Application/Command/ProcessPurchase/ProcessPurchaseHandler.php) devolve `duplicate` após o rollback de toda a escrita.

Para clientes e produtos, usamos `ON CONFLICT DO NOTHING` seguido de consulta em outra instrução sob `READ COMMITTED`. Resolvemos produtos em ordem de chave normalizada para reduzir o risco de bloqueios em ordem inversa. Os itens mantêm a ordem recebida.

## Consequências

Um reenvio não atualiza o histórico. Outras violações continuam sendo falhas. A identificação da restrição depende da primeira linha do erro entregue pelo PDO. Ao atualizar o driver ou o banco, é importante repetir os [testes com transações concorrentes](../../backend/tests/Functional/ConcurrentPurchaseTest.php).
