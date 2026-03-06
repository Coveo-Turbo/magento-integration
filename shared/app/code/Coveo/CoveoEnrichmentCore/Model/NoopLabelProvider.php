<?php

namespace Coveo\CoveoEnrichmentCore\Model;

use Coveo\CoveoEnrichmentCore\Api\LabelProviderInterface;

class NoopLabelProvider implements LabelProviderInterface
{
    public function preload(array $productIds, int $storeId): void
    {
    }

    public function getLabel(int $productId): ?string
    {
        return null;
    }

    public function clear(): void
    {
    }
}
