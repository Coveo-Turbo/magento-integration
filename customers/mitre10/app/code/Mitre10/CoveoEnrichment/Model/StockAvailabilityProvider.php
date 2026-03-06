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
    private const IN_STOCK_STATUS = 'in_stock';
    private const AVAILABLE_STATUS = 'available';
    private const CONFIG_PATH_ENABLED = 'coveoconnector/enrichment/enable_stock_availability';

    /** @var array<int, array<string, string>> Cached availability map keyed by product entity ID */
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

        $totalStart = microtime(true);

        try {
            $collectionStart = microtime(true);
            $collection = $this->productCollectionFactory->create()->setStoreId($storeId);
            $collection->addAttributeToSelect('*');
            $collection->addIdFilter($productIds);
            $products = $collection->getItems();
            $collectionMs = (microtime(true) - $collectionStart) * 1000;

            $bulkLoadStart = microtime(true);
            $this->productAvailabilityStorage->loadBulkData($products, $storeId);
            $bulkLoadMs = (microtime(true) - $bulkLoadStart) * 1000;

            $offersLoopStart = microtime(true);

            foreach ($products as $product) {
                $offers = $this->productAvailabilityManagement->getProductAvailabilityDataByProduct(
                    product: $product,
                    storeId: $storeId
                );

                $availabilityMap = [];
                foreach ($offers as $retailerId => $offer) {
                    $ighCode = $offer[ProductAvailabilityManagement::SHIPPING_ESTIMATION_IGH_CODE] ?? null;
                    $retailerKey = (string) $retailerId;

                    if (in_array($ighCode, $this->inStockCodes, true)) {
                        // in_stock takes precedence if a retailer appears multiple times
                        $availabilityMap[$retailerKey] = self::IN_STOCK_STATUS;
                    } elseif (in_array($ighCode, $this->availableToOrderCodes, true)) {
                        if (!isset($availabilityMap[$retailerKey])) {
                            $availabilityMap[$retailerKey] = self::AVAILABLE_STATUS;
                        }
                    }
                }

                if (!empty($availabilityMap)) {
                    $this->availabilityCache[$product->getId()] = $availabilityMap;
                }
            }

            $offersLoopMs = (microtime(true) - $offersLoopStart) * 1000;

            $clearBulkStart = microtime(true);
            $this->productAvailabilityStorage->clearBulkData();
            $clearBulkMs = (microtime(true) - $clearBulkStart) * 1000;

            $this->cacheLoaded = true;

            $totalMs = (microtime(true) - $totalStart) * 1000;
            $this->logger->info(sprintf(
                '[PERF] enrichment_stock_preload products=%d store=%d collection=%.2fms bulk_load=%.2fms offers_loop=%.2fms clear_bulk=%.2fms total=%.2fms cache=%d',
                count($productIds),
                $storeId,
                $collectionMs,
                $bulkLoadMs,
                $offersLoopMs,
                $clearBulkMs,
                $totalMs,
                count($this->availabilityCache)
            ));
        } catch (\Exception $e) {
            $this->logger->error('CoveoEnrichment StockAvailability preload failed: ' . $e->getMessage());
        }
    }

    /**
     * Get availability tags for a product.
     *
     * @param int $productId
     * @return array<string, string>|null Map like ["123" => "in_stock", "456" => "available"], or null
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
