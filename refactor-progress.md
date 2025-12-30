# Data.php Refactoring Progress

## Overview

This document tracks the refactoring effort to reduce the size and complexity of `Coveo/CoveoConnector/Helper/Data.php` by extracting functionality into dedicated helper classes.

**Branch:** `refactor/remove-unused-methods`

**Goal:** Reduce Data.php from 1831 lines to ~1200 lines by:
1. Extracting cohesive functionality into dedicated helper classes
2. Migrating callers to use helpers directly
3. Removing delegation wrapper methods from Data.php

---

## Progress Summary

| Metric | Before (Phase 1) | After Phase 4b | After Phase 5 | After Phase 6 | Change |
|--------|------------------|----------------|---------------|---------------|--------|
| Data.php Lines | 1831 | 1307 | 1182 | 1182 | -649 (-35%) |
| Helper Classes | 0 | 10 | 10 | 10 | +10 |
| Constants Interface | 0 | 0 | 1 (173 lines) | 1 (173 lines) | +1 |
| Helpers Injected in Data.php | 10 | 5 | 5 | 5 | -5 |
| Unit Tests | 160 | 157 | 157 | 157 | -3 (removed obsolete) |
| Test Assertions | 446 | 446 | 446 | 446 | 0 |

**Current State (Commit 498ae7b):** Data.php: 1182 lines
- Phase 4b: Removed 8 unused helpers, added back 3 needed helpers → 1307 lines  
- Phase 5: Constants extraction - moved 120 constants to Api/Constants.php → 1182 lines (-125)
- Phase 6: Config method migration - callers now use ConfigHelper directly (no line reduction in Data.php yet)
- **Total reduction:** 649 lines (35% smaller than original 1831 lines)

---

## Key Learnings

### Internal vs External Method Calls

When removing methods from Data.php, check **both**:

1. **External callers:** `$this->dataHelper->methodName()` - found via grep across codebase
2. **Internal callers:** `$this->methodName()` - called within Data.php itself

The initial refactoring only grepped for `dataHelper->methodName` patterns, missing that
`getParentProducts()` internally calls methods like `getStockStatusCached()`,
`getAttributeTextCached()`, and `formatAttributeValueCached()` via `$this->`.

**Solution:** Before removing a method, run:
```bash
grep -n "methodName" Helper/Data.php
```
to catch internal usages, not just:
```bash
grep -rn "dataHelper->methodName" .
```

---

## Phase 1: Create Helper Classes

**Commit:** `c08fb58` - Add extracted helper classes for Data.php refactoring

Created initial helper classes with extracted functionality:

### Helper Classes Created

| Helper | Path | Responsibility |
|--------|------|----------------|
| ConfigHelper | `Helper/Config/ConfigHelper.php` | Configuration value access (API keys, URLs, etc.) |
| StoreHelper | `Helper/Config/StoreHelper.php` | Store-related operations |
| CategoryFilterHelper | `Helper/Category/CategoryFilterHelper.php` | Category filtering logic |
| DictionaryHelper | `Helper/Dictionary/DictionaryHelper.php` | Dictionary field handling and caching |

---

## Phase 2: Create Additional Helper Classes

**Commits:** 
- `742ad25` - Add StockHelper, AttributeCacheHelper, and CategoryCacheHelper
- `687322a` - Add Product helpers: ParentProductHelper, ProductUrlHelper, ProductCollectionHelper

### Additional Helpers Created

| Helper | Path | Responsibility |
|--------|------|----------------|
| StockHelper | `Helper/Stock/StockHelper.php` | Stock status operations and caching |
| AttributeCacheHelper | `Helper/Attribute/AttributeCacheHelper.php` | Attribute option caching |
| CategoryCacheHelper | `Helper/Category/CategoryCacheHelper.php` | Category name/URL caching |
| ParentProductHelper | `Helper/Product/ParentProductHelper.php` | Parent product ID lookups |
| ProductUrlHelper | `Helper/Product/ProductUrlHelper.php` | Product URL/image URL generation |
| ProductCollectionHelper | `Helper/Product/ProductCollectionHelper.php` | Product collection building |

---

## Phase 3: Inject Helpers into Data.php

**Commits:**
- `7aaa8e3` - Phase 3: Add helper dependency injection to Data.php
- `02496eb` - Phase 3b: Replace method implementations with delegation calls
- `26ffc48` - Phase 3b: Add delegation for config accessor methods

### Changes Made

1. Added helper imports to Data.php
2. Added helper properties with nullable types
3. Updated constructor to accept optional helper parameters
4. Replaced method implementations with delegation to helpers
5. Maintained backward compatibility via fallback logic

### Methods Converted to Delegation

- `getDebugMode()` → ProductCollectionHelper
- `getTestProductLimit()` → ProductCollectionHelper
- `getSyncEnabledOnly()` → ProductCollectionHelper
- `getDictionaryFields()` → DictionaryHelper
- `getDictionaryStores()` → DictionaryHelper
- `isDictionaryField()` → DictionaryHelper
- `getDictionaryFieldValue()` → DictionaryHelper
- `getUrlDictionaryFieldValue()` → DictionaryHelper
- `getVariantPriceDictionaries()` → DictionaryHelper
- `preloadDictionaryValues()` → DictionaryHelper
- `getDictionaryFieldValueCached()` → DictionaryHelper
- `clearDictionaryCache()` → DictionaryHelper
- Category filter methods → CategoryFilterHelper
- Stock methods → StockHelper
- Attribute cache methods → AttributeCacheHelper
- Parent ID methods → ParentProductHelper

---

## Phase 4: Direct Helper Injection in Callers

**Commit:** `eeabc05` - Phase 4: Direct helper injection - bypass Data.php delegation

### Files Modified

| File | Helpers Injected | Calls Migrated |
|------|------------------|----------------|
| `Model/ProductSync.php` | 6 helpers | 23 calls |
| `Model/Indexer/Product.php` | 4 helpers | 6 calls |
| `Model/CoveoStreamApi.php` | 1 helper | 15 calls |
| `Observer/CatalogProductAttributeUpdateObserver.php` | 1 helper | 1 call |
| `Observer/CatalogProductSaveAfterObserver.php` | 1 helper | 2 calls |

### Test Files Updated

- `Test/Unit/Model/ProductSyncTest.php` - Added 6 helper mocks
- `Test/Unit/Model/Indexer/ProductTest.php` - Added productCollectionHelperMock
- `Test/Unit/Model/CoveoStreamApiTest.php` - Added productCollectionHelperMock

---

## Phase 4b: Remove Delegation Wrappers from Data.php

**Commits:**
- `0c8b352` - Phase 4b: Begin removing delegation wrappers from Data.php
- `d861e34` - Phase 4b: Remove more delegation wrappers from Data.php
- `ed90cd9` - Phase 4b: Remove category filter and parent ID delegation methods

### Methods Removed (25+ total)

#### ProductCollection Methods (5)
- `getProducts()` - delegated to ProductCollectionHelper
- `getProductsBySku()` - delegated to ProductCollectionHelper
- `getDebugMode()` - delegated to ProductCollectionHelper
- `getTestProductLimit()` - delegated to ProductCollectionHelper
- `getSyncEnabledOnly()` - delegated to ProductCollectionHelper

#### Dictionary Methods (7)
- `getDictionaryFields()` - delegated to DictionaryHelper
- `getDictionaryStores()` - delegated to DictionaryHelper
- `isDictionaryField()` - delegated to DictionaryHelper
- `getDictionaryFieldValue()` - delegated to DictionaryHelper
- `getUrlDictionaryFieldValue()` - delegated to DictionaryHelper
- `getVariantPriceDictionaries()` - delegated to DictionaryHelper
- `preloadDictionaryValues()` - delegated to DictionaryHelper
- `getDictionaryFieldValueCached()` - delegated to DictionaryHelper
- `clearDictionaryCache()` - delegated to DictionaryHelper

#### Stock Methods (4)
- `getStockStatus()` - delegated to StockHelper
- `getStockStatusCached()` - delegated to StockHelper
- `preloadStockStatus()` - delegated to StockHelper
- `clearStockCache()` - delegated to StockHelper

#### Category Methods (3)
- `preloadCategoriesForProducts()` - delegated to CategoryCacheHelper
- `clearCategoryCache()` - delegated to CategoryCacheHelper

#### Attribute Methods (4)
- `preloadAttributeOptions()` - delegated to AttributeCacheHelper
- `getAttributeTextCached()` - delegated to AttributeCacheHelper
- `formatAttributeValueCached()` - delegated to AttributeCacheHelper
- `clearAttributeCache()` - delegated to AttributeCacheHelper

#### Category Filter Methods (5)
- `isCategoryFilterEnabled()` - delegated to CategoryFilterHelper
- `getCategoryFilterAttribute()` - delegated to CategoryFilterHelper
- `getCategoryFilterAction()` - delegated to CategoryFilterHelper
- `getCategoryFilterCondition()` - delegated to CategoryFilterHelper
- `shouldIncludeCategory()` - delegated to CategoryFilterHelper

#### Parent Product Methods (3)
- `getConfigurableParentIds()` - delegated to ParentProductHelper
- `getBundleParentIds()` - delegated to ParentProductHelper
- `getGroupedParentIds()` - delegated to ParentProductHelper

### Line Count Reduction

| Commit | Lines | Change |
|--------|-------|--------|
| Start of Phase 4b | 1831 | - |
| After commit 1 | 1724 | -107 |
| After commit 2 | 1370 | -354 |
| After commit 3 | 1237 | -133 |
| After commit 4 (cleanup) | 1163 | -74 |
| **Total** | **1163** | **-668 (-36%)** |

---

## Current State

### Data.php Methods Remaining

#### Config Getters (Still Called Externally)
- `isActive()`
- `getApiKey()`
- `getOrganizationId()`
- `getSourceId()`
- `getCategoryApiUrl()`
- `getPrimaryStoreId()`
- `getDataIndex()`
- `getFullSyncStoreLevelBatch()`
- `getDeltaSyncStoreLevelBatch()`
- `getProductAttributes()`
- `getUseProductVariants()`

#### Core Business Methods
- `getSendEmail()` - Called 51 times externally
- `getParentProducts()` - Core product transformation logic

#### Internal Helpers (Called by getParentProducts)
- `getCategoryName()` - marked @deprecated
- `getCategoryNameFromCache()` - marked @deprecated
- `getProductUrl()` - marked @deprecated
- `getProductImageUrl()` - marked @deprecated
- `buildProductSeoUrl()` - marked @deprecated

---

## Helper Class Directory Structure

```
Coveo/CoveoConnector/Helper/
├── Data.php (1237 lines - main helper)
├── Config/
│   ├── ConfigHelper.php
│   └── StoreHelper.php
├── Category/
│   ├── CategoryCacheHelper.php
│   └── CategoryFilterHelper.php
├── Dictionary/
│   └── DictionaryHelper.php
├── Stock/
│   └── StockHelper.php
├── Attribute/
│   └── AttributeCacheHelper.php
└── Product/
    ├── ParentProductHelper.php
    ├── ProductCollectionHelper.php
    └── ProductUrlHelper.php
```

---

## Test Status

All 157 unit tests passing with 446 assertions.

### Tests Removed (Obsolete)
- `testGetDebugModeReturnsTrue` - Method removed from Data.php
- `testGetDebugModeReturnsFalse` - Method removed from Data.php
- `testGetTestProductLimit` - Method removed from Data.php

---

## Next Steps (Optional)

### Potential Further Improvements

1. **Remove unused helper properties from Data.php**
   - configHelper, storeHelper, dictionaryHelper, stockHelper, attributeCacheHelper, parentProductHelper, categoryFilterHelper
   - These are assigned in constructor but never used after delegation method removal

2. **Remove unused cache properties from Data.php**
   - `$categoryCache`, `$categoryCacheLoaded`, `$categoryCacheStoreId`
   - `$attributeOptionsCache`, `$attributeMetadataCache`, `$attributeCacheLoaded`
   - `$stockStatusCache`, `$stockCacheLoaded`
   - `$dictionaryCache`, `$dictionaryCacheLoaded`

3. **Extract getParentProducts() to ParentProductHelper**
   - This would allow removing the remaining deprecated internal methods
   - Requires updating ProductSync.php to use helper directly

4. **Extract getSendEmail() to a dedicated EmailHelper**
   - High-impact change (51 external callers)
   - Would significantly reduce Data.php further

---

## Commit History

```
ed90cd9 Phase 4b: Remove category filter and parent ID delegation methods
d861e34 Phase 4b: Remove more delegation wrappers from Data.php
0c8b352 Phase 4b: Begin removing delegation wrappers from Data.php
eeabc05 Phase 4: Direct helper injection - bypass Data.php delegation
26ffc48 Phase 3b: Add delegation for config accessor methods
02496eb Phase 3b: Replace method implementations with delegation calls
7aaa8e3 Phase 3: Add helper dependency injection to Data.php
687322a Add Product helpers: ParentProductHelper, ProductUrlHelper, ProductCollectionHelper
742ad25 Add StockHelper, AttributeCacheHelper, and CategoryCacheHelper
c08fb58 Add extracted helper classes for Data.php refactoring
```

---

## Phase 4b Continued: Remove Unused Helper Dependencies

**Commit:** `d0e8648` - Phase 4b: Remove unused helper imports, properties, and constructor params

### Removed 8 Unused Helpers

After removing delegation methods, 8 helper dependencies were no longer used:

| Helper | Status |
|--------|--------|
| ConfigHelper | REMOVED - never used after delegation removal |
| StoreHelper | REMOVED - never used after delegation removal |
| CategoryFilterHelper | REMOVED - never used after delegation removal |
| DictionaryHelper | REMOVED - never used after delegation removal |
| StockHelper | REMOVED - never used after delegation removal |
| AttributeCacheHelper | REMOVED - never used after delegation removal |
| ParentProductHelper | REMOVED - never used after delegation removal |
| ProductCollectionHelper | REMOVED - never used after delegation removal |
| **CategoryCacheHelper** | KEPT - still used for getCategoryName delegation |
| **ProductUrlHelper** | KEPT - still used for URL/image methods |

### What Was Removed Per Helper

For each unused helper:
- `use` import statement
- `@var` property declaration
- `@param` docblock entry
- Constructor parameter
- Constructor assignment

**Lines removed:** 74 (from 1237 to 1163)

---

## Phase 5: Extract Constants to Interface

**Commit:** `7a4b1ce` - Extract 120 constants to Api/Constants interface

### Motivation

Data.php contained 120 constant declarations taking up 125 lines. These constants are used throughout the codebase but don't need to be declared in Data.php.

### Implementation

1. **Created `Api/Constants.php` interface** with all 120 constants organized by category:
   - Configuration paths (XML_PATH_*)
   - Database field names (ENTITY_ID, PRODUCT_ID, etc.)
   - Coveo field names (EC_*, DOCUMENTID, PERMANENTID, etc.)
   - Object types (PRODUCT, VARIANT)
   - Magento attributes (NAME, SKU, DESCRIPTION, etc.)
   - Sync status values (PENDING, COMPLETED)
   - Operations (ADDORUPDATE, DELETE)
   - Table names (COVEO_RECORD_TABLE, etc.)
   - Category fields (CAT_CATEGORY_LEVEL_*)
   - Technical limits (MAX_JSON_PAYLOAD_SIZE_IN_MB, MAX_CATEGORY_DEPTH)

2. **Updated Data.php** to implement Constants interface:
   ```php
   class Data extends AbstractHelper implements Constants
   ```

3. **Removed all constant declarations** from Data.php (lines 54-178)

### Benefits

- **Reusability:** Other classes can now implement Constants interface
- **Organization:** Constants grouped logically with documentation
- **Maintainability:** Single source of truth for constants
- **Backward Compatibility:** `Data::CONSTANT_NAME` still works via interface implementation

### Results

- Data.php: 1307 → 1182 lines (-125 lines, 9.6% reduction)
- Created Api/Constants.php: 173 lines
- All 157 unit tests pass
- Zero breaking changes

---

## Phase 6: Migrate Config Method Callers to ConfigHelper

**Commit:** `498ae7b` - Phase 6: Migrate config method callers to ConfigHelper

### Motivation

Data.php still contains 17 config getter methods that duplicate functionality already available in ConfigHelper. These were never migrated when ConfigHelper was created. All production callers now use ConfigHelper directly, enabling removal of the duplicate config methods from Data.php in a future phase.

### Implementation

1. **Enhanced ConfigHelper** with missing methods:
   - `getPrimaryStoreId()` - Returns configured primary store for product sync
   - `getUseProductVariants()` - Controls whether variants are grouped under parent products
   - Added `StoreManagerInterface` dependency to support getPrimaryStoreId

2. **Migrated 11 files** to inject ConfigHelper alongside or instead of Data helper:

| File | Config Methods Used | Migration Type |
|------|---------------------|----------------|
| Console/Command/FullSyncCommand | isActive, getDataIndex | Replace Data with ConfigHelper |
| Console/Command/DeltaSyncCommand | isActive, getDataIndex | Replace Data with ConfigHelper |
| Cron/ProcessChangelog | isActive | Add ConfigHelper, keep Data for getSendEmail |
| Model/Indexer/Product | getDeltaSyncStoreLevelBatch, getPrimaryStoreId | Add ConfigHelper, keep Data |
| Model/ProductSync | 9 methods (isActive, getApiKey, getSourceId, etc.) | Add ConfigHelper, keep Data for getParentProducts/getSendEmail |
| Observer/Backend/CatalogProductDeleteAfterObserver | isActive, getApiKey, getSourceId | Add ConfigHelper, keep Data for getSendEmail |
| Observer/Backend/CatalogProductSaveAfterObserver | 5 methods | Add ConfigHelper, keep Data for getSendEmail |
| Observer/Backend/CatalogProductAttributeUpdateObserver | 5 methods | Add ConfigHelper, keep Data for getSendEmail |
| Observer/Backend/ConfigChange | isActive, getApiKey, getSourceId | Add ConfigHelper, keep Data for getSendEmail |
| Block/Adminhtml/Product/Edit/FullSyncButton | isActive | Add ConfigHelper, keep Data |
| Block/Adminhtml/SharedCatalog/Edit/FullSyncButton | isActive | Add ConfigHelper, keep Data |

### Config Methods Now Accessed via ConfigHelper

- `isActive()` - 11 callsites
- `getApiKey()` - 8 callsites
- `getSourceId()` - 8 callsites
- `getOrganizationId()` - 6 callsites
- `getCategoryApiUrl()` - 6 callsites
- `getDataIndex()` - 4 callsites
- `getPrimaryStoreId()` - 4 callsites
- `getFullSyncStoreLevelBatch()` - 3 callsites
- `getFullSyncSharedCatalogLevelBatch()` - 2 callsites
- `getDeltaSyncStoreLevelBatch()` - 2 callsites
- `getUseProductVariants()` - 1 callsite
- **Total:** 38 callsites migrated

### Test Updates

Updated 3 test files to mock ConfigHelper:
- `Test/Unit/Model/ProductSyncTest.php`
- `Test/Unit/Model/Indexer/ProductTest.php`
- `Test/Unit/Cron/ProcessChangelogTest.php`

### Benefits

- **Separation of Concerns:** Config access now through dedicated ConfigHelper
- **Consistency:** All production code uses ConfigHelper for config access
- **Preparation:** Enables removal of duplicate config methods from Data.php
- **Backward Compatibility:** Data helper still available for non-config methods (getSendEmail, getParentProducts)

### Results

- 11 files migrated to ConfigHelper
- 38 config method callsites updated
- Enhanced ConfigHelper: 327 → 365 lines (+38 lines)
- All 157 unit tests pass
- Zero breaking changes
- Data.php unchanged (config methods still present for backward compatibility)

---

*Last Updated: 30 December 2025*
