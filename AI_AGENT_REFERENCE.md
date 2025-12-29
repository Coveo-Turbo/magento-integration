# AI Agent Quick Reference - Coveo Connector Testing

## Primary Commands (Copy-Paste Ready)

```bash
# Navigate to project
cd /Users/acherney2/repos/ps_totaltools/magento_docker/magentointegration

# Quick check (5 seconds) - Use after any code change
make test-quick

# Full automated suite (30 seconds) - Use before commits
make test-all

# End-to-end with Coveo API (90 seconds) - Use for PR validation
make test-e2e

# Verify environment before testing
make check-containers
```

---

## Decision Tree for AI Agents

```
After making changes to Coveo connector:
├─ Changed Helper/Data, Model logic, or utilities?
│  └─ Run: make test-quick (unit tests)
│
├─ Changed Observer, Cron, or database operations?
│  └─ Run: make test-integration
│
├─ Changed sync workflow or API integration?
│  └─ Run: make test-all && make test-e2e
│
└─ Ready to commit/PR?
   └─ Run: make ai-verify
```

---

## Interpreting Results

### ✅ Success Pattern
```
PHPUnit 9.5.x
...
OK (10 tests, 25 assertions)
✓ Tests completed
```
**Action:** Continue development or commit changes

### ❌ Failure Pattern
```
FAILURES!
Tests: 10, Assertions: 24, Failures: 1.

1) Coveo\CoveoConnector\Test\Unit\Helper\DataTest::testIsEnabled
Failed asserting that false is true
```
**Action:** 
1. Read failure message
2. Identify failing test and method
3. Fix code or update test
4. Run `make test-quick` again

### ⚠️ Container Error
```
Error: Cannot connect to the Docker daemon
```
**Action:**
```bash
# Check containers
docker ps | grep magento247

# If not running, start them
cd ~/Sites/magento247
docker-compose up -d
```

---

## Test File Locations

```
Unit Tests (mocked, fast):
  Coveo/CoveoConnector/Test/Unit/Helper/DataTest.php
  Coveo/CoveoConnector/Test/Unit/Model/ProductSyncTest.php
  Coveo/CoveoConnector/Test/Unit/Model/CoveoStreamApiTest.php

Integration Tests (real DB):
  Coveo/CoveoConnector/Test/Integration/Model/SyncTableTest.php
  Coveo/CoveoConnector/Test/Integration/Observer/ProductSaveObserverTest.php
  Coveo/CoveoConnector/Test/Integration/Cron/ProcessChangelogTest.php

E2E Test (live Coveo):
  tests/test_coveo_flow.sh
```

---

## Common Scenarios

### Scenario 1: Added new Helper method
```bash
# 1. Add test to Test/Unit/Helper/DataTest.php
# 2. Run quick verification
make test-quick
```

### Scenario 2: Modified Observer
```bash
# 1. Add/update Test/Integration/Observer/ProductSaveObserverTest.php
# 2. Run integration tests
make test-integration
```

### Scenario 3: Changed sync workflow
```bash
# 1. Run all automated tests
make test-all
# 2. Run E2E to verify Coveo API
make test-e2e
```

### Scenario 4: Human asks "are tests passing?"
```bash
make ai-verify
```

---

## Debugging Commands

```bash
# Check what tests exist
make debug-test-files

# Verify PHPUnit works
make debug-phpunit

# Test database connection
make debug-db-connection

# Clean up test data if tests leave artifacts
make clean-test-data
```

---

## Expected Test Counts

- **Unit Tests:** ~10 tests (fast, grows as you add tests)
- **Integration Tests:** ~15 tests (slower, database operations)
- **E2E Tests:** 1 comprehensive workflow test

---

## AI Agent Communication Template

**After running tests:**
```
Ran test suite: [unit/integration/all/e2e]
Results: ✅ X tests passed / ❌ X tests failed
Duration: ~X seconds
Status: [Ready to commit / Needs fixes / Investigating]
```

**Example:**
```
Ran test suite: all
Results: ✅ 25 tests passed
Duration: ~28 seconds
Status: Ready to commit - all automated tests passing
```

---

## Files in This Test Suite

```
magentointegration/
├── Makefile                    # Test runner (THIS IS YOUR MAIN TOOL)
├── TESTING.md                  # Detailed guide
├── AI_AGENT_REFERENCE.md      # This file
└── Coveo/CoveoConnector/
    └── Test/
        ├── Unit/
        │   ├── phpunit.xml
        │   ├── Helper/DataTest.php
        │   └── Model/
        │       ├── CoveoStreamApiTest.php
        │       └── ProductSyncTest.php
        └── Integration/
            ├── Model/SyncTableTest.php
            ├── Observer/ProductSaveObserverTest.php
            └── Cron/ProcessChangelogTest.php
```

---

## Remember

1. **Always run tests in Docker** - Commands in Makefile handle this
2. **Test after every change** - Use `make test-quick` 
3. **Full suite before commits** - Use `make test-all`
4. **E2E for PRs only** - Use `make test-e2e` (calls Coveo API)
5. **Check containers first** - Use `make check-containers`

---

## One-Liner for Humans

"Run `make test-quick` after changes, `make test-all` before commits, and `make test-e2e` for PR validation."
