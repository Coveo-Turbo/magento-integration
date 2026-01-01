<?php
/**
 * Store Level Product Sync - Community Edition Compatible
 *
 * @category: Magento
 * @package: Coveo/CoveoConnector
 * @copyright: Copyright © 2025 Magento, Inc. All rights reserved.
 * See COPYING.txt for license details.
 * @author: Perficient and Coveo
 * @keywords: Module Coveo_CoveoConnector
 */

namespace Coveo\CoveoConnector\Model\Sync;

use Magento\Store\Api\StoreRepositoryInterface;
use Coveo\CoveoConnector\Api\Constants;
use Coveo\CoveoConnector\Helper\Attribute\AttributeCacheHelper;
use Coveo\CoveoConnector\Helper\Category\CategoryCacheHelper;
use Coveo\CoveoConnector\Helper\Config\ConfigHelper;
use Coveo\CoveoConnector\Helper\Dictionary\DictionaryFieldHelper;
use Coveo\CoveoConnector\Helper\Email\EmailHelper;
use Coveo\CoveoConnector\Helper\Product\ParentChildProcessor;
use Coveo\CoveoConnector\Helper\Product\ProductCollectionHelper;
use Coveo\CoveoConnector\Helper\Stock\StockHelper;
use Coveo\CoveoConnector\Helper\Sync\CoveoSyncUploader;
use Coveo\CoveoConnector\Helper\Sync\StreamProcessor;
use Coveo\CoveoConnector\Helper\Sync\SyncTableHelper;
use Coveo\CoveoConnector\Logger\Logger as CoveoLogger;
use Coveo\CoveoConnector\Model\CoveoStreamApi;
use Coveo\CoveoConnector\Model\SyncProgress;

/**
 * Store-level product sync operations.
 *
 * Handles full sync and delta sync for the primary store using dictionary fields.
 * Compatible with both Community Edition and B2B Commerce.
 */
class StoreLevelProductSync extends AbstractProductSync
{
    /**
     * @var StoreRepositoryInterface
     */
    protected $storeRepository;

    /**
     * @var ProductCollectionHelper
     */
    protected $productCollectionHelper;

    /**
     * @var ParentChildProcessor
     */
    protected $parentChildProcessor;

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
     * @param ConfigHelper $configHelper
     * @param CoveoLogger $coveoLogger
     * @param SyncProgress $syncProgress
     * @param EmailHelper $emailHelper
     * @param CoveoStreamApi $coveoStreamApi
     * @param SyncTableHelper $syncTableHelper
     * @param CoveoSyncUploader $coveoSyncUploader
     * @param StreamProcessor $streamProcessor
     * @param StoreRepositoryInterface $storeRepository
     * @param ProductCollectionHelper $productCollectionHelper
     * @param ParentChildProcessor $parentChildProcessor
     * @param DictionaryFieldHelper $dictionaryFieldHelper
     * @param CategoryCacheHelper $categoryCacheHelper
     * @param StockHelper $stockHelper
     * @param AttributeCacheHelper $attributeCacheHelper
     */
    public function __construct(
        ConfigHelper $configHelper,
        CoveoLogger $coveoLogger,
        SyncProgress $syncProgress,
        EmailHelper $emailHelper,
        CoveoStreamApi $coveoStreamApi,
        SyncTableHelper $syncTableHelper,
        CoveoSyncUploader $coveoSyncUploader,
        StreamProcessor $streamProcessor,
        StoreRepositoryInterface $storeRepository,
        ProductCollectionHelper $productCollectionHelper,
        ParentChildProcessor $parentChildProcessor,
        DictionaryFieldHelper $dictionaryFieldHelper,
        CategoryCacheHelper $categoryCacheHelper,
        StockHelper $stockHelper,
        AttributeCacheHelper $attributeCacheHelper
    ) {
        parent::__construct(
            $configHelper,
            $coveoLogger,
            $syncProgress,
            $emailHelper,
            $coveoStreamApi,
            $syncTableHelper,
            $coveoSyncUploader,
            $streamProcessor
        );
        $this->storeRepository = $storeRepository;
        $this->productCollectionHelper = $productCollectionHelper;
        $this->parentChildProcessor = $parentChildProcessor;
        $this->dictionaryFieldHelper = $dictionaryFieldHelper;
        $this->categoryCacheHelper = $categoryCacheHelper;
        $this->stockHelper = $stockHelper;
        $this->attributeCacheHelper = $attributeCacheHelper;
    }

    /**
     * Store Product Data Full Sync (Staging phase).
     *
     * @param string|null $cronRun
     * @param bool $skipLock Skip lock acquisition (used when called from a method that already holds the lock)
     * @return bool|string
     */
    public function stageFullSyncData($cronRun = null, $skipLock = false): bool|string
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
                $this->syncProgress->clearStopRequest();
            }
            
            $debugMode = $this->configHelper->getDebugMode();
            
            if (!$this->isModuleEnabled()) {
                $this->logConfigError('Please enable module from backend configuration');
                return true;
            }
            
            // Purge delta sync table at the START of full sync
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
            if (!$dataIndex) {
                $this->logConfigError('Please enable product data index from backend configuration.');
                return true;
            }
            
            $apiKey = $this->configHelper->getApiKey();
            $apiUrl = $this->configHelper->getCategoryApiUrl($store->getId());
            $sourceId = $this->configHelper->getSourceId();
            $organizationId = $this->configHelper->getOrganizationId($store->getId());
            
            if (!$this->hasValidCredentials($apiKey, $sourceId)) {
                $this->logConfigError('Please add credential to Coveo fields for Store : ' . $store->getCode());
                return true;
            }
            
            // Get batch size from configuration (default 500)
            $batchSize = $this->configHelper->getFullSyncStoreLevelBatch($store->getId());
            if (empty($batchSize) || $batchSize <= 0) {
                $batchSize = 500;
            }
            
            // Get total count first WITHOUT loading all products
            $productCollection = $this->productCollectionHelper->getProducts($store->getId());
            $totalProducts = $productCollection->getSize();
            
            if ($totalProducts <= 0) {
                if ($debugMode == 1) {
                    $this->coveoLogger->info(__('We can\'t find products.'));
                }
                return true;
            }
            
            $this->coveoLogger->info("Starting full sync for store {$store->getCode()}: {$totalProducts} products, batch size: {$batchSize}");
            
            // Calculate number of pages
            $totalPages = ceil($totalProducts / $batchSize);
            
            // Open stream for batch processing
            $openStream = $this->coveoStreamApi->getOpenStream(
                $apiUrl, $apiKey, $organizationId, $sourceId
            );
            
            if ($openStream === null) {
                $this->coveoLogger->error("Failed to open stream for store {$store->getCode()}");
                return false;
            }
            
            $openStreamArray = json_decode($openStream);
            if (
                !is_object($openStreamArray)
                || !isset($openStreamArray->streamId)
                || !isset($openStreamArray->uploadUri)
            ) {
                $this->coveoLogger->error(
                    "Failed to decode open stream response or missing required properties for store {$store->getCode()}"
                );
                return false;
            }
            
            // Pre-load attribute options once per store
            $this->attributeCacheHelper->preloadAttributeOptions($store->getId());
            
            // Initialize progress tracking
            if (!$cronRun) {
                $this->syncProgress->startSync($totalPages, $totalProducts, $store->getCode(), $store->getName());
                $this->coveoLogger->info("Progress tracking started - View in admin: Coveo > Sync Monitor");
            }
            
            // Process products in batches
            for ($page = 1; $page <= $totalPages; $page++) {
                $result = $this->processBatch(
                    $page,
                    $totalPages,
                    $totalProducts,
                    $batchSize,
                    $store,
                    $tableName,
                    $openStreamArray,
                    $apiUrl,
                    $apiKey,
                    $organizationId,
                    $sourceId,
                    $cronRun
                );
                
                if ($result === 'stopped') {
                    // Ensure the Coveo stream is closed even when sync is stopped early
                    $this->coveoStreamApi->getCloseStream(
                        $apiUrl,
                        $apiKey,
                        $organizationId,
                        $sourceId,
                        $openStreamArray->streamId
                    );
                    return "Sync stopped by user after completing batch " . ($page - 1) . " of {$totalPages}";
                }
            }
            
            // Close the stream after all batches
            $this->coveoStreamApi->getCloseStream(
                $apiUrl, $apiKey, $organizationId, $sourceId, $openStreamArray->streamId
            );
            
            // Mark sync as completed (only in manual mode - cron mode has a second phase)
            if (!$cronRun) {
                $this->syncProgress->completeSync(true);
            }
            
            $this->coveoLogger->info("Full sync completed for store {$store->getCode()}: {$totalProducts} products processed in {$totalPages} batches");
            
            return true;
        } catch (\Exception $e) {
            $this->handleException($e);
            return false;
        } finally {
            // Always clear attribute cache to prevent memory leaks
            try {
                $this->attributeCacheHelper->clearAttributeCache();
            } catch (\Exception $cacheException) {
                $this->coveoLogger->error('Failed to clear attribute cache: ' . $cacheException->getMessage());
            }
            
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
     * Process a single batch of products.
     *
     * @param int $page
     * @param int $totalPages
     * @param int $totalProducts
     * @param int $batchSize
     * @param \Magento\Store\Api\Data\StoreInterface $store
     * @param string $tableName
     * @param \stdClass $openStreamArray
     * @param string $apiUrl
     * @param string $apiKey
     * @param string $organizationId
     * @param string $sourceId
     * @param string|null $cronRun
     * @return string|null Returns 'stopped' if sync was stopped, null otherwise
     */
    protected function processBatch(
        int $page,
        int $totalPages,
        int $totalProducts,
        int $batchSize,
        $store,
        string $tableName,
        \stdClass $openStreamArray,
        string $apiUrl,
        string $apiKey,
        string $organizationId,
        string $sourceId,
        $cronRun
    ): ?string {
        // Check if sync should stop
        if (!$cronRun && $this->syncProgress->shouldStop()) {
            $this->coveoLogger->info("Sync stopped by user request at batch {$page}/{$totalPages}");
            $this->syncProgress->stopSync();
            return 'stopped';
        }
        
        // Create fresh collection for each batch to avoid memory issues
        $batchCollection = $this->productCollectionHelper->getProducts($store->getId());
        $batchCollection->setPageSize($batchSize);
        $batchCollection->setCurPage($page);
        $batchCollection->clear();
        
        $processedCount = ($page - 1) * $batchSize;
        $this->coveoLogger->info("Processing batch {$page}/{$totalPages} (products {$processedCount}-" . min($processedCount + $batchSize, $totalProducts) . ")");
        
        try {
            $batchCount = $batchCollection->count();
        } catch (\Exception $e) {
            $this->coveoLogger->error("Error loading batch {$page}: " . $e->getMessage() . " - skipping to next batch");
            if (!$cronRun) {
                $productsInBatch = min($batchSize, $totalProducts - (($page - 1) * $batchSize));
                $this->syncProgress->updateBatch($page, false, 0, $productsInBatch);
            }
            return null;
        }
        
        if ($batchCount <= 0) {
            return null;
        }
        
        $batchTimings = [];
        $batchStart = microtime(true);
        
        // Pre-load dictionary field values for the batch
        $batchProductIds = [];
        foreach ($batchCollection as $product) {
            $batchProductIds[] = $product->getEntityId();
        }
        $this->dictionaryFieldHelper->preloadDictionaryValues($batchProductIds, $store->getId());
        $batchTimings['preload_dictionary'] = round((microtime(true) - $batchStart) * 1000);
        $sectionStart = microtime(true);
        
        // Pre-load all categories for this batch in bulk
        $this->categoryCacheHelper->preloadCategoriesForProducts($batchCollection, $store->getId());
        $batchTimings['preload_categories'] = round((microtime(true) - $sectionStart) * 1000);
        $sectionStart = microtime(true);
        
        // Pre-load stock status for all products in batch
        $this->stockHelper->preloadStockStatus($batchProductIds);
        $batchTimings['preload_stock'] = round((microtime(true) - $sectionStart) * 1000);
        $sectionStart = microtime(true);
        
        try {
            $productCollectionArray = $this->parentChildProcessor->getParentChildData($batchCollection, $store->getId());
        } catch (\Exception $e) {
            $this->coveoLogger->error("Error processing batch {$page}: " . $e->getMessage() . " - skipping to next batch");
            if (!$cronRun) {
                $productsInBatch = min($batchSize, $totalProducts - (($page - 1) * $batchSize));
                $this->syncProgress->updateBatch($page, false, 0, $productsInBatch);
            }
            $this->clearBatchCaches($batchCollection);
            return null;
        }
        $batchTimings['get_parent_child'] = round((microtime(true) - $sectionStart) * 1000);
        $sectionStart = microtime(true);
        
        if (!$productCollectionArray || !isset($productCollectionArray[Constants::UNSET_CHILD_ARRAY])) {
            $this->coveoLogger->error("Failed to get parent/child data for batch {$page} - marking as failed");
            if (!$cronRun) {
                $productsInBatch = min($batchSize, $totalProducts - (($page - 1) * $batchSize));
                $this->syncProgress->updateBatch($page, false, 0, $productsInBatch);
            }
            $this->clearBatchCaches($batchCollection);
            return null;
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
        
        if (!$cronRun && count($productDataArray) > 0) {
            // Get upload URI with retry logic
            $uploadResult = $this->streamProcessor->getUploadUriWithRetry(
                $page,
                $totalPages,
                $openStreamArray,
                $apiUrl,
                $apiKey,
                $organizationId,
                $sourceId,
                $this->syncProgress
            );
            $uploadUri = $uploadResult['uploadUri'];
            $retryCount = $uploadResult['retryCount'];
            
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
                try {
                    $this->syncProgress->updateBatch($page, true, $retryCount, $failedProductsInBatch);
                } catch (\Exception $e) {
                    $this->coveoLogger->error("Failed to update progress for batch {$page}: " . $e->getMessage());
                }
            } else {
                try {
                    $productsInBatch = min($batchSize, $totalProducts - (($page - 1) * $batchSize));
                    $this->syncProgress->updateBatch($page, false, $retryCount, $productsInBatch);
                } catch (\Exception $e) {
                    $this->coveoLogger->error("Failed to update progress for batch {$page}: " . $e->getMessage());
                }
            }
        }
        
        $this->clearBatchCaches($batchCollection);
        
        return null;
    }

    /**
     * Clear caches after processing a batch.
     *
     * @param \Magento\Catalog\Model\ResourceModel\Product\Collection|null $batchCollection
     * @return void
     */
    protected function clearBatchCaches(?\Magento\Catalog\Model\ResourceModel\Product\Collection $batchCollection): void
    {
        if ($batchCollection !== null) {
            $batchCollection->clear();
        }
        unset($batchCollection);
        
        $this->dictionaryFieldHelper->clearDictionaryCache();
        $this->categoryCacheHelper->clearCategoryCache();
        $this->stockHelper->clearStockCache();
        
        if (function_exists('gc_collect_cycles')) {
            gc_collect_cycles();
        }
    }

    /**
     * Store Level Full Sync (Execution phase).
     *
     * @return bool
     */
    public function runStoreLevelFullSync(): bool
    {
        $lockAcquired = false;
        try {
            if (!$this->syncProgress->acquireFullSyncLock()) {
                $this->coveoLogger->info('Store level full sync skipped: Could not acquire lock - another sync is running');
                return false;
            }
            $lockAcquired = true;
            
            if (!$this->isModuleEnabled()) {
                $this->logConfigError('Please enable module from backend configuration.');
                return true;
            }
            
            $this->stageFullSyncData('cronRun', true);
            
            $apiConfig = $this->getApiConfig();
            $tableName = Constants::COVEO_RECORD_TABLE;
            
            if (!$this->hasValidCredentials($apiConfig['apiKey'], $apiConfig['sourceId'])) {
                $this->logConfigError('Please add credential to Coveo fields');
                return true;
            }
            
            $limitBatch = $this->configHelper->getFullSyncStoreLevelBatch();
            if (empty($limitBatch)) {
                $limitBatch = 500;
            }
            
            $streamResult = $this->streamProcessor->processPendingRecordsViaStream(
                $apiConfig['apiUrl'],
                $apiConfig['apiKey'],
                $apiConfig['organizationId'],
                $apiConfig['sourceId'],
                $tableName,
                (int) $limitBatch
            );
            
            if (!$streamResult) {
                $this->coveoLogger->error('Stream processing failed for store-level full sync.');
                return false;
            }
            
            return true;
        } catch (\Exception $e) {
            $this->handleException($e);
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
     * Store Level Delta Sync.
     *
     * @return bool
     */
    public function runStoreLevelDeltaSync(): bool
    {
        if ($this->syncProgress->isFullSyncRunning()) {
            $this->coveoLogger->info('Store level delta sync skipped: Full sync is currently running');
            return true;
        }
        
        $lockAcquired = false;
        try {
            if (!$this->syncProgress->acquireDeltaSyncLock()) {
                $this->coveoLogger->info('Store level delta sync skipped: Another sync operation is currently running');
                return true;
            }
            $lockAcquired = true;
            
            if (!$this->isModuleEnabled()) {
                $this->logConfigError('Please enable module from backend configuration.');
                return true;
            }
            
            $apiConfig = $this->getApiConfig();
            $tableName = Constants::COVEO_RECORD_TABLE;
            
            if (!$this->hasValidCredentials($apiConfig['apiKey'], $apiConfig['sourceId'])) {
                $this->logConfigError('Please add credential to Coveo fields');
                return true;
            }
            
            $this->coveoSyncUploader->deltaSyncToFileContainer(
                $apiConfig['apiUrl'],
                $apiConfig['apiKey'],
                $apiConfig['organizationId'],
                $apiConfig['sourceId'],
                $tableName,
                $this->syncProgress
            );
            $this->coveoSyncUploader->deleteProductsViaFileContainer(
                $apiConfig['apiUrl'],
                $apiConfig['apiKey'],
                $apiConfig['organizationId'],
                $apiConfig['sourceId'],
                $tableName
            );
            
            return true;
        } catch (\Exception $e) {
            $this->handleException($e);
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
     * Delta Sync to Coveo (Community Edition Compatible).
     *
     * @param string $sync 'U' for updates, 'D' for deletes
     * @return void
     */
    public function runDeltaSync(string $sync): void
    {
        try {
            $debugMode = $this->configHelper->getDebugMode();
            
            $apiConfig = $this->getApiConfig();
            $tableName = Constants::COVEO_RECORD_TABLE;
            
            $this->syncTableHelper->ensureSyncTableExists($tableName);
            
            if ($debugMode == 1) {
                $this->coveoLogger->info("Delta sync checking table: {$tableName}, apiKey: " . (!empty($apiConfig['apiKey']) ? 'SET' : 'EMPTY') . ", sourceId: " . (!empty($apiConfig['sourceId']) ? 'SET' : 'EMPTY'));
            }
            
            if (!$this->hasValidCredentials($apiConfig['apiKey'], $apiConfig['sourceId'])) {
                $this->coveoLogger->warning("Delta sync skipped - missing API key or Source ID");
                return;
            }
            
            if ($sync == 'U') {
                if ($debugMode == 1) {
                    $this->coveoLogger->info("Calling deltaSyncToFileContainer for table: {$tableName}");
                }
                $this->coveoSyncUploader->deltaSyncToFileContainer(
                    $apiConfig['apiUrl'],
                    $apiConfig['apiKey'],
                    $apiConfig['organizationId'],
                    $apiConfig['sourceId'],
                    $tableName,
                    $this->syncProgress
                );
            }
            if ($sync == 'D') {
                if ($debugMode == 1) {
                    $this->coveoLogger->info("Calling deleteProductsViaFileContainer for table: {$tableName}");
                }
                $this->coveoSyncUploader->deleteProductsViaFileContainer(
                    $apiConfig['apiUrl'],
                    $apiConfig['apiKey'],
                    $apiConfig['organizationId'],
                    $apiConfig['sourceId'],
                    $tableName
                );
            }
        } catch (\Exception $e) {
            $this->handleException($e);
        }
    }
}
