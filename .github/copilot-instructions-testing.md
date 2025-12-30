# Magento 2.4.7 Coveo Extension - AI Coding Agent Instructions

## Project Context
Magento 2.4.7 extension for Coveo search integration running in Docker containers. Focus on test-driven development with comprehensive unit and integration test coverage.

## Working Directory

**Important:** All operations should be run from the `magento_docker/magentointegration/` directory within your local clone of the repository.

Make sure your shell is in that directory before running any of the commands below.

## Essential Commands

### Fast Development Cycle
```bash
make sync && make test-quick  # Push changes to Docker + run unit tests (~7 sec)
make test-unit                # Run all unit tests (~5 sec)
make test-integration         # Run integration tests with database (~10-30 sec)
make ai-verify                # Full verification for AI agents
```

**Critical:** Always run `make sync` after editing any files to push changes to Docker container.

## Unit Test Development Principles

### 1. Read Before Writing
Before writing tests, **always** read the source code locally:
```bash
# List public methods to test
grep 'public function' Coveo/CoveoConnector/Model/ClassName.php

# Read specific method implementation (lines 150-200)
sed -n '150,200p' Coveo/CoveoConnector/Model/ClassName.php

# Or use tools: read_file, grep_search, semantic_search
```

### 2. Test Real Behavior, Not Mocks
❌ **Wrong:**
```php
public function testDependenciesAreInjected() {
    $this->assertInstanceOf(Curl::class, $this->curlMock);
}
```

✅ **Correct:**
```php
public function testGetOpenStreamReturnsBodyOnSuccess() {
    $this->curlMock->method('getStatus')->willReturn(201);
    $this->curlMock->method('getBody')->willReturn('{"streamId":"abc"}');
    
    $result = $this->streamApi->getOpenStream($url, $key, $org, $source);
    
    $this->assertEquals('{"streamId":"abc"}', $result);
}
```

### 3. Mock All Dependencies
Create mocks for **ALL** constructor dependencies in `setUp()`:
```php
protected function setUp(): void {
    $this->dataHelperMock = $this->createMock(Data::class);
    $this->curlMock = $this->createMock(Curl::class);
    $this->loggerMock = $this->createMock(CoveoLogger::class);
    
    $objectManager = new ObjectManager($this);
    $this->service = $objectManager->getObject(
        ServiceClass::class,
        [
            'dataHelper' => $this->dataHelperMock,
            'curl' => $this->curlMock,
            'coveoLogger' => $this->loggerMock
        ]
    );
}
```

### 4. Test Multiple Scenarios
For each public method, create tests for:
- ✅ Success case (returns expected value)
- ❌ Error case (returns false/null/empty)
- ⚠️ Exception handling (catches and logs)
- 🔍 Edge cases (empty input, null values)

Example naming:
```php
testGetProductsByIdReturnsProduct()           // Success
testGetProductsByIdHandlesException()          // Exception
testGetProductSkusByIdsReturnsEmptyArrayForEmptyInput()  // Edge case
```

### 5. Verify Side Effects
Always verify logging and email notifications:
```php
// Verify error logged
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

## PHPUnit 9+ Compatibility

❌ **Avoid deprecated methods:**
```php
// withConsecutive() removed in PHPUnit 10
->withConsecutive([arg1], [arg2])
```

✅ **Use callbacks instead:**
```php
$expectedCalls = [[arg1], [arg2]];
$callIndex = 0;

$mock->expects($this->exactly(2))
    ->method('methodName')
    ->willReturnCallback(function ($arg) use (&$callIndex, $expectedCalls) {
        \PHPUnit\Framework\Assert::assertSame($expectedCalls[$callIndex][0], $arg);
        $callIndex++;
    });
```

## Git Workflow for Test Development

### Feature Branch Strategy
```bash
# ALWAYS create feature branches from release_2.4.7 - never from other feature branches
git checkout release_2.4.7
git pull origin release_2.4.7
git checkout -b tests/module-name

# Implement tests
make sync && make test-quick

# Commit with descriptive message
git add .
git commit -m "Add unit tests for Module classes

- Test method1 with success/error/exception scenarios
- Test method2 edge cases
- Cover logging and email side effects
- 12 tests, 36 assertions added"

# Push feature branch
git push -u origin tests/module-name
```

### Branch Naming Convention
- `tests/indexer-classes` - Indexer management tests
- `tests/cron-classes` - Cron job tests
- `tests/sync-progress` - Progress tracking tests
- `tests/helper-classes` - Helper method tests

**Critical:** Each new feature branch must be created from `release_2.4.7`, not from other feature branches.

### 4. Creating Pull Requests and Monitoring Reviews

**Creating PRs:**
If GitHub MCP tools are available, use them to create PRs and request reviews.

**Checking if Copilot review is complete:**
Use `mcp_github_pull_request_read` with `method: "get"` to check PR status:
- If `requested_reviewers` array contains Copilot → review in progress
- If `requested_reviewers` is empty → check for new review with `get_reviews` method
- Compare review `commit_id` with current head SHA to confirm review is for latest commit

**Fetching review comments (CRITICAL - Always get latest):**
ALWAYS fetch ALL pages of comments to get the most recent feedback:
```
# Step 1: Get latest review to know the review timestamp
reviews = mcp_github_pull_request_read(method='get_reviews', owner, repo, pullNumber)
latestReview = reviews[0]  # Most recent review
latestReviewTime = latestReview.submitted_at

# Step 2: Fetch first page of comments
comments1 = mcp_github_pull_request_read(method='get_review_comments', owner, repo, pullNumber)

# Step 3: Fetch remaining pages using endCursor if hasNextPage is true
allThreads = comments1.reviewThreads
pageInfo = comments1.pageInfo

while pageInfo.hasNextPage:
    commentsNext = mcp_github_pull_request_read(
        method='get_review_comments', 
        owner, repo, pullNumber,
        after=pageInfo.endCursor
    )
    allThreads.extend(commentsNext.reviewThreads)
    pageInfo = commentsNext.pageInfo

# Step 4: Filter by review timestamp (NOT IsOutdated flag)
# IsOutdated only indicates line changes, not which review created the comment
activeComments = [
    t for t in allThreads 
    if any(c.CreatedAt >= latestReviewTime for c in t.Comments.Nodes)
]
```
- Comments created after `latestReviewTime` are from the current review
- Comments created before are from previous rounds (ignore even if IsOutdated: false)
- ONLY present comments from the latest review

**If GitHub MCP is unavailable or fails:**
1. Push the branch with `git push -u origin tests/branch-name`
2. Create PR manually using this URL format (replace branch name):
   ```
   https://github.com/coveo/magentointegration/compare/release_2.4.7...tests/branch-name?expand=1
   ```
3. Inform the user that the PR needs to be created manually via the provided link
4. Stop and wait for the user to share PR review comments
5. When user provides review comments, address them and push updates to the same branch
6. Wait for user to merge the PR on github.com
7. Do not attempt to merge or commit to parent repository without explicit user request

### Copilot PR Review Workflow (Automated)

**Important:** If GitHub MCP tools appear inactive or unavailable, attempt to activate them first:
- Use the `activate_repository_management_tools` function to enable GitHub PR/repository tools
- Use the `activate_comment_management_tools` function to enable GitHub comment tools
- These tools may need to be explicitly activated before first use in a session

When user requests "request copilot review, wait for completion, fetch comments, present to user":

1. **Request review:** `mcp_github_request_copilot_review(owner, repo, pullNumber)`
2. **Poll for completion:** Check PR status every 60 seconds:
   ```
   prDetails = mcp_github_pull_request_read(method='get', owner, repo, pullNumber)
   if 'Copilot' NOT in prDetails.requested_reviewers:
       # Review complete - check for new review
       reviews = mcp_github_pull_request_read(method='get_reviews', owner, repo, pullNumber)
       latestReview = reviews[0]  # Most recent review
       if latestReview.commit_id == prDetails.head.sha:
           # Review is for latest commit - proceed to fetch comments
   ```
3. **Fetch ALL comments (with pagination) and filter by review timestamp:**
   ```
   allThreads = []
   pageInfo = None
   
   # Fetch first page
   result = mcp_github_pull_request_read(method='get_review_comments', owner, repo, pullNumber)
   allThreads.extend(result.reviewThreads)
   pageInfo = result.pageInfo
   
   # Fetch remaining pages if any
   while pageInfo.hasNextPage:
       result = mcp_github_pull_request_read(
           method='get_review_comments', 
           owner, repo, pullNumber,
           after=pageInfo.endCursor
       )
       allThreads.extend(result.reviewThreads)
       pageInfo = result.pageInfo
   
   # CRITICAL: Filter by review timestamp, not IsOutdated flag
   # IsOutdated only indicates line changes, not which review created the comment
   latestReviewTime = latestReview.submitted_at  # From step 1
   activeComments = [
       t for t in allThreads 
       if any(c.CreatedAt >= latestReviewTime for c in t.Comments.Nodes)
   ]
   ```
4. **Present to user:** 
   - Count total comments: `len(allThreads)`
   - Count outdated: `len([t for t in allThreads if t.IsOutdated])`
   - Count active: `len(activeComments)`
   - **ONLY present active comments** (IsOutdated=false) - these need action
   - Summarize the active comment issues
   - Ask user: "X active comments found (Y total, Z outdated). What would you like to do? (fix/merge/discuss)"

**Typical polling loop:**
- Wait 60 seconds between checks (Copilot reviews typically take 2-5 minutes)
- Check up to 10 times (10 minutes max)
- If still pending after 10 minutes, inform user and ask whether to continue waiting

**When addressing review comments:**
1. Make code fixes locally
2. `make sync && make test-quick` to verify
3. Commit and push fixes
4. Repeat the automated review workflow to verify fixes resolved comments

## Common Mock Patterns

### HTTP Client (Curl)
```php
$this->curlMock->expects($this->once())
    ->method('post')
    ->with($expectedUrl, $expectedBody);
$this->curlMock->method('getStatus')->willReturn(201);
$this->curlMock->method('getBody')->willReturn('{"result":"success"}');
```

### Database Operations
```php
$connectionMock = $this->createMock(\Magento\Framework\DB\Adapter\AdapterInterface::class);
$selectMock = $this->createMock(\Magento\Framework\DB\Select::class);

$this->resourceConnectionMock->method('getConnection')->willReturn($connectionMock);
$connectionMock->method('select')->willReturn($selectMock);
$selectMock->method('from')->willReturnSelf();
$selectMock->method('where')->willReturnSelf();
$connectionMock->method('fetchAll')->willReturn($expectedData);
```

### Chained Methods
```php
$selectMock->expects($this->once())
    ->method('from')
    ->with('table_name', ['column1', 'column2'])
    ->willReturnSelf();  // Allow method chaining
```

## File Structure
```
Coveo/CoveoConnector/
├── Test/
│   ├── Unit/
│   │   ├── Helper/DataTest.php
│   │   └── Model/
│   │       ├── CoveoStreamApiTest.php
│   │       └── ProductSyncTest.php
│   └── Integration/
│       ├── Model/SyncTableTest.php
│       └── Cron/ProcessChangelogTest.php
```

## Checklist Before Committing

- [ ] Read source code implementation in Docker
- [ ] Mock all constructor dependencies
- [ ] Test success, error, and exception scenarios
- [ ] Verify side effects (logging, emails)
- [ ] Use PHPUnit 9+ compatible assertions
- [ ] Run `make sync && make test-quick` - all tests pass
- [ ] Descriptive test method names
- [ ] Assertion count increased

## Complete Documentation

For comprehensive patterns, examples, troubleshooting, and GitHub MCP workflow:
📖 [magento_docker/magentointegration/.agent/workflows/test-development.md](../magento_docker/magentointegration/.agent/workflows/test-development.md)

---

**Quick Reference:** This file provides essential patterns for AI coding agents. For detailed examples, integration testing, troubleshooting, and complete workflows, see the full test-development.md documentation.
