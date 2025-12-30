---
description: Magento Unit and Integration Test Development Instructions
---

# Agent Instructions: Test Development

## Working Directory

**Critical:** All operations must be run from the `magento_docker/magentointegration/` directory within your local clone of the repository.

Make sure your shell is in that directory before running any of the commands in this document.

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
1. Read the source method implementation locally:
   ```bash
   # Read specific lines from local code
   sed -n '148,210p' Coveo/CoveoConnector/Model/CoveoStreamApi.php
   
   # Or use AI tools:
   # - read_file for specific line ranges
   # - grep_search for pattern matching
   # - semantic_search for conceptual queries
   ```

2. Identify:
   - Method signature (parameters, return type)
   - Dependencies being called
   - Success/failure conditions
   - Exception handling
   - Side effects (logging, email notifications)

3. List public methods:
   ```bash
   grep 'public function' Coveo/CoveoConnector/Model/ClassName.php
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
# ALWAYS start from release_2.4.7 - never branch from other feature branches
git checkout release_2.4.7
git pull origin release_2.4.7
git checkout -b tests/indexer-classes
```

Branch naming convention:
- `tests/indexer-classes` - Indexer management and update logic tests
- `tests/cron-classes` - Cron job scheduling and execution tests
- `tests/sync-progress` - Progress tracking and state management tests
- `tests/helper-classes` - Remaining helper method tests

**Critical:** Each new feature branch must be created from a clean `release_2.4.7` branch, not from other feature branches. This keeps branches independent and avoids mixing unrelated changes.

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

### 4. Create Pull Request (GitHub MCP)
Use GitHub MCP tools to automate PR creation:

```markdown
# AI Agent will execute:
# 1. Set repository details (coveo/magentointegration submodule)
owner = "coveo"
repo = "magentointegration"

# 2. Create pull request
prResponse = mcp_github_create_pull_request(
  owner: owner,
  repo: repo,
  title: "[Tests] Add unit tests for Indexer classes",
  head: "tests/indexer-classes",
  base: "release_2.4.7",
  body: "## Summary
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
- All tests pass locally"
)
prNumber = prResponse.number  # Capture PR number from response

# 3. Request GitHub Copilot review
mcp_github_request_copilot_review(
  owner: owner,
  repo: repo,
  pullNumber: prNumber
)
```

**Manual alternative if GitHub MCP is unavailable:**

If GitHub MCP tools are disabled or fail:
1. Create PR manually via GitHub UI using the link from `git push` output
2. Stop and inform the user that the PR has been created
3. Wait for user to share PR review comments before proceeding
4. After addressing review comments, push updates to the same branch
5. Wait for user to merge the PR on github.com
6. Do not attempt to merge or commit to parent repository without explicit user request

### 5. Iterative PR Review (GitHub MCP)
Address GitHub Copilot review comments:

```bash
# Make requested changes locally
git checkout tests/indexer-classes

# Example: Fix assertion per Copilot feedback
# Edit test file...

# Test changes
make sync && make test-quick

# Commit and push fixes
git add .
git commit -m "Address PR review: improve assertion specificity"
git push origin tests/indexer-classes
```

```markdown
# AI Agent monitors and responds to review comments:
# 1. Get review comments (automatic via GitHub MCP)
# 2. Make code changes
# 3. Push updates
# 4. Request re-review if needed
mcp_github_request_copilot_review(
  owner: owner,  # coveo
  repo: repo,    # magentointegration
  pullNumber: prNumber  # From step 4
)
```

### 6. Merge PR (GitHub MCP)
Once approved, merge using GitHub MCP:

```markdown
# AI Agent will execute:
mcp_github_merge_pull_request(
  owner: owner,  # coveo
  repo: repo,    # magentointegration
  pullNumber: prNumber,  # From step 4
  merge_method: "merge",  # See merge strategy notes below
  commit_title: "[Tests] Add unit tests for Indexer classes",
  commit_message: "- Test index management logic
- Test update flow with mocked dependencies
- Cover success, error, and exception scenarios
- 15 tests, 45 assertions added"
)
```

**Merge Strategy Considerations:**

**✅ Merge Commit (Selected):**
- **Pros:** Preserves complete development history, shows review iterations, maintains traceability
- **Cons:** More commits in history including incremental changes
- **Best for:** Projects where commit history provides valuable context, audit trails

**Alternative: Squash Merge:**
```markdown
merge_method: "squash"  # Combines all commits into one
```
- **Pros:** Clean linear history, one commit per logical feature, easy to track what tests were added
- **Cons:** Loses granular commit history from development process
- **Best for:** Test development, documentation updates, small feature additions where individual commits aren't valuable

**Alternative: Rebase:**
```markdown
merge_method: "rebase"  # Linear history without merge commit
```
- **Pros:** Clean linear history, preserves individual commits
- **Cons:** Rewrites commit history (changes SHAs), can be confusing if not familiar with rebase
- **Best for:** Teams that prefer linear history and meaningful individual commits

**Current Strategy:** Using **merge commit** to preserve complete development history and maintain audit trail of all changes.

**Manual alternative:** Merge via GitHub UI if MCP tools unavailable

### 7. Cleanup Local Branch
```bash
# Update local release_2.4.7 branch
git checkout release_2.4.7
git pull origin release_2.4.7

# Delete local feature branch
git branch -d tests/indexer-classes
```

Note: Remote branch is automatically deleted after merge if configured in GitHub repo settings, or can be deleted via GitHub UI.

### 8. Repeat for Next Module
```bash
# ALWAYS start next feature branch from a fresh release_2.4.7 checkout
git checkout release_2.4.7
git pull origin release_2.4.7
git checkout -b tests/cron-classes
# ... repeat steps 2-7
```

**Important:** Never create a new feature branch from another feature branch. Always return to `release_2.4.7` first.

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
