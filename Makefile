.DEFAULT_GOAL := help

# Several stacks can run side by side (one per clone of the repository, for instance). The compose project
# name defaults to the directory name; override COMPOSE_PROJECT_NAME and HTTP_PORT to start another stack
# next to a running one, e.g. `make up COMPOSE_PROJECT_NAME=my-app-2 HTTP_PORT=8081`.
COMPOSE_PROJECT_NAME ?= $(shell basename "$(CURDIR)" | tr 'A-Z' 'a-z' | tr -c 'a-z0-9_\n-' '-')
HTTP_PORT ?= 8080
export COMPOSE_PROJECT_NAME HTTP_PORT

INTERACTIVE := $(shell [ -t 0 ] && echo 1 || echo 0)
ifeq ($(INTERACTIVE), 1)
	DOCKER_FLAGS += -t
endif

COMPOSER_HOME ?= ${HOME}/.composer
COMPOSER_CLI = docker run $(DOCKER_FLAGS) -i --rm \
	--env COMPOSER_HOME=${COMPOSER_HOME} \
	--volume ${COMPOSER_HOME}:${COMPOSER_HOME} \
	--volume $(CURDIR):/app \
	--user $(shell id -u):$(shell id -g) \
	--workdir /app \
	composer:2.11.0

DOCKER_COMPOSE_FILE ?= compose.yaml
DOCKER_COMPOSE = docker compose -f $(DOCKER_COMPOSE_FILE)
DOCKER_COMPOSE_RUN = $(DOCKER_COMPOSE) run --rm

.PHONY: $(filter-out vendor, $(shell awk -F: '/^[a-zA-Z0-9_%-]+:/ { print $$1 }' $(MAKEFILE_LIST) | sort | uniq))

help: ## Display this help
	@awk 'BEGIN {FS = ":.* ##"; printf "\n\033[1mUsage:\033[0m\n  make \033[32m<target>\033[0m\n"} /^[a-zA-Z_-]+:.* ## / { printf "  \033[33m%-25s\033[0m %s\n", $$1, $$2 } /^##@/ { printf "\n\033[1m%s\033[0m\n", substr($$0, 5) } ' $(MAKEFILE_LIST)

##@ Installation
install: vendor ## Install all necessary things

vendor: composer.json composer.lock
	$(COMPOSER_CLI) install --ignore-platform-reqs

composer-update: ## Composer update. Exemple make composer-update R="symfony/runtime symfony/mime"
	$(COMPOSER_CLI) update --ignore-platform-reqs --no-scripts $(R)

composer-audit: ## Fail if a locked package has a known vulnerability or is abandoned
	$(COMPOSER_CLI) audit --locked

##@ CLI
composer-cli: ## Composer runtime. See https://getcomposer.org/doc/03-cli.md
	$(COMPOSER_CLI) /bin/sh

php-cli: ## PHP runtime
	$(DOCKER_COMPOSE_RUN) php sh

console: ## Run a Symfony console command, e.g. make console CMD="debug:router"
	$(DOCKER_COMPOSE_RUN) php bin/console $(CMD)

##@ Database
migrate: ## Run the database migrations
	$(DOCKER_COMPOSE_RUN) php bin/console doctrine:migrations:migrate --no-interaction

generate-migration: ## Generate an empty migration, to write by hand
	$(DOCKER_COMPOSE_RUN) php bin/console doctrine:migrations:generate

##@ Run
up: ## Start the application on http://localhost:$(HTTP_PORT)
	$(DOCKER_COMPOSE) up -d --wait

down: ## Stop the application
	$(DOCKER_COMPOSE) down --remove-orphans

# `--rmi local`: `down -v` keeps the image built for this compose project (`<project>-php`), which piles up
# from one throwaway clone to the next.
destroy: ## Remove the stack: containers, volumes and the image built for this project
	$(DOCKER_COMPOSE) down -v --remove-orphans --rmi local

logs: ## Follow the application logs
	$(DOCKER_COMPOSE) logs -f php

##@ Code analysis
static-code-analysis: ## Code analysis
	$(DOCKER_COMPOSE_RUN) --no-deps -T php sh -c "bin/console cache:clear --env=test && bin/console cache:warmup --env=test && vendor/bin/phpstan analyse --memory-limit=512M"

format: ## Apply coding standards
	$(DOCKER_COMPOSE_RUN) --no-deps -T php vendor/bin/php-cs-fixer fix --allow-risky=yes --show-progress=dots --diff --config=.php-cs-fixer.dist.php $(FILES)

check-format: ## Check coding standards
	$(DOCKER_COMPOSE_RUN) --no-deps -T php vendor/bin/php-cs-fixer fix --allow-risky=yes --dry-run --show-progress=dots --diff --config=.php-cs-fixer.dist.php $(FILES)

deptrac: ## Run Deptrac architecture analysis
	$(DOCKER_COMPOSE_RUN) --no-deps -T php vendor/bin/deptrac analyse --config-file=deptrac.yaml --report-uncovered --fail-on-uncovered

lint-container: ## Lint the production container
	$(DOCKER_COMPOSE_RUN) --no-deps -T -e APP_ENV=prod -e APP_DEBUG=0 php bin/console lint:container

##@ OpenAPI
REDOCLY_VERSION ?= 2.51.2
# Logs go to stderr so that stdout only carries the document; errors stay visible. The prod cache is
# cleared first: without debug, Symfony never notices a config change and would dump a stale document.
OPENAPI_DUMP = $(DOCKER_COMPOSE_RUN) --no-deps -T -e APP_ENV=prod -e LOG_STREAM=php://stderr php sh -c 'bin/console cache:clear --no-warmup -q && bin/console nelmio:apidoc:dump --format=yaml --no-ansi'

openapi: ## Generate openapi.yaml from the OA\ attributes (APP_ENV=prod)
	@mkdir -p var
	$(OPENAPI_DUMP) > var/openapi.dump.yaml
	mv var/openapi.dump.yaml openapi.yaml

openapi-check: ## Fail if openapi.yaml is out of date
	@mkdir -p var
	$(OPENAPI_DUMP) > var/openapi.check.yaml
	@diff -u openapi.yaml var/openapi.check.yaml || (echo "openapi.yaml is out of date, run make openapi" && exit 1)

openapi-lint: ## Lint openapi.yaml with Redocly
	docker run --rm --volume $(CURDIR):/spec --workdir /spec redocly/cli:$(REDOCLY_VERSION) lint openapi.yaml

##@ Tests
test: DOCKER_COMPOSE_FILE = compose.test.yaml
test: install test-ci ## Run all tests

# Creates the test database when it is missing, then brings its schema up to date: every run of PHPUnit starts with it.
TEST_DATABASE = bin/console doctrine:database:create --if-not-exists --env=test && bin/console doctrine:migrations:migrate --no-interaction --env=test

test-ci: ## Run all tests without installing dependencies (CI)
	$(DOCKER_COMPOSE_RUN) -T php sh -c "$(TEST_DATABASE) && bin/phpunit $(R)"

# Infection threads: CPU count - 1, at least 1.
MUTATION_THREADS ?= $(shell n=$$(nproc 2>/dev/null || sysctl -n hw.ncpu); [ "$$n" -gt 1 ] && echo $$((n - 1)) || echo 1)

# Infection reuses this coverage instead of running the whole suite again: coverage-xml/ and junit.xml are its names.
COVERAGE_DIR = var/coverage
CRAP_CHECK = $(TEST_DATABASE) && rm -rf $(COVERAGE_DIR) && bin/phpunit --coverage-crap4j $(COVERAGE_DIR)/crap4j.xml --coverage-clover $(COVERAGE_DIR)/clover.xml --coverage-xml $(COVERAGE_DIR)/coverage-xml --log-junit $(COVERAGE_DIR)/junit.xml && bin/crap-check $(COVERAGE_DIR)/crap4j.xml 9 && bin/coverage-check $(COVERAGE_DIR)/clover.xml 100

crap: ## Run the tests with coverage and fail on any method with CRAP >= 9 or any uncovered statement
	$(DOCKER_COMPOSE_RUN) -T php sh -c "$(CRAP_CHECK)"

# Base ref for `make mutation`: when set, Infection only mutates the lines of src/ changed since its merge base.
MUTATION_DIFF_BASE ?=

# Runs the check of `make crap` in the same container: the image declares VOLUME /app/var, a second container
# would not see the coverage. PCOV is switched off in the mutant processes, which need no coverage.
# Infection numbers its threads from 1 in TEST_TOKEN, the suffix of the test database: each thread needs its own.
mutation: ## Run `make crap`, then mutation testing with Infection (100% MSI), failing on any skipped mutant; MUTATION_DIFF_BASE=origin/main mutates only the changed lines
	$(DOCKER_COMPOSE_RUN) -T \
		-e GIT_CONFIG_COUNT=1 -e GIT_CONFIG_KEY_0=safe.directory -e GIT_CONFIG_VALUE_0=/app \
		php sh -c '\
		diff_flags=; \
		if [ -n "$(MUTATION_DIFF_BASE)" ]; then \
			base=$$(git merge-base "$(MUTATION_DIFF_BASE)" HEAD) || { echo "No merge base with $(MUTATION_DIFF_BASE): fetch its history."; exit 1; }; \
		fi; \
		$(CRAP_CHECK) || exit 1; \
		if [ -n "$(MUTATION_DIFF_BASE)" ]; then \
			if ! git diff --unified=0 --no-color --no-ext-diff --diff-filter=AM "$$base" -- "src/*.php" | grep -qE "^@@ [^+]*[+][0-9]+(,[1-9][0-9]*)? @@"; then echo "No PHP line added or changed in src/ since $(MUTATION_DIFF_BASE): nothing to mutate."; exit 0; fi; \
			diff_flags="--git-diff-lines --git-diff-base=$(MUTATION_DIFF_BASE)"; \
		fi; \
		for token in $$(seq $(MUTATION_THREADS)); do (export TEST_TOKEN=$$token; $(TEST_DATABASE)) || exit 1; done; \
		rm -f var/infection/summary.json; \
		mkdir -p /tmp/pcov-off && echo "pcov.enabled=0" > /tmp/pcov-off/pcov.ini; \
		PHP_INI_SCAN_DIR="$$PHP_INI_SCAN_DIR:/tmp/pcov-off" vendor/bin/infection --threads=$(MUTATION_THREADS) --no-progress --coverage=$(COVERAGE_DIR) --skip-initial-tests $$diff_flags; status=$$?; \
		if [ ! -f var/infection/summary.json ]; then echo "Infection did not write its summary: see its output above."; exit 1; fi; \
		skipped=$$(grep -o "\"skippedCount\":[0-9]*" var/infection/summary.json | cut -d: -f2); \
		if [ "$$skipped" != "0" ]; then echo "Infection skipped $${skipped:-an unknown number of} mutants (required more time than configured): the MSI is hollow."; exit 1; fi; \
		exit $$status'

##@ Quality gate
ci: check-format static-code-analysis deptrac lint-container openapi-check openapi-lint composer-audit mutation ## Run the whole quality gate
