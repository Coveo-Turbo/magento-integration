<?php
/**
 * ProductDataBuilder Plugin - Enriches Coveo product documents with
 * label and per-retailer stock availability fields.
 *
 * Hooks into the batch lifecycle (prepareBatch/clearBatch) for bulk pre-loading,
 * and into build() to append the enriched fields to each product document.
 */

namespace Mitre10\CoveoEnrichment\Plugin;

use Coveo\CoveoConnector\Helper\Product\ProductDataBuilder;
use Mitre10\CoveoEnrichment\Model\LabelProvider;
use Mitre10\CoveoEnrichment\Model\StockAvailabilityProvider;
use Psr\Log\LoggerInterface;

class ProductDataBuilderPlugin
{
    /** Coveo field name for rendered product label */
    private const FIELD_LABEL = 'cat_product_label';

    /** Coveo field name for per-retailer stock availability tags */
    private const FIELD_STOCK_AVAILABILITY = 'cat_stock_availability';

    public function __construct(
        private readonly LabelProvider $labelProvider,
        private readonly StockAvailabilityProvider $stockAvailabilityProvider,
        private readonly ?LoggerInterface $logger = null
    ) {
    }

    /**
     * After prepareBatch — bulk pre-load label and availability data.
     *
     * @param ProductDataBuilder $subject
     * @param void $result
     * @param array $productIds
     * @param int $storeId
     * @return void
     */
    public function afterPrepareBatch(ProductDataBuilder $subject, $result, array $productIds, int $storeId): void
    {
        $batchStart = microtime(true);

        $labelStart = microtime(true);
        $this->labelProvider->preload($productIds, $storeId);
        $labelMs = (microtime(true) - $labelStart) * 1000;

        $stockStart = microtime(true);
        $this->stockAvailabilityProvider->preload($productIds, $storeId);
        $stockMs = (microtime(true) - $stockStart) * 1000;

        $totalMs = (microtime(true) - $batchStart) * 1000;
        if ($this->logger !== null) {
            $this->logger->info(sprintf(
                '[PERF] enrichment_prepare_batch products=%d store=%d label_preload=%.2fms stock_preload=%.2fms total=%.2fms',
                count($productIds),
                $storeId,
                $labelMs,
                $stockMs,
                $totalMs
            ));
        }
    }

    /**
     * After clearBatch — release batch caches.
     *
     * @param ProductDataBuilder $subject
     * @param void $result
     * @return void
     */
    public function afterClearBatch(ProductDataBuilder $subject, $result): void
    {
        $this->labelProvider->clear();
        $this->stockAvailabilityProvider->clear();
    }

    /**
     * After build — append enriched fields to the product document.
     *
     * @param ProductDataBuilder $subject
     * @param array $result The built Coveo document array
     * @param \Magento\Catalog\Model\Product $product
     * @return array
     */
    public function afterBuild(ProductDataBuilder $subject, array $result, $product): array
    {
        if (empty($result)) {
            return $result;
        }

        $productId = (int) $product->getEntityId();

        // Label enrichment
        $label = $this->labelProvider->getLabel($productId);
        if ($label !== null) {
            $result[self::FIELD_LABEL] = [$label];
        }

        // Stock availability enrichment
        $availability = $this->stockAvailabilityProvider->getAvailability($productId);
        if ($availability !== null) {
            $result[self::FIELD_STOCK_AVAILABILITY] = $availability;
        }

        return $result;
    }
}
