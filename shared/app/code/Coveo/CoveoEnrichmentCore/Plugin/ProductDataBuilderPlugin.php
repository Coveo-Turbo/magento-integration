<?php
/**
 * Generic ProductDataBuilder plugin for enrichment.
 *
 * This module has no customer-specific knowledge. Customer modules wire concrete
 * providers via DI preferences.
 */

namespace Coveo\CoveoEnrichmentCore\Plugin;

use Coveo\CoveoConnector\Helper\Product\ProductDataBuilder;
use Coveo\CoveoEnrichmentCore\Api\LabelProviderInterface;
use Coveo\CoveoEnrichmentCore\Api\StockAvailabilityProviderInterface;
use Psr\Log\LoggerInterface;

class ProductDataBuilderPlugin
{
    private const FIELD_LABEL = 'cat_product_label';
    private const FIELD_STOCK_AVAILABILITY = 'cat_stock_availability';

    public function __construct(
        private readonly LabelProviderInterface $labelProvider,
        private readonly StockAvailabilityProviderInterface $stockAvailabilityProvider,
        private readonly ?LoggerInterface $logger = null
    ) {
    }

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

    public function afterClearBatch(ProductDataBuilder $subject, $result): void
    {
        $this->labelProvider->clear();
        $this->stockAvailabilityProvider->clear();
    }

    public function afterBuild(ProductDataBuilder $subject, array $result, $product): array
    {
        if (empty($result)) {
            return $result;
        }

        $productId = (int) $product->getEntityId();

        $label = $this->labelProvider->getLabel($productId);
        if ($label !== null) {
            $result[self::FIELD_LABEL] = [$label];
        }

        $availability = $this->stockAvailabilityProvider->getAvailability($productId);
        if ($availability !== null) {
            $result[self::FIELD_STOCK_AVAILABILITY] = $availability;
        }

        return $result;
    }
}
