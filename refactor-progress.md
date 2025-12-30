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

| Metric | Before | After | Change |
|--------|--------|-------|--------|
| Data.php Lines | 1831 | 1237 | -594 (-32%) |
| Helper Classes | 0 | 10 | +10 |
| Unit Tests | 160 | 157 | -3 (removed obsolete) |
| Test Assertions | 446 | 446 | 0 |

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
| **Total** | **1237** | **-594 (-32%)** |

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

*Last Updated: 30 December 2025*
