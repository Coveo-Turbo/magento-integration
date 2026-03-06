# Magento 2.4.7 Coveo Extension - Refactoring Instructions

## Project Context
Refactoring the Coveo Connector Magento 2.4.7 extension. The goal is to improve code organization, reduce file sizes, and remove unused code while maintaining all existing functionality.

## Refactoring Goals

1. **Verify and remove unused code** - Only after human confirmation
2. **Reduce file size to ≤500 lines** - Unless there's a really good reason to exceed
3. **Separate logical functions into separate files** - Group related functionality

## Working Directory

**Important:** All operations should be run from the `magento_docker/magentointegration/` directory.

## Essential Commands

### Development Cycle
```bash
make sync && make test-quick      # Push changes + run unit tests (~7 sec)
make test-unit                    # Run all unit tests (~5 sec)
make test-integration             # Run integration tests (~10-30 sec)
make ai-verify                    # Full verification for AI agents
```

**Critical:** Always run `make sync` after editing any files to push changes to Docker container.

## Refactoring Principles

### 1. Test Before Refactoring
Before ANY code changes, run the full test suite:
```bash
make test-integration && make test-unit
```
Record the test counts. After refactoring, counts must remain the same or increase.

### 2. Identify Unused Code
Before suggesting removal of any code:

```bash
# Check if method is called anywhere EXTERNALLY (via dependency injection)
grep -r "methodName" Coveo/ --include="*.php" | grep -v "function methodName"

# CRITICAL: Also check for INTERNAL calls within the same class
# Methods may be called via $this->methodName() from other methods in the file
grep -n "methodName" Coveo/CoveoConnector/Helper/Data.php

# Check for interface implementations
grep -r "implements.*InterfaceName" Coveo/ --include="*.php"

# Check di.xml for dependency injection references
grep -r "methodName\|ClassName" Coveo/CoveoConnector/etc/*.xml
```

**Key Learning:** When removing methods from a large file like Data.php, check **both**:
1. **External callers:** `$this->dataHelper->methodName()` - other files calling via DI
2. **Internal callers:** `$this->methodName()` - methods within the same file

Missing internal callers caused runtime errors when `getParentProducts()` called removed
methods like `getStockStatusCached()` via `$this->`.

**NEVER** remove code without:
1. Showing grep results proving it's unused
2. Getting explicit human confirmation
3. Explaining the impact

### 3. File Size Target: 500 Lines Maximum

When a file exceeds 500 lines, analyze and propose a split:

```
Current: Helper/Data.php (3,187 lines)

Proposed split:
├── Helper/Data.php (~400 lines)           # Core config, basic getters
├── Helper/Config/SyncConfig.php (~300 lines)     # Sync-related configuration
├── Helper/Config/StoreConfig.php (~200 lines)    # Store management
├── Helper/Product/ProductHelper.php (~400 lines) # Product operations
├── Helper/Product/CategoryHelper.php (~300 lines)# Category operations
├── Helper/Cache/DictionaryCache.php (~400 lines) # Dictionary field caching
└── Helper/Cache/AttributeCache.php (~350 lines)  # Attribute caching
```

### 4. Separation of Concerns

Group methods by their logical function:

| Category | Move To | Example Methods |
|----------|---------|-----------------|
| Configuration | Config/*.php | isActive(), getBatchSize(), getPlatformUrl() |
| Product Operations | Product/*.php | getProducts(), buildProductUrl() |
| Category Operations | Category/*.php | shouldIncludeCategory(), getCategoryName() |
| Caching | Cache/*.php | getDictionaryFieldValueCached(), clearCache() |
| API Operations | Api/*.php | sendToApi(), getOpenStream() |
| Database Operations | Repository/*.php | fetchFromTable(), insertRecord() |

### 5. Maintain Backward Compatibility

When moving methods to new classes:

```php
// OLD: Helper/Data.php
class Data extends AbstractHelper {
    public function getDictionaryFields() {
        // Implementation
    }
}

// NEW: Helper/Data.php (keep facade for backward compatibility)
class Data extends AbstractHelper {
    protected $dictionaryCache;
    
    public function __construct(
        Context $context,
        DictionaryCache $dictionaryCache  // New dependency
    ) {
        $this->dictionaryCache = $dictionaryCache;
        parent::__construct($context);
    }
    
    /**
     * @deprecated Use DictionaryCache::getDictionaryFields() directly
     */
    public function getDictionaryFields() {
        return $this->dictionaryCache->getDictionaryFields();
    }
}

// NEW: Helper/Cache/DictionaryCache.php
class DictionaryCache {
    public function getDictionaryFields() {
        // Actual implementation moved here
    }
}
```

### 6. Update Dependency Injection

When creating new classes, update `etc/di.xml`:

```xml
<type name="Coveo\CoveoConnector\Helper\Data">
    <arguments>
        <argument name="dictionaryCache" xsi:type="object">Coveo\CoveoConnector\Helper\Cache\DictionaryCache</argument>
    </arguments>
</type>
```

## Refactoring Workflow

### Step 1: Analyze Current File
```bash
# Count lines
wc -l Coveo/CoveoConnector/Helper/Data.php

# List all public methods
grep 'public function' Coveo/CoveoConnector/Helper/Data.php

# Group methods by category (manually review output)
grep -n 'public function\|protected function\|private function' Coveo/CoveoConnector/Helper/Data.php
```

### Step 2: Propose Split Plan
Present a split plan to user with:
- Current file stats (lines, method count)
- Proposed new files with estimated line counts
- Method assignments for each new file
- Any methods that seem unused (with grep evidence)

### Step 3: Get Human Confirmation
**WAIT for explicit approval before:**
- Removing any code
- Creating new files
- Moving methods between files

### Step 4: Execute Refactoring
One file at a time:
1. Create new file with extracted methods
2. Update original file with deprecation notices and delegation
3. Update di.xml if needed
4. Run tests: `make sync && make test-integration`
5. Commit with clear message

### Step 5: Verify After Each Change
```bash
# After EVERY file change
make sync && make test-quick

# After completing a logical unit
make sync && make test-integration
```

## Git Workflow for Refactoring

### Branch Strategy
```bash
# Create refactor branch from release_2.4.7
git checkout release_2.4.7
git pull origin release_2.4.7
git checkout -b refactor/helper-data-split

# Commit frequently with descriptive messages
git add .
git commit -m "Extract DictionaryCache from Helper/Data

- Move getDictionaryFields, getDictionaryStores to DictionaryCache
- Add deprecation notices to original methods
- Update di.xml with new dependency
- All 57 integration tests passing"
```

### Commit Message Format
```
[Refactor] Extract <NewClass> from <OldClass>

- List methods moved
- Note any deprecations added
- Confirm test count unchanged
- Note line count reduction (e.g., 3187 → 2800)
```

## Copilot PR Review Workflow

When submitting refactoring PRs for review:

1. **Request review:** `mcp_github_request_copilot_review(owner, repo, pullNumber)`
2. **Poll for completion: ALWAYS WAIT AND NEVER POLL IMMEDIATELY** check every 120 seconds until Copilot not in requested_reviewers 
3. **Fetch comments with pagination:**
   ```
   # Get latest review timestamp
   reviews = mcp_github_pull_request_read(method='get_reviews', ...)
   latestReviewTime = reviews[0].submitted_at
   
   # Fetch ALL pages of comments
   allThreads = []
   result = mcp_github_pull_request_read(method='get_review_comments', ...)
   while result.pageInfo.hasNextPage:
       # Continue fetching with after=result.pageInfo.endCursor
   
   # Filter by timestamp (NOT IsOutdated flag)
   activeComments = [t for t in allThreads 
       if any(c.CreatedAt >= latestReviewTime for c in t.Comments.Nodes)]
   ```
4. **Present only active comments** from the latest review
5. **ALWAYS ASK FOR FEEDBACK** before proceeding:
   - Present each comment with file path, line number, and suggestion
   - Assess if the comment is valid, then summarize in a table format for easy review
   - Ask: "Would you like me to address these comments, skip any, or modify the approach?"
   - **DO NOT automatically fix comments** - wait for explicit user confirmation
   - User may want to discuss, disagree with, or prioritize certain feedback

6. **After implementing fixes:**
   - Run `make sync && make test-all` to verify changes
   - Commit and push fixes to PR branch
   - **Update refactor progress file** with:
     - New commit details
     - Review round number and comments addressed
     - Checklist updates
   - **REPEAT the review process** (go back to step 1)
   - **Continue iterating** until user explicitly says to stop

7. **Stop conditions:**
   - User says "stop", "done", "that's enough", or similar
   - No new comments from Copilot review
   - All comments are cosmetic/documentation only and user declines to fix

8. **After final approval/merge:**
   - Merge PR using **regular merge (NOT squash)** to preserve commit history
   - Delete the remote feature branch after merge

## Safety Checklist

Before removing ANY code:
- [ ] `grep -r` shows no usage outside the function definition
- [ ] No references in di.xml or other XML configs
- [ ] No interface contracts requiring the method
- [ ] Human has explicitly confirmed removal

Before creating a new file:
- [ ] Proposed file structure shown to user
- [ ] Estimated line counts provided
- [ ] User has approved the split

After each refactoring step:
- [ ] `make sync && make test-quick` passes
- [ ] No new PHP errors or warnings
- [ ] Test count unchanged or increased

Before completing refactor:
- [ ] All tests pass: `make test-integration && make test-unit`
- [ ] All files under 500 lines (or justified exceptions)
- [ ] Backward compatibility maintained via delegation
- [ ] di.xml updated for new dependencies

## Target Files for Refactoring

| File | Current Lines | Target | Priority |
|------|---------------|--------|----------|
| Helper/Data.php | 3,187 | 6-7 files ≤500 lines | HIGH |
| Model/ProductSync.php | 2,507 | 5-6 files ≤500 lines | HIGH |
| Model/CoveoStreamApi.php | ~800 | 2 files ≤500 lines | MEDIUM |

## Reference: Testing Instructions

For test development patterns, see:
📖 `.github/copilot-instructions-testing.md`

## File Sync: magento-integration ↔ mitre10

- **Source of truth:** `magento-integration/customers/mitre10/app/code/` (Git-tracked).
- **`mitre10/app/code/`** is the deployed Magento instance — NOT version-controlled.
- **Always edit in this repo first**, never only in `mitre10/`.
- Deploy to Docker via `scripts/deploy_to_docker_fpm.sh` (handles shared + customer overlay sync).
