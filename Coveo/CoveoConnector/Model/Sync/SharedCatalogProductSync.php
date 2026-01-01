<?php
/**
 * Shared Catalog Product Sync - B2B Commerce Only
 *
 * @category: Magento
 * @package: Coveo/CoveoConnector
 * @copyright: Copyright © 2025 Magento, Inc. All rights reserved.
 * See COPYING.txt for license details.
 * @author: Perficient and Coveo
 * @keywords: Module Coveo_CoveoConnector
 */

namespace Coveo\CoveoConnector\Model\Sync;

use Coveo\CoveoConnector\Api\Constants;
use Coveo\CoveoConnector\Helper\Attribute\AttributeCacheHelper;
use Coveo\CoveoConnector\Helper\Category\CategoryCacheHelper;
use Coveo\CoveoConnector\Helper\Config\ConfigHelper;
use Coveo\CoveoConnector\Helper\Email\EmailHelper;
use Coveo\CoveoConnector\Helper\Product\ParentChildProcessor;
use Coveo\CoveoConnector\Helper\Product\ProductCollectionHelper;
use Coveo\CoveoConnector\Helper\Product\SharedCatalogProcessor;
use Coveo\CoveoConnector\Helper\Stock\StockHelper;
use Coveo\CoveoConnector\Helper\Sync\CoveoSyncUploader;
use Coveo\CoveoConnector\Helper\Sync\StreamProcessor;
use Coveo\CoveoConnector\Helper\Sync\SyncTableHelper;
use Coveo\CoveoConnector\Logger\Logger as CoveoLogger;
use Coveo\CoveoConnector\Model\CoveoStreamApi;
use Coveo\CoveoConnector\Model\SyncProgress;

/**
 * Shared catalog product sync operations.
 *
 * Handles full sync and delta sync for B2B Commerce shared catalogs.
 * Each shared catalog has its own Coveo API credentials.
 * This class is only used in B2B Commerce environments.
 *
 * Optimizations (matching StoreLevelProductSync):
 * - Batch processing with pagination
 * - Bulk SKU loading (avoids N+1 queries)
 * - Category preloading per batch
 * - Attribute caching
 * - Stock status preloading
 * - Progress tracking with stop request support
 * - Performance timing logs
 */
class SharedCatalogProductSync extends AbstractProductSync
{
    /**
     * @var SharedCatalogProcessor
     */
    protected $sharedCatalogProcessor;

    /**
     * @var ProductCollectionHelper
     */
    protected $productCollectionHelper;

    /**
     * @var ParentChildProcessor
     */
    protected $parentChildProcessor;

    /**
     * @var CategoryCacheHelper
     */
    protected $categoryCacheHelper;

    /**
     * @var AttributeCacheHelper
     */
    protected $attributeCacheHelper;

    /**
     * @var StockHelper
     */
    protected $stockHelper;

    /**
     * @param ConfigHelper $configHelper
     * @param CoveoLogger $coveoLogger
     * @param SyncProgress $syncProgress
     * @param EmailHelper $emailHelper
     * @param CoveoStreamApi $coveoStreamApi
     * @param SyncTableHelper $syncTableHelper
     * @param CoveoSyncUploader $coveoSyncUploader
     * @param StreamProcessor $streamProcessor
     * @param SharedCatalogProcessor $sharedCatalogProcessor
     * @param ProductCollectionHelper $productCollectionHelper
     * @param ParentChildProcessor $parentChildProcessor
     * @param CategoryCacheHelper $categoryCacheHelper
     * @param AttributeCacheHelper $attributeCacheHelper
     * @param StockHelper $stockHelper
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
        SharedCatalogProcessor $sharedCatalogProcessor,
        ProductCollectionHelper $productCollectionHelper,
        ParentChildProcessor $parentChildProcessor,
        CategoryCacheHelper $categoryCacheHelper,
        AttributeCacheHelper $attributeCacheHelper,
        StockHelper $stockHelper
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
        $this->sharedCatalogProcessor = $sharedCatalogProcessor;
        $this->productCollectionHelper = $productCollectionHelper;
        $this->parentChildProcessor = $parentChildProcessor;
        $this->categoryCacheHelper = $categoryCacheHelper;
        $this->attributeCacheHelper = $attributeCacheHelper;
        $this->stockHelper = $stockHelper;
    }

    /**
     * Check if shared catalog functionality is available.
     *
     * @return bool
     */
    public function isAvailable(): bool
    {
        return $this->sharedCatalogProcessor->isSharedCatalogAvailable();
    }

    /**
     * Shared Catalog Product Data Full Sync (Staging phase).
     *
     * Optimized implementation with:
     * - Batch processing with pagination
     * - Bulk SKU loading (avoids N+1 queries)
     * - Category preloading per batch
     * - Attribute caching
     * - Stock status preloading
     * - Progress tracking with stop request support
     *
     * @param int $sharedCatalogId
     * @param string|null $cronRun
     * @return bool|string Returns true on success, false on failure, or stop message if stopped
     */
    public function stageSharedCatalogFullSyncData(int $sharedCatalogId, $cronRun = null): bool|string
    {
        $lockAcquired = false;
        try {
            if (!$this->syncProgress->acquireFullSyncLock()) {
                $this->coveoLogger->info('Shared catalog full sync skipped: Could not acquire lock - another sync is running');
                return false;
            }
            $lockAcquired = true;
            
            // Clear any stale stop request from previous runs
            if (!$cronRun) {
                $this->syncProgress->clearStopRequest();
            }
            
            if (!$this->isModuleEnabled()) {
                $this->logConfigError('Please enable module from backend configuration.');
                return true;
            }
            
            $sharedCatalog = $this->sharedCatalogProcessor->getSharedCatalog($sharedCatalogId);
            $sharedCatalogProductData = $sharedCatalog[Constants::SHAREDCATALOGDATA];
            $getCredential = $sharedCatalog[Constants::CREDENTIAL];
            $tableName = Constants::COVEO_RECORD_SHARED_CATALOG_TABLE . $sharedCatalogId;
            
            if (empty($sharedCatalogProductData)) {
                return true;
            }
            
            $coveoSourceId = $getCredential[Constants::COVEO_SOURCE_ID];
            $apiKey = $getCredential[Constants::COVEO_API_KEY];
            $sourceId = $getCredential[Constants::COVEO_SOURCE_ID];
            $apiUrl = $this->configHelper->getCategoryApiUrl();
            $organizationId = $this->configHelper->getOrganizationId();
            $sharedCatalogName = $getCredential[Constants::NAME] ?? "Shared Catalog {$sharedCatalogId}";
            
            if (!$this->hasValidCredentials($apiKey, $coveoSourceId)) {
                $this->logConfigError('Please add credential to Coveo fields for Shared Catalog : ' . $sharedCatalogName);
                return true;
            }
            
            // Get batch size from configuration (default 500)
            $batchSize = $this->configHelper->getFullSyncSharedCatalogLevelBatch();
            if (empty($batchSize) || $batchSize <= 0) {
                $batchSize = 500;
            }
            
            $totalSkus = count($sharedCatalogProductData);
            $totalPages = (int) ceil($totalSkus / $batchSize);
            
            $this->coveoLogger->info("Starting shared catalog full sync for '{$sharedCatalogName}': {$totalSkus} SKUs, batch size: {$batchSize}");
            
            // Open stream for batch processing
            $openStream = $this->coveoStreamApi->getOpenStream(
                $apiUrl, $apiKey, $organizationId, $sourceId
            );
            
            if ($openStream === null) {
                $this->coveoLogger->error("Failed to open stream for shared catalog '{$sharedCatalogName}'");
                return false;
            }
            
            $openStreamArray = json_decode($openStream);
            if (
                !is_object($openStreamArray)
                || !isset($openStreamArray->streamId)
                || !isset($openStreamArray->uploadUri)
            ) {
                $this->coveoLogger->error(
                    "Failed to decode open stream response or missing required properties for shared catalog '{$sharedCatalogName}'"
                );
                return false;
            }
            
            // Pre-load attribute options once for shared catalog
            $this->attributeCacheHelper->preloadAttributeOptions();
            
            // Initialize progress tracking
            if (!$cronRun) {
                $this->syncProgress->startSync($totalPages, $totalSkus, "shared_catalog_{$sharedCatalogId}", $sharedCatalogName);
                $this->coveoLogger->info("Progress tracking started for shared catalog - View in admin: Coveo > Sync Monitor");
            }
            
            // Split SKUs into batches and process
            $skuBatches = array_chunk($sharedCatalogProductData, $batchSize);
            
            for ($page = 1; $page <= $totalPages; $page++) {
                $result = $this->processSharedCatalogBatch(
                    $page,
                    $totalPages,
                    $skuBatches[$page - 1],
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
            
            $this->coveoLogger->info("Full sync completed for shared catalog '{$sharedCatalogName}': {$totalSkus} SKUs processed in {$totalPages} batches");
            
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
     * Process a single batch of SKUs for shared catalog sync.
     *
     * @param int $page Current page number
     * @param int $totalPages Total number of pages
     * @param array $skuBatch Array of SKUs to process in this batch
     * @param string $tableName Sync table name
     * @param \stdClass $openStreamArray Stream connection data
     * @param string $apiUrl Coveo API URL
     * @param string $apiKey Coveo API key
     * @param string $organizationId Coveo organization ID
     * @param string $sourceId Coveo source ID
     * @param string|null $cronRun Whether running from cron
     * @return string|null Returns 'stopped' if sync was stopped, null otherwise
     */
    protected function processSharedCatalogBatch(
        int $page,
        int $totalPages,
        array $skuBatch,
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
            $this->coveoLogger->info("Shared catalog sync stopped by user request at batch {$page}/{$totalPages}");
            $this->syncProgress->stopSync();
            return 'stopped';
        }
        
        $batchTimings = [];
        $batchStart = microtime(true);
        $batchSkuCount = count($skuBatch);
        
        $this->coveoLogger->info("Processing shared catalog batch {$page}/{$totalPages} ({$batchSkuCount} SKUs)");
        
        // OPTIMIZATION: Bulk load products by SKU array instead of N+1 queries
        $sectionStart = microtime(true);
        $productCollection = $this->productCollectionHelper->getProductsBySkuArray($skuBatch);
        $batchTimings['bulk_load_products'] = round((microtime(true) - $sectionStart) * 1000);
        
        if ($productCollection === null || $productCollection->getSize() === 0) {
            $this->coveoLogger->info("No products found for batch {$page}/{$totalPages}");
            if (!$cronRun) {
                // Mark the batch as successfully processed, but with zero matching products
                $this->syncProgress->updateBatch($page, true, 0, $batchSkuCount);
            }
            return null;
        }
        
        // OPTIMIZATION: Pre-load categories for this batch in bulk
        $sectionStart = microtime(true);
        $this->categoryCacheHelper->preloadCategoriesForProducts($productCollection);
        $batchTimings['preload_categories'] = round((microtime(true) - $sectionStart) * 1000);
        
        // OPTIMIZATION: Pre-load stock status for all products in batch
        $sectionStart = microtime(true);
        $batchProductIds = [];
        foreach ($productCollection as $product) {
            $batchProductIds[] = $product->getEntityId();
        }
        $this->stockHelper->preloadStockStatus($batchProductIds);
        $batchTimings['preload_stock'] = round((microtime(true) - $sectionStart) * 1000);
        
        // Process parent/child data
        $sectionStart = microtime(true);
        try {
            $productCollectionArray = $this->parentChildProcessor->getParentChildData($productCollection);
        } catch (\Exception $e) {
            $this->coveoLogger->error("Error processing batch {$page}: " . $e->getMessage() . " - skipping to next batch");
            if (!$cronRun) {
                $this->syncProgress->updateBatch($page, false, 0, $batchSkuCount);
            }
            $this->clearBatchCaches($productCollection);
            return null;
        }
        $batchTimings['get_parent_child'] = round((microtime(true) - $sectionStart) * 1000);
        
        if (!$productCollectionArray || !isset($productCollectionArray[Constants::UNSET_CHILD_ARRAY])) {
            $this->coveoLogger->error("Failed to get parent/child data for batch {$page} - marking as failed");
            if (!$cronRun) {
                $this->syncProgress->updateBatch($page, false, 0, $batchSkuCount);
            }
            $this->clearBatchCaches($productCollection);
            return null;
        }
        
        // Build merged product data
        $sectionStart = microtime(true);
        $parentProductArray = $productCollectionArray[Constants::PARENT_PRODUCT_ARRAY] ?? [];
        $childProductArray = $productCollectionArray[Constants::CHILD_PRODUCT_ARRAY] ?? [];
        $unsetChildArray = $productCollectionArray[Constants::UNSET_CHILD_ARRAY] ?? [];
        
        // Apply child product transformations
        if (!empty($childProductArray)) {
            foreach ($childProductArray as $key => $_) {
                $keyArray = explode('_', $key);
                $parentKey = $keyArray[0] ?? null;
                if ($parentKey !== null && array_key_exists($parentKey, $parentProductArray)) {
                    $childProductArray[$key] = $parentProductArray[$parentKey];
                    $childProductArray[$key][Constants::OBJECTTYPE] = Constants::VARIANT;
                    // Empty string is valid fallback for orphan children without parent ID in key format
                    $parentId = (count($keyArray) > 1) ? $keyArray[1] : '';
                    $childProductArray[$key][Constants::EC_PARENT_ID] = $parentId;
                    $childProductArray[$key][Constants::EC_VARIANT_ID] = ($childProductArray[$key][Constants::EC_SKUS] ?? '') . '_' . $parentId;
                }
            }
        }
        
        // Remove products that are children from parent array
        foreach ($unsetChildArray as $child) {
            unset($parentProductArray[$child]);
        }
        
        $productDataArray = $this->parentChildProcessor->getMergeParentChildData($parentProductArray, $childProductArray, $tableName);
        $batchTimings['merge_parent_child'] = round((microtime(true) - $sectionStart) * 1000);
        
        // Upload to Coveo stream (only in manual/non-cron mode - cron uses staging tables)
        if (!$cronRun && count($productDataArray) > 0) {
            $sectionStart = microtime(true);
            
            // Get upload URI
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
                $this->coveoLogger->info("[PERF] Shared Catalog Batch {$page}/{$totalPages}: {$totalBatchTime}ms total - {$timingDetails}");
                
                $this->coveoLogger->info("Shared catalog batch {$page}/{$totalPages} synced successfully");
                try {
                    $failedProductsInBatch = $productCollectionArray['failed_product_count'] ?? 0;
                    $this->syncProgress->updateBatch($page, true, $retryCount, $failedProductsInBatch);
                } catch (\Exception $e) {
                    $this->coveoLogger->error("Failed to update progress for batch {$page}: " . $e->getMessage());
                }
            } else {
                try {
                    $this->syncProgress->updateBatch($page, false, $retryCount, $batchSkuCount);
                } catch (\Exception $e) {
                    $this->coveoLogger->error("Failed to update progress for batch {$page}: " . $e->getMessage());
                }
            }
        }
        
        $this->clearBatchCaches($productCollection);
        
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
        
        $this->categoryCacheHelper->clearCategoryCache();
        $this->stockHelper->clearStockCache();
        
        if (function_exists('gc_collect_cycles')) {
            gc_collect_cycles();
        }
    }

    /**
     * Shared Catalog Level Full Sync (Execution phase).
     *
     * @return bool
     */
    public function runSharedCatalogFullSync(): bool
    {
        try {
            if (!$this->isModuleEnabled()) {
                $this->logConfigError('Please enable module from backend configuration.');
                $this->emailHelper->sendEmail(__('Please enable module from backend configuration.'), Constants::ERROR, null);
                return true;
            }
            
            if (!$this->isAvailable()) {
                $this->coveoLogger->info(__('Community Edition detected - SharedCatalog functionality not available, skipping SharedCatalog sync'));
                return true;
            }
            
            $sharedCatalogData = $this->sharedCatalogProcessor->getAllSharedCatalog();
            if (empty($sharedCatalogData)) {
                return true;
            }
            
            foreach ($sharedCatalogData as $sharedCatalog) {
                $this->processSharedCatalogFullSync($sharedCatalog);
            }
            
            return true;
        } catch (\Exception $e) {
            $this->handleException($e);
            return false;
        }
    }

    /**
     * Process full sync for a single shared catalog.
     *
     * @param array $sharedCatalog
     * @return void
     */
    protected function processSharedCatalogFullSync(array $sharedCatalog): void
    {
        $sharedCatalogId = $sharedCatalog[Constants::ENTITY_ID];
        $sharedCatalogName = $sharedCatalog[Constants::NAME];
        $apiKey = $sharedCatalog[Constants::COVEO_API_KEY];
        $sourceId = $sharedCatalog[Constants::COVEO_SOURCE_ID];
        $apiUrl = $this->configHelper->getCategoryApiUrl();
        $organizationId = $this->configHelper->getOrganizationId();
        $tableName = Constants::COVEO_RECORD_SHARED_CATALOG_TABLE . $sharedCatalogId;
        
        if (!$this->hasValidCredentials($apiKey, $sourceId)) {
            return;
        }
        
        $this->stageSharedCatalogFullSyncData($sharedCatalogId, 'cronRun');
        
        $limitBatch = $this->configHelper->getFullSyncSharedCatalogLevelBatch();
        if (empty($limitBatch)) {
            $limitBatch = 500;
        }
        
        $sharedCatalogSku = $this->sharedCatalogProcessor->getSharedCatalogSkus($sharedCatalogId);
        $sharedCatalogCustomTableSkus = $this->syncTableHelper->getCustomTableSku($tableName);
        $totalSharedCatalogSku = !empty($sharedCatalogSku) ? count($sharedCatalogSku) : 0;
        $totalCustomTableSku = !empty($sharedCatalogCustomTableSkus) ? count($sharedCatalogCustomTableSkus) : 0;
        
        if ($totalSharedCatalogSku != $totalCustomTableSku) {
            $this->coveoLogger->info(__('Custom table record not match with Adobe Commerce store sku : ') . $sharedCatalogName);
            return;
        }
        
        $streamResult = $this->streamProcessor->processPendingRecordsViaStream(
            $apiUrl,
            $apiKey,
            $organizationId,
            $sourceId,
            $tableName,
            (int) $limitBatch
        );
        
        if (!$streamResult) {
            $this->coveoLogger->warning(sprintf(
                'Stream processing failed for shared catalog: %s',
                $sharedCatalogName
            ));
        }
    }

    /**
     * Shared Catalog Level Delta Sync.
     *
     * @return bool
     */
    public function runSharedCatalogDeltaSync(): bool
    {
        if ($this->syncProgress->isFullSyncRunning()) {
            $this->coveoLogger->info('Shared catalog level delta sync skipped: Full sync is currently running');
            return true;
        }
        
        $lockAcquired = false;
        try {
            if (!$this->syncProgress->acquireDeltaSyncLock()) {
                $this->coveoLogger->info('Shared catalog level delta sync skipped: Another sync operation is currently running');
                return true;
            }
            $lockAcquired = true;
            
            if (!$this->isModuleEnabled()) {
                $this->logConfigError('Please enable module from backend configuration.');
                return true;
            }
            
            if (!$this->isAvailable()) {
                $this->coveoLogger->info(__('Community Edition detected - SharedCatalog functionality not available, skipping SharedCatalog delta sync'));
                return true;
            }
            
            $sharedCatalogData = $this->sharedCatalogProcessor->getAllSharedCatalog();
            if (empty($sharedCatalogData)) {
                return true;
            }
            
            foreach ($sharedCatalogData as $sharedCatalog) {
                $this->processSharedCatalogDeltaSync($sharedCatalog);
            }
            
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
     * Process delta sync for a single shared catalog.
     *
     * @param array $sharedCatalog
     * @return void
     */
    protected function processSharedCatalogDeltaSync(array $sharedCatalog): void
    {
        $sharedCatalogId = $sharedCatalog[Constants::ENTITY_ID];
        $apiKey = $sharedCatalog[Constants::COVEO_API_KEY];
        $sourceId = $sharedCatalog[Constants::COVEO_SOURCE_ID];
        $apiUrl = $this->configHelper->getCategoryApiUrl();
        $organizationId = $this->configHelper->getOrganizationId();
        $tableName = Constants::COVEO_RECORD_SHARED_CATALOG_TABLE . $sharedCatalogId;
        
        if (!$this->hasValidCredentials($apiKey, $sourceId)) {
            $this->logConfigError('Please add credential to Coveo fields for Shared Catalog : ' . $sharedCatalog[Constants::NAME]);
            return;
        }
        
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
    }
}
