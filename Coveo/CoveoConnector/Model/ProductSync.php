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
        AttributeCacheHelper $attributeCacheHelper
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
    }

    /**
     * Store Product Data Full Sync
     *
     * @param string|null $cronRun
     * @param bool $skipLock Skip lock acquisition (used when called from a method that already holds the lock)
     * @return array
     */
    public function getFullSync($cronRun = null, $skipLock = false)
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
                $this->purgeSyncTableBeforeFullSync($tableName);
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
                                                $productCollectionArray = $this->getParentChildData($batchCollection, $store->getId());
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
                                            $productDataArray = $this->getMergeParentChildData(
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
                                                        
                                                        $this->getSyncToCoveoSource($productDataArray, $uploadUri, $apiKey);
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
     * Shared Catalog Product Data Full Sync
     *
     * @todo PERFORMANCE: This method could benefit from bulk category loading optimization
     *       similar to getFullSync(). Currently processes products one by one via getProductsBySku()
     *       which causes N+1 queries. If shared catalog sync becomes a performance concern,
     *       refactor to batch load products and use preloadCategoriesForProducts().
     *
     * @param int $sharedCatalogId
     * @param string|null $cronRun
     * @return array
     */
    public function getSharedCatalogFullSync($sharedCatalogId, $cronRun = null)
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
                $sharedCatalog = $this->getSharedCatalog($sharedCatalogId);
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
                            $productCollectionArray = $this->getParentChildData($productCollection);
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
                        $productDataArray = $this->getMergeParentChildData($parentProductArray[Constants::PARENT_PRODUCT_ARRAY], $childProductArray[Constants::CHILD_PRODUCT_ARRAY], $tableName);
                        if (!$cronRun) {
                            /*if (count($productDataArray) > 0) {
                                $this->getSyncToCoveoSource($productDataArray, $apiUrl, $apiKey, $organizationId, $sourceId, $tableName);
                            }*/
                            $limitBatch = $this->configHelper->getFullSyncSharedCatalogLevelBatch();
                            $totalRecord = $this->getTableRecords($tableName, Constants::PENDING);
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
                                        $recordArray = $this->getTableRecords(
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
                                            $this->getSyncToCoveoSource($productDataArray, $uploadUri, $apiKey);
                                            foreach ($updateRecordIds as $recordId) {
                                                $this->deleteSyncedRecords($tableName, $recordId);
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
     * create array of parent child product
     *
     * @param array $productCollection
     * @param int|null $storeId Store ID for dictionary fields (defaults to primary store)
     * @return array
     */
    public function getParentChildData($productCollection, $storeId = null)
    {
        // Default to primary store if not specified
        if ($storeId === null) {
            $storeId = $this->configHelper->getPrimaryStoreId();
        }
        $parentProductArray = array();
        $childProductArray = array();
        $unsetChildArray = array();
        $failedProductCount = 0;
        // Track child SKUs per parent for ec_variant_skus field
        $parentChildSkus = array();
        // Track child IDs per parent for ec_variant_price_min/max fields (and dictionary support)
        $parentChildIds = array();
        // Track child prices per parent for simple (non-dictionary) price range calculation
        $parentChildPrices = array();
        // Track bundle children IDs that need SKU lookup (for fallback case)
        $bundleChildIdsToLookup = array();
        // Track bundle children IDs that need price lookup (for fallback case)
        $bundleChildIdsForPriceLookup = array();
        // Check if price is a dictionary field (determines how we process variant prices)
        $isPriceDictionary = $this->dictionaryStoreHelper->isDictionaryField(Constants::PRICE);
        
        // Granular timing for getParentChildData
        $timing = [
            'getParentProducts' => 0,
            'getAssociatedProducts' => 0,
            'getUsedProducts' => 0,
            'bundleGetChildren' => 0,
            'bundleGetChildrenIds' => 0,
            'loopOverhead' => 0
        ];
        $counts = [
            'products' => 0,
            'grouped' => 0,
            'configurable' => 0,
            'bundleApi' => 0,
            'bundleFallback' => 0
        ];
        $loopStart = microtime(true);
        
        foreach ($productCollection as $product) {
            try {
                $counts['products']++;
                
                // Time getParentProducts
                $t1 = microtime(true);
                $parentProductArray[$product->getEntityId()] = $this->productDataBuilder->build($product);
                $timing['getParentProducts'] += (microtime(true) - $t1);
                
                // Time getAssociatedProducts (always called for grouped check)
                $t2 = microtime(true);
                $groupChildren = $product->getTypeInstance(true)->getAssociatedProducts($product);
                $timing['getAssociatedProducts'] += (microtime(true) - $t2);
                
                $parentProductArray[$product->getEntityId()][Constants::EC_PARENT_ID] = $product->getEntityId();
                if (count($groupChildren) > 0) {
                    $counts['grouped']++;
                    foreach ($groupChildren as $child) {
                        $parentProductArray[$child->getId()][Constants::OBJECTTYPE] = Constants::VARIANT;
                        $parentProductArray[$child->getId()][Constants::EC_PARENT_ID] = $product->getEntityId();
                        $childProductArray[$child->getId() . '_' . $product->getEntityId()] = $parentProductArray[$child->getId()];
                        $unsetChildArray[$child->getId()] = $child->getId();
                        // Collect child SKU for this parent
                        $parentChildSkus[$product->getEntityId()][] = $child->getSku();
                        // Track child ID for price range calculation (dictionary or simple)
                        $parentChildIds[$product->getEntityId()][] = $child->getId();
                        // For non-dictionary mode, also collect price directly
                        if (!$isPriceDictionary) {
                            $childPrice = $child->getFinalPrice();
                            if ($childPrice !== null && $childPrice > 0) {
                                $parentChildPrices[$product->getEntityId()][] = (float)$childPrice;
                            }
                        }
                    }
                }
                if ($product->getTypeId() == Constants::CONFIGURABLE) {
                    $counts['configurable']++;
                    // Time getUsedProducts
                    $t3 = microtime(true);
                    $configurableChildren = $product->getTypeInstance()->getUsedProducts($product);
                    $timing['getUsedProducts'] += (microtime(true) - $t3);
                    
                    if (count($configurableChildren) > 0) {
                        foreach ($configurableChildren as $child) {
                            $parentProductArray[$child->getId()][Constants::OBJECTTYPE] = Constants::VARIANT;
                            $parentProductArray[$child->getId()][Constants::EC_PARENT_ID] = $product->getEntityId();
                            $childProductArray[$child->getId() . '_' . $product->getEntityId()] = $parentProductArray[$child->getId()];
                            $unsetChildArray[$child->getId()] = $child->getId();
                            // Collect child SKU for this parent
                            $parentChildSkus[$product->getEntityId()][] = $child->getSku();
                            // Track child ID for price range calculation (dictionary or simple)
                            $parentChildIds[$product->getEntityId()][] = $child->getId();
                            // For non-dictionary mode, also collect price directly
                            if (!$isPriceDictionary) {
                                $childPrice = $child->getFinalPrice();
                                if ($childPrice !== null && $childPrice > 0) {
                                    $parentChildPrices[$product->getEntityId()][] = (float)$childPrice;
                                }
                            }
                        }
                    }
                }
                if ($product->getTypeId() == Constants::BUNDLE) {
                    // Time bundle getChildren API
                    $t4 = microtime(true);
                    $bundleChildren = $this->productLinkManagement->getChildren($product->getSku());
                    $timing['bundleGetChildren'] += (microtime(true) - $t4);

                    if (count($bundleChildren) > 0) {
                        $counts['bundleApi']++;
                        foreach ($bundleChildren as $child) {
                            $parentProductArray[$child->getEntityId()][Constants::OBJECTTYPE] = Constants::VARIANT;
                            $parentProductArray[$child->getEntityId()][Constants::EC_PARENT_ID] = $product->getEntityId();
                            $childProductArray[$child->getEntityId() . '_' . $product->getEntityId()] = $parentProductArray[$child->getEntityId()];
                            $unsetChildArray[$child->getEntityId()] = $child->getEntityId();
                            // Collect child SKU for this parent
                            $parentChildSkus[$product->getEntityId()][] = $child->getSku();
                            // Track child ID for price range calculation (dictionary or simple)
                            $parentChildIds[$product->getEntityId()][] = $child->getEntityId();
                            // Track this child ID for batch price lookup (API doesn't return price)
                            $bundleChildIdsForPriceLookup[$child->getEntityId()] = $product->getEntityId();
                        }
                    } else {
                        $counts['bundleFallback']++;
                        // Time bundle fallback getChildrenIds
                        $t5 = microtime(true);
                        $typeInstance = $product->getTypeInstance();
                        $requiredChildrenIds = $typeInstance->getChildrenIds($product->getEntityId(), false);
                        $timing['bundleGetChildrenIds'] += (microtime(true) - $t5);
                        
                        foreach ($requiredChildrenIds as $Childrenkey => $Childrenvalue) {
                            foreach ($Childrenvalue as $key => $value) {
                                $parentProductArray[$value][Constants::OBJECTTYPE] = Constants::VARIANT;
                                $parentProductArray[$value][Constants::EC_PARENT_ID] = $product->getEntityId();
                                $childProductArray[$value . '_' . $product->getEntityId()] = $parentProductArray[$value];
                                $unsetChildArray[$value] = $value;
                                // Track this child ID for batch SKU lookup later
                                $bundleChildIdsToLookup[$value] = $product->getEntityId();
                                // Track child ID for price range calculation (dictionary or simple)
                                $parentChildIds[$product->getEntityId()][] = $value;
                                // Track this child ID for batch price lookup later
                                $bundleChildIdsForPriceLookup[$value] = $product->getEntityId();
                            }
                        }
                    }
                }
            } catch (\Exception $e) {
                $failedProductCount++;
                $this->coveoLogger->error("Error processing product ID {$product->getEntityId()} (SKU: {$product->getSku()}): " . $e->getMessage());
                // Continue processing other products in the batch
                continue;
            }
        }
        
        $loopTotal = microtime(true) - $loopStart;
        $measuredOperations = [
            'getParentProducts',
            'getAssociatedProducts',
            'getUsedProducts',
            'bundleGetChildren',
            'bundleGetChildrenIds'
        ];
        $measuredTime = array_sum(array_intersect_key($timing, array_flip($measuredOperations)));
        $timing['loopOverhead'] = $loopTotal - $measuredTime;
        
        // Time post-loop processing
        $postLoopStart = microtime(true);
        
        // Batch lookup SKUs for bundle children loaded by ID (single query)
        if (!empty($bundleChildIdsToLookup)) {
            $childIds = array_keys($bundleChildIdsToLookup);
            $childSkuMap = $this->getProductSkusByIds($childIds);
            foreach ($bundleChildIdsToLookup as $childId => $parentId) {
                if (isset($childSkuMap[$childId])) {
                    $parentChildSkus[$parentId][] = $childSkuMap[$childId];
                }
            }
        }
        
        // Batch lookup prices for bundle children loaded by ID (for non-dictionary mode)
        // Note: This uses base price attribute, not getFinalPrice(), for performance reasons.
        // Unlike grouped/configurable children where we have product objects, bundle fallback
        // only has IDs. Using productRepository->getById() would add N queries.
        // Limitation: Bundle child prices won't reflect special prices, tier prices, or catalog rules.
        // @todo Consider loading bundle children via collection with final price calculation if needed.
        if (!$isPriceDictionary && !empty($bundleChildIdsForPriceLookup)) {
            $childIds = array_keys($bundleChildIdsForPriceLookup);
            $childPriceMap = $this->getProductPricesByIds($childIds);
            foreach ($bundleChildIdsForPriceLookup as $childId => $parentId) {
                if (isset($childPriceMap[$childId]) && $childPriceMap[$childId] > 0) {
                    $parentChildPrices[$parentId][] = (float)$childPriceMap[$childId];
                }
            }
        }
        
        // Add child SKUs to parent products as comma-separated string
        foreach ($parentChildSkus as $parentId => $childSkus) {
            if (isset($parentProductArray[$parentId]) && !empty($childSkus)) {
                $parentProductArray[$parentId][Constants::EC_VARIANT_SKUS] = implode(',', array_unique($childSkus));
            }
        }
        
        // Add variant price min/max to parent products
        if ($isPriceDictionary && !empty($parentChildIds)) {
            // Dictionary mode: compute min/max per store, returns dictionary objects with store codes as keys
            $variantPriceDictionaries = $this->dictionaryFieldHelper->getVariantPriceDictionaries($parentChildIds, $storeId);
            foreach ($variantPriceDictionaries as $parentId => $priceData) {
                if (isset($parentProductArray[$parentId])) {
                    // Set ec_price to lowest variant price as dictionary: {"": 19.99, "default": 19.99, "french": 21.99}
                    if (!empty($priceData['price'])) {
                        $parentProductArray[$parentId][Constants::EC_PRICE] = $priceData['price'];
                    }
                    // Only set min/max dictionaries if there's a price range across variants
                    if (!empty($priceData['min'])) {
                        $parentProductArray[$parentId][Constants::EC_VARIANT_PRICE_MIN] = $priceData['min'];
                    }
                    if (!empty($priceData['max'])) {
                        $parentProductArray[$parentId][Constants::EC_VARIANT_PRICE_MAX] = $priceData['max'];
                    }
                }
            }
        } else {
            // Simple mode: single numeric values for prices
            foreach ($parentChildPrices as $parentId => $prices) {
                if (isset($parentProductArray[$parentId]) && !empty($prices)) {
                    $minPrice = min($prices);
                    $maxPrice = max($prices);
                    // Set ec_price to the lowest variant price (single numeric value)
                    $parentProductArray[$parentId][Constants::EC_PRICE] = round($minPrice, 2);
                    // Only set the min/max fields if there's a price range (different min/max)
                    // Use epsilon comparison for floating-point safety
                    if (abs($minPrice - $maxPrice) > 0.001) {
                        $parentProductArray[$parentId][Constants::EC_VARIANT_PRICE_MIN] = round($minPrice, 2);
                        $parentProductArray[$parentId][Constants::EC_VARIANT_PRICE_MAX] = round($maxPrice, 2);
                    }
                }
            }
        }
        
        $postLoopTime = microtime(true) - $postLoopStart;
        
        // Log granular timing breakdown
        $this->coveoLogger->info(sprintf(
            "[getParentChildData TIMING] products=%d | getParentProducts=%.0fms | getAssociatedProducts=%.0fms | getUsedProducts=%.0fms (cfg=%d) | bundleGetChildren=%.0fms (api=%d) | bundleGetChildrenIds=%.0fms (fallback=%d) | loopOverhead=%.0fms | postLoop=%.0fms | grouped=%d",
            $counts['products'],
            $timing['getParentProducts'] * 1000,
            $timing['getAssociatedProducts'] * 1000,
            $timing['getUsedProducts'] * 1000,
            $counts['configurable'],
            $timing['bundleGetChildren'] * 1000,
            $counts['bundleApi'],
            $timing['bundleGetChildrenIds'] * 1000,
            $counts['bundleFallback'],
            $timing['loopOverhead'] * 1000,
            $postLoopTime * 1000,
            $counts['grouped']
        ));
        
        $productCollectionArray[Constants::PARENT_PRODUCT_ARRAY] = $parentProductArray;
        $productCollectionArray[Constants::CHILD_PRODUCT_ARRAY] = $childProductArray;
        $productCollectionArray[Constants::UNSET_CHILD_ARRAY] = $unsetChildArray;
        $productCollectionArray['failed_product_count'] = $failedProductCount;
        return $productCollectionArray;
    }

    /**
     * Merge array of parent child product and sync to database table
     *
     * @param array $parentProductArray
     * @param array $childProductArray
     * @param string $tableName
     * @param string|null $deltaSync
     * @param string|null $sharedCatalogPrice
     * @return array
     */
    public function getMergeParentChildData($parentProductArray, $childProductArray, $tableName, $deltaSync = null, $sharedCatalogPrice = null)
    {
        try {
            // Check if variants should be used - when false, treat all products as independent products
            $useProductVariants = $this->configHelper->getUseProductVariants();
            
            if ($deltaSync) {
                $parentChildArray = $parentProductArray;

            } else {
                $parentChildArray = array_merge($parentProductArray, $childProductArray);
            }
            $productDataArray = array();
            $availableChildDataArray = array();
            $parentId = '';
            $connection = $this->resourceConnection->getConnection();
            if (!$deltaSync) {
                $connection->truncateTable($tableName);
            }
            if ($deltaSync) {
                if (array_key_exists(Constants::CHILD_PRODUCT_ARRAY, $childProductArray)) {
                    foreach ($childProductArray[Constants::CHILD_PRODUCT_ARRAY] as $key => $productData) {
                        $keyArray = explode('_', $key);
                        $productData = $this->getProductsById($keyArray[0]);
                        $availableChildDataArray[$productData->getSku()] = $keyArray[1];
                        $parentProductData = $this->getProductsById($keyArray[1]);
                        $productType = $parentProductData->getTypeId();
                        if ($productType == 'grouped' || $productType == 'bundled') {
                            $ParentChildTableRecord = $this->checkDataExist($tableName, $productData->getSku(), $keyArray[1]);
                        }
                        $tableRecord = $this->checkDataExist($tableName, $productData->getSku(), null);
                        if (!empty($tableRecord)) {
                            $productDataDecodeArray = (array)json_decode($tableRecord[Constants::JSON_STRING]);
                            $variantId = $productDataDecodeArray[Constants::EC_SKUS] . '_' . $keyArray[1];
                            $productDataDecodeArray[Constants::OBJECTTYPE] = Constants::VARIANT;
                            $productDataDecodeArray[Constants::EC_PARENT_ID] = $keyArray[1];
                            $productDataDecodeArray[Constants::EC_VARIANT_ID] = $variantId;
                            if ($sharedCatalogPrice) {
                                $productDataDecodeArray[Constants::CAT_SC_CUSTOM_PRICE] = $sharedCatalogPrice;
                            }
                            // Remove cat_ container before saving to sync table
                            unset($productDataDecodeArray[Constants::CAT]);
                            $data = [
                                Constants::PRODUCT_SKU => $productDataDecodeArray[Constants::EC_SKUS],
                                Constants::SYNC_STATUS => Constants::PENDING,
                                Constants::TIMESTAMP => $this->dateTime->gmtDate(),
                                Constants::ACTION => 'U',
                                Constants::JSON_STRING => json_encode($productDataDecodeArray),
                                Constants::PARENT_ID => $keyArray[1],
                            ];
                            if ($productType == 'grouped' || $productType == 'bundle') {
                                if (empty($ParentChildTableRecord)) {
                                    $checkChildTableRecord = $this->checkDataExist($tableName, $productDataDecodeArray[Constants::EC_SKUS], $keyArray[1]);
                                    if (empty($checkChildTableRecord)) {
                                        $data[Constants::JSON_STRING] = json_encode($productDataDecodeArray);
                                        $connection->insert($tableName, $data);
                                    }
                                }
                            } else {
                                if ($tableRecord[Constants::PARENT_ID] == null) {
                                    $connection->update($connection->getTableName($tableName), $data, [Constants::RECORD_ID . ' = ?' => $tableRecord[Constants::RECORD_ID]]);
                                } else {
                                    $checkTableRecord = $this->checkDataExist($tableName, $productDataDecodeArray[Constants::EC_SKUS], $keyArray[1]);
                                    if (empty($checkTableRecord)) {
                                        $data[Constants::JSON_STRING] = json_encode($productDataDecodeArray);
                                        $connection->insert($tableName, $data);
                                    } else {
                                        $connection->update($connection->getTableName($tableName), $data, [Constants::RECORD_ID . ' = ?' => $checkTableRecord[Constants::RECORD_ID]]);
                                    }
                                }
                            }

                        } else {
                            $childProductData = $this->productDataBuilder->build($productData);
                            $variantId = $childProductData[Constants::EC_SKUS] . '_' . $keyArray[1];
                            $childProductData[Constants::OBJECTTYPE] = Constants::VARIANT;
                            $childProductData[Constants::EC_PARENT_ID] = $keyArray[1];
                            $childProductData[Constants::EC_VARIANT_ID] = $variantId;
                            if ($sharedCatalogPrice) {
                                $childProductData[Constants::CAT_SC_CUSTOM_PRICE] = $sharedCatalogPrice;
                            }
                            // Remove cat_ container before saving to sync table
                            unset($childProductData[Constants::CAT]);
                            $data[Constants::JSON_STRING] = json_encode($childProductData);
                            $data = [
                                Constants::PRODUCT_SKU => $childProductData[Constants::EC_SKUS],
                                Constants::SYNC_STATUS => Constants::PENDING,
                                Constants::TIMESTAMP => $this->dateTime->gmtDate(),
                                Constants::ACTION => 'U',
                                Constants::JSON_STRING => json_encode($childProductData),
                                Constants::PARENT_ID => $keyArray[1],
                            ];
                            $connection->insert($tableName, $data);
                        }
                    }
                }
            }
            foreach ($parentChildArray as $key => $productData) {
                if (count($productData) <= 2) continue;
                
                // If useProductVariants is false, force all products to be treated as Product (not Variant)
                if (!$useProductVariants) {
                    $productData[Constants::OBJECTTYPE] = Constants::PRODUCT;
                }
                
                if ($productData[Constants::OBJECTTYPE] == Constants::VARIANT) {
                    $variantId = $productData[Constants::EC_SKUS] . '_' . $productData[Constants::EC_PARENT_ID];
                    $productData[Constants::EC_VARIANT_ID] = $variantId;
                }
                if ($sharedCatalogPrice) {
                    $productData[Constants::CAT_SC_CUSTOM_PRICE] = $sharedCatalogPrice;
                }
                $productDataArray[] = $productData;
                
                // Only insert/update records in sync table during delta sync
                // Full sync sends data directly via Stream API, so no need to cache in DB
                if ($deltaSync) {
                    try {
                        $connection->getTableName($tableName);
                        // Remove cat_ container before saving to sync table
                        unset($productData[Constants::CAT]);
                        $data = [
                            Constants::PRODUCT_SKU => $productData[Constants::EC_SKUS],
                            Constants::SYNC_STATUS => Constants::PENDING,
                            Constants::TIMESTAMP => $this->dateTime->gmtDate(),
                            Constants::ACTION => 'U',
                            Constants::JSON_STRING => json_encode($productData),
                        ];
                        if ($productData[Constants::OBJECTTYPE] == Constants::VARIANT) {
                            $data[Constants::PARENT_ID] = $productData[Constants::EC_PARENT_ID];
                            $parentId = $productData[Constants::EC_PARENT_ID];
                        }
                        $tableRecord = $this->checkDataExist($tableName, $data[Constants::PRODUCT_SKU], $parentId);
                        if (!empty($tableRecord)) {
                            $data[Constants::JSON_STRING] = json_encode($productData);
                            $connection->update($connection->getTableName($tableName), $data, [Constants::RECORD_ID . ' = ?' => $tableRecord[Constants::RECORD_ID]]);
                        } else {
                            $data[Constants::JSON_STRING] = json_encode($productData);
                            $connection->insert($tableName, $data);
                        }
                        $this->unsetChildFromParent($tableName, $productData[Constants::EC_PARENT_ID], $availableChildDataArray);
                    } catch (\Exception $e) {
                        $this->coveoLogger->error($e->getMessage());
                        $this->emailHelper->sendEmail($e->getMessage(), Constants::ERROR, null);
                    }
                }
            }
            return $productDataArray;
        } catch (\Exception $e) {
            $this->coveoLogger->error($e->getMessage());
            $this->emailHelper->sendEmail($e->getMessage(), Constants::ERROR, null);
        }
    }

    /**
     * Sync product data to Coveo Sources
     *
     * @param array $productDataArray
     * @param string $apiUrl
     * @param string $apiKey
     * @param string $organizationId
     * @param string $sourceId
     * @param string|null $tableName
     * @param array|null $updateRecordIds
     * @return bool
     */
    public function getSyncToCoveoSource($productDataArray, $apiUrl, $apiKey)
    {
        try {
            // Remove cat_ container object from each product before sending to Coveo
            foreach ($productDataArray as &$product) {
                unset($product[Constants::CAT]);
            }                        
            // Data.php now handles empty value filtering at source
            $addOrUpdateArray[Constants::ADDORUPDATE] = $productDataArray;
            $addOrUpdateJson = json_encode($addOrUpdateArray);
            $jsonSizeInMb = round(((mb_strlen($addOrUpdateJson)/1024)/1024), 2);
            if ($jsonSizeInMb <= Constants::MAX_JSON_PAYLOAD_SIZE_IN_MB) {
                $this->coveoStreamApi->getAddUpdateStream($apiUrl, $apiKey, $addOrUpdateJson);

            } else {
                $msg = __('Json payload size for Coveo is more than ' . Constants::MAX_JSON_PAYLOAD_SIZE_IN_MB . ' MB');
                $this->coveoLogger->error($msg);
                $this->emailHelper->sendEmail($msg, Constants::ERROR, null);
            }
        } catch (\Exception $e) {
            $this->coveoLogger->error($e->getMessage());
            $this->emailHelper->sendEmail($e->getMessage(), Constants::ERROR, null);
        }
        return true;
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
     * Delta Sync of product data to Coveo Sources
     * 
     * Uses File Container API (not Stream API) to do partial updates without replacing the entire catalog.
     * Stream API replaces the entire source when closed, while File Container API only updates
     * the documents that are included in the file.
     *
     * @param string $apiUrl
     * @param string $apiKey
     * @param string $organizationId
     * @param string $sourceId
     * @param string|null $tableName
     * @return bool
     */
    public function getDeltaSyncToCoveoSource($apiUrl, $apiKey, $organizationId, $sourceId, $tableName = null)
    {
        try {
            // Check if stop was requested before starting
            if ($this->syncProgress->shouldStop()) {
                $this->coveoLogger->info("Delta sync skipped: Stop was requested");
                return false;
            }
            
            $debugMode = $this->configHelper->getDebugMode();
            if ($debugMode == 1) {
                $this->coveoLogger->info("getDeltaSyncToCoveoSource (File Container) called for table: $tableName, status: " . Constants::PENDING . ", action: U");
            }
            $allProductDataArray = $this->getTableRecords($tableName, Constants::PENDING, 'U');
            if ($debugMode == 1) {
                $this->coveoLogger->info("Found " . count($allProductDataArray) . " pending records in $tableName");
            }
            if (!empty($allProductDataArray)) {
                // Collect all products to update in a single file container operation
                $addOrUpdateProducts = array();
                $updateProducts = array();
                
                // Note: json_string cannot be null for action='U' records. All code paths that insert/update
                // U records explicitly set json_string via json_encode(). Only deletion records (action='D')
                // are inserted with null json_string, and those are filtered out by the getTableRecords() 
                // query above which specifies action='U'.
                foreach ($allProductDataArray as $productData) {
                    $productDataDecodeArray = (array)json_decode($productData[Constants::JSON_STRING]);
                    $updateProducts[] = $productData[Constants::RECORD_ID];
                    // cat_ container already removed before saving to sync table
                    $addOrUpdateProducts[] = $productDataDecodeArray;
                }
                
                // Build the payload with addOrUpdate format for File Container API
                $addOrUpdateArray = array();
                $addOrUpdateArray[Constants::ADDORUPDATE] = $addOrUpdateProducts;
                $jsonArray = json_encode($addOrUpdateArray, JSON_UNESCAPED_SLASHES);
                $jsonSizeInMb = round(((mb_strlen($jsonArray)/1024)/1024), 2);
                
                if ($debugMode == 1) {
                    $this->coveoLogger->info("Delta sync: " . count($addOrUpdateProducts) . " products, JSON payload size: {$jsonSizeInMb}MB, max allowed: " . Constants::MAX_JSON_PAYLOAD_SIZE_IN_MB . "MB");
                }
                
                if ($jsonSizeInMb <= Constants::MAX_JSON_PAYLOAD_SIZE_IN_MB) {
                    // Use File Container API for delta updates (partial update, doesn't replace entire catalog)
                    if ($debugMode == 1) {
                        $this->coveoLogger->info("Opening File Container for delta sync...");
                    }
                    
                    $openFileContainer = $this->coveoStreamApi->getOpenFileContainer($apiUrl, $apiKey, $organizationId);
                    if ($debugMode == 1) {
                        $this->coveoLogger->info("openFileContainer response: " . ($openFileContainer !== null ? substr($openFileContainer, 0, 200) : 'NULL'));
                    }
                    
                    if ($openFileContainer != null) {
                        $openFileContainerArray = json_decode($openFileContainer);
                        
                        if ($debugMode == 1) {
                            $this->coveoLogger->info("Uploading data to File Container uploadUri: " . ($openFileContainerArray->uploadUri ?? 'MISSING'));
                        }
                        
                        // Upload the data to the file container
                        $uploadResult = $this->coveoStreamApi->getFileUpdateContainer($openFileContainerArray->uploadUri, $jsonArray);
                        
                        if ($uploadResult) {
                            if ($debugMode == 1) {
                                $this->coveoLogger->info("Closing File Container with fileId: " . ($openFileContainerArray->fileId ?? 'MISSING'));
                            }
                            
                            // Close the file container to apply the updates
                            $closeResponse = $this->coveoStreamApi->getCloseFileContainer(
                                $apiUrl, 
                                $apiKey, 
                                $organizationId, 
                                $openFileContainerArray->fileId, 
                                $sourceId
                            );
                            
                            if ($debugMode == 1) {
                                $this->coveoLogger->info("closeFileContainer response: " . var_export($closeResponse, true));
                            }
                            
                            // File Container API returns JSON with orderingId on success, or null/empty on error
                            $responseData = json_decode($closeResponse);
                            $isSuccess = (isset($responseData->orderingId) && !empty($responseData->orderingId));
                            
                            if ($isSuccess) {
                                if ($debugMode == 1) {
                                    $this->coveoLogger->info("Delta sync successful - updating " . count($updateProducts) . " records in $tableName");
                                }
                                if ($tableName && !empty($updateProducts)) {
                                    // Batch delete all synced records in one query
                                    $this->deleteSyncedRecords($tableName, $updateProducts);
                                }
                                $this->coveoLogger->info("Delta sync completed: " . count($addOrUpdateProducts) . " products updated via File Container API");
                            } else {
                                $this->coveoLogger->warning("closeFileContainer failed: " . var_export($closeResponse, true) . " - records NOT marked as synced");
                            }
                        } else {
                            $this->coveoLogger->error("Failed to upload data to File Container");
                        }
                    } else {
                        $this->coveoLogger->error("Failed to open File Container for delta sync");
                    }
                } else {
                    $msg = __('Json payload size for Coveo is more than ' . Constants::MAX_JSON_PAYLOAD_SIZE_IN_MB . ' MB');
                    $this->coveoLogger->error($msg);
                    $this->emailHelper->sendEmail($msg, Constants::ERROR, null);
                }
            } else {
                if ($debugMode == 1) {
                    $this->coveoLogger->info("No pending records to sync for table: $tableName");
                }
            }
        } catch (\Exception $e) {
            $this->coveoLogger->error("Delta sync exception: " . $e->getMessage());
            $this->emailHelper->sendEmail($e->getMessage(), Constants::ERROR, null);
        }
        return true;
    }

    /**
     * Shared Catalog Data by Shared Catalog ID (Community Edition Compatible)
     *
     * @param int $sharedCatalogId
     * @return array
     */
    public function getSharedCatalog($sharedCatalogId)
    {
        try {
            $connection = $this->resourceConnection->getConnection();
            $isTableExist = $connection->isTableExists(Constants::SHARED_CATALOG_TABLE);
            $sharedCatalogArray[Constants::SHAREDCATALOGDATA] = array();
            $sharedCatalogArray[Constants::CREDENTIAL] = array();
            
            if ($isTableExist) {
                // B2B Commerce - use original logic
                $select = $connection->select()
                    ->from(['SD' => Constants::SHARED_CATALOG_TABLE], ['SD.' . Constants::COVEO_API_KEY, 'SD.' . Constants::COVEO_SOURCE_ID, 'SD.' . Constants::NAME])
                    ->join(['SDP' => Constants::SHARED_CATALOG_PRODUCT_ITEM_TABLE], 'SDP.' . Constants::CUSTOMER_GROUP_ID . ' = SD.' . Constants::CUSTOMER_GROUP_ID, ['SDP.' . Constants::SKU])
                    ->where('SD.' . Constants::ENTITY_ID . ' = ?', $sharedCatalogId);
                $sharedCatalogArray[Constants::SHAREDCATALOGDATA] = $connection->fetchAll($select);
                $sharedCatalogArray[Constants::CREDENTIAL] = $connection->fetchRow($select);
            } else {
                // Community Edition - use store configuration fallback
                $this->coveoLogger->info(__('Community Edition detected - SharedCatalog functionality not available'));
                // Return empty arrays to prevent fatal errors
                $sharedCatalogArray[Constants::SHAREDCATALOGDATA] = array();
                $sharedCatalogArray[Constants::CREDENTIAL] = array(
                    Constants::NAME => 'Community Store',
                    Constants::COVEO_API_KEY => null,
                    Constants::COVEO_SOURCE_ID => null
                );
            }
            return $sharedCatalogArray;
        } catch (\Exception $e) {
            $this->coveoLogger->error($e->getMessage());
            $this->emailHelper->sendEmail($e->getMessage(), Constants::ERROR, null);
        }
    }

    /**
     * Shared Catalog Data (Community Edition Compatible)
     *
     * @return array
     */
    public function getAllSharedCatalog()
    {
        try {
            $connection = $this->resourceConnection->getConnection();
            $isTableExist = $connection->isTableExists(Constants::SHARED_CATALOG_TABLE);
            $sharedCatalogArray = array();
            
            if ($isTableExist) {
                // B2B Commerce - use original logic
                $select = $connection->select()
                    ->from(Constants::SHARED_CATALOG_TABLE);
                $sharedCatalogArray = $connection->fetchAll($select);
            } else {
                // Community Edition - return empty array (no shared catalogs)
                $this->coveoLogger->info(__('Community Edition detected - No SharedCatalog functionality available'));
                $sharedCatalogArray = array();
            }
            return $sharedCatalogArray;
        } catch (\Exception $e) {
            $this->coveoLogger->error($e->getMessage());
            $this->emailHelper->sendEmail($e->getMessage(), Constants::ERROR, null);
        }
    }

    /**
     * Delete synced records from the sync table
     *
     * After successful sync to Coveo, records are deleted rather than marked
     * as "Completed" to keep the table clean and prevent unbounded growth.
     *
     * @param string $tableName
     * @param int|array|null $recordId Single record ID, array of record IDs, or null to delete all pending
     * @return bool
     */
    public function deleteSyncedRecords($tableName, $recordId = null)
    {
        try {
            $connection = $this->resourceConnection->getConnection();
            $table = $connection->getTableName($tableName);
            
            if ($recordId) {
                if (is_array($recordId)) {
                    // Batch delete multiple records
                    $deletedCount = $connection->delete($table, [Constants::RECORD_ID . ' IN (?)' => $recordId]);
                    if ($this->configHelper->getDebugMode() == 1) {
                        $this->coveoLogger->info("Deleted {$deletedCount} record(s) from sync table after successful sync");
                    }
                } else {
                    // Delete specific record after successful sync
                    $deletedCount = $connection->delete($table, [Constants::RECORD_ID . ' = ?' => $recordId]);
                    if ($this->configHelper->getDebugMode() == 1) {
                        $this->coveoLogger->info("Deleted {$deletedCount} record(s) with record_id {$recordId} from sync table after successful sync");
                    }
                }
            } else {
                // Delete all pending records (they were just synced)
                $deletedCount = $connection->delete($table, [Constants::SYNC_STATUS . ' = ?' => Constants::PENDING]);
                $this->coveoLogger->info("Deleted {$deletedCount} synced records from {$tableName}");
            }
        } catch (\Exception $e) {
            $this->coveoLogger->error($e->getMessage());
            $this->emailHelper->sendEmail($e->getMessage(), Constants::ERROR, null);
        }
        return true;
    }

    /**
     * Purge sync table BEFORE full sync starts
     * 
     * Full sync will push ALL products to Coveo, making any existing delta
     * sync records redundant. This clears the table so only changes made
     * DURING the full sync will remain for subsequent delta syncs.
     *
     * @param string $tableName
     * @return int Number of records purged
     */
    public function purgeSyncTableBeforeFullSync($tableName)
    {
        try {
            $connection = $this->resourceConnection->getConnection();
            $table = $connection->getTableName($tableName);
            
            // Count all records before purge
            $select = $connection->select()
                ->from($table, ['count' => new \Zend_Db_Expr('COUNT(*)')]);
            $totalRecords = (int)$connection->fetchOne($select);
            
            if ($totalRecords > 0) {
                // Delete ALL records - full sync will cover everything
                // Any new changes during sync will be added by observers
                $deletedCount = $connection->delete($table);
                
                $this->coveoLogger->info("Purged all {$deletedCount} records from {$tableName} before full sync");
                return $deletedCount;
            } else {
                $this->coveoLogger->info("Delta sync table {$tableName} already empty");
                return 0;
            }
        } catch (\Exception $e) {
            $this->coveoLogger->error("Error purging sync table before full sync: " . $e->getMessage());
            $this->emailHelper->sendEmail($e->getMessage(), Constants::ERROR, null);
            return 0;
        }
    }

    /**
     * Check for data if exist or not
     *
     * @param string $tableName
     * @param string $sku
     * @param int $parentId
     * @param string|null $AllRow
     * @param int|null $recordId
     * @return array|null
     */
    public function checkDataExist($tableName, $sku, $parentId, $AllRow = null, $recordId = null)
    {
        try {
            $connection = $this->resourceConnection->getConnection();
            $select = $connection->select()
                ->from($tableName, [Constants::PRODUCT_SKU, Constants::PARENT_ID, Constants::JSON_STRING, Constants::RECORD_ID]);
            if ($sku) {
                $select->where(Constants::PRODUCT_SKU . ' = ?', $sku);
            }
            if ($parentId) {
                $select->where(Constants::PARENT_ID . ' = ?', $parentId);
            }
            if ($recordId) {
                $select->where(Constants::RECORD_ID . ' = ?', $recordId);
            }
            if ($AllRow) {
                $recordArray = $connection->fetchAll($select);
            } else {
                $recordArray = $connection->fetchRow($select);
            }
            return $recordArray;
        } catch (\Exception $e) {
            $this->coveoLogger->error($e->getMessage());
            $this->emailHelper->sendEmail($e->getMessage(), Constants::ERROR, null);
        }
    }

    /**
     * Check for data if exist or not
     *
     * @param string $tableName
     * @param string $sku
     * @param int|null $parentId
     * @return bool
     */
    public function setDisableProduct($tableName, $sku, $parentId = null)
    {
        try {
            $tableRecord = $this->checkDataExist($tableName, $sku, $parentId);
            if (!empty($tableRecord)) {
                $productData = (array)json_decode($tableRecord[Constants::JSON_STRING]);
                if (array_key_exists(Constants::CAT . Constants::STATUS, $productData)) {
                    $productData[Constants::CAT . Constants::STATUS] = 0;
                    $connection = $this->resourceConnection->getConnection();
                    $connection->update($connection->getTableName($tableName), [Constants::SYNC_STATUS => Constants::PENDING, Constants::ACTION => 'D', Constants::TIMESTAMP => $this->dateTime->gmtDate(), Constants::JSON_STRING => json_encode($productData)], [Constants::RECORD_ID . ' = ?' => $tableRecord[Constants::RECORD_ID]]);
                    if ($productData[Constants::OBJECTTYPE] == Constants::PRODUCT) {
                        $productId = $productData[Constants::PERMANENTID];
                        $tableChildRecordArray = $this->checkDataExist($tableName, null, $productId, 'All');
                        if (!empty($tableChildRecordArray)) {
                            foreach ($tableChildRecordArray as $tableChildRecord) {
                                $productChildData = (array)json_decode($tableChildRecord[Constants::JSON_STRING]);
                                if (array_key_exists(Constants::CAT . Constants::STATUS, $productChildData)) {
                                    $productChildData[Constants::CAT . Constants::STATUS] = 0;
                                    $connection->update($connection->getTableName($tableName), [Constants::SYNC_STATUS => Constants::PENDING, Constants::ACTION => 'D', Constants::TIMESTAMP => $this->dateTime->gmtDate(), Constants::JSON_STRING => json_encode($productChildData)], [Constants::RECORD_ID . ' = ?' => $tableChildRecord[Constants::RECORD_ID]]);
                                }
                            }
                        }
                    }
                }
            }
            return true;
        } catch (\Exception $e) {
            $this->coveoLogger->error($e->getMessage());
            $this->emailHelper->sendEmail($e->getMessage(), Constants::ERROR, null);
        }
    }

    /**
     * Ensure sync table exists, create if missing
     *
     * @param string $tableName
     * @return void
     */
    protected function ensureSyncTableExists($tableName)
    {
        try {
            $connection = $this->resourceConnection->getConnection();
            if (!$connection->isTableExists($tableName)) {
                $this->coveoLogger->info("Creating sync table: {$tableName}");
                $table = $connection->newTable($tableName)
                    ->addColumn(
                        Constants::RECORD_ID,
                        \Magento\Framework\DB\Ddl\Table::TYPE_INTEGER,
                        null,
                        ['identity' => true, 'nullable' => false, 'primary' => true],
                        'Coveo Record Sync Id'
                    )
                    ->addColumn(
                        Constants::PRODUCT_SKU,
                        \Magento\Framework\DB\Ddl\Table::TYPE_TEXT,
                        100,
                        ['nullable' => true, 'default' => null],
                        'Product SKU'
                    )
                    ->addColumn(
                        Constants::PARENT_ID,
                        \Magento\Framework\DB\Ddl\Table::TYPE_INTEGER,
                        null,
                        ['nullable' => true, 'default' => null],
                        'Parent Id'
                    )
                    ->addColumn(
                        Constants::SYNC_STATUS,
                        \Magento\Framework\DB\Ddl\Table::TYPE_TEXT,
                        10,
                        ['nullable' => true, 'default' => null],
                        'Sync Status'
                    )
                    ->addColumn(
                        Constants::JSON_STRING,
                        \Magento\Framework\DB\Ddl\Table::TYPE_TEXT,
                        '2M',
                        ['nullable' => true, 'default' => null],
                        'Product JSON String'
                    )
                    ->addColumn(
                        Constants::ACTION,
                        \Magento\Framework\DB\Ddl\Table::TYPE_TEXT,
                        2,
                        ['nullable' => true, 'default' => null],
                        'Sync Action'
                    )
                    ->addColumn(
                        Constants::TIMESTAMP,
                        \Magento\Framework\DB\Ddl\Table::TYPE_TIMESTAMP,
                        null,
                        ['nullable' => false, 'default' => \Magento\Framework\DB\Ddl\Table::TIMESTAMP_INIT],
                        'Timestamp'
                    )
                    ->addIndex(
                        $connection->getIndexName($tableName, [Constants::PRODUCT_SKU, Constants::PARENT_ID], \Magento\Framework\DB\Adapter\AdapterInterface::INDEX_TYPE_UNIQUE),
                        [Constants::PRODUCT_SKU, Constants::PARENT_ID],
                        ['type' => \Magento\Framework\DB\Adapter\AdapterInterface::INDEX_TYPE_UNIQUE]
                    );
                $connection->createTable($table);
                $this->coveoLogger->info("Sync table created: {$tableName}");
            }
        } catch (\Exception $e) {
            $this->coveoLogger->error("Error creating sync table: " . $e->getMessage());
        }
    }

    /**
     * Get table record
     *
     * @param string $tableName
     * @param string|null $status
     * @param string|null $action
     * @param int|null $limit
     * @return array|null
     */
    public function getTableRecords($tableName, $status = null, $action = null, $limit = null)
    {
        try {
            $recordArray = array();
            if ($tableName) {
                $connection = $this->resourceConnection->getConnection();
                $select = $connection->select()
                    ->from($tableName);
                if ($status) {
                    $select->where(Constants::SYNC_STATUS . ' = ?', $status);
                }
                if ($action) {
                    $select->where(Constants::ACTION . ' = ?', $action);
                }
                if ($limit) {
                    $select->limit($limit);
                }
                $recordArray = $connection->fetchAll($select);
            }

            return $recordArray;
        } catch (\Exception $e) {
            $this->coveoLogger->error($e->getMessage());
            $this->emailHelper->sendEmail($e->getMessage(), Constants::ERROR, null);
        }
    }

    /**
     * Get Product collection by Id
     *
     * @return array
     */
    public function getProductsById($Id)
    {
        try {
            $collection = $this->productRepository->getById($Id);
            return $collection;
        } catch (\Exception $e) {
            $this->coveoLogger->error($e->getMessage());
            $this->emailHelper->sendEmail($e->getMessage(), Constants::ERROR, null);
        }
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
     * Disable deleted product to Coveo Sources
     * 
     * Uses File Container API (not Stream API) to delete products without replacing the entire catalog.
     *
     * @param string $apiUrl
     * @param string $apiKey
     * @param string $organizationId
     * @param string $sourceId
     * @param string $tableName
     * @return void
     */
    public function disableProductToCoveo($apiUrl, $apiKey, $organizationId, $sourceId, $tableName)
    {
        try {
            $debugMode = $this->configHelper->getDebugMode();
            if ($debugMode == 1) {
                $this->coveoLogger->info("disableProductToCoveo (File Container) called for table: $tableName");
            }
            $productDataArray = $this->getTableRecords($tableName, Constants::PENDING, 'D');
            if ($debugMode == 1) {
                $this->coveoLogger->info("Found " . count($productDataArray) . " pending deletion records in $tableName");
            }
            if (!empty($productDataArray)) {
                $getProductDataArray = array();
                $updateProducts = array();
                foreach ($productDataArray as $productData) {
                    $jsonString = $productData[Constants::JSON_STRING] ?? '{}';
                    $productDataDecodeArray = (array)json_decode($jsonString);
                    $updateProducts[] = $productData[Constants::RECORD_ID];
                    $setProductDataArray = array();
                    // Use documentId from JSON, or construct from product_id if missing
                    if (isset($productDataDecodeArray[Constants::DOCUMENTID])) {
                        $setProductDataArray[Constants::DOCUMENTID] = $productDataDecodeArray[Constants::DOCUMENTID];
                    } else {
                        $this->coveoLogger->warning("Missing documentId in deletion for SKU {$productData[Constants::PRODUCT_SKU]}, using SKU as fallback");
                        $setProductDataArray[Constants::DOCUMENTID] = $productData[Constants::PRODUCT_SKU];
                    }
                    $setProductDataArray[Constants::OPERATOR] = Constants::DELETE_OPERATOR;
                    $getProductDataArray[] = $setProductDataArray;
                }
                $deleteArray[Constants::DELETE] = $getProductDataArray;
                $jsonArray = json_encode($deleteArray, JSON_UNESCAPED_SLASHES);
                
                if ($debugMode == 1) {
                    $this->coveoLogger->info("Sending " . count($getProductDataArray) . " delete operations to Coveo via File Container API");
                    $this->coveoLogger->info("Delete payload: " . substr($jsonArray, 0, 500));
                }

                // Use File Container API for deletes (partial update, doesn't replace entire catalog)
                $openFileContainer = $this->coveoStreamApi->getOpenFileContainer($apiUrl, $apiKey, $organizationId);
                if ($openFileContainer != null) {
                    $openFileContainerArray = json_decode($openFileContainer);
                    
                    if ($debugMode == 1) {
                        $this->coveoLogger->info("Uploading delete payload to File Container uploadUri: " . ($openFileContainerArray->uploadUri ?? 'MISSING'));
                    }
                    
                    // Upload the delete data to the file container
                    $uploadResult = $this->coveoStreamApi->getFileUpdateContainer($openFileContainerArray->uploadUri, $jsonArray);
                    
                    if ($uploadResult) {
                        if ($debugMode == 1) {
                            $this->coveoLogger->info("Closing File Container with fileId: " . ($openFileContainerArray->fileId ?? 'MISSING'));
                        }
                        
                        // Close the file container to apply the deletes
                        $closeResponse = $this->coveoStreamApi->getCloseFileContainer(
                            $apiUrl, 
                            $apiKey, 
                            $organizationId, 
                            $openFileContainerArray->fileId, 
                            $sourceId
                        );
                        
                        if ($debugMode == 1) {
                            $this->coveoLogger->info("Delete closeFileContainer response: " . var_export($closeResponse, true));
                        }
                        
                        // File Container API returns JSON with orderingId on success, or null/empty on error
                        $responseData = json_decode($closeResponse);
                        $isSuccess = (isset($responseData->orderingId) && !empty($responseData->orderingId));
                        
                        if ($isSuccess) {
                            if ($debugMode == 1) {
                                $this->coveoLogger->info("Delete operation successful - updating " . count($updateProducts) . " records in $tableName");
                            }
                            if ($tableName && !empty($updateProducts)) {
                                // Batch delete all synced records in one query
                                $this->deleteSyncedRecords($tableName, $updateProducts);
                            }
                            $this->coveoLogger->info("Delete operation completed: " . count($getProductDataArray) . " products deleted via File Container API");
                        } else {
                            $this->coveoLogger->warning("Delete operation failed: " . var_export($closeResponse, true));
                        }
                    } else {
                        $this->coveoLogger->error("Failed to upload delete payload to File Container");
                    }
                } else {
                    $this->coveoLogger->error("Failed to open File Container for delete operation");
                }
            }
        } catch (\Exception $e) {
            $this->coveoLogger->error("Delete operation exception: " . $e->getMessage());
            $this->emailHelper->sendEmail($e->getMessage(), Constants::ERROR, null);
        }
    }

    /**
     * Delta Sync to Coveo (Community Edition Compatible)
     * Uses single coveo_record_sync table with dictionary fields for all stores
     *
     * @param string $sync 'U' for updates, 'D' for deletes
     * @return void
     */
    public function deltaSyncToCoveo($sync)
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
            $this->ensureSyncTableExists($tableName);
            
            if ($debugMode == 1) {
                $this->coveoLogger->info("Delta sync checking table: {$tableName}, apiKey: " . (!empty($apiKey) ? 'SET' : 'EMPTY') . ", sourceId: " . (!empty($sourceId) ? 'SET' : 'EMPTY'));
            }
            
            if (!empty($apiKey) && !empty($sourceId)) {
                if ($sync == 'U') {
                    if ($debugMode == 1) {
                        $this->coveoLogger->info("Calling getDeltaSyncToCoveoSource for table: {$tableName}");
                    }
                    $this->getDeltaSyncToCoveoSource(
                        $apiUrl,
                        $apiKey,
                        $organizationId,
                        $sourceId,
                        $tableName
                    );
                }
                if ($sync == 'D') {
                    if ($debugMode == 1) {
                        $this->coveoLogger->info("Calling disableProductToCoveo for table: {$tableName}");
                    }
                    $this->disableProductToCoveo(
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
            $connection = $this->resourceConnection->getConnection();
            $isSharedCatalogTableExist = $connection->isTableExists(Constants::SHARED_CATALOG_TABLE);
            
            if ($isSharedCatalogTableExist) {
                // B2B Commerce - process shared catalogs (each has its own API credentials)
                $sharedCatalogData = $this->getAllSharedCatalog();
                
                if (!empty($sharedCatalogData)) {
                    foreach ($sharedCatalogData as $sharedCatalog) {
                        $entityId = $sharedCatalog[Constants::ENTITY_ID];
                        $scApiKey = $sharedCatalog[Constants::COVEO_API_KEY];
                        $scSourceId = $sharedCatalog[Constants::COVEO_SOURCE_ID];
                        $scTableName = Constants::COVEO_RECORD_SHARED_CATALOG_TABLE . $entityId;
                        
                        // Ensure the shared catalog sync table exists before processing
                        $this->ensureSyncTableExists($scTableName);
                        
                        if (!empty($scApiKey) && !empty($scSourceId)) {
                            if ($sync == 'U') {
                                $this->getDeltaSyncToCoveoSource(
                                    $apiUrl,
                                    $scApiKey,
                                    $organizationId,
                                    $scSourceId,
                                    $scTableName
                                );
                            }
                            if ($sync == 'D') {
                                $this->disableProductToCoveo(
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
     * @param array $productCollectionArray
     * @param int $productId
     * @param string $sku
     * @param string $tableName
     * @param string|null $sharedCatalogPrice
     * @return void
     */
    public function manageProductCollection($productCollectionArray, $productId, $sku, $tableName, $sharedCatalogPrice = null)
    {
        try {
            $parentProductArray = array();
            $childProductArray = array();
            $unsetChildArray = array();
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
            if (array_key_exists(Constants::CHILD_PRODUCT_ARRAY, $childProductArray)) {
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
            }
            if (array_key_exists(Constants::UNSET_CHILD_ARRAY, $unsetChildArray)) {
                foreach ($unsetChildArray[Constants::UNSET_CHILD_ARRAY] as $child) {
                    unset($parentProductArray[Constants::PARENT_PRODUCT_ARRAY][$child]);
                }
            }
            if (!isset($parentProductArray[Constants::PARENT_PRODUCT_ARRAY])) {
                throw new \RuntimeException('Expected key "PARENT_PRODUCT_ARRAY" missing from parentProductArray.');
            }
            $productDataArray = $parentProductArray[Constants::PARENT_PRODUCT_ARRAY];
            $productConfigurableIDS = $this->parentProductHelper->getConfigurableParentIds($productId);
            $unsetArray = array();
            if (!empty($productConfigurableIDS)) {
                foreach ($productConfigurableIDS as $parentId) {
                    $unsetArray[$productId] = $productId;
                    $productDataArray[$sku . '_' . $parentId] = $productDataArray[$productId];
                    $productDataArray[$sku . '_' . $parentId][Constants::OBJECTTYPE] = Constants::VARIANT;
                    $productDataArray[$sku . '_' . $parentId][Constants::EC_PARENT_ID] = $parentId;
                    $variantId = $productDataArray[$sku . '_' . $parentId][Constants::EC_SKUS] . '_' . $productDataArray[$sku . '_' . $parentId][Constants::EC_PARENT_ID];
                    $productDataArray[$sku . '_' . $parentId][Constants::EC_VARIANT_ID] = $variantId;
                }
            }
            $productBundleIDS = $this->parentProductHelper->getBundleParentIds($productId);
            if (!empty($productBundleIDS)) {
                foreach ($productBundleIDS as $parentId) {
                    $unsetArray[$productId] = $productId;
                    $productDataArray[$sku . '_' . $parentId] = $productDataArray[$productId];
                    $productDataArray[$sku . '_' . $parentId][Constants::OBJECTTYPE] = Constants::VARIANT;
                    $productDataArray[$sku . '_' . $parentId][Constants::EC_PARENT_ID] = $parentId;
                    $variantId = $productDataArray[$sku . '_' . $parentId][Constants::EC_SKUS] . '_' . $productDataArray[$sku . '_' . $parentId][Constants::EC_PARENT_ID];
                    $productDataArray[$sku . '_' . $parentId][Constants::EC_VARIANT_ID] = $variantId;
                }
            }
            $productGroupIDS = $this->parentProductHelper->getGroupedParentIds($productId);
            if (!empty($productGroupIDS)) {
                foreach ($productGroupIDS as $parentId) {
                    $unsetArray[$productId] = $productId;
                    $productDataArray[$sku . '_' . $parentId] = $productDataArray[$productId];
                    $productDataArray[$sku . '_' . $parentId][Constants::OBJECTTYPE] = Constants::VARIANT;
                    $productDataArray[$sku . '_' . $parentId][Constants::EC_PARENT_ID] = $parentId;
                    $variantId = $productDataArray[$sku . '_' . $parentId][Constants::EC_SKUS] . '_' . $productDataArray[$sku . '_' . $parentId][Constants::EC_PARENT_ID];
                    $productDataArray[$sku . '_' . $parentId][Constants::EC_VARIANT_ID] = $variantId;
                }
            }
            if (!empty($unsetArray)) {
                foreach ($unsetArray as $child) {
                    unset($productDataArray[$child]);
                }
            }
            $this->getMergeParentChildData($productDataArray, $childProductArray, $tableName, 'DeltaSync', $sharedCatalogPrice);
        } catch (\Exception $e) {
            $this->coveoLogger->error($e->getMessage());
            $this->emailHelper->sendEmail($e->getMessage(), Constants::ERROR, null);
            throw $e;
        }
    }

    /**
     * Shared Catalog SKUs by Shared Catalog ID (Community Edition Compatible)
     *
     * @param int $sharedCatalogId
     * @return array
     */
    public function getSharedCatalogSkus($sharedCatalogId)
    {
        try {
            $connection = $this->resourceConnection->getConnection();
            $isTableExist = $connection->isTableExists(Constants::SHARED_CATALOG_TABLE);
            $sharedCatalogSkuData = array();
            
            if ($isTableExist) {
                // B2B Commerce - use original logic
                $select = $connection->select()
                    ->from(['SD' => Constants::SHARED_CATALOG_TABLE], ['SDP.' . Constants::SKU])
                    ->join(['SDP' => Constants::SHARED_CATALOG_PRODUCT_ITEM_TABLE], 'SDP.' . Constants::CUSTOMER_GROUP_ID . ' = SD.' . Constants::CUSTOMER_GROUP_ID, ['SDP.' . Constants::SKU])
                    ->where('SD.' . Constants::ENTITY_ID . ' = ?', $sharedCatalogId);
                $sharedCatalogSkuData = $connection->fetchAll($select);
            } else {
                // Community Edition - return empty array (no shared catalog SKUs)
                $this->coveoLogger->info(__('Community Edition detected - SharedCatalog SKUs not available'));
                $sharedCatalogSkuData = array();
            }
            return $sharedCatalogSkuData;
        } catch (\Exception $e) {
            $this->coveoLogger->error($e->getMessage());
            $this->emailHelper->sendEmail($e->getMessage(), Constants::ERROR, null);
        }
    }

    /**
     * Unset Child from parent Product
     *
     * @param string $tableName
     * @param int $parentId
     * @param array $childProductArray
     * @return array
     */
    public function unsetChildFromParent($tableName, $parentId, $childProductArray)
    {
        try {
            $connection = $this->resourceConnection->getConnection();
            $select = $connection->select()
                ->from($tableName, [Constants::PRODUCT_SKU, Constants::PARENT_ID, Constants::JSON_STRING, Constants::RECORD_ID, Constants::ACTION]);
            if ($parentId) {
                $select->where(Constants::PARENT_ID . ' = ?', $parentId);
            }
            $tableRecordArray = $connection->fetchAll($select);
            if (!empty($tableRecordArray)) {
                foreach ($tableRecordArray as $tableRecord) {
                    $productCollection = $this->productCollectionHelper->getProductsBySku($tableRecord[Constants::PRODUCT_SKU]);
                    foreach ($productCollection as $product) {
                        $productDataDecodeArray = (array)json_decode($tableRecord[Constants::JSON_STRING]);
                        if (array_key_exists(Constants::CAT . Constants::STATUS, $productDataDecodeArray)) {
                            if ($product->getStatus() == 1) {
                                $productDataDecodeArray[Constants::CAT . Constants::STATUS] = 1;
                                $connection->update($connection->getTableName($tableName), [Constants::SYNC_STATUS => Constants::PENDING, Constants::ACTION => 'U', Constants::TIMESTAMP => $this->dateTime->gmtDate(), Constants::JSON_STRING => json_encode($productDataDecodeArray)], [Constants::RECORD_ID . ' = ?' => $tableRecord[Constants::RECORD_ID]]);
                            }
                            if ($product->getStatus() != 1 && $tableRecord[Constants::ACTION] == 'U') {
                                $this->setDisableProduct($tableName, $tableRecord[Constants::PRODUCT_SKU], $parentId);
                            }
                        }
                    }
                    if (!array_key_exists($tableRecord[Constants::PRODUCT_SKU], $childProductArray)) {
                        $this->setDisableProduct($tableName, $tableRecord[Constants::PRODUCT_SKU], $parentId);
                    }
                }
            }
        } catch (\Exception $e) {
            $this->coveoLogger->error($e->getMessage());
            $this->emailHelper->sendEmail($e->getMessage(), Constants::ERROR, null);
        }
    }

    /**
     * Store Level Full Sync - Now uses single table for all stores
     *
     * @return bool
     */
    public function getStoreLevelFullSync()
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
                $this->getFullSync('cronRun', true); // skipLock=true since we already hold the lock
                
                // Use single table (dictionary fields handle per-store values)
                $apiKey = $this->configHelper->getApiKey();
                $sourceId = $this->configHelper->getSourceId();
                $apiUrl = $this->configHelper->getCategoryApiUrl();
                $organizationId = $this->configHelper->getOrganizationId();
                $tableName = Constants::COVEO_RECORD_TABLE;
                
                if (!empty($apiKey) && !empty($sourceId)) {
                    $limitBatch = $this->configHelper->getFullSyncStoreLevelBatch();
                    // Note: Per-store SKU validation removed as it's not applicable to single-table architecture.
                    // With dictionary fields, products are stored once for all stores. The getFullSync() call
                    // above populates the table, so we simply process all pending records.
                    $totalRecord = $this->getTableRecords($tableName, Constants::PENDING);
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
                                $recordArray = $this->getTableRecords(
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
                                    $this->getSyncToCoveoSource($productDataArray, $uploadUri, $apiKey);
                                    // Batch delete all synced records in one query
                                    if (!empty($updateRecordIds)) {
                                        $this->deleteSyncedRecords($tableName, $updateRecordIds);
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
    }

    /**
     * Get Custom Table Skus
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
    }

    /**
     * Shared Catalog Level Full Sync (Community Edition Compatible)
     *
     * @return bool
     */
    public function getSharedCatalogLevelFullSync()
    {
        try {
            $isEnabled = $this->configHelper->isActive();
            if ($isEnabled) {
                // Check if SharedCatalog tables exist
                $connection = $this->resourceConnection->getConnection();
                $isSharedCatalogTableExist = $connection->isTableExists(Constants::SHARED_CATALOG_TABLE);
                
                if ($isSharedCatalogTableExist) {
                    // B2B Commerce - use original logic
                    $sharedCatalogData = $this->getAllSharedCatalog();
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
                                $this->getSharedCatalogFullSync($sharedCatalogId, 'cronRun');
                                $limitBatch = $this->configHelper->getFullSyncSharedCatalogLevelBatch();
                                $sharedCatalogSku = $this->getSharedCatalogSkus($sharedCatalogId);
                                $sharedCatalogCustomTableSkus = $this->getCustomTableSku($tableName);
                                $totalSharedCatalogSku = 0;
                                if (!empty($sharedCatalogSku)) {
                                    $totalSharedCatalogSku = count($sharedCatalogSku);
                                }
                                $totalCustomTableSku = 0;
                                if (!empty($sharedCatalogCustomTableSkus)) {
                                    $totalCustomTableSku = count($sharedCatalogCustomTableSkus);
                                }
                                if ($totalSharedCatalogSku == $totalCustomTableSku) {
                                    $totalRecord = $this->getTableRecords($tableName, Constants::PENDING);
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
                                                $recordArray = $this->getTableRecords(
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
                                                    $this->getSyncToCoveoSource($productDataArray, $uploadUri, $apiKey);
                                                    // Batch delete all synced records in one query
                                                    if (!empty($updateRecordIds)) {
                                                        $this->deleteSyncedRecords($tableName, $updateRecordIds);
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
    public function getStoreLevelDeltaSync()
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
                    $this->getDeltaSyncToCoveoSource($apiUrl, $apiKey, $organizationId, $sourceId, $tableName);
                    $this->disableProductToCoveo($apiUrl, $apiKey, $organizationId, $sourceId, $tableName);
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
    public function getSharedcatalogLevelDeltaSync()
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
                $connection = $this->resourceConnection->getConnection();
                $isSharedCatalogTableExist = $connection->isTableExists(Constants::SHARED_CATALOG_TABLE);
                
                if ($isSharedCatalogTableExist) {
                    // B2B Commerce - use original logic
                    $sharedCatalogData = $this->getAllSharedCatalog();
                    if (!empty($sharedCatalogData)) {
                        foreach ($sharedCatalogData as $sharedCatalog) {
                            $sharedCatalogId = $sharedCatalog[Constants::ENTITY_ID];
                            $apiKey = $sharedCatalog[Constants::COVEO_API_KEY];
                            $sourceId = $sharedCatalog[Constants::COVEO_SOURCE_ID];
                            $apiUrl = $this->configHelper->getCategoryApiUrl();
                            $organizationId = $this->configHelper->getOrganizationId();
                            $tableName = Constants::COVEO_RECORD_SHARED_CATALOG_TABLE . $sharedCatalogId;
                            if (!empty($apiKey) && !empty($sourceId)) {
                                $this->getDeltaSyncToCoveoSource($apiUrl, $apiKey, $organizationId, $sourceId, $tableName);
                                $this->disableProductToCoveo($apiUrl, $apiKey, $organizationId, $sourceId, $tableName);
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
