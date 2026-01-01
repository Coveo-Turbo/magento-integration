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
use Coveo\CoveoConnector\Helper\Config\ConfigHelper;
use Coveo\CoveoConnector\Helper\Email\EmailHelper;
use Coveo\CoveoConnector\Helper\Product\ParentChildProcessor;
use Coveo\CoveoConnector\Helper\Product\ProductCollectionHelper;
use Coveo\CoveoConnector\Helper\Product\SharedCatalogProcessor;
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
        ParentChildProcessor $parentChildProcessor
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
     * @todo PERFORMANCE: This method could benefit from bulk category loading optimization
     *       similar to stageFullSyncData(). Currently processes products one by one via getProductsBySku()
     *       which causes N+1 queries. If shared catalog sync becomes a performance concern,
     *       refactor to batch load products and use preloadCategoriesForProducts().
     *
     * @param int $sharedCatalogId
     * @param string|null $cronRun
     * @return bool
     */
    public function stageSharedCatalogFullSyncData(int $sharedCatalogId, $cronRun = null): bool
    {
        $lockAcquired = false;
        try {
            if (!$this->syncProgress->acquireFullSyncLock()) {
                $this->coveoLogger->info('Shared catalog full sync skipped: Could not acquire lock - another sync is running');
                return false;
            }
            $lockAcquired = true;
            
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
            
            $parentProductArray = [];
            $childProductArray = [];
            $unsetChildArray = [];
            $coveoSourceId = $getCredential[Constants::COVEO_SOURCE_ID];
            $apiKey = $getCredential[Constants::COVEO_API_KEY];
            $sourceId = $getCredential[Constants::COVEO_SOURCE_ID];
            $apiUrl = $this->configHelper->getCategoryApiUrl();
            $organizationId = $this->configHelper->getOrganizationId();
            
            if (!$this->hasValidCredentials($apiKey, $coveoSourceId)) {
                $this->logConfigError('Please add credential to Coveo fields for Shared Catalog : ' . $getCredential[Constants::NAME]);
                return true;
            }
            
            foreach ($sharedCatalogProductData as $productSku) {
                $productCollection = $this->productCollectionHelper->getProductsBySku($productSku);
                $productCollectionArray = $this->parentChildProcessor->getParentChildData($productCollection);
                foreach ($productCollectionArray as $key => $productdata) {
                    if ($key == Constants::PARENT_PRODUCT_ARRAY) {
                        foreach ($productdata as $productKey => $product) {
                            if (count($product) > 2) {
                                $parentProductArray[Constants::PARENT_PRODUCT_ARRAY][$productKey] = $product;
                            }
                        }
                    }
                    if ($key == Constants::CHILD_PRODUCT_ARRAY) {
                        foreach ($productdata as $productKey => $product) {
                            $childProductArray[Constants::CHILD_PRODUCT_ARRAY][$productKey] = $product;
                        }
                    }
                    if ($key == Constants::UNSET_CHILD_ARRAY) {
                        foreach ($productdata as $productKey => $product) {
                            $unsetChildArray[Constants::UNSET_CHILD_ARRAY][$productKey] = $product;
                        }
                    }
                }
            }
            
            if (isset($childProductArray[Constants::CHILD_PRODUCT_ARRAY]) && count($childProductArray[Constants::CHILD_PRODUCT_ARRAY]) > 0) {
                foreach ($childProductArray[Constants::CHILD_PRODUCT_ARRAY] as $key => $productCollection) {
                    $keyArray = explode('_', $key);
                    if (isset($parentProductArray[Constants::PARENT_PRODUCT_ARRAY]) && array_key_exists($keyArray[0], $parentProductArray[Constants::PARENT_PRODUCT_ARRAY])) {
                        $childProductArray[Constants::CHILD_PRODUCT_ARRAY][$key] = $parentProductArray[Constants::PARENT_PRODUCT_ARRAY][$keyArray[0]];
                        $childProductArray[Constants::CHILD_PRODUCT_ARRAY][$key][Constants::OBJECTTYPE] = Constants::VARIANT;
                        $childProductArray[Constants::CHILD_PRODUCT_ARRAY][$key][Constants::EC_PARENT_ID] = $keyArray[1];
                        $childProductArray[Constants::CHILD_PRODUCT_ARRAY][$key][Constants::EC_VARIANT_ID] = $childProductArray[Constants::CHILD_PRODUCT_ARRAY][$key][Constants::EC_SKUS] . '_' . $keyArray[1];
                    }
                }
            }
            
            if (isset($unsetChildArray[Constants::UNSET_CHILD_ARRAY])) {
                foreach ($unsetChildArray[Constants::UNSET_CHILD_ARRAY] as $child) {
                    if (isset($parentProductArray[Constants::PARENT_PRODUCT_ARRAY][$child])) {
                        unset($parentProductArray[Constants::PARENT_PRODUCT_ARRAY][$child]);
                    }
                }
            }
            
            $parentProducts = $parentProductArray[Constants::PARENT_PRODUCT_ARRAY] ?? [];
            $childProducts = $childProductArray[Constants::CHILD_PRODUCT_ARRAY] ?? [];
            $productDataArray = $this->parentChildProcessor->getMergeParentChildData($parentProducts, $childProducts, $tableName);
            
            if ($cronRun) {
                return true;
            }
            
            $limitBatch = $this->configHelper->getFullSyncSharedCatalogLevelBatch();
            $totalRecord = $this->syncTableHelper->getTableRecords($tableName, Constants::PENDING);
            
            if (empty($totalRecord)) {
                return true;
            }
            
            $totalRecordCount = count($totalRecord);
            $totalBatch = 1;
            if ($limitBatch) {
                $getTotalBatch = $totalRecordCount / $limitBatch;
                $totalBatch = (int) ceil($getTotalBatch);
            }
            
            $openStream = $this->coveoStreamApi->getOpenStream(
                $apiUrl, $apiKey, $organizationId, $sourceId
            );
            
            if ($openStream === null) {
                return false;
            }
            
            $openStreamArray = json_decode($openStream);
            for ($i = 1; $i <= $totalBatch; $i++) {
                $recordArray = $this->syncTableHelper->getTableRecords(
                    $tableName, Constants::PENDING, null, $limitBatch
                );
                if (!empty($recordArray)) {
                    $recordProductData = [];
                    $updateRecordIds = [];
                    $uploadUri = null;
                    foreach ($recordArray as $record) {
                        $recordProductData[] = json_decode($record[Constants::JSON_STRING]);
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
                    $this->coveoSyncUploader->uploadToStream($recordProductData, $uploadUri, $apiKey);
                    foreach ($updateRecordIds as $recordId) {
                        $this->syncTableHelper->deleteSyncedRecords($tableName, $recordId);
                    }
                }
            }
            $this->coveoStreamApi->getCloseStream(
                $apiUrl, $apiKey, $organizationId, $sourceId, $openStreamArray->streamId
            );
            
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
