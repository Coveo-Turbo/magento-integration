<?php
/**
 * Product Lookup Helper
 *
 * Handles product data lookups by ID or SKU.
 * Extracted from ProductSync.php as part of refactoring effort.
 *
 * @category: Magento
 * @package: Coveo/CoveoConnector
 * @copyright: Copyright © 2022 Magento, Inc. All rights reserved.
 * @author: Perficient and Coveo
 */

namespace Coveo\CoveoConnector\Helper\Product;

use Magento\Framework\App\ResourceConnection;
use Magento\Catalog\Model\ProductRepository;
use Coveo\CoveoConnector\Api\Constants;
use Coveo\CoveoConnector\Helper\Email\EmailHelper;
use Coveo\CoveoConnector\Logger\Logger as CoveoLogger;

/**
 * Class ProductLookupHelper
 *
 * Provides methods for looking up product data:
 * - Getting product by ID
 * - Batch fetching SKUs by IDs
 * - Batch fetching prices by IDs
 * - Store level product SKUs
 * - Custom table SKUs
 */
class ProductLookupHelper
{
    /**
     * @var ResourceConnection
     */
    private $resourceConnection;

    /**
     * @var ProductRepository
     */
    private $productRepository;

    /**
     * @var EmailHelper
     */
    private $emailHelper;

    /**
     * @var CoveoLogger
     */
    private $coveoLogger;

    /**
     * Constructor
     *
     * @param ResourceConnection $resourceConnection
     * @param ProductRepository $productRepository
     * @param EmailHelper $emailHelper
     * @param CoveoLogger $coveoLogger
     */
    public function __construct(
        ResourceConnection $resourceConnection,
        ProductRepository $productRepository,
        EmailHelper $emailHelper,
        CoveoLogger $coveoLogger
    ) {
        $this->resourceConnection = $resourceConnection;
        $this->productRepository = $productRepository;
        $this->emailHelper = $emailHelper;
        $this->coveoLogger = $coveoLogger;
    }

    /**
     * Get Product by ID
     *
     * @param int $id
     * @return \Magento\Catalog\Api\Data\ProductInterface|null
     */
    public function getProductsById($id)
    {
        try {
            $collection = $this->productRepository->getById($id);
            return $collection;
        } catch (\Exception $e) {
            $this->coveoLogger->error($e->getMessage());
            $this->emailHelper->sendEmail($e->getMessage(), Constants::ERROR, null);
        }
        return null;
    }

    /**
     * Get product SKUs by entity IDs in a single batch query
     *
     * @param array $productIds Array of product entity IDs
     * @return array Associative array of [entity_id => sku]
     */
    public function getProductSkusByIds($productIds)
    {
        $skuMap = array();
        if (empty($productIds)) {
            return $skuMap;
        }
        
        try {
            $connection = $this->resourceConnection->getConnection();
            $tableName = $connection->getTableName('catalog_product_entity');
            $select = $connection->select()
                ->from($tableName, ['entity_id', 'sku'])
                ->where('entity_id IN (?)', $productIds);
            
            $results = $connection->fetchAll($select);
            foreach ($results as $row) {
                $skuMap[$row['entity_id']] = $row['sku'];
            }
        } catch (\Exception $e) {
            $this->coveoLogger->error("Error fetching SKUs by IDs: " . $e->getMessage());
        }
        
        return $skuMap;
    }

    /**
     * Get product prices by entity IDs in a single batch query
     *
     * @param array $productIds Array of product entity IDs
     * @return array Associative array of [entity_id => price]
     */
    public function getProductPricesByIds($productIds)
    {
        $priceMap = array();
        if (empty($productIds)) {
            return $priceMap;
        }
        
        try {
            $connection = $this->resourceConnection->getConnection();
            
            // Get the price attribute ID
            $attributeTable = $connection->getTableName('eav_attribute');
            $entityTypeTable = $connection->getTableName('eav_entity_type');
            $attributeSelect = $connection->select()
                ->from(['a' => $attributeTable], ['attribute_id'])
                ->join(['et' => $entityTypeTable], 'a.entity_type_id = et.entity_type_id', [])
                ->where('et.entity_type_code = ?', 'catalog_product')
                ->where('a.attribute_code = ?', 'price');
            $priceAttributeId = $connection->fetchOne($attributeSelect);
            
            if ($priceAttributeId) {
                // Detect link field (row_id for Commerce Cloud, entity_id for Open Source)
                $productTable = $connection->getTableName('catalog_product_entity');
                $columns = $connection->describeTable($productTable);
                $linkField = isset($columns['row_id']) ? 'row_id' : 'entity_id';
                
                // Validate linkField to prevent SQL injection (defensive coding)
                if (!in_array($linkField, ['row_id', 'entity_id'], true)) {
                    throw new \RuntimeException("Invalid link field detected: {$linkField}");
                }
                
                $priceTable = $connection->getTableName('catalog_product_entity_decimal');
                
                if ($linkField === 'row_id') {
                    // Commerce Cloud: join to get entity_id from row_id
                    $select = $connection->select()
                        ->from(['p' => $priceTable], ['value'])
                        ->join(['e' => $productTable], "p.{$linkField} = e.{$linkField}", ['entity_id'])
                        ->where('p.attribute_id = ?', $priceAttributeId)
                        ->where('p.store_id = 0')
                        ->where('e.entity_id IN (?)', $productIds);
                } else {
                    // Open Source: direct query
                    $select = $connection->select()
                        ->from($priceTable, ['entity_id', 'value'])
                        ->where('attribute_id = ?', $priceAttributeId)
                        ->where('store_id = 0')
                        ->where('entity_id IN (?)', $productIds);
                }
                
                $results = $connection->fetchAll($select);
                foreach ($results as $row) {
                    $priceMap[$row['entity_id']] = (float)$row['value'];
                }
            }
        } catch (\Exception $e) {
            $this->coveoLogger->error("Error fetching prices by IDs: " . $e->getMessage());
        }
        
        return $priceMap;
    }

    /**
     * Get store level product SKUs
     *
     * @param int $storeId
     * @return array
     */
    public function getStoreLevelProductSku($storeId)
    {
        try {
            $connection = $this->resourceConnection->getConnection();
            $select = $connection->select()
                ->from(['CPE' => Constants::CATALOG_PRODUCT_ENTITY], ['DISTINCT(CPE.' . Constants::SKU . ')'])
                ->join(['CPW' => Constants::CATALOG_PRODUCT_WEBSITE], 'CPW.' . Constants::PRODUCT_ID . ' = CPE.' . Constants::ENTITY_ID, ['CPW.' . Constants::PRODUCT_ID])
                ->join(['SW' => Constants::STORE_WEBSITE], 'SW.' . Constants::WEBSITE_ID . ' = CPW.' . Constants::WEBSITE_ID, ['SW.' . Constants::WEBSITE_ID])
                ->where('SW.' . Constants::WEBSITE_ID . ' = ?', $storeId);
            return $connection->fetchAll($select);
        } catch (\Exception $e) {
            $this->coveoLogger->error($e->getMessage());
            $this->emailHelper->sendEmail($e->getMessage(), Constants::ERROR, null);
        }
        return [];
    }

    /**
     * Get custom table SKUs
     *
     * @param string $tableName
     * @return array
     */
    public function getCustomTableSku($tableName)
    {
        try {
            $connection = $this->resourceConnection->getConnection();
            $select = $connection->select()
                ->from($tableName, ['DISTINCT(' . Constants::PRODUCT_SKU . ')']);
            return $connection->fetchAll($select);
        } catch (\Exception $e) {
            $this->coveoLogger->error($e->getMessage());
            $this->emailHelper->sendEmail($e->getMessage(), Constants::ERROR, null);
        }
        return [];
    }
}
