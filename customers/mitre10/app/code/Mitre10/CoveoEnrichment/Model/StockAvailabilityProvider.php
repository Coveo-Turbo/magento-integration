<?php
/**
 * Stock Availability Provider - Bulk-loads per-retailer stock availability
 * and maps IGH codes to availability tags for the Coveo feed.
 */

namespace Mitre10\CoveoEnrichment\Model;

use Coveo\CoveoEnrichmentCore\Api\StockAvailabilityProviderInterface;
use Magento\Catalog\Model\ResourceModel\Product\CollectionFactory as ProductCollectionFactory;
use Magento\Framework\App\Config\ScopeConfigInterface;
use Magento\Framework\ObjectManagerInterface;
use Magento\Store\Model\ScopeInterface;
use Psr\Log\LoggerInterface;

class StockAvailabilityProvider implements StockAvailabilityProviderInterface
{
    private const IN_STOCK_STATUS = 'in_stock';
    private const AVAILABLE_STATUS = 'available';
    private const CONFIG_PATH_ENABLED = 'coveoconnector/enrichment/enable_stock_availability';
    private const SHIPPING_ESTIMATION_IGH_CODE = 'igh_code';
    private const CLASS_AVAILABILITY_MANAGEMENT = 'Mitre10\\SmileRetailerOffer\\Model\\ProductAvailabilityManagement';
    private const CLASS_AVAILABILITY_STORAGE = 'Mitre10\\SmileRetailerOffer\\Model\\ProductAvailabilityStorage';

    /** @var array<int, array<string, string>> Cached availability map keyed by product entity ID */
    private array $availabilityCache = [];

    /** @var object|null */
    private $productAvailabilityManagement;

    /** @var object|null */
    private $productAvailabilityStorage;

    public function __construct(
        private readonly ProductCollectionFactory $productCollectionFactory,
        private readonly ScopeConfigInterface $scopeConfig,
        private readonly ObjectManagerInterface $objectManager,
        private readonly LoggerInterface $logger,
        private readonly array $inStockCodes = [],
        private readonly array $availableToOrderCodes = []
    ) {
        $this->productAvailabilityManagement = $this->resolveDependency(self::CLASS_AVAILABILITY_MANAGEMENT);
        $this->productAvailabilityStorage = $this->resolveDependency(self::CLASS_AVAILABILITY_STORAGE);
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

        if ($this->productAvailabilityManagement === null || $this->productAvailabilityStorage === null) {
            // Customer environments without SmileRetailerOffer should still compile/run.
            return;
        }

        try {
            $collection = $this->productCollectionFactory->create()->setStoreId($storeId);
            $collection->addAttributeToSelect('*');
            $collection->addIdFilter($productIds);
            $products = $collection->getItems();

            $this->productAvailabilityStorage->loadBulkData($products, $storeId);

            foreach ($products as $product) {
                $productId = (int) $product->getId();

                // Build scoped retailer list from preloaded offer/DC data
                $offerRetailerIds = array_keys(
                    $this->productAvailabilityStorage->getRetailerOffersByProductId($productId)
                );
                $dcIds = array_keys(
                    $this->productAvailabilityStorage->getDcStockItemsByProductId($productId)
                );

                // Skip products with no offer or DC data at all
                if (empty($offerRetailerIds) && empty($dcIds)) {
                    continue;
                }

                // Scope to offer retailers when available; fall back to full traversal for DC-only products
                $retailerIds = !empty($offerRetailerIds) ? array_map('intval', $offerRetailerIds) : [];

                $offers = $this->productAvailabilityManagement->getProductAvailabilityDataByProduct(
                    $product,
                    $retailerIds,
                    $storeId
                );

                $availabilityMap = [];
                foreach ($offers as $retailerId => $offer) {
                    $ighCode = $offer[self::SHIPPING_ESTIMATION_IGH_CODE] ?? null;
                    $retailerKey = (string) $retailerId;

                    if (in_array($ighCode, $this->inStockCodes, true)) {
                        $availabilityMap[$retailerKey] = self::IN_STOCK_STATUS;
                    } elseif (in_array($ighCode, $this->availableToOrderCodes, true)) {
                        if (!isset($availabilityMap[$retailerKey])) {
                            $availabilityMap[$retailerKey] = self::AVAILABLE_STATUS;
                        }
                    }
                }

                if (!empty($availabilityMap)) {
                    $this->availabilityCache[$productId] = $availabilityMap;
                }
            }
        } catch (\Throwable $e) {
            $this->logger->error('CoveoEnrichment StockAvailability preload failed', ['exception' => $e]);
        } finally {
            try {
                $this->productAvailabilityStorage->clearBulkData();
            } catch (\Throwable $cleanupException) {
                $this->logger->warning(
                    'CoveoEnrichment StockAvailability cleanup (clearBulkData) failed',
                    ['exception' => $cleanupException]
                );
            }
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
    }

    private function isEnabled(int $storeId): bool
    {
        return $this->scopeConfig->isSetFlag(
            self::CONFIG_PATH_ENABLED,
            ScopeInterface::SCOPE_STORE,
            $storeId
        );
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
        } catch (\Throwable $e) {
            $this->logger->warning(
                'CoveoEnrichment could not resolve dependency ' . $class . ': ' . $e->getMessage(),
                ['exception' => $e]
            );
            return null;
        }
    }
}
