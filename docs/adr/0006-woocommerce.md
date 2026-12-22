# ADR 0006 — Entrada de pedidos pelo WooCommerce

**Estado** · Aceita

## Contexto

A loja pode enviar uma compra várias vezes ou criar um pedido pendente antes de confirmar a venda. O formato do pedido e os campos fiscais variam entre instalações.

## Decisão

O [adaptador HTTP](../../backend/src/Integration/WooCommerce/WooCommerceWebhookController.php) verifica a assinatura HMAC do corpo original. O [mapeamento](../../backend/src/Integration/WooCommerce/WooCommercePurchaseMapper.php) aceita eventos de criação e atualização nos estados `processing` e `completed`. O ID interno e a loja formam a referência `woocommerce:<loja>:<id>`. O CPF vem do campo adicional de checkout.

Usamos o subtotal bruto de cada linha para calcular o preço unitário e aplicamos o desconto do pedido uma vez. A venda segue pelo mesmo comando das compras manuais.

## Consequências

A primeira versão aceita é definitiva. Cancelamentos posteriores não estornam compras. A integração exige BRL, preços unitários exatos e pedidos sem frete, impostos, taxas ou reembolsos. Cada instalação da API atende a uma loja configurada.

O [roteiro com uma loja real](../../README.md#criar-um-pedido-e-conferir-o-reenvio) exercita a entrega e o reenvio do webhook nativo. Os [testes HTTP](../../backend/tests/Functional/WooCommerceWebhookTest.php) complementam a cobertura de assinaturas e estados.
