# Coveo Connector Test Suite
# Optimized for AI Agent execution in Docker environment

.PHONY: help sync deploy test test-unit test-integration test-all test-e2e test-quick clean-test-data

# Configuration
# Resolve customer from available wrapper scripts when not explicitly provided.
CUSTOMER ?= $(shell ls scripts/dev_update_*.sh 2>/dev/null | sed -E 's|.*/dev_update_(.*)\.sh|\1|' | head -n 1)
PHP_CONTAINER ?= $(shell if command -v docker >/dev/null 2>&1; then docker ps --format '{{.Names}}' 2>/dev/null | grep -E '(^|[-_])(phpfpm|fpm|php|app)([-_]|$$)' | head -n 1; fi)
DB_CONTAINER ?= $(shell if command -v docker >/dev/null 2>&1; then docker ps --format '{{.Names}}' 2>/dev/null | grep -E '(^|[-_])(db|mysql|mariadb)([-_]|$$)' | head -n 1; fi)
MAGENTO_ROOT ?= $(shell if [ -n "$(PHP_CONTAINER)" ]; then docker exec $(PHP_CONTAINER) sh -lc 'for p in /app /var/www/html; do if [ -f "$$p/app/etc/env.php" ]; then echo "$$p"; exit 0; fi; done; if [ -d /app ]; then echo /app; else echo /var/www/html; fi' 2>/dev/null; else echo /var/www/html; fi)
MODULE_PATH = app/code/Coveo/CoveoConnector
PHPUNIT_CMD ?= $(shell if [ -n "$(PHP_CONTAINER)" ]; then docker exec $(PHP_CONTAINER) sh -lc 'cd $(MAGENTO_ROOT) 2>/dev/null || exit 0; if [ -x vendor/bin/phpunit ]; then echo vendor/bin/phpunit; elif [ -x vendor/phpunit/phpunit/phpunit ]; then echo vendor/phpunit/phpunit/phpunit; elif command -v phpunit >/dev/null 2>&1; then echo phpunit; fi' 2>/dev/null; fi)
COVERAGE_ENABLED ?= $(shell if [ -n "$(PHP_CONTAINER)" ]; then docker exec $(PHP_CONTAINER) sh -lc 'php -m 2>/dev/null | grep -Eiq "^(xdebug|pcov)$$" && echo 1 || echo 0' 2>/dev/null; else echo 0; fi)

# Colors for output
GREEN = \033[0;32m
YELLOW = \033[1;33m
BLUE = \033[0;34m
RED = \033[0;31m
NC = \033[0m

help: ## Show this help message
	@echo "$(BLUE)Coveo Connector Test Suite$(NC)"
	@echo "$(BLUE)=============================$(NC)"
	@echo "$(YELLOW)Auto-detected: PHP_CONTAINER=$(PHP_CONTAINER) DB_CONTAINER=$(DB_CONTAINER) MAGENTO_ROOT=$(MAGENTO_ROOT) PHPUNIT_CMD=$(PHPUNIT_CMD)$(NC)"
	@echo ""
	@echo "Available targets:"
	@grep -E '^[a-zA-Z_-]+:.*?## .*$$' $(MAKEFILE_LIST) | awk 'BEGIN {FS = ":.*?## "}; {printf "  $(GREEN)%-20s$(NC) %s\n", $$1, $$2}'
	@echo ""
	@echo "$(YELLOW)AI Agent Usage:$(NC)"
	@echo "  make sync            # Quick file sync (~2 sec) - USE THIS FOR TESTS"
	@echo "  make test-quick      # Fast unit tests (~5 sec)"
	@echo "  make test-all        # Full test suite (~30 sec)"
	@echo "  make deploy          # Full deployment with compilation (~40 sec)"
	@echo "  make test-e2e        # End-to-end with Coveo API"

sync: ## Quick file sync to Docker (no compilation) - use for development/testing
	@echo "$(YELLOW)Syncing files to Docker...$(NC)"
	@if [ -n "$(CUSTOMER)" ] && [ -x "scripts/dev_update_$(CUSTOMER).sh" ]; then \
		echo "$(YELLOW)Using customer wrapper: scripts/dev_update_$(CUSTOMER).sh$(NC)"; \
		CUSTOMER=$(CUSTOMER) scripts/dev_update_$(CUSTOMER).sh; \
	elif [ -x "scripts/dev_update.sh" ]; then \
		echo "$(YELLOW)Using generic wrapper: scripts/dev_update.sh$(NC)"; \
		scripts/dev_update.sh; \
	else \
		echo "$(RED)Error: No dev_update script found in scripts/$(NC)"; \
		exit 1; \
	fi

deploy: ## Full deployment with DI compilation (use before production/PR)
	@echo "$(YELLOW)Deploying connector to Docker (full)...$(NC)"
	@if [ -n "$(CUSTOMER)" ] && [ -x "scripts/full_update_$(CUSTOMER).sh" ]; then \
		echo "$(YELLOW)Using customer wrapper: scripts/full_update_$(CUSTOMER).sh$(NC)"; \
		CUSTOMER=$(CUSTOMER) scripts/full_update_$(CUSTOMER).sh; \
	elif [ -x "scripts/full_update.sh" ]; then \
		echo "$(YELLOW)Using generic wrapper: scripts/full_update.sh$(NC)"; \
		scripts/full_update.sh; \
	else \
		echo "$(RED)Error: No full_update script found in scripts/$(NC)"; \
		exit 1; \
	fi
	@echo "$(GREEN)✓ Connector deployed$(NC)"

test-unit: ## Run unit tests (fast, no DB)
	@echo "$(BLUE)========================================$(NC)"
	@echo "$(BLUE)Running Unit Tests (Docker)$(NC)"
	@echo "$(BLUE)========================================$(NC)"
	@if [ -z "$(PHP_CONTAINER)" ]; then echo "$(RED)Error: No running PHP container detected. Set PHP_CONTAINER=<name>$(NC)"; exit 1; fi
	@if [ -z "$(PHPUNIT_CMD)" ]; then echo "$(RED)Error: PHPUnit not found in container $(PHP_CONTAINER) at $(MAGENTO_ROOT). Install dev dependencies or set PHPUNIT_CMD=<path>$(NC)"; exit 1; fi
	@docker exec $(PHP_CONTAINER) sh -c "cd $(MAGENTO_ROOT) && \
		$(PHPUNIT_CMD) \
		--bootstrap dev/tests/unit/framework/bootstrap.php \
		--testdox \
		--colors=always \
		$(MODULE_PATH)/Test/Unit"
	@echo "$(GREEN)✓ Unit tests completed$(NC)"

test-integration: ## Run integration tests (with DB)
	@echo "$(BLUE)========================================$(NC)"
	@echo "$(BLUE)Running Integration Tests (Docker)$(NC)"
	@echo "$(BLUE)========================================$(NC)"
	@if [ -z "$(PHP_CONTAINER)" ]; then echo "$(RED)Error: No running PHP container detected. Set PHP_CONTAINER=<name>$(NC)"; exit 1; fi
	@if [ -z "$(PHPUNIT_CMD)" ]; then echo "$(RED)Error: PHPUnit not found in container $(PHP_CONTAINER) at $(MAGENTO_ROOT). Install dev dependencies or set PHPUNIT_CMD=<path>$(NC)"; exit 1; fi
	@docker exec $(PHP_CONTAINER) sh -c "cd $(MAGENTO_ROOT) && \
		$(PHPUNIT_CMD) \
		--configuration dev/tests/integration/phpunit.xml.dist \
		--testdox \
		$(MODULE_PATH)/Test/Integration"
	@echo "$(GREEN)✓ Integration tests completed$(NC)"

test-all: test-unit test-integration ## Run all automated tests
	@echo ""
	@echo "$(GREEN)========================================$(NC)"
	@echo "$(GREEN)✓ All automated tests passed$(NC)"
	@echo "$(GREEN)========================================$(NC)"

test-quick: test-unit ## Alias for test-unit (fast feedback)
	@echo "$(GREEN)✓ Quick tests completed$(NC)"

test: test-quick ## Default test target

test-e2e: ## Run end-to-end tests with Coveo API
	@echo "$(BLUE)========================================$(NC)"
	@echo "$(BLUE)Running End-to-End Tests$(NC)"
	@echo "$(BLUE)========================================$(NC)"
	@cd tests && ./test_coveo_flow.sh mixed

test-e2e-simple: ## Run E2E tests (simple products only)
	@cd tests && ./test_coveo_flow.sh simple

test-e2e-configurable: ## Run E2E tests (configurable products only)
	@cd tests && ./test_coveo_flow.sh configurable

test-e2e-fullsync: ## Run E2E tests (full sync mode)
	@cd tests && ./test_coveo_flow.sh fullsync

clean-test-data: ## Clean up test data from integration tests
	@echo "$(YELLOW)Cleaning test data...$(NC)"
	@if [ -z "$(DB_CONTAINER)" ]; then echo "$(RED)Error: No running DB container detected. Set DB_CONTAINER=<name>$(NC)"; exit 1; fi
	@docker exec $(DB_CONTAINER) mysql -uroot -pmagento magento -e "\
		DELETE FROM coveo_record_sync \
		WHERE product_sku REGEXP '^[0-9]+(_standalone)?$$' \
		  AND CAST(SUBSTRING_INDEX(product_sku, '_', 1) AS UNSIGNED) >= 888880; \
		DELETE FROM catalog_product_entity WHERE entity_id >= 999990;"
	@echo "$(GREEN)✓ Test data cleaned$(NC)"

check-containers: ## Verify Docker containers are running
	@echo "$(YELLOW)Checking Docker containers...$(NC)"
	@if [ -z "$(PHP_CONTAINER)" ]; then echo "$(RED)Error: No running PHP container detected$(NC)"; exit 1; fi
	@if [ -z "$(DB_CONTAINER)" ]; then echo "$(RED)Error: No running DB container detected$(NC)"; exit 1; fi
	@echo "$(GREEN)Using PHP container: $(PHP_CONTAINER)$(NC)"
	@echo "$(GREEN)Using DB container: $(DB_CONTAINER)$(NC)"
	@echo "$(GREEN)✓ Containers are running$(NC)"

test-coverage-unit: ## Run unit tests with code coverage
	@echo "$(BLUE)Running Unit Tests with Coverage$(NC)"
	@if [ -z "$(PHP_CONTAINER)" ]; then echo "$(RED)Error: No running PHP container detected. Set PHP_CONTAINER=<name>$(NC)"; exit 1; fi
	@if [ -z "$(PHPUNIT_CMD)" ]; then echo "$(RED)Error: PHPUnit not found in container $(PHP_CONTAINER) at $(MAGENTO_ROOT). Install dev dependencies or set PHPUNIT_CMD=<path>$(NC)"; exit 1; fi
	@if [ "$(COVERAGE_ENABLED)" = "1" ]; then \
		docker exec $(PHP_CONTAINER) sh -c "cd $(MAGENTO_ROOT) && \
			$(PHPUNIT_CMD) \
			--bootstrap dev/tests/unit/framework/bootstrap.php \
			--coverage-filter $(MODULE_PATH) \
			--coverage-text \
			--coverage-html $(MODULE_PATH)/Test/coverage-unit \
			$(MODULE_PATH)/Test/Unit"; \
	else \
		echo "$(YELLOW)Warning: No coverage driver (xdebug/pcov) detected. Running tests without coverage.$(NC)"; \
		docker exec $(PHP_CONTAINER) sh -c "cd $(MAGENTO_ROOT) && \
			$(PHPUNIT_CMD) \
			--bootstrap dev/tests/unit/framework/bootstrap.php \
			--testdox \
			--colors=always \
			$(MODULE_PATH)/Test/Unit"; \
		echo "$(YELLOW)Coverage skipped (no driver).$(NC)"; \
	fi
	@echo "$(GREEN)✓ Coverage report generated at Test/coverage-unit$(NC)"

test-coverage-integration: ## Run integration tests with code coverage
	@echo "$(BLUE)Running Integration Tests with Coverage$(NC)"
	@if [ -z "$(PHP_CONTAINER)" ]; then echo "$(RED)Error: No running PHP container detected. Set PHP_CONTAINER=<name>$(NC)"; exit 1; fi
	@if [ -z "$(PHPUNIT_CMD)" ]; then echo "$(RED)Error: PHPUnit not found in container $(PHP_CONTAINER) at $(MAGENTO_ROOT). Install dev dependencies or set PHPUNIT_CMD=<path>$(NC)"; exit 1; fi
	@if [ "$(COVERAGE_ENABLED)" = "1" ]; then \
		docker exec $(PHP_CONTAINER) sh -c "cd $(MAGENTO_ROOT) && \
			$(PHPUNIT_CMD) \
			--configuration dev/tests/integration/phpunit.xml.dist \
			--coverage-filter $(MODULE_PATH) \
			--coverage-text \
			--coverage-html $(MODULE_PATH)/Test/coverage-integration \
			$(MODULE_PATH)/Test/Integration"; \
	else \
		echo "$(YELLOW)Warning: No coverage driver (xdebug/pcov) detected. Running tests without coverage.$(NC)"; \
		docker exec $(PHP_CONTAINER) sh -c "cd $(MAGENTO_ROOT) && \
			$(PHPUNIT_CMD) \
			--configuration dev/tests/integration/phpunit.xml.dist \
			--testdox \
			$(MODULE_PATH)/Test/Integration"; \
		echo "$(YELLOW)Coverage skipped (no driver).$(NC)"; \
	fi
	@echo "$(GREEN)✓ Coverage report generated at Test/coverage-integration$(NC)"

# AI Agent specific targets
ai-verify: check-containers test-all ## AI Agent: Full verification workflow
	@echo ""
	@echo "$(GREEN)=====================================$(NC)"
	@echo "$(GREEN)✓ AI Agent Verification Complete$(NC)"
	@echo "$(GREEN)=====================================$(NC)"
	@echo "$(YELLOW)Next steps:$(NC)"
	@echo "  - Review test results above"
	@echo "  - Run 'make test-e2e' for live Coveo API testing"
	@echo "  - Commit changes if all tests pass"

ai-quick-check: check-containers test-unit ## AI Agent: Quick sanity check
	@echo "$(GREEN)✓ Quick check passed - safe to continue development$(NC)"

# Debugging helpers
debug-phpunit: ## Test PHPUnit availability in container
	@echo "$(YELLOW)Testing PHPUnit in container...$(NC)"
	@if [ -z "$(PHP_CONTAINER)" ]; then echo "$(RED)Error: No running PHP container detected. Set PHP_CONTAINER=<name>$(NC)"; exit 1; fi
	@if [ -z "$(PHPUNIT_CMD)" ]; then echo "$(RED)Error: PHPUnit not found in container $(PHP_CONTAINER) at $(MAGENTO_ROOT). Install dev dependencies or set PHPUNIT_CMD=<path>$(NC)"; exit 1; fi
	@docker exec $(PHP_CONTAINER) sh -c "cd $(MAGENTO_ROOT) && $(PHPUNIT_CMD) --version"
	@echo "$(GREEN)✓ PHPUnit is available$(NC)"

debug-test-files: ## List all test files
	@echo "$(YELLOW)Test files in module:$(NC)"
	@if [ -z "$(PHP_CONTAINER)" ]; then echo "$(RED)Error: No running PHP container detected. Set PHP_CONTAINER=<name>$(NC)"; exit 1; fi
	@docker exec $(PHP_CONTAINER) find $(MAGENTO_ROOT)/$(MODULE_PATH)/Test -name '*Test.php' -type f

debug-db-connection: ## Test database connection
	@echo "$(YELLOW)Testing database connection...$(NC)"
	@if [ -z "$(DB_CONTAINER)" ]; then echo "$(RED)Error: No running DB container detected. Set DB_CONTAINER=<name>$(NC)"; exit 1; fi
	@docker exec $(DB_CONTAINER) mysql -uroot -pmagento -e "SELECT 'OK' as status;" magento
	@echo "$(GREEN)✓ Database connection OK$(NC)"

# Default target
.DEFAULT_GOAL := help
