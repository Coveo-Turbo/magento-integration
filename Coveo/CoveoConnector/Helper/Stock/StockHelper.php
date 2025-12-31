<?php
/**
 * Coveo Connector Stock Helper.
 *
 * @category: Magento
 * @package: Coveo/CoveoConnector
 * @copyright: Copyright © 2022 Magento, Inc. All rights reserved.
 * See COPYING.txt for license details.
 * @author: Perficient and Coveo
 * @keywords: Module Coveo_CoveoConnector
 */

namespace Coveo\CoveoConnector\Helper\Stock;

use Magento\CatalogInventory\Api\StockRegistryInterface;
use Magento\Framework\App\ResourceConnection;
use Coveo\CoveoConnector\Logger\Logger as CoveoLogger;

/**
 * Class StockHelper
 * Handles stock status operations with caching for Coveo connector
 * @package Coveo\CoveoConnector\Helper\Stock
 */
class StockHelper
{
    /**
     * Stock status cache for bulk loading optimization
     * Structure: [productId => bool (is_in_stock)]
     * @var array
     */
    protected $stockStatusCache = [];

    /**
     * Flag to indicate if stock cache is populated for current batch
     * @var bool
     */
    protected $stockCacheLoaded = false;

    /**
     * @var StockRegistryInterface|null
     */
    protected $stockRegistry;

    /**
     * @var ResourceConnection
     */
    protected $resourceConnection;

    /**
     * @var CoveoLogger
     */
    protected $coveoLogger;

    /**
     * @param StockRegistryInterface $stockRegistry
     * @param ResourceConnection $resourceConnection
     * @param CoveoLogger $coveoLogger
     */
    public function __construct(
        StockRegistryInterface $stockRegistry,
        ResourceConnection $resourceConnection,
        CoveoLogger $coveoLogger
    ) {
        $this->stockRegistry = $stockRegistry;
        $this->resourceConnection = $resourceConnection;
        $this->coveoLogger = $coveoLogger;
    }

    /**
     * Get stock status for a single product
     *
     * @param int $productId
     * @return string "1" if in stock, "0" if out of stock
     */
    public function getStockStatus($productId)
    {
        try {
            $stockItem = $this->stockRegistry->getStockItem($productId);
            $isInStock = $stockItem ? $stockItem->getIsInStock() : false;
            return $isInStock ? '1' : '0';
        } catch (\Exception $e) {
            $this->coveoLogger->error($e->getMessage());
            return '0';
        }
    }

    /**
     * Preload stock status for a batch of products (PERFORMANCE OPTIMIZATION)
     * This eliminates N individual stock registry calls by using bulk SQL query
     *
     * @param array $productIds Array of product entity IDs
     * @return void
     */
    public function preloadStockStatus(array $productIds)
    {
        if (empty($productIds)) {
            $this->stockCacheLoaded = true;
            return;
        }
        
        try {
            // Clear previous cache
            $this->stockStatusCache = [];
            
            $connection = $this->resourceConnection->getConnection();
            
            // Query cataloginventory_stock_status table directly for better performance
            // This table stores the computed stock status (is_in_stock) per product/stock
            $stockStatusTable = $connection->getTableName('cataloginventory_stock_status');
            
            $select = $connection->select()
                ->from($stockStatusTable, ['product_id', 'stock_status'])
                ->where('product_id IN (?)', $productIds)
                ->where('stock_id = ?', 1); // Default stock
            
            $results = $connection->fetchAll($select);
            
            // Build cache: set stock status for products found in results
            // Store as strings "1"/"0" to match getStockStatus() return type
            foreach ($results as $row) {
                $this->stockStatusCache[$row['product_id']] = $row['stock_status'] ? '1' : '0';
            }
            
            // Only set default for products not found in results
            foreach ($productIds as $productId) {
                if (!isset($this->stockStatusCache[$productId])) {
                    $this->stockStatusCache[$productId] = '0';
                }
            }
            
            $this->stockCacheLoaded = true;
            
        } catch (\Exception $e) {
            $this->coveoLogger->error("Error preloading stock status: " . $e->getMessage());
            $this->stockCacheLoaded = false;
        }
    }

    /**
     * Get stock status using cache when available
     *
     * @param int $productId
     * @return string "1" if in stock, "0" if out of stock
     */
    public function getStockStatusCached($productId)
    {
        // Use cache if available
        if ($this->stockCacheLoaded && isset($this->stockStatusCache[$productId])) {
            return $this->stockStatusCache[$productId];
        }
        
        // Fall back to original method
        return $this->getStockStatus($productId);
    }

    /**
     * Clear the stock status cache
     *
     * @return void
     */
    public function clearStockCache()
    {
        $this->stockStatusCache = [];
        $this->stockCacheLoaded = false;
    }

    /**
     * Check if stock cache is loaded
     *
     * @return bool
     */
    public function isStockCacheLoaded()
    {
        return $this->stockCacheLoaded;
    }
}
