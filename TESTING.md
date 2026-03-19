# Coveo Connector Testing Guide

## Quick Start (AI Agent)

```bash
# Verify environment
make check-containers

# Run quick tests (unit only, ~5 seconds)
make test-quick

# Run all automated tests (~30 seconds)
make test-all

# Run end-to-end tests with Coveo API
make test-e2e
```

---

## Test Structure

```
Coveo/CoveoConnector/Test/
├── Unit/                           # Fast unit tests (no DB, no Magento)
│   ├── Helper/
│   │   └── DataTest.php           # Config and utility methods
│   └── Model/
│       ├── CoveoStreamApiTest.php # API client
│       └── ProductSyncTest.php    # Sync logic
│
├── Integration/                    # Integration tests (with DB & Magento)
│   ├── Model/
│   │   └── SyncTableTest.php      # Database CRUD operations
│   ├── Observer/
│   │   └── ProductSaveObserverTest.php  # Event triggers
│   └── Cron/
│       └── ProcessChangelogTest.php     # Changelog processing
│
└── results/                        # Test output (auto-generated)
```

---

## Test Types

### Item Group Regression Scenarios
- Operational prerequisite after upgrade: run `bin/magento coveo:sync:full` once to clear legacy SKU-keyed rows, because sync-table identity now uses entity ID (optionally with `_standalone` suffix).
- Scenario 1: simple product without configurable parent indexes once as `Product` with `ec_item_group_id = entity_id`.
- Scenario 2: simple product with configurable parent and `Not Visible Individually` indexes once as grouped entry (`objecttype = Variant` when variants are enabled, otherwise parent-scoped product behavior).
- Scenario 3: simple product with configurable parent and visible individually (`Catalog`, `Search`, or `Catalog, Search`) indexes twice:
    - grouped copy with `documentId = product://{id}` and `ec_item_group_id = parent_id`
    - standalone copy with `documentId = product://{id}_standalone` and `ec_item_group_id = entity_id`
- Delta sync regression check: ensure only grouped + standalone updates are queued for Scenario 3 (no duplicate base `product://{id}` entry in the same batch).
- Sync table regression check: when queuing deletes, pending `U` rows for base/standalone SKUs are converted to `D` instead of inserting duplicate key rows.

### **Unit Tests** - Fast, Isolated
- **Runtime:** ~5 seconds
- **Dependencies:** None (mocked)
- **Use case:** Business logic, data transformation
- **Command:** `make test-unit`

**Example:**
```php
public function testIsEnabledReturnsTrueWhenConfigured()
{
    $this->scopeConfigMock
        ->method('isSetFlag')
        ->willReturn(true);
    
    $result = $this->helper->isEnabled();
    $this->assertTrue($result);
}
```

### **Integration Tests** - Database Required
- **Runtime:** ~20-30 seconds
- **Dependencies:** MySQL, Magento bootstrap
- **Use case:** DB operations, observers, indexers
- **Command:** `make test-integration`

**Example:**
```php
public function testInsertRecordIntoSyncTable()
{
    $this->connection->insert($tableName, [
        'product_id' => 999991,
        'action' => 'add',
        'status' => 'pending'
    ]);
    
    $result = $this->connection->fetchRow($select);
    $this->assertEquals('add', $result['action']);
}
```

### **End-to-End Tests** - Live Coveo API
- **Runtime:** ~60-90 seconds
- **Dependencies:** Coveo API credentials
- **Use case:** Full workflow validation
- **Command:** `make test-e2e`

---

## AI Agent Workflow

### **Development Cycle**
1. Make code changes
2. Run `make test-quick` (unit tests only)
3. If passing, run `make test-all`
4. If all pass, run `make test-e2e` before PR

### **AI Agent Commands**
```bash
# Quick sanity check after changes
make ai-quick-check

# Full verification before commit
make ai-verify

# Specific test suites
make test-unit              # Unit tests only
make test-integration       # Integration tests only
make test-e2e              # End-to-end with Coveo
```

### **Debugging Failed Tests**
```bash
# Check Docker containers
make check-containers

# Verify PHPUnit is available
make debug-phpunit

# List all test files
make debug-test-files

# Test database connection
make debug-db-connection

# Clean up test data
make clean-test-data
```

---

## Writing New Tests

### **Unit Test Template**
```php
namespace Coveo\CoveoConnector\Test\Unit\Model;

use PHPUnit\Framework\TestCase;
use Magento\Framework\TestFramework\Unit\Helper\ObjectManager;

class MyClassTest extends TestCase
{
    private $myClass;
    private $dependencyMock;

    protected function setUp(): void
    {
        $this->dependencyMock = $this->createMock(DependencyClass::class);
        
        $objectManager = new ObjectManager($this);
        $this->myClass = $objectManager->getObject(
            MyClass::class,
            ['dependency' => $this->dependencyMock]
        );
    }

    public function testMethodReturnsExpectedValue()
    {
        $this->dependencyMock
            ->method('getData')
            ->willReturn('test');
        
        $result = $this->myClass->process();
        
        $this->assertEquals('expected', $result);
    }
}
```

### **Integration Test Template**
```php
namespace Coveo\CoveoConnector\Test\Integration\Model;

use Magento\TestFramework\Helper\Bootstrap;
use PHPUnit\Framework\TestCase;

class MyIntegrationTest extends TestCase
{
    private $objectManager;

    protected function setUp(): void
    {
        $this->objectManager = Bootstrap::getObjectManager();
    }

    protected function tearDown(): void
    {
        // Clean up test data
    }

    public function testDatabaseOperation()
    {
        $resource = $this->objectManager->get(ResourceConnection::class);
        // Test with real DB
    }
}
```

---

## Test Execution in Docker

All tests run inside the PHP container:

```bash
# Manual execution
docker exec magento247-phpfpm-1 vendor/bin/phpunit \
  app/code/Coveo/CoveoConnector/Test/Unit

# With Makefile (recommended)
make test-unit
```

---

## Test Data Management

### **Test Product IDs**
- Integration tests use IDs **>= 999990**
- Sync table tests use IDs **>= 888880**
- Cleanup happens in `tearDown()` methods

### **Cleanup Commands**
```bash
# Remove all test data
make clean-test-data

# Manual cleanup
docker exec magento247-db-1 mysql -uroot -pmagento magento -e \
  "DELETE FROM coveo_record_sync WHERE product_id >= 888880"
```

---

## Coverage Reports

```bash
# Unit test coverage
make test-coverage-unit
# Report at: Test/coverage-unit/index.html

# Integration test coverage  
make test-coverage-integration
# Report at: Test/coverage-integration/index.html
```

---

## Continuous Integration (Future)

When ready for CI/CD:

```yaml
# .github/workflows/test.yml
- name: Run Tests
  run: |
    make check-containers
    make test-all
```

---

## Troubleshooting

### **Tests not found**
```bash
# Verify test files exist
make debug-test-files

# Check phpunit.xml path
docker exec magento247-phpfpm-1 ls -la app/code/Coveo/CoveoConnector/Test/Unit/
```

### **Database errors**
```bash
# Test connection
make debug-db-connection

# Check tables exist
docker exec magento247-db-1 mysql -uroot -pmagento magento -e \
  "SHOW TABLES LIKE 'coveo%'"
```

### **Container not running**
```bash
# Check status
docker ps | grep magento247

# Start containers
cd ~/Sites/magento247
docker-compose up -d
```

---

## AI Agent Best Practices

1. **Always check containers first:** `make check-containers`
2. **Run quick tests frequently:** `make test-quick`
3. **Full suite before commits:** `make test-all`
4. **E2E tests for PRs only:** `make test-e2e`
5. **Clean test data:** `make clean-test-data` if tests fail
6. **Check logs on failure:** Tests show detailed PHPUnit output

---

## Example AI Agent Session

```bash
# 1. Human: "Add feature X to sync logic"
# 2. AI makes code changes

# 3. AI verifies changes
make test-quick
# ✓ 10 unit tests passed (5 seconds)

# 4. AI runs full suite
make test-all
# ✓ 10 unit tests passed
# ✓ 15 integration tests passed

# 5. Human: "Run E2E before merging"
make test-e2e
# ✓ 50 products updated
# ✓ 20 products disabled
# ✓ Delta sync completed

# 6. All green - ready to commit
```
