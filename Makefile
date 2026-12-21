export LOCAL_UID := $(shell id -u)
export LOCAL_GID := $(shell id -g)

compose := docker compose
backend := $(compose) exec -T backend
frontend := $(compose) exec -T frontend

.PHONY: up down check migrate unit test lint analyse build spike

up: .env
	$(compose) build backend
	$(compose) up -d --wait postgres
	$(compose) run --rm --no-deps backend composer install --no-interaction --prefer-dist
	$(compose) run --rm --no-deps frontend npm ci
	$(compose) up -d --wait
	$(MAKE) migrate

.env:
	@umask 077; set -e; \
	password=$$(openssl rand -hex 24); secret=$$(openssl rand -hex 32); \
	sed -e "s/^POSTGRES_PASSWORD=$$/POSTGRES_PASSWORD=$$password/" \
	    -e "s/^APP_SECRET=$$/APP_SECRET=$$secret/" .env.example > .env

down:
	$(compose) down

check: lint analyse test build

migrate:
	$(backend) php bin/console doctrine:migrations:migrate --no-interaction

unit:
	$(backend) php bin/phpunit --no-configuration --bootstrap vendor/autoload.php --do-not-cache-result tests/Unit

test:
	$(backend) php bin/console dbal:run-sql 'SELECT current_database()'
	$(backend) php bin/console doctrine:database:create --env=test --if-not-exists
	$(backend) php bin/console doctrine:migrations:migrate --env=test --no-interaction
	$(backend) php bin/phpunit

lint:
	$(compose) config --quiet
	$(backend) composer validate --strict
	$(backend) composer check-platform-reqs
	$(backend) sh -c 'find bin config migrations public src tests -type f \( -name "*.php" -o -path bin/console -o -path bin/phpunit \) -exec php -l {} +'
	$(backend) php bin/console lint:yaml config
	$(backend) php bin/console lint:container
	$(backend) php bin/console doctrine:schema:validate --skip-sync

analyse:
	$(backend) vendor/bin/phpstan analyse --no-progress

build:
	$(frontend) npm run build

spike:
	@set -e; \
	export SPIKE_DB_PASSWORD=$$(openssl rand -hex 24); \
	export SPIKE_ROOT_PASSWORD=$$(openssl rand -hex 24); \
	export SPIKE_WEBHOOK_SECRET=$$(openssl rand -hex 32); \
	project=arctron-spike-$$$$; \
	trap '$(compose) -p "$$project" -f docker/woocommerce/compose.yaml down --volumes --rmi local' EXIT; \
	$(compose) -p "$$project" -f docker/woocommerce/compose.yaml run --rm --build store
