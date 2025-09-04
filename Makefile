# LudicrousDB Development Makefile
.PHONY: help build up down logs clean install lint format test compatibility shell

# Default target
help: ## Show this help message
	@echo "LudicrousDB Development Environment"
	@echo "Usage: make [target]"
	@echo ""
	@echo "Available targets:"
	@awk 'BEGIN {FS = ":.*?## "} /^[a-zA-Z_-]+:.*?## / {printf "  \033[36m%-15s\033[0m %s\n", $$1, $$2}' $(MAKEFILE_LIST)

# Environment management
build: ## Build all Docker containers
	docker-compose build

up: ## Start all services
	docker-compose up -d

down: ## Stop all services
	docker-compose down

logs: ## Show logs from all services
	docker-compose logs -f

clean: ## Remove all containers, volumes and networks
	docker-compose down -v --remove-orphans
	docker system prune -f

# Development commands
install: ## Install Composer dependencies
	docker-compose run --rm composer install

update: ## Update Composer dependencies
	docker-compose run --rm composer update

# Code quality
lint: ## Run PHP CodeSniffer linting
	docker-compose --profile tools run --rm lint

format: ## Run PHP Code Beautifier and Fixer
	docker-compose --profile tools run --rm format

compatibility: ## Check PHP compatibility (8.2-8.4)
	docker-compose --profile tools run --rm compatibility

# Testing on different PHP versions
test-php82: up install ## Run tests on PHP 8.2
	@echo "Testing PHP 8.2..."
	@echo "Waiting for container to be ready..."
	@timeout 30 sh -c 'until docker-compose exec php82 php -r "exit(0);" 2>/dev/null; do sleep 1; done'
	docker-compose exec php82 php -v
	@echo "Running PHPCS on PHP 8.2..."
	docker-compose exec php82 vendor/bin/phpcs . -v

test-php83: up install ## Run tests on PHP 8.3
	@echo "Testing PHP 8.3..."
	@echo "Waiting for container to be ready..."
	@timeout 30 sh -c 'until docker-compose exec php83 php -r "exit(0);" 2>/dev/null; do sleep 1; done'
	docker-compose exec php83 php -v
	@echo "Running PHPCS on PHP 8.3..."
	docker-compose exec php83 vendor/bin/phpcs . -v

test-php84: up install ## Run tests on PHP 8.4
	@echo "Testing PHP 8.4..."
	@echo "Waiting for container to be ready..."
	@timeout 30 sh -c 'until docker-compose exec php84 php -r "exit(0);" 2>/dev/null; do sleep 1; done'
	docker-compose exec php84 php -v
	@echo "Running PHPCS on PHP 8.4..."
	docker-compose exec php84 vendor/bin/phpcs . -v

test-all: ## Run tests on all PHP versions
	$(MAKE) test-php82
	$(MAKE) test-php83
	$(MAKE) test-php84

# Unit Testing with PHPUnit
test: ## Run PHPUnit tests on PHP 8.2
	docker-compose run --rm php82 vendor/bin/phpunit

test-coverage: ## Run PHPUnit tests with coverage
	docker-compose run --rm php82 vendor/bin/phpunit --coverage-text

test-php83-unit: ## Run PHPUnit tests on PHP 8.3
	docker-compose run --rm php83 vendor/bin/phpunit

test-php84-unit: ## Run PHPUnit tests on PHP 8.4
	docker-compose run --rm php84 vendor/bin/phpunit

test-unit-all: test test-php83-unit test-php84-unit ## Run PHPUnit tests on all PHP versions

# Database operations
db-primary: ## Connect to primary MySQL database
	docker-compose exec mysql-primary mysql -u testuser -ptestpass ludicrousdb_test

db-replica: ## Connect to replica MySQL database
	docker-compose exec mysql-replica mysql -u testuser -ptestpass ludicrousdb_test

db-status: ## Show MySQL replication status
	@echo "=== Primary Status ==="
	docker-compose exec mysql-primary mysql -u root -prootpass -e "SHOW MASTER STATUS;"
	@echo ""
	@echo "=== Replica Status ==="
	docker-compose exec mysql-replica mysql -u root -prootpass -e "SHOW SLAVE STATUS\G;"

# Development shells
shell-php82: ## Open shell in PHP 8.2 container
	docker-compose exec php82 bash

shell-php83: ## Open shell in PHP 8.3 container
	docker-compose exec php83 bash

shell-php84: ## Open shell in PHP 8.4 container
	docker-compose exec php84 bash

shell-mysql: ## Open MySQL shell on primary
	docker-compose exec mysql-primary mysql -u root -prootpass

# Quick development workflow
dev-start: up install ## Start development environment and install dependencies
	@echo "Development environment ready!"
	@echo "Try: make lint, make test-all, make db-status"

dev-stop: down ## Stop development environment

# CI-like commands
ci: install lint compatibility test-all ## Run full CI pipeline