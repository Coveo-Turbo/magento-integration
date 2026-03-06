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

class ProductDataBuilderPlugin
{
    private const FIELD_LABEL = 'cat_product_label';
    private const FIELD_STOCK_AVAILABILITY = 'cat_stock_availability';

    public function __construct(
        private readonly LabelProviderInterface $labelProvider,
        private readonly StockAvailabilityProviderInterface $stockAvailabilityProvider
    ) {
    }

    public function afterPrepareBatch(ProductDataBuilder $subject, $result, array $productIds, int $storeId)
    {
        $this->labelProvider->preload($productIds, $storeId);
        $this->stockAvailabilityProvider->preload($productIds, $storeId);

        return $result;
    }

    public function afterClearBatch(ProductDataBuilder $subject, $result)
    {
        $this->labelProvider->clear();
        $this->stockAvailabilityProvider->clear();

        return $result;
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
