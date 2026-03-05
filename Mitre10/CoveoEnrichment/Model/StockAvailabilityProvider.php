<?php
/**
 * Stock Availability Provider - Bulk-loads per-retailer stock availability
 * and maps IGH codes to availability tags for the Coveo feed.
 */

namespace Mitre10\CoveoEnrichment\Model;

use Mitre10\SmileRetailerOffer\Model\ProductAvailabilityManagement;
use Mitre10\SmileRetailerOffer\Model\ProductAvailabilityStorage;
use Magento\Catalog\Model\ResourceModel\Product\CollectionFactory as ProductCollectionFactory;
use Magento\Framework\App\Config\ScopeConfigInterface;
use Magento\Store\Model\ScopeInterface;
use Psr\Log\LoggerInterface;

class StockAvailabilityProvider
{
    private const IN_STOCK_PREFIX = 'in_stock_';
    private const AVAILABLE_TO_ORDER_PREFIX = 'available_';
    private const CONFIG_PATH_ENABLED = 'coveoconnector/enrichment/enable_stock_availability';

    /** @var array<int, string[]> Cached availability tags keyed by product entity ID */
    private array $availabilityCache = [];

    /** @var bool */
    private bool $cacheLoaded = false;

    public function __construct(
        private readonly ProductAvailabilityManagement $productAvailabilityManagement,
        private readonly ProductAvailabilityStorage $productAvailabilityStorage,
        private readonly ProductCollectionFactory $productCollectionFactory,
        private readonly ScopeConfigInterface $scopeConfig,
        private readonly LoggerInterface $logger,
        private readonly array $inStockCodes = [],
        private readonly array $availableToOrderCodes = []
    ) {
    }

    /**
     * Pre-load per-retailer stock availability for a batch of product IDs.
     *
     * @param array<int> $productIds
     * @param int $storeId
     */
    public function preload(array $productIds, int $storeId): void
    {
        if (empty($productIds)) {
            return;
        }

        if (!$this->isEnabled($storeId)) {
            return;
        }

        try {
            $collection = $this->productCollectionFactory->create()->setStoreId($storeId);
            $collection->addAttributeToSelect('*');
            $collection->addIdFilter($productIds);
            $products = $collection->getItems();

            $this->productAvailabilityStorage->loadBulkData($products, $storeId);

            foreach ($products as $product) {
                $offers = $this->productAvailabilityManagement->getProductAvailabilityDataByProduct(
                    product: $product,
                    storeId: $storeId
                );

                $tags = [];
                foreach ($offers as $retailerId => $offer) {
                    $ighCode = $offer[ProductAvailabilityManagement::SHIPPING_ESTIMATION_IGH_CODE] ?? null;
                    if (in_array($ighCode, $this->inStockCodes, true)) {
                        $tags[] = self::IN_STOCK_PREFIX . $retailerId;
                    } elseif (in_array($ighCode, $this->availableToOrderCodes, true)) {
                        $tags[] = self::AVAILABLE_TO_ORDER_PREFIX . $retailerId;
                    }
                }

                if (!empty($tags)) {
                    $this->availabilityCache[$product->getId()] = $tags;
                }
            }

            $this->productAvailabilityStorage->clearBulkData();
            $this->cacheLoaded = true;
        } catch (\Exception $e) {
            $this->logger->error('CoveoEnrichment StockAvailability preload failed: ' . $e->getMessage());
        }
    }

    /**
     * Get availability tags for a product.
     *
     * @param int $productId
     * @return string[]|null Array of tags like ["in_stock_123", "available_456"], or null
     */
    public function getAvailability(int $productId): ?array
    {
        return $this->availabilityCache[$productId] ?? null;
    }

    /**
     * Clear the availability cache between batches.
     */
    public function clear(): void
    {
        $this->availabilityCache = [];
        $this->cacheLoaded = false;
    }

    private function isEnabled(int $storeId): bool
    {
        return $this->scopeConfig->isSetFlag(
            self::CONFIG_PATH_ENABLED,
            ScopeInterface::SCOPE_STORE,
            $storeId
        );
    }
}
