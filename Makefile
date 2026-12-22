export LOCAL_UID := $(shell id -u)
export LOCAL_GID := $(shell id -g)

compose := docker compose
backend := $(compose) exec -T backend
frontend := $(compose) exec -T frontend
store := $(compose) -f docker-compose.yml -f docker/woocommerce/compose.yaml
isolated := $(store) -f docker/woocommerce/isolated.yaml -p "$$project"

.PHONY: up credentials down check migrate unit test lint analyse build spike woocommerce fixtures demo package

up: credentials
	$(compose) build backend
	$(compose) up -d --wait postgres
	$(compose) run --rm --no-deps backend composer install --no-interaction --prefer-dist
	$(compose) run --rm --no-deps frontend npm ci
	$(compose) up -d --wait
	$(MAKE) migrate

.env:
	@umask 077; set -e; \
	while IFS= read -r line; do \
		case "$$line" in *_PASSWORD=|*_SECRET=|*_TOKEN=) line="$$line$$(openssl rand -hex 32)" ;; esac; \
		printf '%s\n' "$$line"; \
	done < .env.example > .env

credentials: .env
	@set -e; \
	for key in API_READ_TOKEN API_WRITE_TOKEN; do \
		grep -q "^$$key=" .env || printf '\n%s=%s\n' "$$key" "$$(openssl rand -hex 32)" >> .env; \
	done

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
	$(frontend) npm test

lint:
	$(compose) config --quiet
	@for file in docker/woocommerce/*.php; do $(backend) php -l < "$$file" || exit 1; done
	$(backend) composer validate --strict
	$(backend) composer check-platform-reqs
	$(backend) sh -c 'find bin config migrations public src tests -type f \( -name "*.php" -o -path bin/console -o -path bin/phpunit \) -exec php -l {} +'
	$(backend) php bin/console lint:yaml config openapi.yaml
	$(backend) php bin/console lint:container
	$(backend) php bin/console doctrine:schema:validate --skip-sync

analyse:
	$(backend) vendor/bin/phpstan analyse --no-progress

build:
	$(frontend) npm run build

demo: fixtures

fixtures:
	@$(backend) printenv API_WRITE_TOKEN | $(frontend) node tests/demo.mjs

package:
	git archive --format=zip --prefix=purchase-analytics/ --output=purchase-analytics.zip HEAD

backend/vendor/autoload.php: | .env
	$(compose) run --rm --no-deps --build backend composer install --no-interaction --prefer-dist

woocommerce: credentials backend/vendor/autoload.php
	@set -e; \
	for key in WOOCOMMERCE_WEBHOOK_SECRET WOOCOMMERCE_DB_PASSWORD WOOCOMMERCE_ROOT_PASSWORD; do \
		grep -q "^$$key=" .env || printf '\n%s=%s\n' "$$key" "$$(openssl rand -hex 32)" >> .env; \
	done; \
	trap '$(store) rm -fs -v mariadb' EXIT; \
	$(store) up -d --wait backend mariadb; \
	$(store) exec -T backend php bin/console doctrine:migrations:migrate --no-interaction; \
	$(store) run --rm --no-deps --build store

spike: .env backend/vendor/autoload.php
	@set -e; \
	export WOOCOMMERCE_DB_PASSWORD=$$(openssl rand -hex 32); \
	export WOOCOMMERCE_ROOT_PASSWORD=$$(openssl rand -hex 32); \
	export WOOCOMMERCE_WEBHOOK_SECRET=$$(openssl rand -hex 32); \
	export WOOCOMMERCE_STORE_ID=local; \
	export POSTGRES_PASSWORD=$$(openssl rand -hex 32); \
	export APP_SECRET=$$(openssl rand -hex 32); \
	export API_READ_TOKEN=$$(openssl rand -hex 32); \
	export API_WRITE_TOKEN=$$(openssl rand -hex 32); \
	project=arctron-spike-$$$$; \
	trap '$(isolated) down --volumes --rmi local' EXIT; \
	$(isolated) up -d --build --wait backend mariadb; \
	$(isolated) exec -T backend php bin/console doctrine:migrations:migrate --no-interaction; \
	$(isolated) run --rm --no-deps --build store
