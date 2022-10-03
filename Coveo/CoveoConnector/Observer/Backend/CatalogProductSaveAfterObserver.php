<?php
/**
 * Coveo Connector Observer call after save product.
 *
 * @category: Magento
 * @package: Coveo/CoveoConnector
 * @copyright: Copyright © 2022 Magento, Inc. All rights reserved.
 * See COPYING.txt for license details.
 * @author: Perficient Developer <prajapati.anantkumar@perficient.com>
 * @keywords: Module Coveo_CoveoConnector
 */

namespace Coveo\CoveoConnector\Observer\Backend;

use Magento\Framework\Event\ObserverInterface;
use Magento\Quote\Model\ResourceModel\Quote;
use Magento\Store\Model\StoreManagerInterface;
use Coveo\CoveoConnector\Helper\Data;
use Coveo\CoveoConnector\Model\ProductSync;
use Coveo\CoveoConnector\Logger\Logger as CoveoLogger;

class CatalogProductSaveAfterObserver implements ObserverInterface
{
    /**
     * @var Quote
     */
    protected $quote;

    /**
     * @var Data
     */
    protected $dataHelper;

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
     * @param Quote $quote
     * @param Data $dataHelper
     * @param StoreManagerInterface $storeManager
     * @param ProductSync $productSync
     * @param CoveoLogger $coveoLogger
     */
    public function __construct(
        Quote $quote,
        Data $dataHelper,
        StoreManagerInterface $storeManager,
        ProductSync $productSync,
        CoveoLogger $coveoLogger
    )
    {
        $this->quote = $quote;
        $this->dataHelper = $dataHelper;
        $this->storeManager = $storeManager;
        $this->productSync = $productSync;
        $this->coveoLogger = $coveoLogger;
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
        $sharedCatalogIds = $product->getSharedCatalog();
        $isEnabled = $this->dataHelper->isActive();
        if ($isEnabled) {
            try {
                foreach ($product->getWebsiteIds() as $websiteId) {
                    $storeData = $this->storeManager->getWebsite($websiteId)->getStores();
                    foreach ($storeData as $store) {
                        $apiKey = $this->dataHelper->getApiKey($store->getId());
                        $sourceId = $this->dataHelper->getSourceId($store->getId());
                        $tableName = Data::COVEO_RECORD_TABLE . $store->getCode();
                        $dataIndex = $this->dataHelper->getDataIndex($store->getId());
                        if ($dataIndex) {
                            if (!empty($apiKey) && !empty($sourceId)) {
                                $productCollection = $this->dataHelper->getProductsBySku($sku, $store->getCode());
                                $productCollectionArray = $this->productSync->getParentChildData($productCollection);
                                $this->productSync->manageProductCollection($productCollectionArray, $productId, $sku, $tableName);
                            } else {
                                $message = __('Please add credential to Coveo fields for Store : '). $store->getCode();
                                $this->coveoLogger->info($message);
                            }
                        } else {
                            $message = __('Please enable product data index from backend configuration.');
                            $this->coveoLogger->info($message);
                        }
                    }
                }
                if (!empty($sharedCatalogIds)) {
                    foreach ($sharedCatalogIds as $sharedCatalogId) {
                        $sharedCatalogData = $this->productSync->getSharedCatalog($sharedCatalogId);
                        if (!empty($sharedCatalogData[Data::CREDENTIAL])) {
                            $apiKey = $sharedCatalogData[Data::CREDENTIAL][Data::COVEO_API_KEY];
                            $sourceId = $sharedCatalogData[Data::CREDENTIAL][Data::COVEO_SOURCE_ID];
                            $tableName = Data::COVEO_RECORD_SHARED_CATALOG_TABLE . $sharedCatalogId;
                            if (!empty($apiKey) && !empty($sourceId)) {
                                $productCollection = $this->dataHelper->getProductsBySku($sku);
                                $productCollectionArray = $this->productSync->getParentChildData($productCollection);
                                $this->productSync->manageProductCollection($productCollectionArray, $productId, $sku, $tableName);
                            }
                        }
                    }
                }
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
                    foreach ($unassignedProductArray as $websiteId) {
                        $storeData = $this->storeManager->getWebsite($websiteId)->getStores();
                        foreach ($storeData as $store) {
                            $apiKey = $this->dataHelper->getApiKey($store->getId());
                            $sourceId = $this->dataHelper->getSourceId($store->getId());
                            $tableName = Data::COVEO_RECORD_TABLE . $store->getCode();
                            $dataIndex = $this->dataHelper->getDataIndex($store->getId());
                            if ($dataIndex) {
                                if (!empty($apiKey) && !empty($sourceId)) {
                                    $this->productSync->setDisableProduct($tableName, $sku);
                                } else {
                                    $message = __('Please add credential to Coveo fields for Store : ') . $store->getCode();
                                    $this->coveoLogger->info($message);
                                }
                            } else {
                                $message = __('Please enable product data index from backend configuration.');
                                $this->coveoLogger->info($message);
                            }
                        }
                    }
                }
                $oldSharedCatalog = $product->getOrigData('coveo_shared_catalog');
                $newSharedCatalog = $product->getData('coveo_shared_catalog');
                $oldSharedCatalogArray = array();
                $newSharedCatalogArray = array();
                if (isset($oldSharedCatalog)) {
                    $oldSharedCatalogArray = explode(',', $oldSharedCatalog);
                }
                if (isset($newSharedCatalog)) {
                    $newSharedCatalogArray = explode(',', $newSharedCatalog);
                }
                $unassignedSharedCatalogArray = array_diff($oldSharedCatalogArray, $newSharedCatalogArray);
                if (!empty($unassignedSharedCatalogArray)) {
                    foreach ($unassignedSharedCatalogArray as $sharedCatalogId) {
                        $sharedCatalogData = $this->productSync->getSharedCatalog($sharedCatalogId);
                        if (!empty($sharedCatalogData[Data::CREDENTIAL])) {
                            $apiKey = $sharedCatalogData[Data::CREDENTIAL][Data::COVEO_API_KEY];
                            $sourceId = $sharedCatalogData[Data::CREDENTIAL][Data::COVEO_SOURCE_ID];
                            $tableName = Data::COVEO_RECORD_SHARED_CATALOG_TABLE . $sharedCatalogId;
                            if (!empty($apiKey) && !empty($sourceId)) {
                                $this->productSync->setDisableProduct($tableName, $sku);
                            } else {
                                $message = __('Please add credential to Coveo fields for Shared Catalog : ') . $sharedCatalogId;
                                $this->coveoLogger->info($message);
                            }
                        }
                    }
                }
            } catch (\Exception $e) {
                $this->coveoLogger->error($e->getMessage());
                $this->dataHelper->getSendEmail($e->getMessage(),Data::ERROR, null);
            }
        }
        $this->_recollectQuotes($productId, $productStatus);
    }
}
