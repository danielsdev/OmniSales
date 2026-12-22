# ADR 0002 — PHP 8.4 e Symfony 7.4 LTS

**Estado** · Aceita

## Contexto

Precisamos de validação de requisições, injeção de dependências e um caminho único para executar comandos. A instalação de um avaliador deve usar as mesmas versões testadas pela aplicação.

## Decisão

O [Composer](../../backend/composer.json) restringe os componentes do framework à linha [Symfony 7.4 LTS](https://symfony.com/releases/7.4). A [imagem PHP 8.4](../../docker/php/Dockerfile) fornece as extensões exigidas pelo projeto, incluindo BCMath e PDO PostgreSQL. A instalação usa o [lockfile](../../backend/composer.lock).

O Validator verifica os dados de entrada da API manual. O Messenger executa o comando na própria requisição, de modo que a resposta reflete a conclusão da transação.

## Consequências

A linha LTS dá previsibilidade à manutenção. A equipe precisa atualizar o lockfile e testar as correções periodicamente. O tempo de resposta inclui a gravação no banco e o remetente pode repetir o pedido com a mesma referência se perder a resposta.
