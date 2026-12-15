# Vars: PORT=<port> (default 8000), PROD=1 (prod image, no debug), e.g. make up PORT=9000 PROD=1
.DEFAULT_GOAL := help
.PHONY: help up start down restart build vendors php clear-logs clear-cache clean-docker migrate migration rollback certs pwa-icon monitor monitor-down ecs rector stan ts test ci assets.dev assets.build tag template-diff

PORT ?= 8000
# docker compose reads these: dev overlay unless PROD=1, host uid/gid so files in vendor/ and var/ stay yours
export COMPOSE_FILE := $(if $(PROD),compose.yml,compose.yml:compose.dev.yml)
export HTTPS_PORT := $(PORT)
export USER_ID := $(shell id -u)
export GROUP_ID := $(shell id -g)
export COMPOSE_BAKE := true

DC := docker compose
EXEC := $(DC) exec app
# prod image installs its own vendors
VENDORS := $(if $(PROD),,vendor/composer/installed.json)

help: ## List available targets
	@grep -E '^[a-z.-]+:.*## ' $(MAKEFILE_LIST) | awk -F':.*## ' '{printf "  \033[32m%-13s\033[0m %s\n", $$1, $$2}'

up: $(VENDORS) ## FrankenPHP in background (https://localhost:$PORT)
	$(DC) up -d --remove-orphans
start: $(VENDORS) ## FrankenPHP in foreground
	$(DC) up --remove-orphans
down: ## Stop FrankenPHP
	$(DC) down
restart: ## Restart FrankenPHP
	$(DC) restart
build: $(VENDORS) ## Rebuild docker image & go background
	$(DC) up -d --build --remove-orphans
vendors: ## Force composer install
	$(DC) run --rm --no-deps app composer install --no-interaction --no-progress
	@touch vendor/composer/installed.json
# make reruns composer install by itself when composer.lock is newer than the installed vendors
vendor/composer/installed.json: composer.lock
	$(DC) run --rm --no-deps app composer install --no-interaction --no-progress
	@touch $@
clean-docker: ## Remove stopped containers, dangling images/volumes, unused networks, build cache
	docker system prune -af --volumes

certs: ## Trust the local Caddy CA (Windows from WSL, system + browsers on Linux)
	bin/certs install $(if $(shell grep -qi microsoft /proc/version && echo y),--win,--local)

php: ## Same app on the PHP built-in server, needs host PHP (http://localhost:$PORT, Ctrl+C to stop)
	@test -f vendor/autoload.php || composer install
	NETTE_DEBUG=$(if $(PROD),0,1) XDEBUG_MODE=$(if $(PROD),off,debug) php -S localhost:$(PORT) -t www

clear-logs: ## Clear log files
	rm -f var/log/*
clear-cache: ## Clear cache files
	rm -rf var/temp/*

migrate: ## Apply pending migrations (db/migrations)
	$(EXEC) dbmate up
migration: ## New migration file: make migration name=create_game
	$(EXEC) dbmate new $(name)
rollback: ## Roll back the last migration (dev)
	$(EXEC) dbmate rollback

# opaque background (iOS paints transparency black) + logo at 64% (maskable safe zone);
# linked by the manifest as img:pwa-icon (config/common.neon), versioned by Nette Assets
pwa-icon: ## Regenerate assets/img/pwa-icon.svg (PWA manifest) from assets/img/app.svg
	@inner=$$(sed -e 's/^<svg[^>]*>//' -e 's#</svg>$$##' assets/img/app.svg | tr -d '\n'); \
	printf '<svg xmlns="http://www.w3.org/2000/svg" xmlns:xlink="http://www.w3.org/1999/xlink" width="512" height="512" viewBox="0 0 300 300"><rect width="300" height="300" fill="#11161c"/><g transform="translate(150 150) scale(0.64) translate(-884 -270.86458587646484)">%s</g></svg>' "$$inner" > assets/img/pwa-icon.svg

monitor: ## Start Prometheus, Grafana (:3000, admin/admin) & Dozzle (:8888)
	$(DC) --profile monitor up -d prometheus grafana dozzle
monitor-down: ## Stop monitor services
	$(DC) --profile monitor stop prometheus grafana dozzle

# QA runs in the app container (make up first): no PHP needed on the host
ecs: ## Run easy coding standards
	@$(EXEC) vendor/bin/ecs --fix -c .ecs.php
rector: ## Run rector
	@$(EXEC) vendor/bin/rector -c .rector.php
stan: ## Run phpstan
	@$(EXEC) vendor/bin/phpstan analyse -c .phpstan.neon
test: ## Run tests
	@$(EXEC) vendor/bin/tester tests -C -s --setup tests/setup.php
ts: ## Run typescript validation
	@npm run validate && echo 'typescript ok'
ci: ecs rector stan ts test ## All of the above

assets.dev: ## Run dev npm script
	@npm run dev
assets.build: ## Build assets with npm build
	@npm run build

# this project started as a copy of frankenette: the files both have, to report fixes one way or the other
TEMPLATE ?= ../frankenette
template-diff: ## Files shared with ../frankenette (TEMPLATE=) that differ; file=<path> shows one diff
	@if [ -n "$(file)" ]; then diff -u $(TEMPLATE)/$(file) $(file) || true; else \
		cd $(TEMPLATE) && git ls-files app assets config tests .docker bin db compose.yml compose.dev.yml Makefile vite.config.ts tsconfig.json \
		| while read -r f; do [ -f "$(CURDIR)/$$f" ] && ! cmp -s "$$f" "$(CURDIR)/$$f" && echo "$$f"; done; true; fi

tag: ## Deploy: make tag tag=v1.2.3
	git tag $(tag) && git push origin $(tag)
