# CoveoEnrichment Provider Notes

## Architecture

Both `StockAvailabilityProvider` and `LabelProvider` implement core interfaces
(`StockAvailabilityProviderInterface`, `LabelProviderInterface`) with Mitre10-specific
batch preloading logic. The core module ships noop defaults; Mitre10's `di.xml` overrides
them with the real implementations.

Each provider resolves optional cross-module dependencies at construction time via
`ObjectManagerInterface` + `class_exists()` guard, rather than constructor DI:

- **StockAvailabilityProvider**: `Mitre10\SmileRetailerOffer\Model\ProductAvailabilityManagement`,
  `Mitre10\SmileRetailerOffer\Model\ProductAvailabilityStorage`
- **LabelProvider**: `Mitre10\AmastyLabel\Plugin\Model\ResourceModel\GetLabelsByProductIdAndStoreIdPlugin`

### Why ObjectManager (not constructor DI)

These dependencies are genuinely optional — the target classes live in separate Mitre10
modules (`SmileRetailerOffer`, `AmastyLabel`) that may not be installed in every
environment. Constructor DI would break `setup:di:compile` when those modules are absent,
because the compiler validates constructor type-hints at compile time.

The `resolveDependency()` pattern provides graceful degradation:

```php
private function resolveDependency(string $class): ?object
{
    if (!class_exists($class)) {
        return null;          // module not installed — skip silently
    }
    try {
        return $this->objectManager->get($class);
    } catch (\Throwable $e) {
        $this->logger->warning(...);
        return null;          // instantiation failed — degrade gracefully
    }
}
```

Magento's own coding standards acknowledge ObjectManager for optional service resolution
where compile-time coupling is undesirable. Alternatives and why they don't fit:

| Approach | Trade-off |
|----------|-----------|
| **Proxy classes** (`\Proxy` suffix in `di.xml`) | Defers instantiation but class must still exist at compile time. |
| **Interface + Noop pattern** | Cleanest, but requires adding interfaces inside SmileRetailerOffer/AmastyLabel modules. Significant cross-module work for no runtime benefit. |
| **`di.xml` conditional preferences** | Magento DI doesn't support conditionals natively; requires `module.xml` sequence coupling. |

**Verdict**: Current pattern is by-design. If the SmileRetailerOffer/AmastyLabel modules
ever gain proper interfaces, the providers should migrate to constructor DI + noop
fallbacks (matching the existing `LabelProviderInterface` pattern).

---

## Performed Optimizations

### 1. Retailer scope reduction

In `StockAvailabilityProvider::preload()`, retailer IDs are now built per-product from
preloaded storage (`getRetailerOffersByProductId`), then passed to
`getProductAvailabilityDataByProduct()`. Previously, an empty `retailerIds` default caused
the full retailer collection (~400+ retailers) to be traversed per product.

### 2. Skip products with no offer/DC data

Products where both `getRetailerOffersByProductId()` and `getDcStockItemsByProductId()`
return empty are skipped entirely. In the measured run, 8,989 of 42,018 products (~21%)
were skipped.

### 3. DC-only fallback

Products with DC stock items but no retailer offers still pass `retailerIds: []` to
preserve correctness for edge-case products with DC availability but no store-level offers.

### Measured Results (85 batches, 42,018 products)

| Metric | Before | After | Improvement |
|--------|--------|-------|-------------|
| avg `prepare_batch` | 4,435 ms | 1,426 ms | 3.1x faster (68%) |
| avg `stock_preload` total | 4,006 ms | 977 ms | 4.1x faster (76%) |
| avg `offers_loop` | 670 ms | 670 ms | 5.5x faster (82%) |
| Products skipped | 0 | 8,989 (~21%) | — |

---

## Remaining Optimizations

### 1. Trim stock preload collection attributes

Replace `addAttributeToSelect('*')` in the stock preload product collection with only the
attributes required by the availability logic. Expand if runtime errors surface.

### 2. Lightweight availability API

Create a reduced API in `ProductAvailabilityManagement` that returns only the retailer
`igh_code` map, skipping frontend-heavy message/promo/status composition.

### 3. Deploy overlay stale-file strategy

Current overlay sync uses `rsync -av` without scoped deletion. Refactor
`scripts/deploy_to_docker_fpm.sh` to sync per top-level namespace/module path with
`--delete` scoped to that namespace, so removals propagate without deleting unrelated
modules. Should be a dedicated change with deploy validation.

### 4. AttributeCacheHelper test coverage

Add unit tests to `Coveo/CoveoConnector/Helper/Attribute/AttributeCacheHelper` for:
- non-numeric string payload on custom `source_model` attribute returns raw value
- `getAttributeText()` throwing `\Throwable` follows catch/log path

### 5. Lifecycle hook characterization tests

Add tests for `ProductSync` verifying `prepareBatch`/`clearBatch` hook invocation order
and failure isolation (one provider throwing should not block others).
