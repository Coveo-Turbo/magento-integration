<?php
/**
 * Label Provider - Bulk-loads and renders product labels for the Coveo feed.
 *
 * Wraps Amasty Label rendering with store emulation and bulk pre-loading
 * to avoid N+1 queries during feed generation.
 */

namespace Mitre10\CoveoEnrichment\Model;

use Amasty\Label\Model\LabelViewer;
use Coveo\CoveoEnrichmentCore\Api\LabelProviderInterface;
use Magento\Catalog\Model\ResourceModel\Product\CollectionFactory as ProductCollectionFactory;
use Magento\Catalog\Model\ResourceModel\Product\Collection as ProductCollection;
use Magento\Framework\App\Area;
use Magento\Framework\ObjectManagerInterface;
use Magento\Store\Model\App\Emulation;
use Psr\Log\LoggerInterface;

class LabelProvider implements LabelProviderInterface
{
    private const CLASS_LABELS_CACHE_PLUGIN = 'Mitre10\\AmastyLabel\\Plugin\\Model\\ResourceModel\\GetLabelsByProductIdAndStoreIdPlugin';

    /** @var array<int, string> Cached rendered labels keyed by product entity ID */
    private array $labelCache = [];

    /** @var object|null */
    private $labelsByProductCachePlugin;

    public function __construct(
        private readonly ProductCollectionFactory $productCollectionFactory,
        private readonly LabelViewer $labelViewer,
        private readonly Emulation $emulation,
        private readonly ObjectManagerInterface $objectManager,
        private readonly LoggerInterface $logger
    ) {
        $this->labelsByProductCachePlugin = $this->resolveDependency(self::CLASS_LABELS_CACHE_PLUGIN);
    }

    /**
     * Pre-load and render labels for a batch of product IDs.
     *
     * Emulates the frontend store context so Amasty renders labels
     * correctly, then caches the rendered output per product.
     *
     * @param array<int> $productIds
     * @param int $storeId
     */
    public function preload(array $productIds, int $storeId): void
    {
        if (empty($productIds)) {
            return;
        }

        $initialEnvironment = null;
        try {
            $initialEnvironment = $this->emulation->startEnvironmentEmulation($storeId, Area::AREA_FRONTEND, true);

            foreach (array_chunk($productIds, 2000) as $chunk) {
                $collection = $this->createProductCollection($storeId, $chunk);

                if ($this->labelsByProductCachePlugin !== null && method_exists($this->labelsByProductCachePlugin, 'loadLabelsByProductIds')) {
                    $this->labelsByProductCachePlugin->loadLabelsByProductIds($chunk, $storeId);
                }

                foreach ($collection as $product) {
                    try {
                        $rendered = $this->labelViewer->renderProductLabel($product);
                        if (!empty($rendered)) {
                            $this->labelCache[$product->getEntityId()] = $rendered;
                        }
                    } catch (\Exception $e) {
                        $this->logger->debug(
                            sprintf(
                                'CoveoEnrichment Label render failed for product ID %d in store %d: %s',
                                (int) $product->getEntityId(),
                                $storeId,
                                $e->getMessage()
                            )
                        );
                    }
                }
            }
        } catch (\Exception $e) {
            $this->logger->error('CoveoEnrichment Label preload failed: ' . $e->getMessage());
        } finally {
            if (isset($initialEnvironment)) {
                $this->emulation->stopEnvironmentEmulation($initialEnvironment);
            } else {
                $this->emulation->stopEnvironmentEmulation();
            }
        }
    }

    /**
     * Get the rendered label for a product.
     *
     * @param int $productId
     * @return string|null Rendered label HTML, or null if no label
     */
    public function getLabel(int $productId): ?string
    {
        return $this->labelCache[$productId] ?? null;
    }

    /**
     * Clear the label cache between batches.
     */
    public function clear(): void
    {
        $this->labelCache = [];
    }

    private function createProductCollection(int $storeId, array $productIds): ProductCollection
    {
        $collection = $this->productCollectionFactory->create()->setStoreId($storeId);
        $collection->addAttributeToSelect('*');
        $collection->addIdFilter($productIds);
        return $collection;
    }

    /**
     * Resolve optional dependency without hard compile-time class requirement.
     */
    private function resolveDependency(string $class): ?object
    {
        if (!class_exists($class)) {
            return null;
        }

        try {
            return $this->objectManager->get($class);
        } catch (\Exception $e) {
            $this->logger->warning('CoveoEnrichment could not resolve dependency ' . $class . ': ' . $e->getMessage());
            return null;
        }
    }
}
