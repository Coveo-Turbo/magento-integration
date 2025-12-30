---
description: Magento Unit and Integration Test Development Instructions
---

# Agent Instructions: Test Development

## Quick Start

**Development Workflow:**
```bash
make sync && make test-quick  # Fast iteration: 7 seconds total
# NOTE: Always run 'make sync' after editing files to push changes to Docker!
```


## Core Principles

### 1. Write Real Tests, Not Template Tests
❌ **Wrong:** Testing mocks instead of actual methods
```php
public function testDependenciesAreInjected()
{
    $this->assertInstanceOf(Curl::class, $this->curlMock);
}
```

✅ **Correct:** Testing actual method behavior
```php
public function testGetOpenStreamReturnsBodyOnSuccess()
{
    // Arrange: Mock dependencies
    $this->curlMock->method('getStatus')->willReturn(201);
    $this->curlMock->method('getBody')->willReturn('{"streamId":"abc123"}');
    
    // Act: Call the real method
    $result = $this->streamApi->getOpenStream($apiUrl, $apiKey, $orgId, $sourceId);
    
    // Assert: Verify behavior
    $this->assertEquals('{"streamId":"abc123"}', $result);
}
```

### 2. Understand the Code Before Testing

**Required Steps:**
1. Read the source method implementation in Docker:
   ```bash
   docker exec magento247-phpfpm-1 bash -c "sed -n '148,210p' /var/www/html/app/code/Coveo/CoveoConnector/Model/CoveoStreamApi.php"
   ```

2. Identify:
   - Method signature (parameters, return type)
   - Dependencies being called
   - Success/failure conditions
   - Exception handling
   - Side effects (logging, email notifications)

3. List public methods:
   ```bash
   docker exec magento247-phpfpm-1 bash -c "grep 'public function' /path/to/file.php"
   ```

### 3. Mock All Dependencies Properly

**Complete Mock Setup:**
```php
protected function setUp(): void
{
    // Create mocks for ALL constructor dependencies
    $this->dataHelperMock = $this->createMock(Data::class);
    $this->curlMock = $this->createMock(Curl::class);
    $this->loggerMock = $this->createMock(CoveoLogger::class);
    $this->filesystemMock = $this->createMock(Filesystem::class);

    $objectManager = new ObjectManager($this);
    $this->streamApi = $objectManager->getObject(
        CoveoStreamApi::class,
        [
            'dataHelper' => $this->dataHelperMock,
            'curl' => $this->curlMock,
            'coveoLogger' => $this->loggerMock,
            'filesystem' => $this->filesystemMock
        ]
    );
}
```

**Mock Method Calls:**
```php
// Mock method that gets called
$connectionMock->expects($this->once())
    ->method('getTableName')
    ->with('catalog_product_entity')
    ->willReturn('catalog_product_entity');

// Mock method that throws exception
$this->curlMock->method('post')
    ->willThrowException(new \Exception('Connection timeout'));

// Mock chained methods
$selectMock->expects($this->once())
    ->method('from')
    ->with('table_name', ['column1', 'column2'])
    ->willReturnSelf();
```

## PHPUnit 9 Compatibility

### Avoid Deprecated Methods

❌ **Deprecated (removed in PHPUnit 10):**
```php
$this->curlMock->expects($this->exactly(3))
    ->method('setOption')
    ->withConsecutive(
        [CURLOPT_CUSTOMREQUEST, null],
        [CURLOPT_POSTFIELDS, null],
        [CURLOPT_CUSTOMREQUEST, 'POST']
    );
```

✅ **Use callbacks instead:**
```php
$expectedCalls = [
    [CURLOPT_CUSTOMREQUEST, null],
    [CURLOPT_POSTFIELDS, null],
    [CURLOPT_CUSTOMREQUEST, 'POST']
];
$callIndex = 0;

$this->curlMock->expects($this->exactly(3))
    ->method('setOption')
    ->willReturnCallback(function ($option, $value) use (&$callIndex, $expectedCalls) {
        \PHPUnit\Framework\Assert::assertSame($expectedCalls[$callIndex][0], $option);
        \PHPUnit\Framework\Assert::assertSame($expectedCalls[$callIndex][1], $value);
        $callIndex++;
    });
```

## Test Coverage Patterns

### Test Each Method's Scenarios

For each public method, create tests for:
1. **Success case** - Returns expected value
2. **Error case** - Returns false/null/empty
3. **Exception handling** - Catches and logs errors
4. **Edge cases** - Empty input, null values

**Example:**
```php
// 1. Success
public function testGetProductsByIdReturnsProduct() { ... }

// 2. Exception
public function testGetProductsByIdHandlesException() { ... }

// 3. Edge case
public function testGetProductSkusByIdsReturnsEmptyArrayForEmptyInput() { ... }
```

### Verify Side Effects

Always verify logging and email behavior:
```php
// Verify error logging
$this->loggerMock->expects($this->once())
    ->method('error')
    ->with($this->stringContains('Error message'));

// Verify email NOT sent on success
$this->dataHelperMock->expects($this->never())
    ->method('getSendEmail');

// Verify email sent on exception
$this->dataHelperMock->expects($this->once())
    ->method('getSendEmail')
    ->with($exceptionMessage, Data::ERROR, null);
```

### Mock Complete Call Chains

For database operations:
```php
$connectionMock = $this->createMock(\Magento\Framework\DB\Adapter\AdapterInterface::class);
$selectMock = $this->createMock(\Magento\Framework\DB\Select::class);

$this->resourceConnectionMock->method('getConnection')->willReturn($connectionMock);
$connectionMock->method('getTableName')->willReturn('table_name');
$connectionMock->method('select')->willReturn($selectMock);
$selectMock->method('from')->willReturnSelf();
$selectMock->method('where')->willReturnSelf();
$connectionMock->method('fetchAll')->willReturn($expectedData);
```

For filesystem operations:
```php
$directoryWriteMock = $this->createMock(\Magento\Framework\Filesystem\Directory\WriteInterface::class);
$directoryWriteMock->method('isDirectory')->willReturn(true);
$directoryWriteMock->method('writeFile')->willReturn(true);
$directoryWriteMock->method('getAbsolutePath')->willReturn('/path/to/file.json');
$this->filesystemMock->method('getDirectoryWrite')->willReturn($directoryWriteMock);
```

## Integration Testing Patterns

Integration tests interact with the database and the full Magento environment.

### Basic Setup
```php
protected function setUp(): void
{
    $objectManager = \Magento\TestFramework\Helper\Bootstrap::getObjectManager();
    $this->resourceConnection = $objectManager->get(\Magento\Framework\App\ResourceConnection::class);
    $this->connection = $this->resourceConnection->getConnection();
}
```

### Database Operations
```php
// Insert data
$this->connection->insert($tableName, ['col' => 'val']);

// Verify data
$select = $this->connection->select()
    ->from($tableName)
    ->where('col = ?', 'val');
$result = $this->connection->fetchRow($select);
```

### Cleanup
Always clean up test data in `tearDown`:
```php
protected function tearDown(): void
{
    $this->connection->delete($tableName, ['id > ?' => 999990]);
}
```

## Common Patterns

### HTTP Client (Curl) Mocking

```php
// Mock HTTP request
$this->curlMock->expects($this->once())
    ->method('post')
    ->with($expectedUrl, $expectedBody);

$this->curlMock->method('getStatus')->willReturn(201);
$this->curlMock->method('getBody')->willReturn('{"response":"data"}');
```

### Testing Debug Mode

```php
public function testMethodLogsInDebugMode()
{
    $this->dataHelperMock->method('getDebugMode')->willReturn(1);
    
    $this->loggerMock->expects($this->atLeastOnce())
        ->method('info')
        ->willReturnCallback(function ($message) {
            // Allow any debug message
            return null;
        });
    
    $result = $this->service->method($args);
}
```

### Testing resetCurlState Pattern

CoveoStreamApi methods call `resetCurlState()` which sets options to null:
```php
protected function resetCurlState()
{
    $this->curl->setOption(CURLOPT_CUSTOMREQUEST, null);
    $this->curl->setOption(CURLOPT_POSTFIELDS, null);
}
```

Account for this in tests:
```php
$expectedCalls = [
    [CURLOPT_CUSTOMREQUEST, null],   // resetCurlState
    [CURLOPT_POSTFIELDS, null],      // resetCurlState
    [CURLOPT_CUSTOMREQUEST, 'PUT'],  // actual method call
];
```

## Workflow Checklist

Before writing tests:
- [ ] Read actual method implementation in Docker
- [ ] Identify all dependencies
- [ ] List success/error/exception scenarios
- [ ] Note any side effects (logging, email, file saving)

When writing tests:
- [ ] Create comprehensive setUp() with all mocks
- [ ] Write at least 3 tests per method (success, error, exception)
- [ ] Verify method calls with proper parameters
- [ ] Check side effects (logging, emails)
- [ ] Use PHPUnit 9+ compatible assertions

After writing tests:
- [ ] Run `make sync && make test-quick` (~7 seconds)
- [ ] Verify all tests pass
- [ ] Check assertion count increased
- [ ] Review test names are descriptive

## Priority 1: Feature Branch Workflow

For each logical test module (Indexer Classes, Cron Classes, SyncProgress, Helper Classes), follow this workflow:

### 1. Create Feature Branch
```bash
# Create descriptive branch starting with tests/
git checkout release_2.4.7
git pull origin release_2.4.7
git checkout -b tests/indexer-classes
```

Branch naming convention:
- `tests/indexer-classes` - Indexer management and update logic tests
- `tests/cron-classes` - Cron job scheduling and execution tests
- `tests/sync-progress` - Progress tracking and state management tests
- `tests/helper-classes` - Remaining helper method tests

### 2. Implement Tests
```bash
# Create test file following established patterns
# Example: Coveo/CoveoConnector/Test/Unit/Model/IndexerTest.php

# Follow core principles:
# - Read source code in Docker first
# - Mock all dependencies
# - Test success, error, and exception scenarios
# - Write descriptive test names

# Fast iteration
make sync && make test-quick

# Verify tests pass
make test-unit
```

### 3. Commit and Push
```bash
# Stage changes
git add .

# Descriptive commit message
git commit -m "Add unit tests for Indexer classes

- Test index management logic
- Test update flow with mocked dependencies
- Cover success, error, and exception scenarios
- 15 tests, 45 assertions added"

# Push feature branch
git push -u origin tests/indexer-classes
```

### 4. Create Pull Request
Create PR on GitHub:
- **Base:** `release_2.4.7`
- **Compare:** `tests/indexer-classes`
- **Title:** `[Tests] Add unit tests for Indexer classes`
- **Description:**
  ```
  ## Summary
  Adds comprehensive unit tests for Indexer classes (Priority 1 from integration-test-status.md)
  
  ## Test Coverage
  - [x] Index management logic
  - [x] Update flow
  - [x] Exception handling
  
  ## Test Results
  ✅ 15 tests, 45 assertions - all passing
  ⏱️ Execution time: ~5 seconds
  
  ## Changes
  - Created IndexerTest.php with comprehensive test coverage
  - Followed established patterns from ProductSyncTest.php
  - All tests pass locally
  ```

### 5. Iterative PR Review
Review GitHub Copilot PR comments and address feedback:

```bash
# Checkout your feature branch
git checkout tests/indexer-classes

# Make requested changes
# Example: Fix assertion per Copilot feedback

# Test changes
make sync && make test-quick

# Commit fixes
git add .
git commit -m "Address PR review: improve assertion specificity"
git push origin tests/indexer-classes

# Continue until PR approved
```

### 6. Merge PR
Once approved:
```bash
# Merge via GitHub UI (Squash and merge recommended)
# OR via command line:
git checkout release_2.4.7
git pull origin release_2.4.7
git merge --no-ff tests/indexer-classes
git push origin release_2.4.7
```

### 7. Delete Feature Branch
```bash
# Delete remote branch
git push origin --delete tests/indexer-classes

# Delete local branch
git branch -d tests/indexer-classes
```

### 8. Repeat for Next Module
```bash
# Start next logical block
git checkout release_2.4.7
git pull origin release_2.4.7
git checkout -b tests/cron-classes
# ... repeat steps 2-7
```

## Test Execution Commands

```bash
# Fast development cycle (unit tests only)
make sync && make test-quick           # ~7 sec total

# All unit tests
make test-unit                         # ~5 sec

# Integration tests (with database)
make test-integration                  # ~10-30 sec

# All tests
make test-all                          # ~15-35 sec

# E2E tests (with live Coveo API)
make test-e2e                          # Requires credentials

# Full deployment (compile DI)
make deploy && make test-all           # ~45 sec total

# Generate coverage report
make test-coverage-unit                # HTML report in Test/coverage-unit

# Comprehensive verify for AI Agent
make ai-verify                         # Runs check-containers and test-all
```

## File Locations

```
Coveo/CoveoConnector/
├── Test/
│   ├── Unit/
│   │   ├── Helper/
│   │   │   └── DataTest.php          # Config helper tests
│   │   └── Model/
│   │       ├── CoveoStreamApiTest.php # HTTP client tests
│   │       └── ProductSyncTest.php    # Product sync tests
│   └── Integration/
│       ├── Model/
│       │   └── SyncTableTest.php      # Database tests
│       ├── Observer/
│       │   └── ProductSaveObserverTest.php
│       └── Cron/
│           └── ProcessChangelogTest.php
```

## Examples of Complete Tests

### Simple Config Test
```php
public function testGetPlatformUrlReturnsConfigValue()
{
    $expectedUrl = 'https://platform.cloud.coveo.com/rest/search';
    
    $this->scopeConfigMock
        ->expects($this->once())
        ->method('getValue')
        ->with('coveo/settings/platform_url', ScopeInterface::SCOPE_STORE)
        ->willReturn($expectedUrl);

    $result = $this->dataHelper->getPlatformUrl();
    
    $this->assertEquals($expectedUrl, $result);
}
```

### HTTP Client Test
```php
public function testGetOpenStreamReturnsBodyOnSuccess()
{
    $apiUrl = 'https://api.cloud.coveo.com/push/v1/';
    $expectedResponse = '{"streamId":"abc123"}';

    $this->dataHelperMock->method('getDebugMode')->willReturn(0);
    $this->dataHelperMock->expects($this->never())->method('getSendEmail');

    $this->curlMock->expects($this->once())
        ->method('setHeaders')
        ->with([
            'Content-Type' => 'application/json',
            'Authorization' => 'Bearer test-key'
        ]);

    $this->curlMock->expects($this->once())
        ->method('setTimeout')->with(300);

    $this->curlMock->method('getStatus')->willReturn(201);
    $this->curlMock->method('getBody')->willReturn($expectedResponse);

    $result = $this->streamApi->getOpenStream($apiUrl, 'test-key', 'org-id', 'source-id');

    $this->assertEquals($expectedResponse, $result);
}
```

### Database Query Test
```php
public function testGetProductSkusByIdsRetrievesSkus()
{
    $productIds = [1, 2, 3];
    $expectedData = [
        ['entity_id' => 1, 'sku' => 'PRODUCT-001'],
        ['entity_id' => 2, 'sku' => 'PRODUCT-002'],
    ];

    $connectionMock = $this->createMock(\Magento\Framework\DB\Adapter\AdapterInterface::class);
    $selectMock = $this->createMock(\Magento\Framework\DB\Select::class);

    $this->resourceConnectionMock->method('getConnection')->willReturn($connectionMock);
    $connectionMock->method('getTableName')->with('catalog_product_entity')->willReturn('catalog_product_entity');
    $connectionMock->method('select')->willReturn($selectMock);
    
    $selectMock->expects($this->once())
        ->method('from')
        ->with('catalog_product_entity', ['entity_id', 'sku'])
        ->willReturnSelf();
    
    $selectMock->expects($this->once())
        ->method('where')
        ->with('entity_id IN (?)', $productIds)
        ->willReturnSelf();
    
    $connectionMock->method('fetchAll')->with($selectMock)->willReturn($expectedData);

    $result = $this->productSync->getProductSkusByIds($productIds);

    $this->assertEquals([1 => 'PRODUCT-001', 2 => 'PRODUCT-002'], $result);
}
```

## Troubleshooting

### Integration Test Environment Fix

If integration tests fail during bootstrap (e.g., `setup:install` fails), run this command to fix the database configuration in the Docker container:

```bash
docker exec magento247-phpfpm-1 sh -c "cat <<'EOF' > /var/www/html/dev/tests/integration/etc/install-config-mysql.php
<?php
return [
    'db-host' => 'db',
    'db-user' => 'magento',
    'db-password' => 'magento',
    'db-name' => 'magento_integration_tests',
    'db-prefix' => '',
    'backend-frontname' => 'backend',
    'search-engine' => 'opensearch',
    'opensearch-host' => 'opensearch',
    'opensearch-port' => 9200,
    'admin-user' => \Magento\TestFramework\Bootstrap::ADMIN_NAME,
    'admin-password' => \Magento\TestFramework\Bootstrap::ADMIN_PASSWORD,
    'admin-email' => \Magento\TestFramework\Bootstrap::ADMIN_EMAIL,
    'admin-firstname' => \Magento\TestFramework\Bootstrap::ADMIN_FIRSTNAME,
    'admin-lastname' => \Magento\TestFramework\Bootstrap::ADMIN_LASTNAME,
    'amqp-host' => 'rabbitmq',
    'amqp-port' => '5672',
    'amqp-user' => 'magento',
    'amqp-password' => 'magento',
    'consumers-wait-for-messages' => '0',
];
EOF"
```

### Test fails with "Undefined property"
- Check property name matches setUp() (e.g., `loggerMock` not `coveoLoggerMock`)

### Test fails with "Method not mocked"
- Add missing method to mock setup
- Use `->method('methodName')->willReturn($value)`

### Test fails with "Too many/few method calls"
- Review actual implementation to count calls
- Account for helper methods like `resetCurlState()`

### Test fails with "Parameter mismatch"
- Use `->with($expectedParam)` to verify exact parameters
- Check implementation for actual parameter values

## Summary

**Key Takeaways:**
1. Always read the source code before writing tests
2. Mock all dependencies completely
3. Test success, error, and exception scenarios
4. Verify side effects (logging, emails)
5. Use PHPUnit 9+ compatible assertions
6. Run tests frequently with `make sync && make test-quick`
7. Write descriptive test names
8. Verify parameters in mock expectations
