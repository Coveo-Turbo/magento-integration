<?php
/**
 * Coveo Connector Observer call after delete product.
 *
 * @category: Magento
 * @package: Coveo/CoveoConnector
 * @copyright: Copyright © 2022 Magento, Inc. All rights reserved.
 * See COPYING.txt for license details.
 * @author: Perficient and Coveo
 * @keywords: Module Coveo_CoveoConnector
 */

namespace Coveo\CoveoConnector\Observer\Backend;

use Magento\Framework\Event\Observer;
use Magento\Framework\Event\ObserverInterface;
use Magento\Store\Api\StoreRepositoryInterface;
use Coveo\CoveoConnector\Helper\Data;
use Coveo\CoveoConnector\Helper\Config\ConfigHelper;
use Coveo\CoveoConnector\Model\ProductSync;
use Coveo\CoveoConnector\Logger\Logger as CoveoLogger;

class CatalogProductDeleteAfterObserver implements ObserverInterface
{
    /**
     * @var StoreRepositoryInterface
     */
    protected $storeRepository;

    /**
     * @var Data
     */
    protected $dataHelper;

    /**
     * @var ConfigHelper
     */
    protected $configHelper;

    /**
     * @var ProductSync
     */
    protected $productSync;

    /**
     * @var CoveoLogger
     */
    protected $coveoLogger;

    /**
     * @param StoreRepositoryInterface $storeRepository
     * @param Data $dataHelper
     * @param ConfigHelper $configHelper
     * @param ProductSync $productSync
     * @param CoveoLogger $coveoLogger
     */
    public function __construct(
        StoreRepositoryInterface $storeRepository,
        Data $dataHelper,
        ConfigHelper $configHelper,
        ProductSync $productSync,
        CoveoLogger $coveoLogger
    )
    {
        $this->storeRepository = $storeRepository;
        $this->dataHelper = $dataHelper;
        $this->configHelper = $configHelper;
        $this->productSync = $productSync;
        $this->coveoLogger = $coveoLogger;
    }

    /**
     * After delete product from Magento
     *
     * @param   Observer $observer
     * @return  $this
     */
    public function execute(Observer $observer)
    {
        $isEnabled = $this->configHelper->isActive();
        if ($isEnabled) {
            try {
                $eventProduct = $observer->getEvent()->getProduct();
                $sku = $eventProduct->getSku();
                if ($sku) {
                    // Use single table for deletion (dictionary fields handle all stores)
                    $apiKey = $this->configHelper->getApiKey();
                    $sourceId = $this->configHelper->getSourceId();
                    $tableName = Data::COVEO_RECORD_TABLE;
                    if (!empty($apiKey) && !empty($sourceId)) {
                        $this->productSync->setDisableProduct($tableName, $sku);
                    }
                    
                    // B2B Commerce: Shared catalogs still use separate tables
                    $sharedCatalogData = $this->productSync->getAllSharedCatalog();
                    if (!empty($sharedCatalogData)) {
                        foreach ($sharedCatalogData as $sharedCatalog) {
                            $scApiKey = $sharedCatalog[Data::COVEO_API_KEY];
                            $scSourceId = $sharedCatalog[Data::COVEO_SOURCE_ID];
                            $scTableName = Data::COVEO_RECORD_SHARED_CATALOG_TABLE . $sharedCatalog[Data::ENTITY_ID];
                            if (!empty($scApiKey) && !empty($scSourceId)) {
                                $this->productSync->setDisableProduct($scTableName, $sku);
                            }
                        }
                    }
                }
            } catch (\Exception $e) {
                $this->coveoLogger->error($e->getMessage());
                $this->dataHelper->getSendEmail($e->getMessage(),Data::ERROR, null);
            }
        }
        return $this;
    }
}
