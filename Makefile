.DEFAULT_GOAL := help

PHP ?= php
MAGO ?= vendor/bin/mago
PHPSTAN ?= vendor/bin/phpstan

.PHONY: help test test-prod test-only test-coverage test-consumer check ci lint guard types phpstan phpstan-src phpstan-tests format format-check api-check api-dump bench infection docs demos demo-app

help: ## Show available commands
	@echo "Available commands:"
	@echo "  make test            Run PHPUnit with assertions enabled"
	@echo "  make test-prod       Run PHPUnit with assertions disabled"
	@echo "  make test-only       Run the tests marked in the only group"
	@echo "  make test-coverage   Run PHPUnit with coverage output"
	@echo "  make test-consumer   Run the consumer package proofs"
	@echo "  make check           Run static analysis, lint, guards, format and API checks"
	@echo "  make ci              Run the complete validation suite"
	@echo "  make lint            Lint the PHP sources with Mago"
	@echo "  make guard           Run Mago architecture guards"
	@echo "  make types           Run the Mago type inference checks"
	@echo "  make phpstan         Run all PHPStan analyses"
	@echo "  make phpstan-src     Analyze the framework sources with PHPStan"
	@echo "  make phpstan-tests   Analyze tests and demos with PHPStan"
	@echo "  make format          Format the PHP sources"
	@echo "  make format-check    Check PHP source formatting"
	@echo "  make api-check       Check the public API snapshot"
	@echo "  make api-dump        Regenerate the public API snapshot"
	@echo "  make infection       Run mutation testing"
	@echo "  make bench           Benchmark application boot"
	@echo "  make docs            Serve the documentation locally"
	@echo "  make demos           Serve the demo applications"
	@echo "  make demo-app        Serve the scaffold-style demo application"

test: ## Run PHPUnit with assertions enabled
	@$(PHP) -d zend.assertions=1 vendor/bin/phpunit $(ARGS)

test-prod: ## Run PHPUnit with assertions disabled
	@$(PHP) -d zend.assertions=-1 vendor/bin/phpunit $(ARGS)

test-only: ## Run the tests marked in the only group
	@$(PHP) -d zend.assertions=1 vendor/bin/phpunit --group only $(ARGS)

test-coverage: ## Run PHPUnit with coverage output
	@$(PHP) -d zend.assertions=1 vendor/bin/phpunit --coverage-text --coverage-clover=coverage.xml $(ARGS)

test-consumer: ## Run the consumer package proofs
	@$(PHP) tools/consumer-proof.php

check: lint guard phpstan types format-check api-check ## Run quality checks

ci: check test test-consumer ## Run the complete validation suite

lint: ## Lint the PHP sources with Mago
	@$(MAGO) lint --minimum-report-level warning src tests demos bin/kaly

guard: ## Run Mago architecture guards
	@$(MAGO) guard --minimum-report-level error

types: ## Run the Mago type inference checks
	@$(MAGO) analyze tests/TypeInference/Mago

phpstan: phpstan-src phpstan-tests ## Run all PHPStan analyses

phpstan-src: ## Analyze the framework sources with PHPStan
	@$(PHPSTAN) analyse src bin/kaly --memory-limit=-1

phpstan-tests: ## Analyze tests and demos with PHPStan
	@$(PHPSTAN) analyse tests demos -c phpstan-tests.neon --memory-limit=-1

format: ## Format the PHP sources
	@$(MAGO) fmt src tests demos bin/kaly

format-check: ## Check PHP source formatting
	@$(MAGO) fmt --check src tests demos bin/kaly

api-check: ## Check the public API snapshot
	@$(PHP) tools/public-api.php

api-dump: ## Regenerate the public API snapshot
	@$(PHP) tools/public-api.php --dump

bench: ## Benchmark application boot
	@$(PHP) benchmarks/boot.php

infection: ## Run mutation testing
	@$(PHP) -d zend.assertions=1 vendor/bin/infection --threads=max $(ARGS)

docs: ## Serve the documentation locally
	@bundle exec --gemfile=docs/Gemfile jekyll serve --source docs --livereload

demos: ## Serve the demo applications
	@$(PHP) -S 127.0.0.1:8080 -t demos/

demo-app: ## Serve the scaffold-style demo application
	@$(PHP) -S 127.0.0.1:8080 demos/app/public/index.php
