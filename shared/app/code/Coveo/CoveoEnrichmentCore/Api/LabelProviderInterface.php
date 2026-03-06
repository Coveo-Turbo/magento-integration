<?php

namespace Coveo\CoveoEnrichmentCore\Api;

interface LabelProviderInterface
{
    /**
     * Preload labels for the given product IDs and store.
     *
     * @param array<int> $productIds
     */
    public function preload(array $productIds, int $storeId): void;

    /**
     * Return rendered label payload for a product, if available.
     */
    public function getLabel(int $productId): ?string;

    /**
     * Clear any batch-level caches.
     */
    public function clear(): void;
}
