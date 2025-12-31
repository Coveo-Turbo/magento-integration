<?php
/**
 * Coveo Connector Observer for bulk/mass product attribute updates.
 * 
 * This observer is triggered during mass attribute updates (bulk operations)
 * to ensure those products are queued for Coveo delta sync.
 *
 * @category: Magento
 * @package: Coveo/CoveoConnector
 * @copyright: Copyright © 2022 Magento, Inc. All rights reserved.
 * See COPYING.txt for license details.
 * @author: Perficient and Coveo
 * @keywords: Module Coveo_CoveoConnector
 */

namespace Coveo\CoveoConnector\Observer\Backend;

use Magento\Framework\Event\ObserverInterface;
use Magento\Store\Model\StoreManagerInterface;
use Coveo\CoveoConnector\Helper\Email\EmailHelper;
use Coveo\CoveoConnector\Api\Constants;
use Coveo\CoveoConnector\Helper\Config\ConfigHelper;
use Coveo\CoveoConnector\Helper\Product\ProductCollectionHelper;
use Coveo\CoveoConnector\Model\ProductSync;
use Coveo\CoveoConnector\Logger\Logger as CoveoLogger;

class CatalogProductAttributeUpdateObserver implements ObserverInterface
{
    /**
     * @var EmailHelper
     */
    protected $emailHelper;

    /**
     * @var ConfigHelper
     */
    protected $configHelper;

    /**
     * @var StoreManagerInterface
     */
    protected $storeManager;

    /**
     * @var ProductSync
     */
    protected $productSync;

    /**
     * @var CoveoLogger
     */
    protected $coveoLogger;

    /**
     * @var ProductCollectionHelper
     */
    protected $productCollectionHelper;

    /**
     * @var \Coveo\CoveoConnector\Helper\Product\ProductLookupHelper
     */
    protected $productLookupHelper;

    /**
     * @var \Coveo\CoveoConnector\Helper\Product\ParentChildProcessor
     */
    protected $parentChildProcessor;

    /**
     * @param EmailHelper $emailHelper
     * @param ConfigHelper $configHelper
     * @param StoreManagerInterface $storeManager
     * @param ProductSync $productSync
     * @param CoveoLogger $coveoLogger
     * @param ProductCollectionHelper $productCollectionHelper
     * @param \Coveo\CoveoConnector\Helper\Product\ProductLookupHelper $productLookupHelper
     * @param \Coveo\CoveoConnector\Helper\Product\ParentChildProcessor $parentChildProcessor
     */
    public function __construct(
        EmailHelper $emailHelper,
        ConfigHelper $configHelper,
        StoreManagerInterface $storeManager,
        ProductSync $productSync,
        CoveoLogger $coveoLogger,
        ProductCollectionHelper $productCollectionHelper,
        \Coveo\CoveoConnector\Helper\Product\ProductLookupHelper $productLookupHelper,
        \Coveo\CoveoConnector\Helper\Product\ParentChildProcessor $parentChildProcessor
    )
    {
        $this->emailHelper = $emailHelper;
        $this->configHelper = $configHelper;
        $this->storeManager = $storeManager;
        $this->productSync = $productSync;
        $this->coveoLogger = $coveoLogger;
        $this->productCollectionHelper = $productCollectionHelper;
        $this->productLookupHelper = $productLookupHelper;
        $this->parentChildProcessor = $parentChildProcessor;
    }

    /**
     * Handle mass/bulk product attribute updates
     *
     * This observer is triggered BEFORE the bulk update, so we get the product IDs
     * that will be updated. After the bulk update completes, we queue those products
     * for Coveo sync.
     *
     * @param \Magento\Framework\Event\Observer $observer
     * @return void
     */
    public function execute(\Magento\Framework\Event\Observer $observer)
    {
        $isEnabled = $this->configHelper->isActive();
        if (!$isEnabled) {
            return;
        }

        try {
            // Get the product IDs being updated
            $productIds = $observer->getEvent()->getProductIds();
            $attributesData = $observer->getEvent()->getAttributesData();
            
            if (empty($productIds)) {
                return;
            }

            $this->coveoLogger->info("Bulk attribute update detected for " . count($productIds) . " products");
            
            // Use single table for all products (dictionary fields handle per-store values)
            $apiKey = $this->configHelper->getApiKey();
            $sourceId = $this->configHelper->getSourceId();
            $tableName = Constants::COVEO_RECORD_TABLE;
            $dataIndex = $this->configHelper->getDataIndex();
            
            if (!$dataIndex || empty($apiKey) || empty($sourceId)) {
                return;
            }

            // Get primary store for dictionary field support
            $primaryStoreId = $this->configHelper->getPrimaryStoreId();
            $primaryStore = $this->storeManager->getStore($primaryStoreId);
            
            // Queue each product for Coveo sync
            $queuedCount = 0;
            foreach ($productIds as $productId) {
                try {
                    // Load product by ID to get SKU
                    $product = $this->productLookupHelper->getProductsById($productId);
                    if (!$product || !$product->getSku()) {
                        continue;
                    }
                    
                    $sku = $product->getSku();
                    
                    // Get product collection for this SKU
                    $productCollection = $this->productCollectionHelper->getProductsBySku($sku, $primaryStore->getCode());
                    $productCollectionArray = $this->parentChildProcessor->getParentChildData($productCollection, $primaryStoreId);
                    
                    // Queue product for sync
                    $this->parentChildProcessor->manageProductCollection(
                        $productCollectionArray, 
                        $productId, 
                        $sku, 
                        $tableName
                    );
                    
                    $queuedCount++;
                } catch (\Exception $e) {
                    $this->coveoLogger->error("Failed to queue product ID {$productId} for Coveo sync: " . $e->getMessage());
                    continue;
                }
            }
            
            if ($queuedCount > 0) {
                $this->coveoLogger->info("Bulk update: queued {$queuedCount} products for Coveo sync");
            }
            
        } catch (\Exception $e) {
            $this->coveoLogger->error("Error in bulk attribute update observer: " . $e->getMessage());
            $this->emailHelper->sendEmail($e->getMessage(), Constants::ERROR, null);
        }
    }
}
