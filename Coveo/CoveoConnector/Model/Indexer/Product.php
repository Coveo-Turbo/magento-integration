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
use Magento\Framework\Api\SearchCriteriaBuilderFactory;
use Coveo\CoveoConnector\Helper\Config\ConfigHelper;
use Coveo\CoveoConnector\Helper\Product\ProductCollectionHelper;
use Coveo\CoveoConnector\Helper\Product\ParentChildProcessor;
use Coveo\CoveoConnector\Helper\Sync\SyncTableHelper;
use Coveo\CoveoConnector\Helper\Dictionary\DictionaryFieldHelper;
use Coveo\CoveoConnector\Helper\Category\CategoryCacheHelper;
use Coveo\CoveoConnector\Helper\Stock\StockHelper;
use Coveo\CoveoConnector\Logger\Logger as CoveoLogger;
use Coveo\CoveoConnector\Model\SyncProgress;
use Coveo\CoveoConnector\Api\Constants;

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
     * @var ConfigHelper
     */
    private $configHelper;
    
    /**
     * @var CoveoLogger
     */
    private $coveoLogger;
    
    /**
     * @var DateTime
     */
    private $dateTime;

    /**
     * @var SearchCriteriaBuilderFactory
     */
    private $searchCriteriaBuilderFactory;

    /**
     * @var SyncProgress
     */
    private $syncProgress;

    /**
     * @var ProductCollectionHelper
     */
    private $productCollectionHelper;

    /**
     * @var DictionaryFieldHelper
     */
    private $dictionaryFieldHelper;

    /**
     * @var CategoryCacheHelper
     */
    private $categoryCacheHelper;

    /**
     * @var StockHelper
     */
    private $stockHelper;

    /**
     * @var ParentChildProcessor
     */
    private $parentChildProcessor;

    /**
     * @var SyncTableHelper
     */
    private $syncTableHelper;

    /**
     * @param IndexerRegistry $indexerRegistry
     * @param ProductRepositoryInterface $productRepository
     * @param StoreManagerInterface $storeManager
     * @param ResourceConnection $resourceConnection
     * @param ConfigHelper $configHelper
     * @param CoveoLogger $coveoLogger
     * @param DateTime $dateTime
     * @param SearchCriteriaBuilderFactory $searchCriteriaBuilderFactory
     * @param SyncProgress $syncProgress
     * @param ProductCollectionHelper $productCollectionHelper
     * @param DictionaryFieldHelper $dictionaryFieldHelper
     * @param CategoryCacheHelper $categoryCacheHelper
     * @param StockHelper $stockHelper
     * @param ParentChildProcessor $parentChildProcessor
     * @param SyncTableHelper $syncTableHelper
     */
    public function __construct(
        IndexerRegistry $indexerRegistry,
        ProductRepositoryInterface $productRepository,
        StoreManagerInterface $storeManager,
        ResourceConnection $resourceConnection,
        ConfigHelper $configHelper,
        CoveoLogger $coveoLogger,
        DateTime $dateTime,
        SearchCriteriaBuilderFactory $searchCriteriaBuilderFactory,
        SyncProgress $syncProgress,
        ProductCollectionHelper $productCollectionHelper,
        DictionaryFieldHelper $dictionaryFieldHelper,
        CategoryCacheHelper $categoryCacheHelper,
        StockHelper $stockHelper,
        ParentChildProcessor $parentChildProcessor,
        SyncTableHelper $syncTableHelper
    ) {
        $this->indexerRegistry = $indexerRegistry;
        $this->productRepository = $productRepository;
        $this->storeManager = $storeManager;
        $this->resourceConnection = $resourceConnection;
        $this->dateTime = $dateTime;
        $this->configHelper = $configHelper;
        $this->coveoLogger = $coveoLogger;
        $this->searchCriteriaBuilderFactory = $searchCriteriaBuilderFactory;
        $this->syncProgress = $syncProgress;
        $this->productCollectionHelper = $productCollectionHelper;
        $this->dictionaryFieldHelper = $dictionaryFieldHelper;
        $this->categoryCacheHelper = $categoryCacheHelper;
        $this->stockHelper = $stockHelper;
        $this->parentChildProcessor = $parentChildProcessor;
        $this->syncTableHelper = $syncTableHelper;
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
    public function execute($ids): void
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
        $batchSize = $this->configHelper->getDeltaSyncBatch();
        $chunks = array_chunk($ids, $batchSize);

        $totalQueued = 0;
        
        foreach ($chunks as $chunk) {
            // Check if stop was requested
            if ($this->syncProgress->shouldStop()) {
                $this->coveoLogger->info(
                    "Coveo MView Indexer: Stop requested, halting after " . $totalQueued . " products queued"
                );
                break;
            }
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
    public function executeFull(): void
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
    public function executeList(array $ids): void
    {
        $this->execute($ids);
    }
    
    /**
     * Execute partial indexing by single ID
     *
     * @param int $id
     * @return void
     */
    public function executeRow($id): void
    {
        $this->execute([$id]);
    }
    
    /**
     * Queue products for Coveo sync by building JSON and inserting into the sync table
     * 
     * This method uses the same ProductSync methods as the observer to build
     * the full product JSON and insert records into coveo_record_sync.
     *
     * @param int[] $productIds
     * @return int Number of products queued
     */
    protected function queueProductsForSync(array $productIds): int
    {
        $connection = $this->resourceConnection->getConnection();
        $tableName = Constants::COVEO_RECORD_TABLE;
        $count = 0;
        $debugMode = $this->configHelper->getDebugMode();
        
        // Get the primary store from configuration
        $primaryStoreId = $this->configHelper->getPrimaryStoreId();
        
        if (empty($primaryStoreId)) {
            $this->coveoLogger->warning(
                "Coveo MView Indexer: No primary store configured. Skipping queue."
            );
            return 0;
        }
        
        try {
            $primaryStore = $this->storeManager->getStore($primaryStoreId);
            $storeCode = $primaryStore->getCode();
        } catch (\Exception $e) {
            $this->coveoLogger->error(
                "Coveo MView Indexer: Could not get primary store: " . $e->getMessage()
            );
            return 0;
        }
        
        // PERFORMANCE: Use batch getList() instead of individual getById() calls
        // This reduces N database queries to 1 query for the entire batch
        $validSkus = [];
        $foundProductIds = [];
        $deletionCount = 0;
        
        try {
            // Build search criteria to fetch all products in one query
            // Use factory to create fresh builder for each batch (prevents filter accumulation)
            $searchCriteria = $this->searchCriteriaBuilderFactory->create()
                ->addFilter('entity_id', $productIds, 'in')
                ->create();
            
            $searchResult = $this->productRepository->getList($searchCriteria);
            
            // Process all products from the batch result
            foreach ($searchResult->getItems() as $product) {
                $productId = $product->getId();
                $foundProductIds[] = $productId;
                $sku = $product->getSku();
                $status = $product->getStatus();
                
                if ($status != \Magento\Catalog\Model\Product\Attribute\Source\Status::STATUS_ENABLED) {
                    // Product is disabled - queue for deletion from Coveo
                    $count += $this->queueProductDeletion($productId, $connection, $this->resourceConnection->getTableName($tableName), $sku);
                    $deletionCount++;
                    continue;
                }
                
                // Add to batch for processing
                $validSkus[$sku] = $productId;
            }
            
            // Log batch deletion summary instead of per-product messages
            if ($deletionCount > 0 && $debugMode == 1) {
                $this->coveoLogger->info(
                    "Coveo MView Indexer: Queued {$deletionCount} disabled products for deletion"
                );
            }
            
            // Log products that were not found (deleted between changelog entry and processing)
            $missingIds = array_diff($productIds, $foundProductIds);
            if (!empty($missingIds) && $debugMode == 1) {
                $this->coveoLogger->info(
                    "Coveo MView Indexer: " . count($missingIds) . " product IDs no longer exist (deletions handled by observer): " . 
                    implode(', ', array_slice($missingIds, 0, 10)) . (count($missingIds) > 10 ? '...' : '')
                );
            }
        } catch (\Exception $e) {
            $this->coveoLogger->error(
                "Coveo MView Indexer: Error batch loading products: " . $e->getMessage()
            );
            return $count;
        }
        
        // Process all valid products in one batch
        if (!empty($validSkus)) {
            try {
                // Get all products at once by their SKUs
                $skuList = array_keys($validSkus);
                $productCollection = $this->productCollectionHelper->getProductsBySku($skuList, $storeCode);
                
                // PERFORMANCE: Pre-load dictionary field values for the batch
                // This replaces N×M×K productRepository calls with bulk SQL queries
                $batchProductIds = [];
                foreach ($productCollection as $product) {
                    $batchProductIds[] = $product->getEntityId();
                }
                $this->dictionaryFieldHelper->preloadDictionaryValues($batchProductIds, $primaryStoreId);
                
                // PERFORMANCE: Pre-load all categories for this batch in bulk
                // This eliminates N+1 queries by loading all categories once instead of per-product
                $this->categoryCacheHelper->preloadCategoriesForProducts($productCollection, $primaryStoreId);
                
                // PERFORMANCE: Pre-load stock status for all products in batch
                $this->stockHelper->preloadStockStatus($batchProductIds);
                
                // Build JSON for all products at once
                // getParentChildData returns an array with keys: parentProductArray, childProductArray, etc.
                $productCollectionArray = $this->parentChildProcessor->getParentChildData($productCollection, $primaryStoreId);
                
                // manageProductCollection needs to be called for each parent product
                // The observer does this by passing a single product's data
                if (!empty($productCollectionArray['parentProductArray'])) {
                    // Process each parent product individually
                    foreach ($productCollectionArray['parentProductArray'] as $parentId => $productData) {
                        // Extract SKU and ID from the product data
                        $productSku = $productData['cat_']['sku'] ?? $productData['ec_skus'] ?? null;
                        $productId = $productData['cat_']['entity_id'] ?? $productData['permanentid'] ?? $parentId;
                        
                        if ($productSku) {
                            // Build the structure expected by manageProductCollection:
                            // ['parentProductArray' => [productId => productData], 'childProductArray' => [...], ...]
                            $singleProductArray = [
                                'parentProductArray' => [$parentId => $productData],
                                'childProductArray' => [],
                                'unsetChildArray' => []
                            ];
                            
                            // Pass this single product to manageProductCollection
                            $this->parentChildProcessor->manageProductCollection($singleProductArray, $productId, $productSku, $tableName);
                            $count++;
                        }
                    }
                }
                
                $this->coveoLogger->info(
                    "Coveo MView Indexer: Queued {$count} products for sync"
                );
            } catch (\Exception $e) {
                $this->coveoLogger->error(
                    "Coveo MView Indexer: Error batch processing products: " . $e->getMessage()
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
        $debugMode = $this->configHelper->getDebugMode();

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
            // `product_sku` is an internal sync-table identity key (entity_id-based).
            // We keep the historical column name for backward compatibility.
            $syncProductKey = (string)$productId;
            // Check if a pending row already exists for this SKU (any action), then convert it to deletion.
            $existingRecordId = $connection->fetchOne(
                $connection->select()
                    ->from($tableName, ['record_id'])
                    ->where('product_sku = ?', $syncProductKey)
                    ->where('sync_status = ?', Constants::PENDING)
                    ->where('parent_id IS NULL')
            );

            $rowsInserted = 0;
            try {
                // Build minimal JSON with documentId for deletion
                $deleteData = [
                    Constants::DOCUMENTID => 'product://' . $productId
                ];

                if ($existingRecordId) {
                    $connection->update(
                        $tableName,
                        [
                            'action' => 'D',
                            'json_string' => json_encode($deleteData),
                            'timestamp' => $this->dateTime->gmtDate()
                        ],
                        ['record_id = ?' => (int)$existingRecordId]
                    );
                } else {
                    $rowsInserted = (int)$connection->insert($tableName, [
                        'product_sku' => $syncProductKey,
                        'parent_id' => null,
                        'sync_status' => Constants::PENDING,
                        'json_string' => json_encode($deleteData),
                        'action' => 'D',
                        'timestamp' => $this->dateTime->gmtDate()
                    ]);

                    if ($rowsInserted <= 0) {
                        $this->coveoLogger->warning(
                            "Coveo MView Indexer: Insert returned 0 rows for deletion SKU {$sku} (ID: {$productId})"
                        );
                    }
                }

                if ($this->configHelper->getUseItemGroupId()) {
                    $standaloneSku = $syncProductKey . Constants::STANDALONE_DOCID_SUFFIX;
                    $existingStandaloneRecordId = $connection->fetchOne(
                        $connection->select()
                            ->from($tableName, ['record_id'])
                            ->where('product_sku = ?', $standaloneSku)
                            ->where('sync_status = ?', Constants::PENDING)
                            ->where('parent_id IS NULL')
                    );

                    $standaloneDeleteData = [
                        Constants::DOCUMENTID => 'product://' . $productId . Constants::STANDALONE_DOCID_SUFFIX
                    ];

                    if ($existingStandaloneRecordId) {
                        $connection->update(
                            $tableName,
                            [
                                'action' => 'D',
                                'json_string' => json_encode($standaloneDeleteData),
                                'timestamp' => $this->dateTime->gmtDate()
                            ],
                            ['record_id = ?' => (int)$existingStandaloneRecordId]
                        );
                    } else {
                        $rowsInserted += (int)$connection->insert($tableName, [
                            'product_sku' => $standaloneSku,
                            'parent_id' => null,
                            'sync_status' => Constants::PENDING,
                            'json_string' => json_encode($standaloneDeleteData),
                            'action' => 'D',
                            'timestamp' => $this->dateTime->gmtDate()
                        ]);
                    }
                }
            } catch (\Exception $e) {
                $this->coveoLogger->error(
                    "Coveo MView Indexer: Failed to queue product SKU {$sku} (ID: {$productId}) for deletion. Error: " . $e->getMessage()
                );
                return 0;
            }

            return $rowsInserted;
        } else {
            $this->coveoLogger->warning(
                "Coveo MView Indexer: Could not find SKU for deleted product ID {$productId}"
            );
        }

        return 0;
    }
}
