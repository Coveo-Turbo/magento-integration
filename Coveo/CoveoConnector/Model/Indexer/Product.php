<?php
/**
 * Coveo Products Indexer
 * 
 * This indexer captures product changes from the MView changelog (coveo_products_cl)
 * and queues them for Coveo delta sync. It works with ALL product modifications including:
 * - Admin UI saves
 * - API updates  
 * - Direct database imports (RapidFlow, etc.)
 * - Mass actions
 *
 * @category: Magento
 * @package: Coveo/CoveoConnector
 * @copyright: Copyright © 2022 Magento, Inc. All rights reserved.
 * @author: Perficient and Coveo
 */

namespace Coveo\CoveoConnector\Model\Indexer;

use Magento\Framework\Indexer\ActionInterface;
use Magento\Framework\Mview\ActionInterface as MviewActionInterface;
use Magento\Framework\Indexer\IndexerRegistry;
use Magento\Catalog\Api\ProductRepositoryInterface;
use Magento\Store\Model\StoreManagerInterface;
use Magento\Framework\App\ResourceConnection;
use Magento\Framework\Stdlib\DateTime\DateTime;
use Coveo\CoveoConnector\Helper\Data;
use Coveo\CoveoConnector\Logger\Logger as CoveoLogger;

/**
 * Class Product
 * 
 * Implements both ActionInterface (for full reindex) and MviewActionInterface (for changelog processing)
 */
class Product implements ActionInterface, MviewActionInterface
{
    /**
     * Indexer ID - must match the id in indexer.xml
     */
    const INDEXER_ID = 'coveo_products';
    
    /**
     * @var IndexerRegistry
     */
    private $indexerRegistry;
    
    /**
     * @var ProductRepositoryInterface
     */
    private $productRepository;
    
    /**
     * @var StoreManagerInterface
     */
    private $storeManager;
    
    /**
     * @var ResourceConnection
     */
    private $resourceConnection;
    
    /**
     * @var Data
     */
    private $dataHelper;
    
    /**
     * @var CoveoLogger
     */
    private $coveoLogger;
    
    /**
     * @var DateTime
     */
    private $dateTime;

    /**
     * @param IndexerRegistry $indexerRegistry
     * @param ProductRepositoryInterface $productRepository
     * @param StoreManagerInterface $storeManager
     * @param ResourceConnection $resourceConnection
     * @param Data $dataHelper
     * @param CoveoLogger $coveoLogger
     * @param DateTime $dateTime
     */
    public function __construct(
        IndexerRegistry $indexerRegistry,
        ProductRepositoryInterface $productRepository,
        StoreManagerInterface $storeManager,
        ResourceConnection $resourceConnection,
        Data $dataHelper,
        CoveoLogger $coveoLogger,
        DateTime $dateTime
    ) {
        $this->indexerRegistry = $indexerRegistry;
        $this->productRepository = $productRepository;
        $this->storeManager = $storeManager;
        $this->resourceConnection = $resourceConnection;
        $this->dateTime = $dateTime;
        $this->dataHelper = $dataHelper;
        $this->coveoLogger = $coveoLogger;
    }
    
    /**
     * Execute materialized view update (called by MView when changelog has entries)
     * 
     * This is the main method called when processing the changelog.
     * It receives product entity IDs that have been modified since the last run.
     *
     * @param int[] $ids Product entity IDs from the changelog
     * @return void
     */
    public function execute($ids)
    {
        if (empty($ids)) {
            return;
        }
        
        // Remove duplicates and filter
        $ids = array_unique(array_filter($ids));
        
        if (empty($ids)) {
            return;
        }
        
        $this->coveoLogger->info(
            "Coveo MView Indexer: Processing " . count($ids) . " product IDs from changelog"
        );
        
        // Process in batches to avoid memory issues
        $batchSize = 100;
        $chunks = array_chunk($ids, $batchSize);

        $totalQueued = 0;
        
        foreach ($chunks as $chunk) {
            $totalQueued += $this->queueProductsForSync($chunk);
        }
        
        $this->coveoLogger->info(
            "Coveo MView Indexer: Queued " . $totalQueued . " products for delta sync"
        );
    }
    
    /**
     * Execute full reindex
     * 
     * For Coveo, we don't want to trigger a full sync automatically.
     * Use the coveo:sync:full command instead.
     *
     * @return void
     */
    public function executeFull()
    {
        $this->coveoLogger->info(
            "Coveo MView Indexer: Full reindex requested. Use 'bin/magento coveo:sync:full' for full catalog sync."
        );
    }
    
    /**
     * Execute partial indexing by ID list
     *
     * @param int[] $ids
     * @return void
     */
    public function executeList(array $ids)
    {
        $this->execute($ids);
    }
    
    /**
     * Execute partial indexing by single ID
     *
     * @param int $id
     * @return void
     */
    public function executeRow($id)
    {
        $this->execute([$id]);
    }
    
    /**
     * Queue products for Coveo sync by inserting them into the sync table
     * 
     * This method loads product data and inserts records into coveo_record_sync
     * with 'Pending' status for the delta sync cron to process.
     *
     * @param int[] $productIds
    * @return int Number of products queued
     */
    protected function queueProductsForSync(array $productIds): int
    {
        $connection = $this->resourceConnection->getConnection();
        $tableName = $this->resourceConnection->getTableName(Data::COVEO_RECORD_TABLE);
        $count = 0;
        $debugMode = $this->dataHelper->getDebugMode();
        
        // Get the primary store ID from configuration
        $primaryStoreId = $this->dataHelper->getPrimaryStoreId();
        
        if (empty($primaryStoreId)) {
            $this->coveoLogger->warning(
                "Coveo MView Indexer: No primary store configured. Skipping queue."
            );
            return 0;
        }
        
        foreach ($productIds as $productId) {
            try {
                // Check if product exists and is valid
                try {
                    $product = $this->productRepository->getById($productId, false, $primaryStoreId);
                } catch (\Magento\Framework\Exception\NoSuchEntityException $e) {
                    // Product was deleted.
                    // We cannot reliably queue a Coveo deletion from MView here because the SKU is typically
                    // removed from catalog_product_entity by the time the changelog is processed.
                    // Deletions initiated through Magento are handled by the delete observer.
                    if ($debugMode == 1) {
                        $this->coveoLogger->info(
                            "Coveo MView Indexer: Product ID {$productId} no longer exists; skipping deletion queue in indexer"
                        );
                    }
                    continue;
                }
                
                // Skip if product is not visible or not enabled
                $status = $product->getStatus();
                $visibility = $product->getVisibility();
                
                if ($status != \Magento\Catalog\Model\Product\Attribute\Source\Status::STATUS_ENABLED) {
                    // Product is disabled - queue for deletion from Coveo
                    $count += $this->queueProductDeletion($productId, $connection, $tableName, (string)$product->getSku());
                    continue;
                }
                
                // Queue for update - insert a minimal record
                // The actual JSON will be built by the delta sync process
                $sku = $product->getSku();
                
                // Check if record already exists with Pending status
                $existingRecord = $connection->fetchOne(
                    $connection->select()
                        ->from($tableName, ['record_id'])
                        ->where('product_sku = ?', $sku)
                        ->where('sync_status = ?', Data::PENDING)
                );
                
                if (!$existingRecord) {
                    // Insert new pending record
                    // Note: json_string will be populated by the delta sync command
                    $rowsInserted = (int)$connection->insert($tableName, [
                        'product_sku' => $sku,
                        'parent_id' => null,
                        'sync_status' => Data::PENDING,
                        'json_string' => null, // Will be built by delta sync
                        'action' => 'U',
                        'timestamp' => $this->dateTime->gmtDate(),
                        'new_record' => 1
                    ]);

                    if ($rowsInserted > 0) {
                        $count += $rowsInserted;
                    } else {
                        $this->coveoLogger->warning(
                            "Coveo MView Indexer: Insert returned 0 rows for SKU {$sku} (ID: {$productId})"
                        );
                    }
                    
                    if ($debugMode == 1) {
                        $this->coveoLogger->info(
                            "Coveo MView Indexer: Queued product SKU {$sku} (ID: {$productId}) for sync"
                        );
                    }
                } else {
                    if ($debugMode == 1) {
                        $this->coveoLogger->info(
                            "Coveo MView Indexer: Product SKU {$sku} already pending, skipping"
                        );
                    }
                }
            } catch (\Exception $e) {
                $this->coveoLogger->error(
                    "Coveo MView Indexer: Error queuing product ID {$productId}: " . $e->getMessage()
                );
            }
        }
        
        return $count;
    }
    
    /**
     * Queue a product for deletion from Coveo
     *
     * @param int $productId
     * @param \Magento\Framework\DB\Adapter\AdapterInterface $connection
     * @param string $tableName
     * @return int Number of records queued (0 or 1)
     */
    protected function queueProductDeletion($productId, $connection, $tableName, ?string $sku = null): int
    {
        $debugMode = $this->dataHelper->getDebugMode();

        if ($sku === null || $sku === '') {
            // Try to get SKU from the product entity table directly
            $productTable = $this->resourceConnection->getTableName('catalog_product_entity');
            $sku = $connection->fetchOne(
                $connection->select()
                    ->from($productTable, ['sku'])
                    ->where('entity_id = ?', $productId)
            );
        }
        
        if ($sku) {
            // Check if already queued for deletion
            $existingRecord = $connection->fetchOne(
                $connection->select()
                    ->from($tableName, ['record_id'])
                    ->where('product_sku = ?', $sku)
                    ->where('sync_status = ?', Data::PENDING)
                    ->where('action = ?', 'D')
            );
            
            if (!$existingRecord) {
                try {
                    $rowsInserted = (int)$connection->insert($tableName, [
                        'product_sku' => $sku,
                        'parent_id' => null,
                        'sync_status' => Data::PENDING,
                        'json_string' => null,
                        'action' => 'D',
                        'timestamp' => $this->dateTime->gmtDate(),
                        'new_record' => 1
                    ]);

                    if ($rowsInserted <= 0) {
                        $this->coveoLogger->warning(
                            "Coveo MView Indexer: Insert returned 0 rows for deletion SKU {$sku} (ID: {$productId})"
                        );
                    }
                } catch (\Exception $e) {
                    $this->coveoLogger->error(
                        "Coveo MView Indexer: Failed to queue product SKU {$sku} (ID: {$productId}) for deletion. Error: " . $e->getMessage()
                    );
                    return 0;
                }
                
                if ($debugMode == 1) {
                    $this->coveoLogger->info(
                        "Coveo MView Indexer: Queued product SKU {$sku} (ID: {$productId}) for deletion"
                    );
                }

                return $rowsInserted;
            }

            return 0;
        } else {
            $this->coveoLogger->warning(
                "Coveo MView Indexer: Could not find SKU for deleted product ID {$productId}"
            );
        }

        return 0;
    }
}
