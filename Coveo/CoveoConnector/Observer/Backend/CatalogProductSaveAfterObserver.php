<?php
/**
 * Coveo Connector Observer call after save product.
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
use Magento\Quote\Model\ResourceModel\Quote;
use Magento\Store\Model\StoreManagerInterface;
use Coveo\CoveoConnector\Helper\Email\EmailHelper;
use Coveo\CoveoConnector\Api\Constants;
use Coveo\CoveoConnector\Helper\Config\ConfigHelper;
use Coveo\CoveoConnector\Helper\Product\ProductCollectionHelper;
use Coveo\CoveoConnector\Logger\Logger as CoveoLogger;

class CatalogProductSaveAfterObserver implements ObserverInterface
{
    /**
     * @var Quote
     */
    protected $quote;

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
     * @var CoveoLogger
     */
    protected $coveoLogger;

    /**
     * @var ProductCollectionHelper
     */
    protected $productCollectionHelper;

    /**
     * @var \Coveo\CoveoConnector\Helper\Product\ParentChildProcessor
     */
    protected $parentChildProcessor;

    /**
     * @var \Coveo\CoveoConnector\Helper\Sync\SyncTableHelper
     */
    protected $syncTableHelper;

    /**
     * @param Quote $quote
     * @param EmailHelper $emailHelper
     * @param ConfigHelper $configHelper
     * @param StoreManagerInterface $storeManager
     * @param CoveoLogger $coveoLogger
     * @param ProductCollectionHelper $productCollectionHelper
     * @param \Coveo\CoveoConnector\Helper\Product\ParentChildProcessor $parentChildProcessor
     * @param \Coveo\CoveoConnector\Helper\Sync\SyncTableHelper $syncTableHelper
     */
    public function __construct(
        Quote $quote,
        EmailHelper $emailHelper,
        ConfigHelper $configHelper,
        StoreManagerInterface $storeManager,
        CoveoLogger $coveoLogger,
        ProductCollectionHelper $productCollectionHelper,
        \Coveo\CoveoConnector\Helper\Product\ParentChildProcessor $parentChildProcessor,
        \Coveo\CoveoConnector\Helper\Sync\SyncTableHelper $syncTableHelper
    )
    {
        $this->quote = $quote;
        $this->emailHelper = $emailHelper;
        $this->configHelper = $configHelper;
        $this->storeManager = $storeManager;
        $this->coveoLogger = $coveoLogger;
        $this->productCollectionHelper = $productCollectionHelper;
        $this->parentChildProcessor = $parentChildProcessor;
        $this->syncTableHelper = $syncTableHelper;
    }

    /**
     * Mark recollect contain product(s) quotes
     *
     * @param int $productId
     * @param int $status
     * @return void
     */
    protected function _recollectQuotes($productId, $status)
    {
        if ($status != \Magento\Catalog\Model\Product\Attribute\Source\Status::STATUS_ENABLED) {
            $this->quote->markQuotesRecollect($productId);
        }
    }

    /**
     * Catalog Product After Save (change status process)
     *
     * @param \Magento\Framework\Event\Observer $observer
     * @return void
     */
    public function execute(\Magento\Framework\Event\Observer $observer)
    {
        $product = $observer->getEvent()->getProduct();
        $sku = $product->getSku();
        $productId = $product->getId();
        $productStatus = $product->getStatus();
        $isEnabled = $this->configHelper->isActive();
        if ($isEnabled) {
            try {
                // Use single table for all products (dictionary fields handle per-store values)
                $apiKey = $this->configHelper->getApiKey();
                $sourceId = $this->configHelper->getSourceId();
                $tableName = Constants::COVEO_RECORD_TABLE;
                $dataIndex = $this->configHelper->getDataIndex();
                
                if ($dataIndex) {
                    if (!empty($apiKey) && !empty($sourceId)) {
                        // Get product collection using primary store for dictionary field support
                        $primaryStoreId = $this->configHelper->getPrimaryStoreId();
                        $primaryStore = $this->storeManager->getStore($primaryStoreId);
                        $productCollection = $this->productCollectionHelper->getProductsBySku($sku, $primaryStore->getCode());
                        $productCollectionArray = $this->parentChildProcessor->getParentChildData($productCollection, $primaryStoreId);
                        $this->parentChildProcessor->manageProductCollection($productCollectionArray, $productId, $sku, $tableName);
                    } else {
                        $message = __('Please add credential to Coveo fields');
                        $this->coveoLogger->info($message);
                    }
                } else {
                    $message = __('Please enable product data index from backend configuration.');
                    $this->coveoLogger->info($message);
                }
                
                // Handle website unassignment - mark for deletion in single table
                $oldWebsites = $product->getOrigData('coveo_store_website');
                $newWebsites = $product->getData('coveo_store_website');
                $oldWebsiteArray = array();
                $newWebsiteArray = array();
                if (isset($oldWebsites)) {
                    $oldWebsiteArray = explode(',', $oldWebsites);
                }
                if (isset($newWebsites)) {
                    $newWebsiteArray = explode(',', $newWebsites);
                }
                $unassignedProductArray = array_diff($oldWebsiteArray, $newWebsiteArray);
                if (!empty($unassignedProductArray)) {
                    // Product unassigned from website(s) - mark for deletion in single table
                    if (!empty($apiKey) && !empty($sourceId) && $productId) {
                        $syncProductKey = (string)$productId;
                        $this->syncTableHelper->setDisableProduct($tableName, $syncProductKey);
                        if ($this->configHelper->getUseItemGroupId()) {
                            $this->syncTableHelper->setDisableProduct($tableName, $syncProductKey . Constants::STANDALONE_DOCID_SUFFIX);
                        }
                    }
                }
            } catch (\Exception $e) {
                $this->coveoLogger->error($e->getMessage());
                $this->emailHelper->sendEmail($e->getMessage(), Constants::ERROR, null);
            }
        }
        $this->_recollectQuotes($productId, $productStatus);
    }
}
