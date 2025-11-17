<?php
/**
 * Coveo Connector Plugin for save shared catalog configuration.
 *
 * @category: Magento
 * @package: Coveo/CoveoConnector
 * @copyright: Copyright © 2022 Magento, Inc. All rights reserved.
 * See COPYING.txt for license details.
 * @author: Perficient Developer <prajapati.anantkumar@perficient.com>
 * @keywords: Module Coveo_CoveoConnector
 */

namespace Coveo\CoveoConnector\Plugin\Adminhtml\SharedCatalog\Configure;

use Magento\SharedCatalog\Model\Form\Storage\WizardFactory;
use Magento\Framework\Pricing\Helper\Data as PriceHelper;
use Coveo\CoveoConnector\Helper\Data;
use Coveo\CoveoConnector\Model\ProductSync;
use Coveo\CoveoConnector\Logger\Logger as CoveoLogger;

/**
 * Class SavePlugin
 * @package Coveo\CoveoConnector\Plugin\Adminhtml\SharedCatalog\Configure
 */
class SavePlugin
{
    /**
     * @var WizardFactory
     */
    private $wizardStorageFactory;

    /**
     * @var PriceHelper
     */
    protected $priceHelper;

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
     * @param WizardFactory $wizardStorageFactory
     * @param PriceHelper $priceHelper
     * @param Data $dataHelper
     * @param ProductSync $productSync
     * @param CoveoLogger $coveoLogger
     */
    public function __construct(
        WizardFactory $wizardStorageFactory,
        PriceHelper $priceHelper,
        Data $dataHelper,
        ProductSync $productSync,
        CoveoLogger $coveoLogger
    )
    {
        $this->wizardStorageFactory = $wizardStorageFactory;
        $this->priceHelper = $priceHelper;
        $this->dataHelper = $dataHelper;
        $this->productSync = $productSync;
        $this->coveoLogger = $coveoLogger;
    }

    public function afterExecute(\Magento\SharedCatalog\Controller\Adminhtml\SharedCatalog\Configure\Save $subject, $result)
    {
        $isEnabled = $this->dataHelper->isActive();
        if ($isEnabled) {
            try {
                $currentStorage = $this->wizardStorageFactory->create([
                    'key' => $subject->getRequest()->getParam('configure_key')
                ]);
                $unassignProductSkus = $currentStorage->getUnassignedProductSkus();
                $prices = $currentStorage->getTierPrices(null, true);
                $prices = array_diff_key($prices, array_flip($unassignProductSkus));
                $priceSkuArray = array();
                foreach ($prices as $key => $getPrices) {
                    foreach ($getPrices as $price) {
                        if (array_key_exists(Data::IS_CHANGED, $price)) {
                            $priceSkuArray[$key][] = $price;
                        }
                    }
                }
                $sharedCatalogId = $subject->getRequest()->getParam('shared_catalog_id');
                $sharedCatalogData = $this->productSync->getSharedCatalog($sharedCatalogId);
                if (!empty($sharedCatalogData[Data::CREDENTIAL])) {
                    $apiKey = $sharedCatalogData[Data::CREDENTIAL][Data::COVEO_API_KEY];
                    $sourceId = $sharedCatalogData[Data::CREDENTIAL][Data::COVEO_SOURCE_ID];
                    $tableName = Data::COVEO_RECORD_SHARED_CATALOG_TABLE . $sharedCatalogId;
                    if (!empty($apiKey) && !empty($sourceId)) {
                        foreach ($priceSkuArray as $key => $priceSku) {
                            $productCollection = $this->dataHelper->getProductsBySku($key);
                            $productCollectionArray = $this->productSync->getParentChildData($productCollection);
                            foreach ($productCollection as $product) {
                                foreach ($priceSku as $priceKey => $price){
                                    if (array_key_exists(Data::PRICE, $price)) {
                                        $ProductPrice = $this->priceHelper->currency(number_format($price[Data::PRICE],2, '.', ''),false,false);
                                        $priceSku[$priceKey][Data::PRICE] = $ProductPrice;
                                    }
                                    unset($priceSku[$priceKey][Data::IS_CHANGED]);
                                }
                                $sharedCatalogPrice = json_encode($priceSku);
                                $this->productSync->manageProductCollection($productCollectionArray, $product->getEntityId(), $key, $tableName, $sharedCatalogPrice);
                            }
                        }
                        if (!empty($unassignProductSkus)) {
                            foreach ($unassignProductSkus as $productSku) {
                                $this->productSync->setDisableProduct($tableName, $productSku);
                            }
                        }
                    }
                }
            } catch (\Exception $e) {
                $this->coveoLogger->error($e->getMessage());
                $this->dataHelper->getSendEmail($e->getMessage(),Data::ERROR, null);
            }
        }
        return $result;
    }

    public function beforeExecute(\Magento\SharedCatalog\Controller\Adminhtml\SharedCatalog\Configure\Save $subject)
    {
        $isEnabled = $this->dataHelper->isActive();
        if ($isEnabled) {
            try {
                $currentStorage = $this->wizardStorageFactory->create([
                    'key' => $subject->getRequest()->getParam('configure_key')
                ]);
                $sharedCatalogId = $subject->getRequest()->getParam('shared_catalog_id');
                $assignProductSkus = $currentStorage->getAssignedProductSkus();
                $getArrayDifference = $assignProductSkus;
                if (!empty($assignProductSkus)) {
                    $sharedCatalogData = $this->productSync->getSharedCatalogSkus($sharedCatalogId);
                    $getArrayDifference = array_diff_key($assignProductSkus, $sharedCatalogData);
                }
                $sharedCatalogData = $this->productSync->getSharedCatalog($sharedCatalogId);
                if (!empty($sharedCatalogData[Data::CREDENTIAL])) {
                    $apiKey = $sharedCatalogData[Data::CREDENTIAL][Data::COVEO_API_KEY];
                    $sourceId = $sharedCatalogData[Data::CREDENTIAL][Data::COVEO_SOURCE_ID];
                    $tableName = Data::COVEO_RECORD_SHARED_CATALOG_TABLE . $sharedCatalogId;
                    if (!empty($apiKey) && !empty($sourceId)) {
                        foreach ($getArrayDifference as $sku) {
                            $productCollection = $this->dataHelper->getProductsBySku($sku);
                            $productCollectionArray = $this->productSync->getParentChildData($productCollection);
                            foreach ($productCollection as $product) {
                                $this->productSync->manageProductCollection($productCollectionArray, $product->getEntityId(), $sku, $tableName);
                            }
                        }
                    }
                }
            } catch (\Exception $e) {
                $this->coveoLogger->error($e->getMessage());
                $this->dataHelper->getSendEmail($e->getMessage(), Data::ERROR, null);
            }
        }
    }
}
