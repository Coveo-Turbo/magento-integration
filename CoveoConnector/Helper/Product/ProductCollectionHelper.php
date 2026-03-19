<?php
/**
 * Coveo Connector Product Collection Helper.
 *
 * @category: Magento
 * @package: Coveo/CoveoConnector
 * @copyright: Copyright © 2022 Magento, Inc. All rights reserved.
 * See COPYING.txt for license details.
 * @author: Perficient and Coveo
 * @keywords: Module Coveo_CoveoConnector
 */

namespace Coveo\CoveoConnector\Helper\Product;

use Magento\Catalog\Model\ResourceModel\Product\CollectionFactory as ProductCollectionFactory;
use Magento\Framework\App\Config\ScopeConfigInterface;
use Magento\Store\Model\ScopeInterface;
use Coveo\CoveoConnector\Logger\Logger as CoveoLogger;
use Coveo\CoveoConnector\Helper\Config\ConfigHelper;

/**
 * Class ProductCollectionHelper
 * Handles product collection retrieval and filtering
 * @package Coveo\CoveoConnector\Helper\Product
 */
class ProductCollectionHelper
{
    /**
     * SKU attribute code
     */
    const SKU = 'sku';

    /**
     * Configuration paths
     */
    const XML_PATH_SYNC_ENABLED_ONLY = 'coveoconnector/general/sync_enabled_only';

    /**
     * @var ProductCollectionFactory
     */
    protected $productCollectionFactory;

    /**
     * @var ScopeConfigInterface
     */
    protected $scopeConfig;

    /**
     * @var CoveoLogger
     */
    protected $coveoLogger;

    /**
     * @var ConfigHelper
     */
    protected $configHelper;

    /**
     * @param ProductCollectionFactory $productCollectionFactory
     * @param ScopeConfigInterface $scopeConfig
     * @param CoveoLogger $coveoLogger
     * @param ConfigHelper $configHelper
     */
    public function __construct(
        ProductCollectionFactory $productCollectionFactory,
        ScopeConfigInterface $scopeConfig,
        CoveoLogger $coveoLogger,
        ConfigHelper $configHelper
    ) {
        $this->productCollectionFactory = $productCollectionFactory;
        $this->scopeConfig = $scopeConfig;
        $this->coveoLogger = $coveoLogger;
        $this->configHelper = $configHelper;
    }

    /**
     * Check if sync should only include enabled products
     *
     * @return bool
     */
    public function getSyncEnabledOnly()
    {
        return (bool)$this->scopeConfig->getValue(
            self::XML_PATH_SYNC_ENABLED_ONLY,
            ScopeInterface::SCOPE_STORE
        );
    }

    /**
     * Get Product collection
     *
     * @param int|null $storeId
     * @param callable|null $sendEmailCallback Optional callback for error notifications
     * @return \Magento\Catalog\Model\ResourceModel\Product\Collection|null
     */
    public function getProducts($storeId = null, $sendEmailCallback = null)
    {
        try {
            $collection = $this->productCollectionFactory->create();
            $collection->addAttributeToSelect('*');
            if ($storeId) {
                $collection->addStoreFilter($storeId);
            }
            
            // Filter by enabled status if configured
            if ($this->getSyncEnabledOnly()) {
                $collection->addAttributeToFilter(
                    'status',
                    \Magento\Catalog\Model\Product\Attribute\Source\Status::STATUS_ENABLED
                );
            }
            
            // Commerce Cloud uses staging tables with multiple rows per entity_id (different row_id values)
            // We filter for currently active versions where updated_in = 2147483647 (max 32-bit int)
            // This means the version is currently active with no scheduled expiration
            // This prevents "Item with the same ID already exists" errors from duplicate entity_ids
            // and ensures we only index the live/active version of each product
            // Only apply this filter if the updated_in column exists (Commerce Cloud only, not Open Source)
            $connection = $collection->getResource()->getConnection();
            $tableName = $collection->getResource()->getEntityTable();
            if ($connection->tableColumnExists($tableName, 'updated_in')) {
                $collection->getSelect()->where('e.updated_in = ?', 2147483647);
            }
            
            // Apply test product limit if configured in Debug settings AND debug mode is enabled
            // This is a safety measure to prevent accidental production use
            if ($this->configHelper->getDebugMode()) {
                $testLimit = $this->configHelper->getTestProductLimit();
                if ($testLimit) {
                    $this->coveoLogger->info("Test mode: Limiting sync to {$testLimit} products (Debug mode enabled)");
                    $idsSelect = clone $collection->getSelect();
                    $idsSelect->reset(\Zend_Db_Select::COLUMNS)->columns('e.entity_id')->limit($testLimit);
                    $productIds = $connection->fetchCol($idsSelect);
                    if (!empty($productIds)) {
                        $collection->addFieldToFilter('entity_id', ['in' => $productIds]);
                    }
                }
            }
            
            return $collection;
        } catch (\Exception $e) {
            $this->coveoLogger->error($e->getMessage());
            if ($sendEmailCallback !== null) {
                $sendEmailCallback($e->getMessage(), 'error', null);
            }
            return null;
        }
    }

    /**
     * Get Product collection by sku
     *
     * @param string $productSku
     * @param int|null $storeId
     * @param callable|null $sendEmailCallback Optional callback for error notifications
     * @return \Magento\Catalog\Model\ResourceModel\Product\Collection|null
     */
    public function getProductsBySku($productSku, $storeId = null, $sendEmailCallback = null)
    {
        try {
            $collection = $this->productCollectionFactory->create();
            $collection->addAttributeToSelect('*');
            $collection->addFieldToFilter(self::SKU, $productSku);
            if ($storeId) {
                $collection->addStoreFilter($storeId);
            }
            return $collection;
        } catch (\Exception $e) {
            $this->coveoLogger->error($e->getMessage());
            if ($sendEmailCallback !== null) {
                $sendEmailCallback($e->getMessage(), 'error', null);
            }
            return null;
        }
    }

    /**
     * Get Product collection by multiple SKUs (bulk loading)
     *
     * This method is optimized for loading many products at once,
     * avoiding N+1 query issues when iterating over SKU lists.
     *
     * @param array $productSkus Array of product SKUs to load
     * @param int|null $storeId Optional store ID to filter by
     * @param callable|null $sendEmailCallback Optional callback for error notifications
     * @return \Magento\Catalog\Model\ResourceModel\Product\Collection|null
     */
    public function getProductsBySkuArray(array $productSkus, $storeId = null, $sendEmailCallback = null)
    {
        try {
            if (empty($productSkus)) {
                return null;
            }

            $collection = $this->productCollectionFactory->create();
            $collection->addAttributeToSelect('*');
            $collection->addFieldToFilter(self::SKU, ['in' => $productSkus]);
            
            if ($storeId) {
                $collection->addStoreFilter($storeId);
            }

            // Filter by enabled status if configured
            if ($this->getSyncEnabledOnly()) {
                $collection->addAttributeToFilter(
                    'status',
                    \Magento\Catalog\Model\Product\Attribute\Source\Status::STATUS_ENABLED
                );
            }

            // Commerce Cloud uses staging tables with multiple rows per entity_id (different row_id values)
            // We filter for currently active versions where updated_in = 2147483647 (max 32-bit int)
            // This means the version is currently active with no scheduled expiration
            // This prevents "Item with the same ID already exists" errors from duplicate entity_ids
            // and ensures we only index the live/active version of each product
            // Only apply this filter if the updated_in column exists (Commerce Cloud only, not Open Source)
            $connection = $collection->getResource()->getConnection();
            $tableName = $collection->getResource()->getEntityTable();
            if ($connection->tableColumnExists($tableName, 'updated_in')) {
                $collection->getSelect()->where('e.updated_in = ?', 2147483647);
            }

            return $collection;
        } catch (\Exception $e) {
            $this->coveoLogger->error($e->getMessage());
            if ($sendEmailCallback !== null) {
                $sendEmailCallback($e->getMessage(), 'error', null);
            }
            return null;
        }
    }
}
