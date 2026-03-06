<?php

namespace Coveo\CoveoEnrichmentCore\Api;

interface StockAvailabilityProviderInterface
{
    /**
     * Preload stock availability for the given product IDs and store.
     *
     * @param array<int> $productIds
     */
    public function preload(array $productIds, int $storeId): void;

    /**
     * Return dictionary payload like ["retailerId" => "in_stock|available"], if available.
     *
     * @return array<string, string>|null
     */
    public function getAvailability(int $productId): ?array;

    /**
     * Clear any batch-level caches.
     */
    public function clear(): void;
}
