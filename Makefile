# brain's tasks. They need only Docker.
export HOST_UID := $(shell id -u)
export HOST_GID := $(shell id -g)

.PHONY: test lint check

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
