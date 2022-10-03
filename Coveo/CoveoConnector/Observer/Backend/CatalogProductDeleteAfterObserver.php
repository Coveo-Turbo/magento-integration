<?php
/**
 * Coveo Connector Observer call after delete product.
 *
 * @category: Magento
 * @package: Coveo/CoveoConnector
 * @copyright: Copyright © 2022 Magento, Inc. All rights reserved.
 * See COPYING.txt for license details.
 * @author: Perficient Developer <prajapati.anantkumar@perficient.com>
 * @keywords: Module Coveo_CoveoConnector
 */

namespace Coveo\CoveoConnector\Observer\Backend;

use Magento\Framework\Event\Observer;
use Magento\Framework\Event\ObserverInterface;
use Magento\Store\Api\StoreRepositoryInterface;
use Coveo\CoveoConnector\Helper\Data;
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
     * @param ProductSync $productSync
     * @param CoveoLogger $coveoLogger
     */
    public function __construct(
        StoreRepositoryInterface $storeRepository,
        Data $dataHelper,
        ProductSync $productSync,
        CoveoLogger $coveoLogger
    )
    {
        $this->storeRepository = $storeRepository;
        $this->dataHelper = $dataHelper;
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
        $isEnabled = $this->dataHelper->isActive();
        if ($isEnabled) {
            try {
                $eventProduct = $observer->getEvent()->getProduct();
                $sku = $eventProduct->getSku();
                if ($sku) {
                    foreach ($this->storeRepository->getList() as $store) {
                        if ($store->getId() == 0) continue;
                        $apiKey = $this->dataHelper->getApiKey($store->getId());
                        $sourceId = $this->dataHelper->getSourceId($store->getId());
                        $tableName = Data::COVEO_RECORD_TABLE . $store->getCode();
                        if (!empty($apiKey) && !empty($sourceId)) {
                            $this->productSync->setDisableProduct($tableName, $sku);
                        }
                    }
                    $sharedCatalogData = $this->productSync->getAllSharedCatalog();
                    if (!empty($sharedCatalogData)) {
                        foreach ($sharedCatalogData as $sharedCatalog) {
                            $apiKey = $sharedCatalog[Data::COVEO_API_KEY];
                            $sourceId = $sharedCatalog[Data::COVEO_SOURCE_ID];
                            $tableName = Data::COVEO_RECORD_SHARED_CATALOG_TABLE . $sharedCatalog[Data::ENTITY_ID];
                            if (!empty($apiKey) && !empty($sourceId)) {
                                $this->productSync->setDisableProduct($tableName, $sku);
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
