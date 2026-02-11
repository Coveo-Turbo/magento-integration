# ProductSync.php Refactoring Progress

## Overview

Refactoring `Model/ProductSync.php` by extracting database operations into dedicated helper classes to improve separation of concerns and testability.

**Base Branch:** `release_2.4.7`

---

## Phase 1: Extract SyncTableHelper ✅ MERGED

**PR:** https://github.com/coveo/magentointegration/pull/40  
**Branch:** `refactor/productsync-extract-helpers`  
**File:** `Helper/Sync/SyncTableHelper.php`

### Methods Extracted (7 total)

| Method | Purpose | Lines |
|--------|---------|-------|
| `getTableRecords()` | Query sync table records with filters | ~40 |
| `purgeSyncTable()` | Delete all records from sync table | ~20 |
| `deleteSyncedRecords()` | Delete specific synced records | ~35 |
| `checkDataExist()` | Check if record exists in sync table | ~25 |
| `setDisableProduct()` | Mark product as disabled in sync table | ~85 |
| `getCustomTableSku()` | Get distinct SKUs from custom table | ~15 |

**Total:** ~220 lines

---

## Phase 2: Extract ProductLookupHelper ✅ MERGED

**PR:** https://github.com/coveo/magentointegration/pull/40  
**Branch:** `refactor/productsync-extract-helpers`  
**File:** `Helper/Product/ProductLookupHelper.php`

### Methods Extracted (5 total)

| Method | Purpose | Lines |
|--------|---------|-------|
| `getProductsById()` | Load product by ID | ~20 |
| `getProductSkusByIds()` | Get SKU mapping for product IDs | ~30 |
| `getProductPricesByIds()` | Get price mapping for product IDs | ~30 |
| `getStoreLevelProductSku()` | Get SKUs for specific store | ~25 |
| `getSharedCatalogSkus()` | Get SKUs from shared catalog (B2B) | ~35 |

**Total:** ~140 lines

---

## Phase 3: Extract ParentChildProcessor ✅ MERGED

**PR:** https://github.com/coveo/magentointegration/pull/41  
**Branch:** `refactor/productsync-phase3-parentchild`  
**File:** `Helper/Product/ParentChildProcessor.php`

### Methods Extracted (4 total)

| Method | Purpose | Lines |
|--------|---------|-------|
| `getParentChildData()` | Get parent-child relationship data | ~180 |
| `getMergeParentChildData()` | Merge parent-child data with product data | ~120 |
| `manageProductCollection()` | Manage product collection with parent-child relationships | ~250 |
| `unsetChildFromParent()` | Remove child references from parent products | ~80 |

**Total:** ~730 lines

### Copilot Review Rounds (PR #41)

**Round 1 (8 comments - all addressed)**
- ✅ Variable naming: PascalCase → camelCase (`$Type` → `$type`, `$ParentId` → `$parentId`, etc.)
- ✅ Removed redundant `$_JSON_STRING` assignments
- ✅ Updated copyright year to 2025

**Round 2 (3 comments - 2 addressed, 1 false positive)**
- ✅ Fixed PHPDoc return type documentation (`array|null`)
- ✅ Removed redundant assignment in getMergeParentChildData
- ⏭️ False positive about line 521 (already correct)

**Round 3 (3 comments - all addressed)**
- ✅ Changed return from empty array to null on error for consistency
- ✅ Fixed spelling: "Asses" → "Assess" in copilot-instructions.md
- ✅ Added period at end of PHPDoc description

---

## Phase 4: Extract SharedCatalogProcessor ✅ MERGED

**PR:** https://github.com/coveo/magentointegration/pull/42  
**Branch:** `refactor/productsync-phase4-sharedcatalog`  
**File:** `Helper/Product/SharedCatalogProcessor.php`

### Methods Extracted (4 total)

| Method | Purpose | Lines |
|--------|---------|-------|
| `getSharedCatalog()` | Get single shared catalog by ID | ~25 |
| `getAllSharedCatalog()` | Get all shared catalogs | ~40 |
| `getSharedCatalogSkus()` | Get SKUs from shared catalog table (B2B) | ~50 |
| `isSharedCatalogAvailable()` | Check if shared catalog table exists (CE fallback) | ~20 |

**Total:** ~189 lines

---

## Phase 5: Extract CoveoSyncUploader ✅ MERGED

**PR:** https://github.com/coveo/magentointegration/pull/43  
**Branch:** `refactor/productsync-phase5-coveouploader`  
**File:** `Helper/Sync/CoveoSyncUploader.php`

### Methods Extracted (3 total)

| Method | Purpose | Lines |
|--------|---------|-------|
| `uploadToStream()` | Upload product data to Coveo Stream API | ~60 |
| `deltaSyncToFileContainer()` | Delta sync using File Container API | ~180 |
| `deleteProductsViaFileContainer()` | Delete products using File Container API | ~120 |

**Total:** ~367 lines

---

## Phase 6: Method Renaming & Internal Cleanup ✅ COMPLETED

**Branch:** `refactor/productsync-renaming-cleanup` (Pushed directly)

Renamed core sync methods to better reflect their responsibilities (Staging vs Execution) and cleaned up internal call chains.

### Methods Renamed (7 total)

| Old Method | New Method | Purpose |
|------------|------------|---------|
| `getFullSync()` | `stageFullSyncData()` | Prepare data in sync table |
| `getStoreLevelFullSync()` | `runStoreLevelFullSync()` | Execute full sync (stage + upload) |
| `getSharedCatalogFullSync()` | `stageSharedCatalogFullSyncData()` | Prepare shared catalog data |
| `getSharedCatalogLevelFullSync()` | `runSharedCatalogFullSync()` | Execute shared catalog full sync |
| `deltaSyncToCoveo()` | `runDeltaSync()` | Orchestrate delta sync (U/D) |
| `getStoreLevelDeltaSync()` | `runStoreLevelDeltaSync()` | Execute store-level delta sync |
| `getSharedcatalogLevelDeltaSync()` | `runSharedCatalogDeltaSync()` | Execute shared catalog delta sync |

### Internal Cleanup

- Replaced internal calls to deprecated delegating methods (`getSyncToCoveoSource`, `getDeltaSyncToCoveoSource`, `disableProductToCoveo`) with direct calls to `CoveoSyncUploader` helper.
- Replaced internal calls to `getSharedCatalog` with direct calls to `SharedCatalogProcessor`.
- Updated all call sites in Cron jobs, CLI commands, and Controllers.
- Updated `README.md` programmatic examples.

### Test Updates

- Added unit tests for all new `run*` methods in `ProductSyncTest.php`.
- Verified all 325 tests (267 Unit, 58 Integration) pass.

---

## Summary of Changes

- **Total Lines Extracted:** ~1,500+
- **Total Methods Extracted:** 22
- **Total Methods Renamed:** 7
- **Files Created:** 5 Helpers
- **Files Modified:** 20+ (Cron, CLI, Controllers, Tests, README)

Refactoring complete. `ProductSync.php` is now a clean orchestrator with clear method names and separated concerns.

---

## Phase 7: Final Cleanup & Stream/Retry Extraction ✅ MERGED

**PR:** https://github.com/coveo/magentointegration/pull/46  
**Branch:** `refactor/productsync-phase7-cleanup`

### Phase 7a: Extract RetryHelper

**File:** `Helper/Sync/RetryHelper.php`

| Method | Purpose | Lines |
|--------|---------|-------|
| `handleBurstLimit()` | Extract wait time from rate limit messages | ~15 |
| `calculateDelay()` | Calculate exponential backoff with jitter | ~20 |

**Total:** ~120 lines

**Constants:**
- `DEFAULT_MAX_RETRIES = 5`
- `DEFAULT_BASE_DELAY = 2`
- `MAX_DELAY_CAP = 120`
- `MAX_JITTER_PERCENT = 25`

### Phase 7b: Extract StreamProcessor

**File:** `Helper/Sync/StreamProcessor.php`

| Method | Purpose | Lines |
|--------|---------|-------|
| `processPendingRecordsViaStream()` | Process pending records using stream API | ~140 |
| `getUploadUriWithRetry()` | Get upload URI with retry logic | ~60 |
| `calculateTotalBatches()` | Calculate total batches from record count | ~10 |
| `processBatchFromTable()` | Process a batch of records from sync table | ~80 |

**Total:** ~410 lines

### Phase 7c: Simplify ProductSync Methods

**Changes:**
- Replaced ~60 lines of inline retry logic in `stageFullSyncData()` with `StreamProcessor::getUploadUriWithRetry()`
- Replaced ~40 lines of stream processing loop in `runStoreLevelFullSync()` with `StreamProcessor::processPendingRecordsViaStream()`
- Added `StreamProcessor` dependency injection to constructor

### Phase 7d: Final Cleanup

- Fixed typo: "SSee" → "See" in file header
- Updated copyright year: 2022 → 2025

### Unit Tests Added

**RetryHelperTest.php (6 tests):**
- `calculateDelayReturnsExponentialBackoff`
- `calculateDelayRespectsMaxCap`
- `burstLimitPatternMatching`
- `handleBurstLimitReturnsWaitTimeOnMatch`
- `handleBurstLimitReturnsNullForNoMatch`
- `constantsAreCorrectlyDefined`

**StreamProcessorTest.php (9 tests):****
- `calculateTotalBatchesReturnsCorrectValue`
- `calculateTotalBatchesHandlesZeroBatchSize`
- `processPendingRecordsViaStreamReturnsTrueForEmptyRecords`
- `processPendingRecordsViaStreamReturnsFalseOnOpenStreamFailure`
- `processBatchLogsErrorWhenUploadUriFails`
- `getUploadUriWithRetryReturnsFirstBatchUri`
- `getUploadUriWithRetryGetsChunkForSubsequentBatches`
- `getUploadUriWithRetryHandlesBurstLimit`
- `getUploadUriWithRetryReturnsNullAfterMaxRetries`

---

## Next Steps

- [x] Phase 1: Extract SyncTableHelper ✅
- [x] Phase 2: Extract ProductLookupHelper ✅
- [x] Phase 3: Extract ParentChildProcessor ✅
- [x] Phase 4: Extract SharedCatalogProcessor ✅
- [x] Phase 5: Extract CoveoSyncUploader ✅
- [x] Phase 6: Method Renaming & Cleanup ✅
- [x] Phase 7: Final Cleanup & Stream/Retry Extraction ✅
- [x] Final Review & PR Created ([#46](https://github.com/coveo/magentointegration/pull/46)) ✅
- [ ] Merge to `release_2.4.7`
- [x] Phase 8: Split ProductSync into Store/SharedCatalog classes ✅

---

## Phase 8: Split ProductSync into Store/SharedCatalog classes ✅ COMPLETED

**Status:** ✅ COMPLETED  
**Branch:** `refactor/productsync-phase8-split`  
**Objective:** Separate store-level and shared catalog sync into dedicated classes

### Motivation

`ProductSync.php` currently handles two distinct concerns:
1. **Store-level sync** - Community Edition compatible, uses dictionary fields
2. **Shared catalog sync** - B2B Commerce only, per-catalog API credentials

Splitting improves:
- **Single Responsibility** - Each class has one clear purpose
- **B2B Isolation** - Shared catalog code only loads in B2B environments
- **Testability** - Smaller classes are easier to unit test
- **Dependency Count** - Each class only needs relevant dependencies

### Proposed Structure

```
Model/
├── Sync/
│   ├── AbstractProductSync.php        # Shared logic (lock handling, API config)
│   ├── StoreLevelProductSync.php      # Community Edition compatible
│   └── SharedCatalogProductSync.php   # B2B Commerce extension
```

### Class Responsibilities

**AbstractProductSync.php (Base Class/Trait)**
- Lock acquisition/release pattern
- Common API configuration retrieval
- Email notification helpers
- Shared dependencies (ConfigHelper, CoveoLogger, SyncProgress, etc.)

**StoreLevelProductSync.php**
- `stageFullSyncData()` - Stage products for full sync
- `runStoreLevelFullSync()` - Execute full sync
- `runStoreLevelDeltaSync()` - Execute delta sync
- `runDeltaSync()` - Orchestrate updates/deletes

**SharedCatalogProductSync.php**
- `stageSharedCatalogFullSyncData()` - Stage shared catalog products
- `runSharedCatalogFullSync()` - Execute shared catalog full sync
- `runSharedCatalogDeltaSync()` - Execute shared catalog delta sync
- Only loaded in B2B Commerce environments

### Acceptance Criteria

- [x] Create `AbstractProductSync.php` with shared logic
- [x] Create `StoreLevelProductSync.php` with store sync methods
- [x] Create `SharedCatalogProductSync.php` with B2B sync methods
- [x] Delete `ProductSync.php` after migration complete
- [x] Update DI configuration (via constructor injection) for new classes
- [x] Update Cron jobs to use appropriate sync class
- [x] Update CLI commands to use appropriate sync class
- [x] Update Controllers to use appropriate sync class
- [x] Update/remove unit tests for new classes
- [x] Verify all tests pass (301 tests - 4 removed with deleted ProductSyncTest.php)

### Files Created

| File | Lines | Purpose |
|------|-------|---------|
| `Model/Sync/AbstractProductSync.php` | ~145 | Base class with shared dependencies and helpers |
| `Model/Sync/StoreLevelProductSync.php` | ~520 | CE-compatible store-level sync |
| `Model/Sync/SharedCatalogProductSync.php` | ~420 | B2B Commerce shared catalog sync |

### Files Updated (19 total)

**Cron Jobs (7 files):**
- `StoreLevelFullSync.php` → Uses `StoreLevelProductSync`
- `StoreLevelDeltaSync.php` → Uses `StoreLevelProductSync`
- `ProductDataSync.php` → Uses `StoreLevelProductSync`
- `ProductDisableSync.php` → Uses `StoreLevelProductSync`
- `SharedcatalogLevelFullSync.php` → Uses `SharedCatalogProductSync`
- `SharedcatalogLevelDeltaSync.php` → Uses `SharedCatalogProductSync`
- `ProcessChangelog.php` → Removed unused ProductSync dependency

**Console Commands (3 files):**
- `FullSyncCommand.php` → Uses `StoreLevelProductSync`
- `DeltaSyncCommand.php` → Uses `StoreLevelProductSync`
- `ProcessChangelogCommand.php` → Uses `StoreLevelProductSync`

**Controllers (2 files):**
- `Controller/Adminhtml/Fullsync/Index.php` → Uses `StoreLevelProductSync`
- `Controller/Adminhtml/Fullsync/SharedCatalog.php` → Uses `SharedCatalogProductSync`

**Observers (3 files - removed unused ProductSync dependency):**
- `CatalogProductSaveAfterObserver.php`
- `CatalogProductAttributeUpdateObserver.php`
- `CatalogProductDeleteAfterObserver.php`

**Other (2 files - removed unused ProductSync dependency):**
- `Model/Indexer/Product.php`
- `Block/Adminhtml/SharedCatalog/Edit/FullSyncButton.php`

**Tests (4 files):**
- `ProcessChangelogTest.php` - Removed ProductSync mock
- `Model/Indexer/ProductTest.php` - Removed ProductSync mock
- `EdgeCaseCharacterizationTest.php` - Uses StoreLevelProductSync
- `ProductSyncCharacterizationTest.php` - Uses StoreLevelProductSync

### Files Deleted

- `Model/ProductSync.php` (1,131 lines)
- `Test/Unit/Model/ProductSyncTest.php` (269 lines - tested deleted class)

### Test Results

| Test Type | Before | After | Change |
|-----------|--------|-------|--------|
| Unit Tests | 247 | 243 | -4 (deleted ProductSyncTest.php) |
| Integration Tests | 58 | 58 | 0 |
| **Total** | **305** | **301** | **-4** |

All 301 tests pass with 692 assertions.

---

## File Sizes

| File | Before | After Phase 6 | After Phase 7 | After Phase 8 |
|------|--------|---------------|---------------|---------------|
| ProductSync.php | 2,507 lines | 1,546 lines | 1,160 lines | **DELETED** |
| SyncTableHelper.php | N/A | ~395 lines | ~395 lines | ~395 lines |
| ProductLookupHelper.php | N/A | ~210 lines | ~210 lines | ~210 lines |
| ParentChildProcessor.php | N/A | ~730 lines | ~730 lines | ~730 lines |
| SharedCatalogProcessor.php | N/A | ~189 lines | ~189 lines | ~189 lines |
| CoveoSyncUploader.php | N/A | ~367 lines | ~367 lines | ~367 lines |
| RetryHelper.php | N/A | N/A | ~170 lines | ~170 lines |
| StreamProcessor.php | N/A | N/A | ~380 lines | ~380 lines |
| AbstractProductSync.php | N/A | N/A | N/A | ~145 lines |
| StoreLevelProductSync.php | N/A | N/A | N/A | ~520 lines |
| SharedCatalogProductSync.php | N/A | N/A | N/A | ~465 lines |

**Net reduction:** ProductSync.php (1,131 lines) → 3 focused classes (~1,130 lines total)

## Test Summary

| Test Type | Count | Assertions |
|-----------|-------|------------|
| Unit Tests | 243 | 571 |
| Integration Tests | 58 | 121 |
| **Total** | **301** | **692** |
