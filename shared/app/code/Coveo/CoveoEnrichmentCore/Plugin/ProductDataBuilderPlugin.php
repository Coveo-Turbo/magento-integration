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

    public function afterPrepareBatch(ProductDataBuilder $subject, $result, array $productIds, int $storeId)
    {
        try {
            $this->labelProvider->preload($productIds, $storeId);
        } catch (\Throwable $e) {
            $this->logger?->warning('CoveoEnrichment label preload failed', ['exception' => $e]);
        }

        try {
            $this->stockAvailabilityProvider->preload($productIds, $storeId);
        } catch (\Throwable $e) {
            $this->logger?->warning('CoveoEnrichment stock preload failed', ['exception' => $e]);
        }

        return $result;
    }

    public function afterClearBatch(ProductDataBuilder $subject, $result)
    {
        try {
            $this->labelProvider->clear();
        } catch (\Throwable $e) {
            $this->logger?->warning('CoveoEnrichment label clear failed', ['exception' => $e]);
        }

        try {
            $this->stockAvailabilityProvider->clear();
        } catch (\Throwable $e) {
            $this->logger?->warning('CoveoEnrichment stock clear failed', ['exception' => $e]);
        }

        return $result;
    }

    public function afterBuild(ProductDataBuilder $subject, array $result, $product): array
    {
        if (empty($result)) {
            return $result;
        }

        $productId = (int) $product->getEntityId();

        $label = null;
        try {
            $label = $this->labelProvider->getLabel($productId);
        } catch (\Throwable $e) {
            $this->logger?->warning('CoveoEnrichment label fetch failed', ['exception' => $e]);
        }
        if ($label !== null) {
            $result[self::FIELD_LABEL] = [$label];
        }

        $availability = null;
        try {
            $availability = $this->stockAvailabilityProvider->getAvailability($productId);
        } catch (\Throwable $e) {
            $this->logger?->warning('CoveoEnrichment availability fetch failed', ['exception' => $e]);
        }
        if ($availability !== null) {
            $result[self::FIELD_STOCK_AVAILABILITY] = $availability;
        }

        return $result;
    }
}
