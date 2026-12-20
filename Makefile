# Everything runs inside Docker through Laravel Sail: Docker is the only requirement.
SAIL := ./vendor/bin/sail

.DEFAULT_GOAL := help
.PHONY: help install up down test lint fix analyse ci worker demo

help: ## List the available targets
	@awk 'BEGIN {FS = ":.*## "} /^[a-z-]+:.*## / {printf "  \033[36m%-9s\033[0m %s\n", $$1, $$2}' $(MAKEFILE_LIST)

install: ## First run: install dependencies, start the containers, migrate
	@test -f .env || cp .env.example .env
	docker run --rm -u "$$(id -u):$$(id -g)" -v "$$(pwd):/app" -w /app composer:2 composer install --ignore-platform-reqs
	$(SAIL) up -d --wait
	@grep -q '^APP_KEY=$$' .env && $(SAIL) artisan key:generate || true
	$(SAIL) artisan migrate

up: ## Start the containers
	$(SAIL) up -d --wait

down: ## Stop the containers
	$(SAIL) down

worker: ## Restart the queue worker, e.g. after changing a job
	$(SAIL) restart queue

test: ## Run the test suite against MySQL
	$(SAIL) artisan test

lint: ## Check code style (Pint)
	$(SAIL) bin pint --test

fix: ## Fix code style (Pint)
	$(SAIL) bin pint

analyse: ## Static analysis (Larastan)
	$(SAIL) bin phpstan analyse --memory-limit=1G

ci: lint analyse test ## Run the same checks as CI

demo: ## Write a 1.1M-row demo export and queue its import
	$(SAIL) artisan spend:generate storage/app/demo.csv
	$(SAIL) artisan spend:import storage/app/demo.csv
