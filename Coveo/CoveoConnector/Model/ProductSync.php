<?php
/**
 * Coveo Connector Product Data Sync model
 *
 * @category: Magento
 * @package: Coveo/CoveoConnector
 * @copyright: Copyright © 2022 Magento, Inc. All rights reserved.
 * SSee COPYING.txt for license details.
 * @author: Perficient and Coveo
 * @keywords: Module Coveo_CoveoConnector
 */

namespace Coveo\CoveoConnector\Model;

use Magento\Framework\Model\AbstractModel;
use Magento\Framework\Stdlib\DateTime\DateTime;
use Magento\Bundle\Api\ProductLinkManagementInterface;
use Magento\Store\Api\StoreRepositoryInterface;
use Magento\Framework\App\ResourceConnection;
use Magento\Catalog\Model\ProductRepository;
use Coveo\CoveoConnector\Helper\Email\EmailHelper;
use Coveo\CoveoConnector\Helper\Product\ProductDataBuilder;
use Coveo\CoveoConnector\Api\Constants;
use Coveo\CoveoConnector\Helper\Config\ConfigHelper;
use Coveo\CoveoConnector\Helper\Product\ProductCollectionHelper;
use Coveo\CoveoConnector\Helper\Product\ParentProductHelper;
use Coveo\CoveoConnector\Helper\Dictionary\DictionaryStoreHelper;
use Coveo\CoveoConnector\Helper\Dictionary\DictionaryFieldHelper;
use Coveo\CoveoConnector\Helper\Category\CategoryCacheHelper;
use Coveo\CoveoConnector\Helper\Stock\StockHelper;
use Coveo\CoveoConnector\Helper\Attribute\AttributeCacheHelper;
use Coveo\CoveoConnector\Helper\Sync\SyncTableHelper;
use Coveo\CoveoConnector\Helper\Product\ProductLookupHelper;
use Coveo\CoveoConnector\Helper\Product\ParentChildProcessor;
use Coveo\CoveoConnector\Helper\Product\SharedCatalogProcessor;
use Coveo\CoveoConnector\Helper\Sync\CoveoSyncUploader;
use Coveo\CoveoConnector\Model\CoveoStreamApi;
use Coveo\CoveoConnector\Logger\Logger as CoveoLogger;

/**
 * Class ProductSync
 * @package Coveo\CoveoConnector\Model
 */
class ProductSync extends AbstractModel
{
    /**
     * @var ProductLinkManagementInterface
     */
    protected $productLinkManagement;

    /**
     * @var StoreRepositoryInterface
     */
    protected $storeRepository;

    /**
     * @var ProductRepository
     */
    protected $productRepository;

    /**
     * @var EmailHelper
     */
    protected $emailHelper;

    /**
     * @var ProductDataBuilder
     */
    protected $productDataBuilder;

    /**
     * @var ConfigHelper
     */
    protected $configHelper;

    /**
     * @var CoveoStreamApi
     */
    protected $coveoStreamApi;

    /**
     * @var DateTime
     */
    protected $dateTime;

    /**
     * @var CoveoLogger
     */
    protected $coveoLogger;

    /**
     * @var ResourceConnection
     */
    private $resourceConnection;

    /**
     * @var SyncProgress
     */
    protected $syncProgress;

    /**
     * @var ProductCollectionHelper
     */
    protected $productCollectionHelper;

    /**
     * @var ParentProductHelper
     */
    protected $parentProductHelper;

    /**
     * @var DictionaryStoreHelper
     */
    protected $dictionaryStoreHelper;

    /**
     * @var DictionaryFieldHelper
     */
    protected $dictionaryFieldHelper;

    /**
     * @var CategoryCacheHelper
     */
    protected $categoryCacheHelper;

    /**
     * @var StockHelper
     */
    protected $stockHelper;

    /**
     * @var AttributeCacheHelper
     */
    protected $attributeCacheHelper;

    /**
     * @var SyncTableHelper
     */
    protected $syncTableHelper;

    /**
     * @var ProductLookupHelper
     */
    protected $productLookupHelper;

    /**
     * @var ParentChildProcessor
     */
    protected $parentChildProcessor;

    /**
     * @var SharedCatalogProcessor
     */
    protected $sharedCatalogProcessor;

    /**
     * @var CoveoSyncUploader
     */
    protected $coveoSyncUploader;

    /**
     * @param ProductLinkManagementInterface $productLinkManagement
     * @param StoreRepositoryInterface $storeRepository
     * @param ProductRepository $productRepository
     * @param EmailHelper $emailHelper
     * @param ProductDataBuilder $productDataBuilder
     * @param ConfigHelper $configHelper
     * @param CoveoStreamApi $coveoStreamApi
     * @param DateTime $dateTime
     * @param CoveoLogger $coveoLogger
     * @param ResourceConnection $resourceConnection
     * @param SyncProgress $syncProgress
     * @param ProductCollectionHelper $productCollectionHelper
     * @param ParentProductHelper $parentProductHelper
     * @param DictionaryStoreHelper $dictionaryStoreHelper
     * @param DictionaryFieldHelper $dictionaryFieldHelper
     * @param CategoryCacheHelper $categoryCacheHelper
     * @param StockHelper $stockHelper
     * @param AttributeCacheHelper $attributeCacheHelper
     * @param SyncTableHelper $syncTableHelper
     * @param ProductLookupHelper $productLookupHelper
     * @param ParentChildProcessor $parentChildProcessor
     * @param SharedCatalogProcessor $sharedCatalogProcessor
     * @param CoveoSyncUploader $coveoSyncUploader
     */
    public function __construct(
        ProductLinkManagementInterface $productLinkManagement,
        StoreRepositoryInterface $storeRepository,
        ProductRepository $productRepository,
        EmailHelper $emailHelper,
        ProductDataBuilder $productDataBuilder,
        ConfigHelper $configHelper,
        CoveoStreamApi $coveoStreamApi,
        DateTime $dateTime,
        CoveoLogger $coveoLogger,
        ResourceConnection $resourceConnection,
        SyncProgress $syncProgress,
        ProductCollectionHelper $productCollectionHelper,
        ParentProductHelper $parentProductHelper,
        DictionaryStoreHelper $dictionaryStoreHelper,
        DictionaryFieldHelper $dictionaryFieldHelper,
        CategoryCacheHelper $categoryCacheHelper,
        StockHelper $stockHelper,
        AttributeCacheHelper $attributeCacheHelper,
        SyncTableHelper $syncTableHelper,
        ProductLookupHelper $productLookupHelper,
        ParentChildProcessor $parentChildProcessor,
        SharedCatalogProcessor $sharedCatalogProcessor,
        CoveoSyncUploader $coveoSyncUploader
    )
    {
        $this->productLinkManagement = $productLinkManagement;
        $this->storeRepository = $storeRepository;
        $this->productRepository = $productRepository;
        $this->emailHelper = $emailHelper;
        $this->productDataBuilder = $productDataBuilder;
        $this->configHelper = $configHelper;
        $this->coveoStreamApi = $coveoStreamApi;
        $this->syncProgress = $syncProgress;
        $this->dateTime = $dateTime;
        $this->coveoLogger = $coveoLogger;
        $this->resourceConnection = $resourceConnection;
        $this->productCollectionHelper = $productCollectionHelper;
        $this->parentProductHelper = $parentProductHelper;
        $this->dictionaryStoreHelper = $dictionaryStoreHelper;
        $this->dictionaryFieldHelper = $dictionaryFieldHelper;
        $this->categoryCacheHelper = $categoryCacheHelper;
        $this->stockHelper = $stockHelper;
        $this->attributeCacheHelper = $attributeCacheHelper;
        $this->syncTableHelper = $syncTableHelper;
        $this->productLookupHelper = $productLookupHelper;
        $this->parentChildProcessor = $parentChildProcessor;
        $this->sharedCatalogProcessor = $sharedCatalogProcessor;
        $this->coveoSyncUploader = $coveoSyncUploader;
    }

    /**
     * Store Product Data Full Sync (Staging phase)
     *
     * @param string|null $cronRun
     * @param bool $skipLock Skip lock acquisition (used when called from a method that already holds the lock)
     * @return array
     */
    public function stageFullSyncData($cronRun = null, $skipLock = false)
    {
        $lockAcquired = false;
        try {
            // Acquire lock to prevent concurrent syncs (unless already held by caller)
            if (!$skipLock) {
                if (!$this->syncProgress->acquireFullSyncLock()) {
                    $this->coveoLogger->info('Full sync skipped: Could not acquire lock - another sync is running');
                    return false;
                }
                $lockAcquired = true;
                
                // Clear any stale stop request from previous runs
                // Stop flag is only for interrupting running syncs, not preventing new ones
                $this->syncProgress->clearStopRequest();
            }
            
            $debugMode = $this->configHelper->getDebugMode();
            $isEnabled = $this->configHelper->isActive();
            
            if ($isEnabled) {
                // Purge delta sync table at the START of full sync
                // Full sync will push everything to Coveo, so existing delta records are redundant
                // Any changes made DURING the sync will be captured by observers
                $tableName = Constants::COVEO_RECORD_TABLE;
                $this->syncTableHelper->purgeSyncTableBeforeFullSync($tableName);
                // Get the primary store ID from configuration
                $primaryStoreId = $this->configHelper->getPrimaryStoreId();
                
                if (empty($primaryStoreId)) {
                    $this->coveoLogger->error("No primary store configured for Coveo sync. Please configure 'Primary Store View for Sync' in admin.");
                    return false;
                }
                
                try {
                    $store = $this->storeRepository->getById($primaryStoreId);
                } catch (\Exception $e) {
                    $this->coveoLogger->error("Invalid primary store ID {$primaryStoreId}: " . $e->getMessage());
                    return false;
                }
                
                $this->coveoLogger->info("Using primary store '{$store->getCode()}' (ID: {$store->getId()}) for full sync with dictionary fields");
                
                $dataIndex = $this->configHelper->getDataIndex($store->getId());
                if ($dataIndex) {
                    $apiKey = $this->configHelper->getApiKey();
                    $apiUrl = $this->configHelper->getCategoryApiUrl($store->getId());
                    $sourceId = $this->configHelper->getSourceId();
                    $organizationId = $this->configHelper->getOrganizationId($store->getId());
                    $tableName = Constants::COVEO_RECORD_TABLE;
                        
                        if (!empty($apiKey) && !empty($sourceId)) {
                            // IMPROVEMENT: Get batch size from configuration (default 500)
                            $batchSize = $this->configHelper->getFullSyncStoreLevelBatch($store->getId());
                            if (empty($batchSize)) {
                                $batchSize = 500; // Default batch size
                            }
                            
                            // Get total count first WITHOUT loading all products
                            $productCollection = $this->productCollectionHelper->getProducts($store->getId());
                            $totalProducts = $productCollection->getSize();
                                                
                            if ($totalProducts > 0) {
                                $this->coveoLogger->info("Starting full sync for store {$store->getCode()}: {$totalProducts} products, batch size: {$batchSize}");
                                
                                // Calculate number of pages
                                $totalPages = ceil($totalProducts / $batchSize);
                                
                                // Open stream for batch processing
                                $openStream = $this->coveoStreamApi->getOpenStream(
                                    $apiUrl, $apiKey, $organizationId, $sourceId
                                );
                                
                                if ($openStream != null) {
                                    $openStreamArray = json_decode($openStream);
                                    
                                    // PERFORMANCE: Pre-load attribute options once per store
                                    // This caches select/multiselect option labels to avoid repeated lookups
                                    $this->attributeCacheHelper->preloadAttributeOptions($store->getId());
                                    
                                    // Initialize progress tracking
                                    if (!$cronRun) {
                                        $this->syncProgress->startSync($totalPages, $totalProducts, $store->getCode(), $store->getName());
                                        $this->coveoLogger->info("Progress tracking started - View in admin: Coveo > Sync Monitor");
                                    }
                                    
                                    // Process products in batches
                                    for ($page = 1; $page <= $totalPages; $page++) {
                                        // Check if sync should stop
                                        if (!$cronRun && $this->syncProgress->shouldStop()) {
                                            $this->coveoLogger->info("Sync stopped by user request at batch {$page}/{$totalPages}");
                                            $this->syncProgress->stopSync();
                                            $message = "Sync stopped by user after completing batch " . ($page - 1) . " of {$totalPages}";
                                            if ($cronRun) {
                                                $this->sendEmailNotification($store, $message);
                                            }
                                            return $message;
                                        }
                                        
                                        // Create fresh collection for each batch to avoid memory issues
                                        $batchCollection = $this->productCollectionHelper->getProducts($store->getId());
                                        $batchCollection->setPageSize($batchSize);
                                        $batchCollection->setCurPage($page);
                                        $batchCollection->clear(); // Clear previous data
                                        
                                        $processedCount = ($page - 1) * $batchSize;
                                        $this->coveoLogger->info("Processing batch {$page}/{$totalPages} (products {$processedCount}-" . min($processedCount + $batchSize, $totalProducts) . ")");
                                        
                                        try {
                                            $batchCount = $batchCollection->count();
                                        } catch (\Exception $e) {
                                            $this->coveoLogger->error("Error loading batch {$page}: " . $e->getMessage() . " - skipping to next batch");
                                            if (!$cronRun) {
                                                // When entire batch fails, count all products in batch as failed
                                                $productsInBatch = min($batchSize, $totalProducts - (($page - 1) * $batchSize));
                                                $this->syncProgress->updateBatch($page, false, 0, $productsInBatch);
                                            }
                                            continue;
                                        }
                                        
                                        if ($batchCount > 0) {
                                            $batchTimings = [];
                                            $batchStart = microtime(true);
                                            
                                            // PERFORMANCE: Pre-load dictionary field values for the batch
                                            // This replaces N×M×K productRepository calls with bulk SQL queries
                                            // Note: Don't use getAllIds() as it ignores pagination and returns ALL IDs
                                            // Instead, collect IDs from the actual paginated collection
                                            $batchProductIds = [];
                                            foreach ($batchCollection as $product) {
                                                $batchProductIds[] = $product->getEntityId();
                                            }
                                            $this->dictionaryFieldHelper->preloadDictionaryValues($batchProductIds, $store->getId());
                                            $batchTimings['preload_dictionary'] = round((microtime(true) - $batchStart) * 1000);
                                            $sectionStart = microtime(true);
                                            
                                            // PERFORMANCE: Pre-load all categories for this batch in bulk
                                            // This eliminates N+1 queries by loading all categories once instead of per-product
                                            $this->categoryCacheHelper->preloadCategoriesForProducts($batchCollection, $store->getId());
                                            $batchTimings['preload_categories'] = round((microtime(true) - $sectionStart) * 1000);
                                            $sectionStart = microtime(true);
                                            
                                            // PERFORMANCE: Pre-load stock status for all products in batch
                                            // This eliminates N individual stockRegistry calls
                                            $this->stockHelper->preloadStockStatus($batchProductIds);
                                            $batchTimings['preload_stock'] = round((microtime(true) - $sectionStart) * 1000);
                                            $sectionStart = microtime(true);
                                            
                                            try {
                                                $productCollectionArray = $this->parentChildProcessor->getParentChildData($batchCollection, $store->getId());
                                            } catch (\Exception $e) {
                                                $this->coveoLogger->error("Error processing batch {$page}: " . $e->getMessage() . " - skipping to next batch");
                                                if (!$cronRun) {
                                                    // When entire batch fails, count all products in batch as failed
                                                    $productsInBatch = min($batchSize, $totalProducts - (($page - 1) * $batchSize));
                                                    $this->syncProgress->updateBatch($page, false, 0, $productsInBatch);
                                                }
                                                continue;
                                            }
                                            $batchTimings['get_parent_child'] = round((microtime(true) - $sectionStart) * 1000);
                                            $sectionStart = microtime(true);
                                            if (!$productCollectionArray || !isset($productCollectionArray[Constants::UNSET_CHILD_ARRAY])) {
                                                $this->coveoLogger->error("Failed to get parent/child data for batch {$page} - marking as failed");
                                                if (!$cronRun) {
                                                    // When entire batch fails, count all products in batch as failed
                                                    $productsInBatch = min($batchSize, $totalProducts - (($page - 1) * $batchSize));
                                                    $this->syncProgress->updateBatch($page, false, 0, $productsInBatch);
                                                }
                                                continue;
                                            }
                                            
                                            // Track failed products from this batch
                                            $failedProductsInBatch = $productCollectionArray['failed_product_count'] ?? 0;
                                            if ($failedProductsInBatch > 0) {
                                                $this->coveoLogger->warning("Batch {$page}/{$totalPages}: {$failedProductsInBatch} product(s) failed to process");
                                            }
                                            
                                            foreach ($productCollectionArray[Constants::UNSET_CHILD_ARRAY] as $child) {
                                                unset($productCollectionArray[Constants::PARENT_PRODUCT_ARRAY][$child]);
                                            }
                                            $productDataArray = $this->parentChildProcessor->getMergeParentChildData(
                                                $productCollectionArray[Constants::PARENT_PRODUCT_ARRAY], 
                                                $productCollectionArray[Constants::CHILD_PRODUCT_ARRAY], 
                                                $tableName
                                            );
                                            $batchTimings['merge_parent_child'] = round((microtime(true) - $sectionStart) * 1000);
                                            $sectionStart = microtime(true);
                                            
                                            if (!$cronRun) {
                                                if (count($productDataArray) > 0) {
                                                    // Get upload URI for this batch with exponential backoff retry logic
                                                    $uploadUri = null;
                                                    $maxRetries = 5;
                                                    $retryCount = 0;
                                                    $baseDelay = 2; // Start with 2 seconds
                                                    
                                                    if ($page == 1) {
                                                        // First batch uses the uploadUri from open stream
                                                        $uploadUri = $openStreamArray->uploadUri;
                                                    } else {
                                                        // Subsequent batches get a new chunk URL with exponential backoff retry
                                                        while ($retryCount < $maxRetries && $uploadUri === null) {
                                                            $responseChunk = $this->coveoStreamApi->getChunkForStream(
                                                                $apiUrl, $apiKey, $organizationId, $sourceId,
                                                                $openStreamArray->streamId
                                                            );
                                                            
                                                            if (!empty($responseChunk)) {
                                                                $responseChunkArray = json_decode($responseChunk);
                                                                if (isset($responseChunkArray->uploadUri)) {
                                                                    $uploadUri = $responseChunkArray->uploadUri;
                                                                } elseif (isset($responseChunkArray->errorCode)) {
                                                                    // Handle rate limiting (429) and burst limit errors
                                                                    if ($responseChunkArray->errorCode === 'STREAM_API_BURST_LIMIT_REACHED') {
                                                                        // Extract wait time from message if available (e.g., "retry after waiting 106 seconds")
                                                                        $waitTime = null;
                                                                        if (isset($responseChunkArray->message) && preg_match('/waiting (\d+) seconds/', $responseChunkArray->message, $matches)) {
                                                                            $waitTime = (int)$matches[1];
                                                                        }
                                                                        
                                                                        if ($waitTime !== null) {
                                                                            $this->coveoLogger->warning("Batch {$page}/{$totalPages}: Stream API burst limit reached. Waiting {$waitTime} seconds as instructed...");
                                                                            // Update progress to show throttling
                                                                            $this->syncProgress->setThrottle(true, $waitTime);
                                                                            sleep($waitTime);
                                                                            // Clear throttle status after wait
                                                                            $this->syncProgress->setThrottle(false, 0);
                                                                            $retryCount++;
                                                                            continue;
                                                                        }
                                                                    }
                                                                    
                                                                    $this->coveoLogger->warning("Batch {$page}/{$totalPages}: Chunk stream error - {$responseChunkArray->errorCode}");
                                                                }
                                                            }
                                                            
                                                            if ($uploadUri === null) {
                                                                $retryCount++;
                                                                if ($retryCount < $maxRetries) {
                                                                    // Exponential backoff: 2^retryCount * baseDelay with max cap
                                                                    $delay = min(pow(2, $retryCount) * $baseDelay, 120); // Cap at 2 minutes
                                                                    // Add jitter (random 0-25% variation) to prevent thundering herd
                                                                    $jitter = $delay * (rand(0, 25) / 100);
                                                                    $actualDelay = (int)($delay + $jitter);
                                                                    
                                                                    $this->coveoLogger->warning("Chunk stream failed for batch {$page}/{$totalPages}, retrying in {$actualDelay}s (attempt {$retryCount}/{$maxRetries})...");
                                                                    sleep($actualDelay);
                                                                }
                                                            }
                                                        }
                                                    }
                                                    
                                                    if ($uploadUri) {
                                                        $batchTimings['get_upload_uri'] = round((microtime(true) - $sectionStart) * 1000);
                                                        $sectionStart = microtime(true);
                                                        
                                                        $this->coveoSyncUploader->uploadToStream($productDataArray, $uploadUri, $apiKey);
                                                        $batchTimings['coveo_upload'] = round((microtime(true) - $sectionStart) * 1000);
                                                        
                                                        // Log batch timing breakdown
                                                        $totalBatchTime = round((microtime(true) - $batchStart) * 1000);
                                                        $timingDetails = implode(', ', array_map(
                                                            fn($k, $v) => "{$k}={$v}ms",
                                                            array_keys($batchTimings),
                                                            array_values($batchTimings)
                                                        ));
                                                        $this->coveoLogger->info("[PERF] Batch {$page}/{$totalPages}: {$totalBatchTime}ms total - {$timingDetails}");
                                                        
                                                        $this->coveoLogger->info("Batch {$page}/{$totalPages} synced successfully");
                                                        // Update progress tracking - batch succeeded
                                                        try {
                                                            $this->syncProgress->updateBatch($page, true, $retryCount, $failedProductsInBatch);
                                                        } catch (\Exception $e) {
                                                            $this->coveoLogger->error("Failed to update progress for batch {$page}: " . $e->getMessage());
                                                        }
                                                    } else {
                                                        $this->coveoLogger->error("Failed to get upload URI for batch {$page}/{$totalPages} after {$maxRetries} retries - skipping batch");
                                                        // Update progress tracking - batch failed
                                                        try {
                                                            // When entire batch fails, count all products in batch as failed
                                                            $productsInBatch = min($batchSize, $totalProducts - (($page - 1) * $batchSize));
                                                            $this->syncProgress->updateBatch($page, false, $retryCount, $productsInBatch);
                                                        } catch (\Exception $e) {
                                                            $this->coveoLogger->error("Failed to update progress for batch {$page}: " . $e->getMessage());
                                                        }
                                                    }
                                                }
                                            }
                                        }
                                        
                                        // Clear memory after each batch
                                        $batchCollection->clear();
                                        unset($batchCollection, $productCollectionArray, $productDataArray);
                                        
                                        // Clear dictionary, category, and stock caches to free memory
                                        $this->dictionaryFieldHelper->clearDictionaryCache();
                                        $this->categoryCacheHelper->clearCategoryCache();
                                        $this->stockHelper->clearStockCache();
                                        
                                        // Force garbage collection to free memory
                                        if (function_exists('gc_collect_cycles')) {
                                            gc_collect_cycles();
                                        }
                                    }
                                    
                                    // Close the stream after all batches
                                    $this->coveoStreamApi->getCloseStream(
                                        $apiUrl, $apiKey, $organizationId, $sourceId, $openStreamArray->streamId
                                    );
                                    
                                    // Clear attribute cache before moving to next store
                                    $this->attributeCacheHelper->clearAttributeCache();
                                    
                                    // Mark sync as completed
                                    $this->syncProgress->completeSync(true);
                                    
                                    $this->coveoLogger->info("Full sync completed for store {$store->getCode()}: {$totalProducts} products processed in {$totalPages} batches");
                                } else {
                                    $this->coveoLogger->error("Failed to open stream for store {$store->getCode()}");
                                }
                            } else {
                                if ($debugMode == 1) {
                                    $message = __('We can\'t find products.');
                                    $this->coveoLogger->info($message);
                                }
                            }
                        } else {
                            $message = __('Please add credential to Coveo fields for Store : ') . $store->getCode();
                            $this->coveoLogger->info($message);
                        }
                    } else {
                        $message = __('Please enable product data index from backend configuration.');
                        $this->coveoLogger->info($message);
                    }
            } else {
                $message = __('Please enable module from backend configuration');
                $this->coveoLogger->info($message);
            }
            return true;
        } catch (\Exception $e) {
            $this->coveoLogger->error($e->getMessage());
            $this->emailHelper->sendEmail($e->getMessage(), Constants::ERROR, null);
            return false;
        } finally {
            if ($lockAcquired) {
                try {
                    $this->syncProgress->releaseFullSyncLock();
                } catch (\Exception $lockException) {
                    $this->coveoLogger->error('Failed to release full sync lock: ' . $lockException->getMessage());
                }
            }
        }
    }

    /**
     * Shared Catalog Product Data Full Sync (Staging phase)
     *
     * @todo PERFORMANCE: This method could benefit from bulk category loading optimization
     *       similar to stageFullSyncData(). Currently processes products one by one via getProductsBySku()
     *       which causes N+1 queries. If shared catalog sync becomes a performance concern,
     *       refactor to batch load products and use preloadCategoriesForProducts().
     *
     * @param int $sharedCatalogId
     * @param string|null $cronRun
     * @return array
     */
    public function stageSharedCatalogFullSyncData($sharedCatalogId, $cronRun = null)
    {
        $lockAcquired = false;
        try {
            // Acquire lock to prevent concurrent syncs
            if (!$this->syncProgress->acquireFullSyncLock()) {
                $this->coveoLogger->info('Shared catalog full sync skipped: Could not acquire lock - another sync is running');
                return false;
            }
            $lockAcquired = true;
            
            $isEnabled = $this->configHelper->isActive();
            if ($isEnabled) {
                $sharedCatalog = $this->sharedCatalogProcessor->getSharedCatalog($sharedCatalogId);
                $sharedCatalogProductData = $sharedCatalog[Constants::SHAREDCATALOGDATA];
                $getCredential = $sharedCatalog[Constants::CREDENTIAL];
                $tableName = Constants::COVEO_RECORD_SHARED_CATALOG_TABLE . $sharedCatalogId;
                if (!empty($sharedCatalogProductData)) {
                    $parentProductArray = array();
                    $childProductArray = array();
                    $unsetChildArray = array();
                    $coveoSourceId = $getCredential[Constants::COVEO_SOURCE_ID];
                    $apiKey = $getCredential[Constants::COVEO_API_KEY];
                    $sourceId = $getCredential[Constants::COVEO_SOURCE_ID];
                    $apiUrl = $this->configHelper->getCategoryApiUrl();
                    $organizationId = $this->configHelper->getOrganizationId();
                    if (!empty($apiKey) && !empty($coveoSourceId)) {
                        foreach ($sharedCatalogProductData as $productSku) {
                            $productCollection = $this->productCollectionHelper->getProductsBySku($productSku);
                            $productCollectionArray = $this->parentChildProcessor->getParentChildData($productCollection);
                            foreach ($productCollectionArray as $key => $productdata) {
                                if ($key == Constants::PARENT_PRODUCT_ARRAY) {
                                    foreach ($productdata as $key => $product) {
                                        if (count($product) > 2) {
                                            $parentProductArray[Constants::PARENT_PRODUCT_ARRAY][$key] = $product;
                                        }
                                    }
                                }
                                if ($key == Constants::CHILD_PRODUCT_ARRAY) {
                                    foreach ($productdata as $key => $product) {
                                        $childProductArray[Constants::CHILD_PRODUCT_ARRAY][$key] = $product;
                                    }
                                }
                                if ($key == Constants::UNSET_CHILD_ARRAY) {
                                    foreach ($productdata as $key => $product) {
                                        $unsetChildArray[Constants::UNSET_CHILD_ARRAY][$key] = $product;
                                    }
                                }
                            }
                        }
                        if (count($childProductArray[Constants::CHILD_PRODUCT_ARRAY]) > 0) {
                            foreach ($childProductArray[Constants::CHILD_PRODUCT_ARRAY] as $key => $productCollection) {
                                $keyArray = explode('_', $key);
                                if (array_key_exists($keyArray[0], $parentProductArray[Constants::PARENT_PRODUCT_ARRAY])) {
                                    $childProductArray[Constants::CHILD_PRODUCT_ARRAY][$key] = $parentProductArray[Constants::PARENT_PRODUCT_ARRAY][$keyArray[0]];
                                    $childProductArray[Constants::CHILD_PRODUCT_ARRAY][$key][Constants::OBJECTTYPE] = Constants::VARIANT;
                                    $childProductArray[Constants::CHILD_PRODUCT_ARRAY][$key][Constants::EC_PARENT_ID] = $keyArray[1];
                                    $childProductArray[Constants::CHILD_PRODUCT_ARRAY][$key][Constants::EC_VARIANT_ID] = $childProductArray[Constants::CHILD_PRODUCT_ARRAY][$key][Constants::EC_SKUS] . '_' . $keyArray[1];
                                }
                            }
                        }
                        foreach ($unsetChildArray[Constants::UNSET_CHILD_ARRAY] as $child) {
                            unset($parentProductArray[Constants::PARENT_PRODUCT_ARRAY][$child]);
                        }
                        $productDataArray = $this->parentChildProcessor->getMergeParentChildData($parentProductArray[Constants::PARENT_PRODUCT_ARRAY], $childProductArray[Constants::CHILD_PRODUCT_ARRAY], $tableName);
                        if (!$cronRun) {
                            $limitBatch = $this->configHelper->getFullSyncSharedCatalogLevelBatch();
                            $totalRecord = $this->syncTableHelper->getTableRecords($tableName, Constants::PENDING);
                            if (!empty($totalRecord)) {
                                $totalRecordCount = count($totalRecord);
                                $totalBatch = 1;
                                if ($limitBatch) {
                                    $getTotalBatch = $totalRecordCount / $limitBatch;
                                    if (is_float($getTotalBatch)) {
                                        $totalBatchArray = explode('.', $getTotalBatch);
                                        $totalBatch = $totalBatchArray[0] + 1;
                                    }
                                }
                                $openStream = $this->coveoStreamApi->getOpenStream(
                                    $apiUrl, $apiKey, $organizationId, $sourceId
                                );
                                if ($openStream != null) {
                                    $openStreamArray = json_decode($openStream);
                                    for ($i = 1; $i <= $totalBatch; $i++) {
                                        $recordArray = $this->syncTableHelper->getTableRecords(
                                            $tableName, Constants::PENDING, null, $limitBatch
                                        );
                                        if (!empty($recordArray)) {
                                            $productDataArray = array();
                                            $updateRecordIds = array();
                                            $uploadUri = null;
                                            foreach ($recordArray as $record) {
                                                $productDataArray[] = json_decode($record[Constants::JSON_STRING]);
                                                $updateRecordIds[] = $record[Constants::RECORD_ID];
                                            }
                                            if ($i == 1) {
                                                $uploadUri = $openStreamArray->uploadUri;
                                            }
                                            if ($i > 1) {
                                                $responseChunk = $this->coveoStreamApi->getChunkForStream(
                                                    $apiUrl, $apiKey, $organizationId, $sourceId,
                                                    $openStreamArray->streamId
                                                );
                                                if (!empty($responseChunk)) {
                                                    $responseChunkArray = json_decode($responseChunk);
                                                    $uploadUri = $responseChunkArray->uploadUri;
                                                }
                                            }
                                            $this->coveoSyncUploader->uploadToStream($productDataArray, $uploadUri, $apiKey);
                                            foreach ($updateRecordIds as $recordId) {
                                                $this->syncTableHelper->deleteSyncedRecords($tableName, $recordId);
                                            }
                                        }
                                    }
                                    $this->coveoStreamApi->getCloseStream(
                                        $apiUrl, $apiKey, $organizationId, $sourceId, $openStreamArray->streamId
                                    );
                                }
                            }
                        }
                    } else {
                        $message = __('Please add credential to Coveo fields for Shared Catalog : ') . $getCredential[Constants::NAME];
                        $this->coveoLogger->info($message);
                    }
                }
            } else {
                $message = __('Please enable module from backend configuration.');
                $this->coveoLogger->info($message);
            }
            return true;
        } catch (\Exception $e) {
            $this->coveoLogger->error($e->getMessage());
            $this->emailHelper->sendEmail($e->getMessage(), Constants::ERROR, null);
            return false;
        } finally {
            if ($lockAcquired) {
                try {
                    $this->syncProgress->releaseFullSyncLock();
                } catch (\Exception $lockException) {
                    $this->coveoLogger->error('Failed to release full sync lock: ' . $lockException->getMessage());
                }
            }
        }
    }

    /**
     * Create array of parent child product.
     *
     * @deprecated Use ParentChildProcessor::getParentChildData() instead
     * @param array $productCollection
     * @param int|null $storeId Store ID for dictionary fields (defaults to primary store)
     * @return array
     */
    public function getParentChildData($productCollection, $storeId = null)
    {
        return $this->parentChildProcessor->getParentChildData($productCollection, $storeId);
    }

    /**
     * Merge array of parent child product and sync to database table
     *
     * @deprecated Use ParentChildProcessor::getMergeParentChildData() instead
     * @param array $parentProductArray
     * @param array $childProductArray
     * @param string $tableName
     * @param string|null $deltaSync
     * @param string|null $sharedCatalogPrice
     * @return array
     */
    public function getMergeParentChildData($parentProductArray, $childProductArray, $tableName, $deltaSync = null, $sharedCatalogPrice = null)
    {
        return $this->parentChildProcessor->getMergeParentChildData($parentProductArray, $childProductArray, $tableName, $deltaSync, $sharedCatalogPrice);
    }

    /**
     * Sync product data to Coveo stream.
     *
     * @deprecated Use CoveoSyncUploader::uploadToStream() instead
     * @param array $productDataArray
     * @param string $apiUrl (now used as uploadUri)
     * @param string $apiKey
     * @return bool
     */
    public function getSyncToCoveoSource($productDataArray, $apiUrl, $apiKey)
    {
        return $this->coveoSyncUploader->uploadToStream($productDataArray, $apiUrl, $apiKey);
    }

    /**
     * Get chunk for opened stream
     *
     * @param array $productDataArray
     * @param string $apiUrl
     * @param string $apiKey
     * @param string $organizationId
     * @param string $sourceId
     * @param string $streamId
     *
     * @return bool
     */
    /*public function getChunkForStream($apiUrl, $apiKey, $organizationId, $sourceId, $streamId)
    {
        try {
            $responseChunk = $this->coveoStreamApi->getChunk(
                $apiUrl, $apiKey, $organizationId, $sourceId, $streamId
            );
            return $responseChunk;
        } catch (\Exception $e) {
            $this->coveoLogger->error($e->getMessage());
            $this->emailHelper->sendEmail($e->getMessage(), Constants::ERROR, null);
        }
        return null;
    }*/

    /**
     * Delta Sync of product data to Coveo Sources.
     *
     * @deprecated Use CoveoSyncUploader::deltaSyncToFileContainer() instead
     * @param string $apiUrl
     * @param string $apiKey
     * @param string $organizationId
     * @param string $sourceId
     * @param string|null $tableName
     * @return bool
     */
    public function getDeltaSyncToCoveoSource($apiUrl, $apiKey, $organizationId, $sourceId, $tableName = null)
    {
        return $this->coveoSyncUploader->deltaSyncToFileContainer(
            $apiUrl,
            $apiKey,
            $organizationId,
            $sourceId,
            $tableName,
            $this->syncProgress
        );
    }

    /**
     * Shared Catalog Data by Shared Catalog ID (Community Edition Compatible).
     *
     * @deprecated Use SharedCatalogProcessor::getSharedCatalog() instead
     * @param int $sharedCatalogId
     * @return array|null
     */
    public function getSharedCatalog($sharedCatalogId)
    {
        return $this->sharedCatalogProcessor->getSharedCatalog($sharedCatalogId);
    }

    /**
     * Get all Shared Catalog Data (Community Edition Compatible).
     *
     * @deprecated Use SharedCatalogProcessor::getAllSharedCatalog() instead
     * @return array|null
     */
    public function getAllSharedCatalog()
    {
        return $this->sharedCatalogProcessor->getAllSharedCatalog();
    }

    /**
     * Delete synced records from the sync table
     *
     * After successful sync to Coveo, records are deleted rather than marked
     * as "Completed" to keep the table clean and prevent unbounded growth.
     *
     * @deprecated Use SyncTableHelper::deleteSyncedRecords() instead
     * @param string $tableName
     * @param int|array|null $recordId Single record ID, array of record IDs, or null to delete all pending
     * @return bool
     */
    public function deleteSyncedRecords($tableName, $recordId = null)
    {
        return $this->syncTableHelper->deleteSyncedRecords($tableName, $recordId);
    }

    /**
     * Purge sync table BEFORE full sync starts
     * 
     * Full sync will push ALL products to Coveo, making any existing delta
     * sync records redundant. This clears the table so only changes made
     * DURING the full sync will remain for subsequent delta syncs.
     *
     * @deprecated Use SyncTableHelper::purgeSyncTableBeforeFullSync() instead
     * @param string $tableName
     * @return int Number of records purged
     */
    public function purgeSyncTableBeforeFullSync($tableName)
    {
        return $this->syncTableHelper->purgeSyncTableBeforeFullSync($tableName);
    }

    /**
     * Check if data exists
     *
     * @deprecated Use SyncTableHelper::checkDataExist() instead
     * @param string $tableName
     * @param string $sku
     * @param int $parentId
     * @param string|null $AllRow
     * @param int|null $recordId
     * @return array|null
     */
    public function checkDataExist($tableName, $sku, $parentId, $AllRow = null, $recordId = null)
    {
        return $this->syncTableHelper->checkDataExist($tableName, $sku, $parentId, $AllRow, $recordId);
    }

    /**
     * Set product as disabled in the sync table
     *
     * @deprecated Use SyncTableHelper::setDisableProduct() instead
     * @param string $tableName
     * @param string $sku
     * @param int|null $parentId
     * @return bool
     */
    public function setDisableProduct($tableName, $sku, $parentId = null)
    {
        return $this->syncTableHelper->setDisableProduct($tableName, $sku, $parentId);
    }

    /**
     * Ensure sync table exists, create if missing
     *
     * @deprecated Use SyncTableHelper::ensureSyncTableExists() instead
     * @param string $tableName
     * @return void
     */
    protected function ensureSyncTableExists($tableName)
    {
        $this->syncTableHelper->ensureSyncTableExists($tableName);
    }

    /**
     * Get table records
     *
     * @deprecated Use SyncTableHelper::getTableRecords() instead
     * @param string $tableName
     * @param string|null $status
     * @param string|null $action
     * @param int|null $limit
     * @return array|null
     */
    public function getTableRecords($tableName, $status = null, $action = null, $limit = null)
    {
        return $this->syncTableHelper->getTableRecords($tableName, $status, $action, $limit);
    }

    /**
     * Get Product by ID
     *
     * @deprecated Use ProductLookupHelper::getProductsById() instead
     * @param int $Id
     * @return \Magento\Catalog\Api\Data\ProductInterface|null
     */
    public function getProductsById($Id)
    {
        return $this->productLookupHelper->getProductsById($Id);
    }

    /**
     * Get product SKUs by entity IDs in a single batch query
     *
     * @deprecated Use ProductLookupHelper::getProductSkusByIds() instead
     * @param array $productIds Array of product entity IDs
     * @return array Associative array of [entity_id => sku]
     */
    public function getProductSkusByIds($productIds)
    {
        return $this->productLookupHelper->getProductSkusByIds($productIds);
    }

    /**
     * Get product prices by entity IDs in a single batch query
     *
     * @deprecated Use ProductLookupHelper::getProductPricesByIds() instead
     * @param array $productIds Array of product entity IDs
     * @return array Associative array of [entity_id => price]
     */
    public function getProductPricesByIds($productIds)
    {
        return $this->productLookupHelper->getProductPricesByIds($productIds);
    }

    /**
     * Disable deleted product to Coveo Sources.
     *
     * @deprecated Use CoveoSyncUploader::deleteProductsViaFileContainer() instead
     * @param string $apiUrl
     * @param string $apiKey
     * @param string $organizationId
     * @param string $sourceId
     * @param string $tableName
     * @return bool
     */
    public function disableProductToCoveo($apiUrl, $apiKey, $organizationId, $sourceId, $tableName)
    {
        return $this->coveoSyncUploader->deleteProductsViaFileContainer(
            $apiUrl,
            $apiKey,
            $organizationId,
            $sourceId,
            $tableName
        );
    }

    /**
     * Delta Sync to Coveo (Community Edition Compatible)
     * Uses single coveo_record_sync table with dictionary fields for all stores
     *
     * @param string $sync 'U' for updates, 'D' for deletes
     * @return void
     */
    public function runDeltaSync($sync)
    {
        try {
            $debugMode = $this->configHelper->getDebugMode();
            
            // Get API configuration (single source for all stores)
            $apiKey = $this->configHelper->getApiKey();
            $sourceId = $this->configHelper->getSourceId();
            $apiUrl = $this->configHelper->getCategoryApiUrl();
            $organizationId = $this->configHelper->getOrganizationId();
            $tableName = Constants::COVEO_RECORD_TABLE;
            
            // Ensure sync table exists
            $this->syncTableHelper->ensureSyncTableExists($tableName);
            
            if ($debugMode == 1) {
                $this->coveoLogger->info("Delta sync checking table: {$tableName}, apiKey: " . (!empty($apiKey) ? 'SET' : 'EMPTY') . ", sourceId: " . (!empty($sourceId) ? 'SET' : 'EMPTY'));
            }
            
            if (!empty($apiKey) && !empty($sourceId)) {
                if ($sync == 'U') {
                    if ($debugMode == 1) {
                        $this->coveoLogger->info("Calling deltaSyncToFileContainer for table: {$tableName}");
                    }
                    $this->coveoSyncUploader->deltaSyncToFileContainer(
                        $apiUrl,
                        $apiKey,
                        $organizationId,
                        $sourceId,
                        $tableName,
                        $this->syncProgress
                    );
                }
                if ($sync == 'D') {
                    if ($debugMode == 1) {
                        $this->coveoLogger->info("Calling deleteProductsViaFileContainer for table: {$tableName}");
                    }
                    $this->coveoSyncUploader->deleteProductsViaFileContainer(
                        $apiUrl,
                        $apiKey,
                        $organizationId,
                        $sourceId,
                        $tableName
                    );
                }
            } else {
                $this->coveoLogger->warning("Delta sync skipped - missing API key or Source ID");
            }
            
            // Check if SharedCatalog tables exist before processing (B2B Commerce only)
            $isSharedCatalogTableExist = $this->sharedCatalogProcessor->isSharedCatalogAvailable();
            
            if ($isSharedCatalogTableExist) {
                // B2B Commerce - process shared catalogs (each has its own API credentials)
                $sharedCatalogData = $this->sharedCatalogProcessor->getAllSharedCatalog();
                
                if (!empty($sharedCatalogData)) {
                    foreach ($sharedCatalogData as $sharedCatalog) {
                        $entityId = $sharedCatalog[Constants::ENTITY_ID];
                        $scApiKey = $sharedCatalog[Constants::COVEO_API_KEY];
                        $scSourceId = $sharedCatalog[Constants::COVEO_SOURCE_ID];
                        $scTableName = Constants::COVEO_RECORD_SHARED_CATALOG_TABLE . $entityId;
                        
                        // Ensure the shared catalog sync table exists before processing
                        $this->syncTableHelper->ensureSyncTableExists($scTableName);
                        
                        if (!empty($scApiKey) && !empty($scSourceId)) {
                            if ($sync == 'U') {
                                $this->coveoSyncUploader->deltaSyncToFileContainer(
                                    $apiUrl,
                                    $scApiKey,
                                    $organizationId,
                                    $scSourceId,
                                    $scTableName,
                                    $this->syncProgress
                                );
                            }
                            if ($sync == 'D') {
                                $this->coveoSyncUploader->deleteProductsViaFileContainer(
                                    $apiUrl,
                                    $scApiKey,
                                    $organizationId,
                                    $scSourceId,
                                    $scTableName
                                );
                            }
                        }
                    }
                }
            } else {
                // Community Edition - skip shared catalog processing
                if ($debugMode == 1) {
                    $this->coveoLogger->info('Community Edition detected - Skipping SharedCatalog delta sync');
                }
            }
        } catch (\Exception $e) {
            $this->coveoLogger->error($e->getMessage());
            $this->emailHelper->sendEmail($e->getMessage(), Constants::ERROR, null);
        }
    }

    /**
     * Manage Product Data Collection
     *
     * @deprecated Use ParentChildProcessor::manageProductCollection() instead
     * @param array $productCollectionArray
     * @param int $productId
     * @param string $sku
     * @param string $tableName
     * @param string|null $sharedCatalogPrice
     * @return void
     */
    public function manageProductCollection($productCollectionArray, $productId, $sku, $tableName, $sharedCatalogPrice = null)
    {
        $this->parentChildProcessor->manageProductCollection($productCollectionArray, $productId, $sku, $tableName, $sharedCatalogPrice);
    }

    /**
     * Get Shared Catalog SKUs by Shared Catalog ID (Community Edition Compatible).
     *
     * @deprecated Use SharedCatalogProcessor::getSharedCatalogSkus() instead
     * @param int $sharedCatalogId
     * @return array|null
     */
    public function getSharedCatalogSkus($sharedCatalogId)
    {
        return $this->sharedCatalogProcessor->getSharedCatalogSkus($sharedCatalogId);
    }

    /**
     * Unset Child from parent Product
     *
     * @deprecated Use ParentChildProcessor::unsetChildFromParent() instead
     * @param string $tableName
     * @param int $parentId
     * @param array $childProductArray
     * @return void
     */
    public function unsetChildFromParent($tableName, $parentId, $childProductArray)
    {
        $this->parentChildProcessor->unsetChildFromParent($tableName, $parentId, $childProductArray);
    }

    /**
     * Store Level Full Sync (Execution phase) - Now uses single table for all stores
     *
     * @return bool
     */
    public function runStoreLevelFullSync()
    {
        $lockAcquired = false;
        try {
            // Acquire lock to prevent concurrent syncs
            if (!$this->syncProgress->acquireFullSyncLock()) {
                $this->coveoLogger->info('Store level full sync skipped: Could not acquire lock - another sync is running');
                return false;
            }
            $lockAcquired = true;
            
            $isEnabled = $this->configHelper->isActive();
            if ($isEnabled) {
                $this->stageFullSyncData('cronRun', true); // skipLock=true since we already hold the lock
                
                // Use single table (dictionary fields handle per-store values)
                $apiKey = $this->configHelper->getApiKey();
                $sourceId = $this->configHelper->getSourceId();
                $apiUrl = $this->configHelper->getCategoryApiUrl();
                $organizationId = $this->configHelper->getOrganizationId();
                $tableName = Constants::COVEO_RECORD_TABLE;
                
                if (!empty($apiKey) && !empty($sourceId)) {
                    $limitBatch = $this->configHelper->getFullSyncStoreLevelBatch();
                    // Note: Per-store SKU validation removed as it's not applicable to single-table architecture.
                    // With dictionary fields, products are stored once for all stores. The stageFullSyncData() call
                    // above populates the table, so we simply process all pending records.
                    $totalRecord = $this->syncTableHelper->getTableRecords($tableName, Constants::PENDING);
                    if (!empty($totalRecord)) {
                        $totalRecordCount = count($totalRecord);
                        $totalBatch = 1;
                        if ($limitBatch) {
                            $getTotalBatch = $totalRecordCount / $limitBatch;
                            if (is_float($getTotalBatch)) {
                                $totalBatchArray = explode('.', $getTotalBatch);
                                $totalBatch = $totalBatchArray[0] + 1;
                            }
                        }
                        $openStream = $this->coveoStreamApi->getOpenStream(
                            $apiUrl, $apiKey, $organizationId, $sourceId
                        );
                        if ($openStream != null) {
                            $openStreamArray = json_decode($openStream);
                            for ($i = 1; $i <= $totalBatch; $i++) {
                                $recordArray = $this->syncTableHelper->getTableRecords(
                                    $tableName, Constants::PENDING, null, $limitBatch
                                );
                                if (!empty($recordArray)) {
                                    $productDataArray = array();
                                    $updateRecordIds = array();
                                    $uploadUri = null;
                                    foreach ($recordArray as $record) {
                                        $productDataArray[] = json_decode($record[Constants::JSON_STRING]);
                                        $updateRecordIds[] = $record[Constants::RECORD_ID];
                                    }
                                    if ($i == 1) {
                                        $uploadUri = $openStreamArray->uploadUri;
                                    }
                                    if ($i > 1) {
                                        $responseChunk = $this->coveoStreamApi->getChunkForStream(
                                            $apiUrl, $apiKey, $organizationId, $sourceId,
                                            $openStreamArray->streamId
                                        );
                                        if (!empty($responseChunk)) {
                                            $responseChunkArray = json_decode($responseChunk);
                                            $uploadUri = $responseChunkArray->uploadUri;
                                        }
                                    }
                                    $this->coveoSyncUploader->uploadToStream($productDataArray, $uploadUri, $apiKey);
                                    // Batch delete all synced records in one query
                                    if (!empty($updateRecordIds)) {
                                        $this->syncTableHelper->deleteSyncedRecords($tableName, $updateRecordIds);
                                    }
                                }
                            }
                            $this->coveoStreamApi->getCloseStream(
                                $apiUrl, $apiKey, $organizationId, $sourceId, $openStreamArray->streamId
                            );
                        }
                    }
                } else {
                    $message = __('Please add credential to Coveo fields');
                    $this->coveoLogger->info($message);
                }
            } else {
                $message = __('Please enable module from backend configuration.');
                $this->coveoLogger->info($message);
            }
            return true;
        } catch (\Exception $e) {
            $this->coveoLogger->error($e->getMessage());
            $this->emailHelper->sendEmail($e->getMessage(), Constants::ERROR, null);
            return false;
        } finally {
            if ($lockAcquired) {
                try {
                    $this->syncProgress->releaseFullSyncLock();
                } catch (\Exception $lockException) {
                    $this->coveoLogger->error('Failed to release full sync lock: ' . $lockException->getMessage());
                }
            }
        }
    }

    /**
     * Store Level Product
     *
     * @deprecated Use ProductLookupHelper::getStoreLevelProductSku() instead
     * @param int $storeId
     * @return array
     */
    public function getStoreLevelProductSku($storeId)
    {
        return $this->productLookupHelper->getStoreLevelProductSku($storeId);
    }

    /**
     * Get Custom Table Skus
     *
     * @deprecated Use SyncTableHelper::getCustomTableSku() instead
     * @param string $tableName
     * @return array
     */
    public function getCustomTableSku($tableName)
    {
        return $this->syncTableHelper->getCustomTableSku($tableName);
    }

    /**
     * Shared Catalog Level Full Sync (Execution phase) (Community Edition Compatible)
     *
     * @return bool
     */
    public function runSharedCatalogFullSync()
    {
        try {
            $isEnabled = $this->configHelper->isActive();
            if ($isEnabled) {
                // Check if SharedCatalog tables exist
                $isSharedCatalogTableExist = $this->sharedCatalogProcessor->isSharedCatalogAvailable();
                
                if ($isSharedCatalogTableExist) {
                    // B2B Commerce - use original logic
                    $sharedCatalogData = $this->sharedCatalogProcessor->getAllSharedCatalog();
                    if (!empty($sharedCatalogData)) {
                        foreach ($sharedCatalogData as $sharedCatalog) {
                            $sharedCatalogId = $sharedCatalog[Constants::ENTITY_ID];
                            $sharedCatalogName = $sharedCatalog[Constants::NAME];
                            $apiKey = $sharedCatalog[Constants::COVEO_API_KEY];
                            $sourceId = $sharedCatalog[Constants::COVEO_SOURCE_ID];
                            $apiUrl = $this->configHelper->getCategoryApiUrl();
                            $organizationId = $this->configHelper->getOrganizationId();
                            $tableName = Constants::COVEO_RECORD_SHARED_CATALOG_TABLE . $sharedCatalogId;
                            if (!empty($apiKey) && !empty($sourceId)) {
                                $this->stageSharedCatalogFullSyncData($sharedCatalogId, 'cronRun');
                                $limitBatch = $this->configHelper->getFullSyncSharedCatalogLevelBatch();
                                $sharedCatalogSku = $this->sharedCatalogProcessor->getSharedCatalogSkus($sharedCatalogId);
                                $sharedCatalogCustomTableSkus = $this->syncTableHelper->getCustomTableSku($tableName);
                                $totalSharedCatalogSku = 0;
                                if (!empty($sharedCatalogSku)) {
                                    $totalSharedCatalogSku = count($sharedCatalogSku);
                                }
                                $totalCustomTableSku = 0;
                                if (!empty($sharedCatalogCustomTableSkus)) {
                                    $totalCustomTableSku = count($sharedCatalogCustomTableSkus);
                                }
                                if ($totalSharedCatalogSku == $totalCustomTableSku) {
                                    $totalRecord = $this->syncTableHelper->getTableRecords($tableName, Constants::PENDING);
                                    if (!empty($totalRecord)) {
                                        $totalRecordCount = count($totalRecord);
                                        $totalBatch = 1;
                                        if ($limitBatch) {
                                            $getTotalBatch = $totalRecordCount / $limitBatch;
                                            if (is_float($getTotalBatch)) {
                                                $totalBatchArray = explode('.', $getTotalBatch);
                                                $totalBatch = $totalBatchArray[0] + 1;
                                            }
                                        }
                                        $openStream = $this->coveoStreamApi->getOpenStream(
                                            $apiUrl, $apiKey, $organizationId, $sourceId
                                        );
                                        if ($openStream != null) {
                                            $openStreamArray = json_decode($openStream);
                                            for ($i = 1; $i <= $totalBatch; $i++) {
                                                $recordArray = $this->syncTableHelper->getTableRecords(
                                                    $tableName, Constants::PENDING, null, $limitBatch
                                                );
                                                if (!empty($recordArray)) {
                                                    $productDataArray = array();
                                                    $updateRecordIds = array();
                                                    $uploadUri = null;
                                                    foreach ($recordArray as $record) {
                                                        $productDataArray[] = json_decode($record[Constants::JSON_STRING]);
                                                        $updateRecordIds[] = $record[Constants::RECORD_ID];
                                                    }
                                                    if ($i == 1) {
                                                        $uploadUri = $openStreamArray->uploadUri;
                                                    }
                                                    if ($i > 1) {
                                                        $responseChunk = $this->coveoStreamApi->getChunkForStream(
                                                            $apiUrl, $apiKey, $organizationId, $sourceId,
                                                            $openStreamArray->streamId
                                                        );
                                                        if (!empty($responseChunk)) {
                                                            $responseChunkArray = json_decode($responseChunk);
                                                            $uploadUri = $responseChunkArray->uploadUri;
                                                        }
                                                    }
                                                    $this->coveoSyncUploader->uploadToStream($productDataArray, $uploadUri, $apiKey);
                                                    // Batch delete all synced records in one query
                                                    if (!empty($updateRecordIds)) {
                                                        $this->syncTableHelper->deleteSyncedRecords($tableName, $updateRecordIds);
                                                    }
                                                }
                                            }
                                            $this->coveoStreamApi->getCloseStream(
                                                $apiUrl, $apiKey, $organizationId, $sourceId, $openStreamArray->streamId
                                            );
                                        }
                                    }
                                } else {
                                    $message = __('Custom table record not match with Adobe Commerce store sku : ') . $sharedCatalogName;
                                    $this->coveoLogger->info($message);
                                }
                            }
                        }
                    }
                } else {
                    // Community Edition - skip shared catalog processing
                    $message = __('Community Edition detected - SharedCatalog functionality not available, skipping SharedCatalog sync');
                    $this->coveoLogger->info($message);
                }
            } else {
                $message = __('Please enable module from backend configuration.');
                $this->coveoLogger->info($message);
                $this->emailHelper->sendEmail($message, Constants::ERROR, null);
            }
            return true;
        } catch (\Exception $e) {
            $this->coveoLogger->error($e->getMessage());
            $this->emailHelper->sendEmail($e->getMessage(), Constants::ERROR, null);
        }
    }

    /**
     * Store Level Delta Sync - Now uses single table for all stores
     *
     * @return bool
     */
    public function runStoreLevelDeltaSync()
    {
        // Check if a full sync is running - don't proceed if so
        if ($this->syncProgress->isFullSyncRunning()) {
            $this->coveoLogger->info('Store level delta sync skipped: Full sync is currently running');
            return true; // Return true to indicate intentional skip (not an error)
        }
        
        $lockAcquired = false;
        try {
            // Acquire delta sync lock for defense in depth
            if (!$this->syncProgress->acquireDeltaSyncLock()) {
                $this->coveoLogger->info('Store level delta sync skipped: Another sync operation is currently running');
                return true; // Return true to indicate intentional skip (not an error)
            }
            $lockAcquired = true;
            
            $isEnabled = $this->configHelper->isActive();
            if ($isEnabled) {
                // Use single table (dictionary fields handle per-store values)
                $apiKey = $this->configHelper->getApiKey();
                $sourceId = $this->configHelper->getSourceId();
                $apiUrl = $this->configHelper->getCategoryApiUrl();
                $organizationId = $this->configHelper->getOrganizationId();
                $tableName = Constants::COVEO_RECORD_TABLE;
                
                if (!empty($apiKey) && !empty($sourceId)) {
                    $this->coveoSyncUploader->deltaSyncToFileContainer(
                        $apiUrl,
                        $apiKey,
                        $organizationId,
                        $sourceId,
                        $tableName,
                        $this->syncProgress
                    );
                    $this->coveoSyncUploader->deleteProductsViaFileContainer(
                        $apiUrl,
                        $apiKey,
                        $organizationId,
                        $sourceId,
                        $tableName
                    );
                } else {
                    $message = __('Please add credential to Coveo fields');
                    $this->coveoLogger->info($message);
                }
            } else {
                $message = __('Please enable module from backend configuration.');
                $this->coveoLogger->info($message);
            }
            return true;
        } catch (\Exception $e) {
            $this->coveoLogger->error($e->getMessage());
            $this->emailHelper->sendEmail($e->getMessage(), Constants::ERROR, null);
            return false;
        } finally {
            if ($lockAcquired) {
                try {
                    $this->syncProgress->releaseDeltaSyncLock();
                } catch (\Exception $lockException) {
                    $this->coveoLogger->error('Failed to release delta sync lock: ' . $lockException->getMessage());
                }
            }
        }
    }

    /**
     * Shared Catalog Level Delta Sync (Community Edition Compatible)
     *
     * @return bool
     */
    public function runSharedCatalogDeltaSync()
    {
        // Check if a full sync is running - don't proceed if so
        if ($this->syncProgress->isFullSyncRunning()) {
            $this->coveoLogger->info('Shared catalog level delta sync skipped: Full sync is currently running');
            return true; // Return true to indicate intentional skip (not an error)
        }
        
        $lockAcquired = false;
        try {
            // Acquire delta sync lock for defense in depth
            if (!$this->syncProgress->acquireDeltaSyncLock()) {
                $this->coveoLogger->info('Shared catalog level delta sync skipped: Another sync operation is currently running');
                return true; // Return true to indicate intentional skip (not an error)
            }
            $lockAcquired = true;
            
            $isEnabled = $this->configHelper->isActive();
            if ($isEnabled) {
                // Check if SharedCatalog tables exist
                $isSharedCatalogTableExist = $this->sharedCatalogProcessor->isSharedCatalogAvailable();
                
                if ($isSharedCatalogTableExist) {
                    // B2B Commerce - use original logic
                    $sharedCatalogData = $this->sharedCatalogProcessor->getAllSharedCatalog();
                    if (!empty($sharedCatalogData)) {
                        foreach ($sharedCatalogData as $sharedCatalog) {
                            $sharedCatalogId = $sharedCatalog[Constants::ENTITY_ID];
                            $apiKey = $sharedCatalog[Constants::COVEO_API_KEY];
                            $sourceId = $sharedCatalog[Constants::COVEO_SOURCE_ID];
                            $apiUrl = $this->configHelper->getCategoryApiUrl();
                            $organizationId = $this->configHelper->getOrganizationId();
                            $tableName = Constants::COVEO_RECORD_SHARED_CATALOG_TABLE . $sharedCatalogId;
                            if (!empty($apiKey) && !empty($sourceId)) {
                                $this->coveoSyncUploader->deltaSyncToFileContainer(
                                    $apiUrl,
                                    $apiKey,
                                    $organizationId,
                                    $sourceId,
                                    $tableName,
                                    $this->syncProgress
                                );
                                $this->coveoSyncUploader->deleteProductsViaFileContainer(
                                    $apiUrl,
                                    $apiKey,
                                    $organizationId,
                                    $sourceId,
                                    $tableName
                                );
                            } else {
                                $message = __('Please add credential to Coveo fields for Shared Catalog : ') . $sharedCatalog[Constants::NAME];
                                $this->coveoLogger->info($message);
                            }
                        }
                    }
                } else {
                    // Community Edition - skip shared catalog processing
                    $message = __('Community Edition detected - SharedCatalog functionality not available, skipping SharedCatalog delta sync');
                    $this->coveoLogger->info($message);
                }
            } else {
                $message = __('Please enable module from backend configuration.');
                $this->coveoLogger->info($message);
            }
            return true;
        } catch (\Exception $e) {
            $this->coveoLogger->error($e->getMessage());
            $this->emailHelper->sendEmail($e->getMessage(), Constants::ERROR, null);
            return false;
        } finally {
            if ($lockAcquired) {
                try {
                    $this->syncProgress->releaseDeltaSyncLock();
                } catch (\Exception $lockException) {
                    $this->coveoLogger->error('Failed to release delta sync lock: ' . $lockException->getMessage());
                }
            }
        }
    }
}
