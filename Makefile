DC      = docker compose
PHP     = $(DC) exec php
CONSOLE = $(PHP) php bin/console
COMPOSER = $(PHP) composer

.DEFAULT_GOAL := help
.PHONY: help init build up down restart ps logs sh composer console cc \
        db-create migration migrate db-reset worker-restart worker-logs \
        failed failed-retry test vendor down-v stan cs cs-fix qa security up-prod

## —— Загальне ————————————————————————————————————————————
help: ## Показати список команд
	@grep -E '(^[a-zA-Z_-]+:.*?## .*$$)|(^## )' $(MAKEFILE_LIST) \
		| awk 'BEGIN {FS = ":.*?## "}{if ($$0 ~ /^## /) {printf "\n\033[33m%s\033[0m\n", substr($$0, 4)} else {printf "  \033[32m%-16s\033[0m %s\n", $$1, $$2}}'

init: build up vendor migrate ## Перший запуск: build + up + composer install + міграції
	@echo "\n✅ Готово: http://localhost:$${HTTP_PORT:-80}/api/health"

## —— Docker ——————————————————————————————————————————————
build: ## Зібрати образи
	$(DC) build

up: ## Запустити контейнери у фоні
	$(DC) up -d

up-prod: ## Запустити php/worker у prod-режимі (APP_ENV=prod, без debug). Назад — make up
	APP_ENV=prod $(DC) up -d php worker
	APP_ENV=prod $(DC) exec php php bin/console cache:clear

down: ## Зупинити контейнери
	$(DC) down

down-v: ## Зупинити контейнери і видалити volumes (БД, черги!)
	$(DC) down -v

restart: down up ## Перезапустити контейнери

ps: ## Статус контейнерів
	$(DC) ps

logs: ## Логи всіх сервісів (make logs s=php — одного сервісу)
	$(DC) logs -f --tail=100 $(s)

sh: ## Shell у php-контейнері
	$(PHP) bash

## —— Composer ————————————————————————————————————————————
vendor: ## composer install
	$(COMPOSER) install

composer: ## Будь-яка composer-команда: make composer c="require symfony/uid"
	$(COMPOSER) $(c)

## —— Symfony —————————————————————————————————————————————
console: ## Будь-яка console-команда: make console c="debug:router"
	$(CONSOLE) $(c)

cc: ## Очистити кеш
	$(CONSOLE) cache:clear

## —— База даних ——————————————————————————————————————————
migration: ## Згенерувати міграцію з різниці Entity ↔ БД
	$(CONSOLE) make:migration

migrate: ## Застосувати міграції
	$(CONSOLE) doctrine:migrations:migrate --no-interaction --allow-no-migration

db-reset: ## Перестворити БД з нуля і накатити міграції
	$(CONSOLE) doctrine:database:drop --force --if-exists
	$(CONSOLE) doctrine:database:create
	$(MAKE) migrate

## —— Черги (Messenger) ———————————————————————————————————
worker-restart: ## Перезапустити worker (після зміни коду handler-ів!)
	$(DC) restart worker

worker-logs: ## Логи worker-а
	$(DC) logs -f --tail=100 worker

failed: ## Показати повідомлення, що впали
	$(CONSOLE) messenger:failed:show

failed-retry: ## Повторити впалі повідомлення
	$(CONSOLE) messenger:failed:retry --force

## —— Тести ———————————————————————————————————————————————
test: ## Запустити PHPUnit
	$(PHP) php bin/phpunit

## —— Якість коду —————————————————————————————————————————
stan: ## PHPStan (статичний аналіз)
	$(PHP) vendor/bin/phpstan analyse --memory-limit=1G

cs: ## Перевірити code style (без змін)
	$(PHP) vendor/bin/php-cs-fixer fix --dry-run --diff

cs-fix: ## Виправити code style
	$(PHP) vendor/bin/php-cs-fixer fix

qa: cs stan test ## Усі перевірки разом: cs + stan + test

security: ## Перевірити залежності на відомі вразливості
	$(PHP) symfony check:security
