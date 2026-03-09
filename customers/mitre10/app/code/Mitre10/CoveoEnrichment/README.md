# Mitre10_CoveoEnrichment

Customer-specific value providers that enrich the Coveo product feed with label rendering and per-retailer stock availability data.

## Module Overview

This module implements two enrichment provider interfaces defined in `Coveo_CoveoEnrichmentCore`:

| Provider | Interface | Coveo Field | Description |
|----------|-----------|-------------|-------------|
| `LabelProvider` | `LabelProviderInterface` | `cat_product_label` | Rendered Amasty product label HTML |
| `StockAvailabilityProvider` | `StockAvailabilityProviderInterface` | `cat_stock_availability` | Per-retailer availability status map |

The core module ships noop defaults for both interfaces. This module's `di.xml` overrides them with the Mitre10-specific implementations.

## How Providers Are Invoked

The `ProductDataBuilderPlugin` (in `Coveo_CoveoEnrichmentCore`) hooks into the Coveo connector's `ProductDataBuilder` lifecycle via three Magento around/after plugins:

1. **`afterPrepareBatch($productIds, $storeId)`** — calls `preload()` on both providers with the current batch of product IDs and the store scope.
2. **`afterBuild($product)`** — calls `getLabel()` / `getAvailability()` per product and injects the returned data into the Coveo document array.
3. **`afterClearBatch()`** — calls `clear()` on both providers to release memory between batches.

All three hooks wrap calls in try/catch so a provider failure does not break the feed.

---

## LabelProvider

**Class:** `Mitre10\CoveoEnrichment\Model\LabelProvider`
**Implements:** `Coveo\CoveoEnrichmentCore\Api\LabelProviderInterface`

### What It Does

Bulk-renders Amasty promotional labels (e.g. "Sale", "New", "Clearance") for products and injects the rendered HTML into the Coveo feed as `cat_product_label`.

### Configuration

No admin toggle — active whenever the module is enabled and `Amasty_Label` is installed.

### Data Flow

```
preload($productIds, $storeId)
│
├─ Start store emulation (frontend area) for $storeId
│
├─ Chunk product IDs into groups of 2,000
│  │
│  ├─ Load a product collection with all attributes for the chunk
│  │
│  ├─ (Optional) Warm the Amasty label cache via
│  │   Mitre10\AmastyLabel\Plugin\...\GetLabelsByProductIdAndStoreIdPlugin
│  │   ::loadLabelsByProductIds($chunk, $storeId)
│  │
│  └─ For each product in the collection:
│     └─ LabelViewer::renderProductLabel($product) → rendered HTML
│        └─ Cache in $labelCache[$entityId]
│
└─ Stop store emulation

getLabel($productId)
└─ Return $labelCache[$productId] or null
```

### Key Implementation Details

- **Store emulation**: Labels are rendered in frontend scope because Amasty's `LabelViewer` relies on frontend area context (layout, theme, templates). The provider starts emulation before the batch and stops it in a `finally` block.
- **Amasty cache plugin**: The optional `GetLabelsByProductIdAndStoreIdPlugin` (from `Mitre10_AmastyLabel`) pre-loads label-to-product assignments in a single query, avoiding N+1 lookups inside `renderProductLabel()`. Resolved via `ObjectManager` + `class_exists()` guard because the plugin class lives in a separate module.
- **Chunking**: Product IDs are chunked at a 2,000 cap to bound memory from the full-attribute collection load. The Coveo connector batch size is configurable (default 500) — larger batches improve throughput but increase container file size. At the current 500 batch size a single chunk is produced; the cap guards against memory issues if the batch size is raised above 2,000.
- **Graceful degradation**: If `Amasty_Label` or `Mitre10_AmastyLabel` is not installed, the provider silently returns `null` for all products.

### Dependencies

| Dependency | Required? | Purpose |
|------------|-----------|---------|
| `Amasty_Label` (`LabelViewer`) | Yes (constructor DI) | Renders product labels |
| `Mitre10_AmastyLabel` (cache plugin) | No (runtime resolution) | Bulk-loads label assignments to avoid N+1 |

---

## StockAvailabilityProvider

**Class:** `Mitre10\CoveoEnrichment\Model\StockAvailabilityProvider`
**Implements:** `Coveo\CoveoEnrichmentCore\Api\StockAvailabilityProviderInterface`

### What It Does

Computes per-retailer stock availability for each product by evaluating IGH (Inventory Goods Handling) codes from the SmileRetailerOffer subsystem. The result is an associative map like `{"123": "in_stock", "456": "available"}` keyed by retailer ID, written to the `cat_stock_availability` Coveo field.

### Configuration

**Admin path:** Stores → Configuration → Coveo Connector → Feed Enrichment → *Enable Stock Availability Enrichment*

**Config path:** `coveoconnector/enrichment/enable_stock_availability`

**Default:** Disabled (`0`). Must be explicitly enabled per store/website scope.

### IGH Code Mapping

IGH codes are mapped to two availability statuses via constructor arguments in `di.xml`:

| Status | IGH Codes | Meaning |
|--------|-----------|---------|
| `in_stock` | `01`, `02`, `99` | Product is physically in stock at the retailer |
| `available` | `11`, `12`, `20`, `21`, `22`, `23`, `24`, `26` | Product can be ordered (e.g. supplier stock, transfer, special order) |

`in_stock` takes priority: if a retailer has both an in-stock and an available-to-order code, the retailer is recorded as `in_stock`. Retailers whose IGH codes don't match either list are omitted from the map.

To modify the code-to-status mapping, update the `<arguments>` block for `StockAvailabilityProvider` in `etc/di.xml`.

### Data Flow

```
preload($productIds, $storeId)
│
├─ Check isEnabled($storeId) — exit early if disabled
│
├─ Load product collection for $productIds
│
├─ ProductAvailabilityStorage::loadBulkData($products, $storeId)
│  └─ Bulk-loads retailer offers + DC stock items into memory
│
├─ For each product:
│  │
│  ├─ Read retailer offer IDs and DC IDs from preloaded storage
│  │
│  ├─ Skip product if both are empty (~21% of catalog)
│  │
│  ├─ ProductAvailabilityManagement::getProductAvailabilityDataByProduct(
│  │     $product, $retailerIds, $storeId
│  │  )
│  │  └─ Returns per-retailer offer data including igh_code
│  │
│  └─ For each retailer offer:
│     └─ Map igh_code → "in_stock" or "available"
│        └─ Store in $availabilityCache[$productId][$retailerId]
│
└─ ProductAvailabilityStorage::clearBulkData() (in finally block)

getAvailability($productId)
└─ Return $availabilityCache[$productId] or null
```

### Key Implementation Details

- **Retailer scope reduction**: Rather than querying all ~400+ retailers for every product, the provider reads the set of retailer IDs from preloaded offer data per product and only evaluates those retailers. This reduced average batch time by ~76%.
- **DC-only fallback**: Products with distribution centre stock items but no retailer offers still pass an empty `$retailerIds` array to preserve correctness (the availability management class handles this case).
- **Early skip**: Products with no offer data _and_ no DC stock items are skipped entirely, saving ~21% of per-product work.
- **Bulk data lifecycle**: `loadBulkData()` is called once per batch; `clearBulkData()` runs in a `finally` block to prevent memory leaks across batches.
- **Graceful degradation**: If `Mitre10_SmileRetailerOffer` is not installed, both runtime dependencies resolve to `null` and `preload()` exits silently.

### Dependencies

| Dependency | Required? | Purpose |
|------------|-----------|---------|
| `Mitre10_SmileRetailerOffer` (`ProductAvailabilityManagement`) | No (runtime resolution) | Computes per-retailer availability from offers and DC stock |
| `Mitre10_SmileRetailerOffer` (`ProductAvailabilityStorage`) | No (runtime resolution) | Bulk-loads offer and DC data to avoid N+1 |

---

## Optional Dependency Pattern

Both providers resolve cross-module dependencies at construction time via `ObjectManager::get()` guarded by `class_exists()`:

```php
private function resolveDependency(string $class): ?object
{
    if (!class_exists($class)) {
        return null;
    }
    try {
        return $this->objectManager->get($class);
    } catch (\Throwable $e) {
        $this->logger->warning(...);
        return null;
    }
}
```

This is intentional. Constructor DI would break `setup:di:compile` in environments where the target modules (`Mitre10_SmileRetailerOffer`, `Mitre10_AmastyLabel`) are not installed, because the compiler validates constructor type-hints at compile time. See [ProviderNotes.md](Model/ProviderNotes.md) for a comparison of alternative approaches and why they were ruled out.

## Module Load Order

Declared in `etc/module.xml`:

```xml
<sequence>
    <module name="Coveo_CoveoEnrichmentCore"/>
    <module name="Amasty_Label"/>
    <module name="Mitre10_AmastyLabel"/>
    <module name="Mitre10_SmileRetailerOffer"/>
</sequence>
```

All four are listed in the sequence to ensure DI preferences and plugin classes are available before this module initializes. The SmileRetailerOffer and AmastyLabel dependencies are soft — the module compiles and runs without them.
