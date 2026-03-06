<?php

namespace Coveo\CoveoEnrichmentCore\Model;

use Coveo\CoveoEnrichmentCore\Api\StockAvailabilityProviderInterface;

class NoopStockAvailabilityProvider implements StockAvailabilityProviderInterface
{
    public function preload(array $productIds, int $storeId): void
    {
    }

    public function getAvailability(int $productId): ?array
    {
        return null;
    }

    public function clear(): void
    {
    }
}
