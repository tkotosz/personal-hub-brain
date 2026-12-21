# The service's tasks. `up` needs personal-hub running beside it (../personal-hub, or PLATFORM_DIR);
# `test` and `lint` do not.
export HOST_UID := $(shell id -u)
export HOST_GID := $(shell id -g)
PLATFORM_DIR ?= ../personal-hub
COMPOSE := docker compose --env-file .env.docker
RUN := $(COMPOSE) run --rm --no-TTY

.PHONY: setup up down logs test lint check deploy

setup: ## Create .env.docker with the service's database and broker user (in the running platform)
	PLATFORM_DIR=$(PLATFORM_DIR) bin/setup

up: setup ## Build and start the service next to the platform, then compose the gateways' schemas
	$(COMPOSE) up -d --build --wait brain brain-migrate brain-worker
	$(MAKE) -C $(PLATFORM_DIR) compose-schema

down: ## Stop the service (its data stays in the platform's database)
	$(COMPOSE) down

logs:
	$(COMPOSE) logs -f

# The tests and lint run on their own (compose.test.yaml), so worktrees can test side by side.
TEST_PROJECT ?= brain-test-$(notdir $(CURDIR))
TEST := docker compose -f compose.test.yaml -p $(TEST_PROJECT)

test: ## Behat and PHPUnit in a container, on a throwaway PostgreSQL of their own
	$(TEST) build -q
	$(TEST) run --rm --no-TTY brain-test sh -c 'composer install -q --no-progress && vendor/bin/behat --strict && vendor/bin/phpunit'; \
	  status=$$?; $(TEST) down -v --remove-orphans >/dev/null 2>&1; exit $$status

lint: ## PHPStan and PHPCS
	$(TEST) build -q brain-test
	$(TEST) run --rm --no-TTY brain-lint sh -c 'composer install -q --no-progress && vendor/bin/phpstan analyse --no-progress --memory-limit=512M && vendor/bin/phpcs'

check: test lint

deploy: ## Deploy the latest main commit to the server once its image is on Docker Hub
	PLATFORM_DIR=$(PLATFORM_DIR) bin/deploy
