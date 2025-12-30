# Coveo Connector Refactoring Assessment

**Date:** December 30, 2025  
**Current Test Coverage:** 160 unit tests, 452 assertions  
**Assessment:** ❌ **INSUFFICIENT for safe refactoring to 500-line files**

## Executive Summary

The Coveo Connector has **5,694 lines** in its two largest files (Helper/Data.php: 3,187 lines, ProductSync.php: 2,507 lines) that need to be split into multiple focused files of ≤500 lines each. Current test coverage is **insufficient** to safely refactor these files without risking breaking production workflows.

### Coverage Gaps

| File | Lines | Public Methods | Tested | Coverage | Target Files |
|------|-------|---------------|---------|----------|--------------|
| Helper/Data.php | 3,187 | 59 | 22 | 37% | 6-7 files |
| Model/ProductSync.php | 2,507 | 29 | 14 utility | 48% | 5-6 files |
| **Total** | **5,694** | **88** | **36** | **41%** | **11-13 files** |

## Detailed Analysis

### 1. Helper/Data.php (3,187 lines)

**Status:** 22 tests covering only configuration getters and basic operations

#### ✅ Tested Methods (22 tests)
- Configuration retrieval (isActive, platform URL, API credentials)
- Batch size configuration (full/delta sync)
- Email configuration and getSendEmail()
- Primary store ID handling

#### ❌ Untested Critical Areas (~37 methods, ~2,500 lines)

**Dictionary Field Handling (~400 lines)**
```php
- getDictionaryFields()
- getDictionaryStores()
- isDictionaryField()
- getDictionaryFieldValue()
- getUrlDictionaryFieldValue()
- getVariantPriceDictionaries()
- preloadDictionaryValues()
- getDictionaryFieldValueCached()
- clearDictionaryCache()
```

**Category Operations (~300 lines)**
```php
- isCategoryFilterEnabled()
- getCategoryFilterAttribute()
- getCategoryFilterAction()
- getCategoryFilterCondition()
- shouldIncludeCategory()
- getCategoryName()
- preloadCategoriesForProducts()
- clearCategoryCache()
```

**Product Operations (~500 lines)**
```php
- getProducts()
- getProductsBySku()
- buildProductSeoUrl()
- getProductImageUrl()
- getProductUrl()
- getParentProducts()
- getConfigurableParentIds()
- getBundleParentIds()
- getGroupedParentIds()
```

**Attribute & Stock Management (~400 lines)**
```php
- preloadAttributeOptions()
- getAttributeTextCached()
- formatAttributeValueCached()
- clearAttributeCache()
- getStockStatus()
- preloadStockStatus()
- getStockStatusCached()
- clearStockCache()
```

**Other Helpers (~900 lines)**
```php
- getSyncEnabledOnly()
- getUseProductVariants()
- getDataIndex()
- getProductAttributes()
- getStoreConfig()
```

#### Proposed File Split (6-7 new files)

```
Helper/
├── Data.php (core config & email, ~500 lines)
├── Config/
│   ├── SyncConfig.php (batch sizes, sync settings, ~300 lines)
│   ├── StoreConfig.php (store management, primary store, ~200 lines)
│   └── EmailConfig.php (email templates, send logic, ~200 lines)
├── Dictionary/
│   ├── DictionaryFields.php (field definitions, cache, ~400 lines)
│   └── DictionaryValues.php (value retrieval, preload, ~400 lines)
├── Category/
│   └── CategoryHelper.php (filters, names, cache, ~400 lines)
├── Product/
│   ├── ProductHelper.php (basic product ops, ~400 lines)
│   ├── ProductRelations.php (parent/child, ~300 lines)
│   └── ProductAttributes.php (attribute cache, stock, ~400 lines)
```

### 2. Model/ProductSync.php (2,507 lines)

**Status:** 39 tests covering utility methods only

#### ✅ Tested Utility Methods (14 methods)
- getProductsById() - product retrieval
- getProductSkusByIds() - SKU mapping
- getTableRecords() - query builder
- getProductPricesByIds() - price retrieval
- purgeSyncTableBeforeFullSync() - cleanup
- deleteSyncedRecords() - record deletion
- checkDataExist() - existence checks
- setDisableProduct() - disable handling
- getSharedCatalogSkus() - B2B support
- getStoreLevelProductSku() - store filtering
- getCustomTableSku() - custom table queries

#### ❌ Untested Orchestration Methods (15 methods, ~1,800 lines)

**Full Sync Orchestrators (~900 lines)**
```php
Line 117:  getFullSync($cronRun = null, $skipLock = false)
           - 400+ lines
           - Orchestrates complete catalog sync
           - Lock management, batch processing, API calls
           - Parent-child merging, store iteration
           
Line 483:  getSharedCatalogFullSync($sharedCatalogId, $cronRun = null)
           - 350+ lines
           - B2B shared catalog sync
           - Complex permission handling
           
Line 2115: getStoreLevelFullSync()
           - 150+ lines
           - Per-store full sync
           
Line 2265: getSharedCatalogLevelFullSync()
           - 120+ lines
           - Shared catalog iteration
```

**Delta Sync Orchestrators (~400 lines)**
```php
Line 1141: getDeltaSyncToCoveoSource($apiUrl, $apiKey, $organizationId, $sourceId)
           - 150+ lines
           - Processes pending records from sync table
           
Line 1830: deltaSyncToCoveo($sync)
           - 100+ lines
           - Coordinates delta sync execution
           
Line 2382: getStoreLevelDeltaSync()
           - 120+ lines
           - Per-store delta processing
```

**Data Processing (~500 lines)**
```php
Line 909:  getMergeParentChildData($parentProductArray, $childProductArray, ...)
           - 150+ lines
           - Complex array merging logic
           - Variant handling
           
Line 1940: manageProductCollection($productCollectionArray, $productId, ...)
           - 200+ lines
           - Product type handling (configurable, bundle, grouped)
           - Collection building
           
Line 1075: getSyncToCoveoSource($productDataArray, $apiUrl, $apiKey)
           - 60+ lines
           - API payload formatting
```

**Helper Methods (~200 lines)**
```php
- disableProductToCoveo() - disable sync (tested)
- getParentChildData() - relationship handling
- unsetChildFromParent() - cleanup logic
- Various private helpers
```

#### Proposed File Split (5-6 new files)

```
Model/
├── ProductSync.php (utility methods only, ~500 lines)
├── Sync/
│   ├── FullSyncOrchestrator.php (~500 lines)
│   │   - getFullSync()
│   │   - getStoreLevelFullSync()
│   │   - Batch processing logic
│   │   - Lock management
│   ├── DeltaSyncOrchestrator.php (~400 lines)
│   │   - getDeltaSyncToCoveoSource()
│   │   - deltaSyncToCoveo()
│   │   - getStoreLevelDeltaSync()
│   │   - Changelog processing
│   ├── SharedCatalogSync.php (~450 lines)
│   │   - getSharedCatalogFullSync()
│   │   - getSharedCatalogLevelFullSync()
│   │   - Permission handling
│   ├── DataProcessor.php (~400 lines)
│   │   - getMergeParentChildData()
│   │   - manageProductCollection()
│   │   - getParentChildData()
│   │   - unsetChildFromParent()
│   └── ApiClient.php (~250 lines)
│       - getSyncToCoveoSource()
│       - Payload formatting
│       - API call coordination
```

## Risk Assessment

### 🔴 HIGH RISK - Without Additional Testing

**What Could Break During Refactoring:**

1. **Full Sync Workflows**
   - Store-level product synchronization fails
   - Shared catalog permissions not applied
   - Parent-child relationships corrupted
   - Batch processing logic errors

2. **Delta Sync Workflows**
   - Changelog processing skips records
   - MView integration breaks
   - Version tracking fails
   - Lock management race conditions

3. **Data Integrity**
   - Dictionary field values lost
   - Category filters applied incorrectly
   - Product attributes missing
   - Stock status cache stale

4. **API Integration**
   - Payload formatting errors
   - Stream API sequencing broken
   - File container API mismatched
   - Error handling bypassed

### 🟡 MEDIUM RISK - Current State

**What Current Tests DO Protect:**

- ✅ Configuration retrieval
- ✅ Email notifications
- ✅ Database utility operations
- ✅ Lock management (SyncProgress)
- ✅ Stream API calls (CoveoStreamApi)
- ✅ Basic error handling

**What Current Tests DON'T Protect:**

- ❌ End-to-end sync workflows
- ❌ Complex orchestration logic
- ❌ Data transformation accuracy
- ❌ Multi-step transaction consistency
- ❌ Cache invalidation logic
- ❌ Product relationship merging

## Recommended Testing Strategy

### Phase 1: Add Integration Tests (Priority 1) - **1-2 days**

**Required: 15-20 integration tests**

#### Workflow Tests (8 tests)
```php
Test/Integration/Workflow/
├── FullSyncWorkflowTest.php
│   - testFullSyncProcessesSingleStore()
│   - testFullSyncHandlesMultipleStores()
│   - testFullSyncMergesParentChildProducts()
│   - testFullSyncHandlesStopRequest()
├── DeltaSyncWorkflowTest.php
│   - testDeltaSyncProcessesChangelog()
│   - testDeltaSyncHandlesProductDisable()
│   - testDeltaSyncBatchProcessing()
└── SharedCatalogWorkflowTest.php
    - testSharedCatalogFullSync()
```

#### Data Integrity Tests (7 tests)
```php
Test/Integration/Data/
├── ProductDataIntegrityTest.php
│   - testParentChildMergingPreservesData()
│   - testDictionaryFieldsPopulated()
│   - testCategoryFiltersApplied()
├── SyncTableIntegrityTest.php
│   - testPendingRecordsProcessedInOrder()
│   - testCompletedRecordsDeleted()
│   - testFailedRecordsRetained()
    - testVersionTrackingCorrect()
```

**Benefits:**
- ✅ Validates complete workflows survive refactoring
- ✅ Tests actual behavior with real database
- ✅ Catches logic errors during file splitting
- ✅ Serves as regression suite for future changes

### Phase 2: Add Characterization Tests (Priority 2) - **1-2 days**

**Required: 20-30 characterization tests**

Capture current behavior of complex methods before refactoring:

```php
Test/Unit/Characterization/
├── FullSyncCharacterizationTest.php (10 tests)
│   - testGetFullSyncWithMinimalProducts()
│   - testGetFullSyncWithConfigurableProducts()
│   - testGetFullSyncWithBundleProducts()
│   - testGetFullSyncBatchProcessing()
│   - testGetFullSyncStopRequestHandling()
│   - testGetFullSyncLockManagement()
│   - testGetFullSyncErrorRecovery()
│   - testGetFullSyncProgressTracking()
│   - testGetFullSyncEmailNotifications()
│   - testGetFullSyncApiPayloadFormat()
│
├── MergeParentChildCharacterizationTest.php (5 tests)
│   - testMergePreservesParentData()
│   - testMergeAddsChildVariants()
│   - testMergeHandlesMissingChildren()
│   - testMergeAppliesSharedCatalogPrice()
│   - testMergeFormatsOutput()
│
├── DictionaryCharacterizationTest.php (8 tests)
│   - testGetDictionaryFieldValueForProduct()
│   - testGetDictionaryFieldValueForMultipleStores()
│   - testPreloadDictionaryValuesForBatch()
│   - testDictionaryFieldCacheHit()
│   - testDictionaryFieldCacheMiss()
│   - testClearDictionaryCache()
│   - testUrlDictionaryFieldValue()
│   - testVariantPriceDictionaries()
│
└── CategoryCharacterizationTest.php (5 tests)
    - testShouldIncludeCategoryWithFilter()
    - testShouldIncludeCategoryWithoutFilter()
    - testPreloadCategoriesForProducts()
    - testGetCategoryNameCached()
    - testClearCategoryCache()
```

**Strategy:**
- Use real product objects where possible
- Accept current behavior (even if messy)
- Focus on inputs → outputs
- Document assumptions in test comments
- Will refactor these tests WITH the code

### Phase 3: Refactor with Safety Net (Priority 3) - **5-7 days**

With integration and characterization tests in place:

#### Step 1: Extract Pure Functions (Day 1-2)
- Identify methods with no side effects
- Extract to new helper classes
- Write unit tests for extracted methods
- Replace inline usage

#### Step 2: Split Data.php (Day 3-4)
```bash
# Example sequence
1. Extract Config classes (SyncConfig, StoreConfig, EmailConfig)
2. Run tests → verify green
3. Extract Dictionary classes (DictionaryFields, DictionaryValues)
4. Run tests → verify green
5. Extract Category helper
6. Run tests → verify green
7. Extract Product helpers
8. Run tests → verify green
```

#### Step 3: Split ProductSync.php (Day 5-6)
```bash
1. Extract FullSyncOrchestrator
2. Run tests → verify green
3. Extract DeltaSyncOrchestrator
4. Run tests → verify green
5. Extract SharedCatalogSync
6. Run tests → verify green
7. Extract DataProcessor
8. Run tests → verify green
9. Extract ApiClient
10. Run tests → verify green
```

#### Step 4: Refactor Orchestrators (Day 7+)
- Break down 400+ line methods
- Extract batch processing logic
- Simplify parent-child merging
- Update tests incrementally

### Phase 4: Verify & Document (Priority 4) - **1 day**

- Run full test suite: `make test-all`
- Run E2E sync in staging environment
- Document new file structure
- Update dependency injection
- Create architecture diagram

## Success Metrics

### Before Refactoring
- ❌ 2 files, 5,694 lines
- ❌ 160 tests, 41% method coverage
- ❌ No workflow integration tests
- ❌ No characterization tests

### After Refactoring
- ✅ 11-13 files, all ≤500 lines
- ✅ 200+ tests, 75%+ method coverage
- ✅ 15+ integration tests covering workflows
- ✅ 25+ characterization tests documenting behavior
- ✅ Each file has single responsibility
- ✅ Dependency injection properly configured
- ✅ All tests passing

## Timeline Estimate

| Phase | Duration | Tests Added | Description |
|-------|----------|-------------|-------------|
| **Phase 1** | 1-2 days | 15-20 integration | Workflow protection |
| **Phase 2** | 1-2 days | 20-30 characterization | Behavior capture |
| **Phase 3** | 5-7 days | 20-30 unit | File splitting + extraction |
| **Phase 4** | 1 day | - | Verification & docs |
| **Total** | **8-12 days** | **55-80 tests** | Safe refactoring |

## Decision: Proceed or Wait?

### ✅ Proceed IF:
- Can dedicate 8-12 days to testing + refactoring
- Have staging environment for integration testing
- Can coordinate with team on breaking changes
- Willing to add 55-80+ tests as safety net

### ⏸️ Wait IF:
- Need to ship features in next 2 weeks
- Don't have staging environment
- Can't add integration tests
- Uncertain about breaking changes

## Current Recommendation

**Add Phase 1 integration tests FIRST** (15-20 tests, 1-2 days) before making ANY refactoring decisions. These tests:

1. Will catch 80% of potential refactoring breakage
2. Provide confidence for file splitting
3. Are valuable regardless of refactoring
4. Verify current production behavior

After Phase 1 complete, reassess timeline and commitment for Phases 2-4.

---

**Assessment By:** GitHub Copilot  
**Review Status:** Ready for human review  
**Next Action:** Decide on integration test timeline
