<?php
/**
 * Copyright 2025 Coveo Solutions Inc.
 */

declare(strict_types=1);

namespace Coveo\CoveoConnector\Helper\Sync;

use Coveo\CoveoConnector\Api\Constants;
use Coveo\CoveoConnector\Logger\Logger as CoveoLogger;
use Coveo\CoveoConnector\Model\CoveoStreamApi;
use Coveo\CoveoConnector\Model\SyncProgress;

/**
 * Helper class for processing batches via Coveo Stream API.
 *
 * Encapsulates the open → batch process → close stream pattern that is
 * repeated across full sync methods in ProductSync.
 */
class StreamProcessor
{
    /**
     * @var CoveoStreamApi
     */
    protected $coveoStreamApi;

    /**
     * @var CoveoLogger
     */
    protected $coveoLogger;

    /**
     * @var SyncTableHelper
     */
    protected $syncTableHelper;

    /**
     * @var CoveoSyncUploader
     */
    protected $coveoSyncUploader;

    /**
     * @var RetryHelper
     */
    protected $retryHelper;

    /**
     * Constructor.
     *
     * @param CoveoStreamApi $coveoStreamApi
     * @param CoveoLogger $coveoLogger
     * @param SyncTableHelper $syncTableHelper
     * @param CoveoSyncUploader $coveoSyncUploader
     * @param RetryHelper $retryHelper
     */
    public function __construct(
        CoveoStreamApi $coveoStreamApi,
        CoveoLogger $coveoLogger,
        SyncTableHelper $syncTableHelper,
        CoveoSyncUploader $coveoSyncUploader,
        RetryHelper $retryHelper
    ) {
        $this->coveoStreamApi = $coveoStreamApi;
        $this->coveoLogger = $coveoLogger;
        $this->syncTableHelper = $syncTableHelper;
        $this->coveoSyncUploader = $coveoSyncUploader;
        $this->retryHelper = $retryHelper;
    }

    /**
     * Process pending records from sync table and upload to Coveo via Stream API.
     *
     * This method handles the common open → batch → close stream pattern used
     * in runStoreLevelFullSync and runSharedCatalogFullSync.
     *
     * @param string $apiUrl The Coveo API URL.
     * @param string $apiKey The Coveo API key.
     * @param string $organizationId The Coveo organization ID.
     * @param string $sourceId The Coveo source ID.
     * @param string $tableName The sync table name to read from.
     * @param int $batchSize The batch size limit.
     * @return bool True on success, false on failure.
     */
    public function processPendingRecordsViaStream(
        string $apiUrl,
        string $apiKey,
        string $organizationId,
        string $sourceId,
        string $tableName,
        int $batchSize
    ): bool {
        $totalRecords = $this->syncTableHelper->getTableRecords($tableName, Constants::PENDING);
        
        if (empty($totalRecords)) {
            return true; // Nothing to process
        }
        
        $totalRecordCount = count($totalRecords);
        $totalBatches = $this->calculateTotalBatches($totalRecordCount, $batchSize);
        
        $openStream = $this->coveoStreamApi->getOpenStream(
            $apiUrl,
            $apiKey,
            $organizationId,
            $sourceId
        );
        
        if ($openStream === null) {
            $this->coveoLogger->error("Failed to open stream for table {$tableName}");
            return false;
        }
        
        $openStreamArray = json_decode($openStream);
        
        // Validate json_decode result before using - both streamId and uploadUri are required
        if (
            $openStreamArray === null
            || !is_object($openStreamArray)
            || !isset($openStreamArray->streamId, $openStreamArray->uploadUri)
        ) {
            $this->coveoLogger->error(sprintf(
                'Invalid open stream response for table "%s": %s',
                $tableName,
                json_last_error() !== JSON_ERROR_NONE ? json_last_error_msg() : 'missing or invalid streamId or uploadUri'
            ));
            return false;
        }
        
        $failedBatches = 0;
        
        for ($i = 1; $i <= $totalBatches; $i++) {
            $batchResult = $this->processBatchFromTable(
                $tableName,
                $batchSize,
                $i,
                $totalBatches,
                $openStreamArray,
                $apiUrl,
                $apiKey,
                $organizationId,
                $sourceId
            );
            
            if (!$batchResult) {
                $failedBatches++;
            }
        }
        
        $this->coveoStreamApi->getCloseStream(
            $apiUrl,
            $apiKey,
            $organizationId,
            $sourceId,
            $openStreamArray->streamId
        );
        
        // Return false if any batches failed to process
        if ($failedBatches > 0) {
            $this->coveoLogger->warning(sprintf(
                'Stream processing completed with %d failed batch(es) out of %d total for table "%s"',
                $failedBatches,
                $totalBatches,
                $tableName
            ));
            return false;
        }
        
        return true;
    }

    /**
     * Process a single batch of records from sync table.
     *
     * @param string $tableName The sync table name.
     * @param int $batchSize The batch size limit.
     * @param int $batchNumber Current batch number (1-based).
     * @param int $totalBatches Total number of batches.
     * @param \stdClass $openStreamArray The decoded open stream response.
     * @param string $apiUrl The Coveo API URL.
     * @param string $apiKey The Coveo API key.
     * @param string $organizationId The Coveo organization ID.
     * @param string $sourceId The Coveo source ID.
     * @return bool True if batch was processed, false otherwise.
     */
    protected function processBatchFromTable(
        string $tableName,
        int $batchSize,
        int $batchNumber,
        int $totalBatches,
        \stdClass $openStreamArray,
        string $apiUrl,
        string $apiKey,
        string $organizationId,
        string $sourceId
    ): bool {
        $recordArray = $this->syncTableHelper->getTableRecords(
            $tableName,
            Constants::PENDING,
            null,
            $batchSize
        );
        
        if (empty($recordArray)) {
            return false;
        }
        
        $productDataArray = [];
        $updateRecordIds = [];
        
        foreach ($recordArray as $record) {
            $productDataArray[] = json_decode($record[Constants::JSON_STRING]);
            $updateRecordIds[] = $record[Constants::RECORD_ID];
        }
        
        // Use retry logic for upload URI retrieval for resilience
        $uploadUriResult = $this->getUploadUriWithRetry(
            $batchNumber,
            $totalBatches,
            $openStreamArray,
            $apiUrl,
            $apiKey,
            $organizationId,
            $sourceId
        );
        $uploadUri = $uploadUriResult['uploadUri'];
        
        if ($uploadUri !== null) {
            $this->coveoSyncUploader->uploadToStream($productDataArray, $uploadUri, $apiKey);
            
            // Batch delete all synced records in one query
            if (!empty($updateRecordIds)) {
                $this->syncTableHelper->deleteSyncedRecords($tableName, $updateRecordIds);
            }
            
            return true;
        }
        
        // Log an error when the upload URI cannot be obtained so the skipped batch is visible
        $this->coveoLogger->error(sprintf(
            'Coveo StreamProcessor: Failed to obtain upload URI for batch %d on table "%s"; batch was skipped.',
            $batchNumber,
            $tableName
        ));
        
        return false;
    }

    /**
     * Get upload URI for a batch.
     *
     * First batch uses the uploadUri from the initial open stream response.
     * Subsequent batches request a new chunk URL.
     *
     * @param int $batchNumber Current batch number (1-based).
     * @param \stdClass $openStreamArray The decoded open stream response.
     * @param string $apiUrl The Coveo API URL.
     * @param string $apiKey The Coveo API key.
     * @param string $organizationId The Coveo organization ID.
     * @param string $sourceId The Coveo source ID.
     * @return string|null The upload URI or null on failure.
     */
    protected function getUploadUri(
        int $batchNumber,
        \stdClass $openStreamArray,
        string $apiUrl,
        string $apiKey,
        string $organizationId,
        string $sourceId
    ): ?string {
        if ($batchNumber === 1) {
            if (isset($openStreamArray->uploadUri)) {
                return $openStreamArray->uploadUri;
            }
            return null;
        }
        
        $responseChunk = $this->coveoStreamApi->getChunkForStream(
            $apiUrl,
            $apiKey,
            $organizationId,
            $sourceId,
            $openStreamArray->streamId
        );
        
        if (!empty($responseChunk)) {
            $responseChunkArray = json_decode($responseChunk);
            if (
                $responseChunkArray !== null
                && json_last_error() === JSON_ERROR_NONE
                && is_object($responseChunkArray)
                && isset($responseChunkArray->uploadUri)
            ) {
                return $responseChunkArray->uploadUri;
            }
        }
        
        return null;
    }

    /**
     * Get upload URI with exponential backoff retry logic.
     *
     * Used during full sync batch processing where rate limiting may occur.
     *
     * @param int $batchNumber Current batch number (1-based).
     * @param int $totalBatches Total number of batches.
     * @param \stdClass $openStreamArray The decoded open stream response.
     * @param string $apiUrl The Coveo API URL.
     * @param string $apiKey The Coveo API key.
     * @param string $organizationId The Coveo organization ID.
     * @param string $sourceId The Coveo source ID.
     * @param SyncProgress|null $syncProgress Optional progress tracker for throttle status.
     * @return array{uploadUri: string|null, retryCount: int} The upload URI and retry count.
     */
    public function getUploadUriWithRetry(
        int $batchNumber,
        int $totalBatches,
        \stdClass $openStreamArray,
        string $apiUrl,
        string $apiKey,
        string $organizationId,
        string $sourceId,
        ?SyncProgress $syncProgress = null
    ): array {
        // First batch uses the uploadUri from open stream
        if ($batchNumber === 1) {
            $uploadUri = isset($openStreamArray->uploadUri) ? $openStreamArray->uploadUri : null;
            return ['uploadUri' => $uploadUri, 'retryCount' => 0];
        }
        
        $uploadUri = null;
        $maxRetries = RetryHelper::DEFAULT_MAX_RETRIES;
        $retryCount = 0;
        $baseDelay = RetryHelper::DEFAULT_BASE_DELAY;
        
        // Subsequent batches get a new chunk URL with exponential backoff retry
        while ($retryCount < $maxRetries && $uploadUri === null) {
            $responseChunk = $this->coveoStreamApi->getChunkForStream(
                $apiUrl,
                $apiKey,
                $organizationId,
                $sourceId,
                $openStreamArray->streamId
            );
            
            if (!empty($responseChunk)) {
                $responseChunkArray = json_decode($responseChunk);
                
                // Validate json_decode result
                if ($responseChunkArray === null) {
                    $this->coveoLogger->warning(
                        "Batch {$batchNumber}/{$totalBatches}: Invalid JSON response from chunk stream"
                    );
                } elseif (isset($responseChunkArray->uploadUri)) {
                    $uploadUri = $responseChunkArray->uploadUri;
                } elseif (isset($responseChunkArray->errorCode)) {
                    // Handle rate limiting (429) and burst limit errors
                    if ($responseChunkArray->errorCode === 'STREAM_API_BURST_LIMIT_REACHED') {
                        $message = $responseChunkArray->message ?? '';
                        $waitTime = $this->retryHelper->handleBurstLimit(
                            $message,
                            "Batch {$batchNumber}/{$totalBatches}",
                            $syncProgress
                        );
                        
                        if ($waitTime !== null) {
                            $retryCount++;
                            continue;
                        }
                    }
                    
                    $this->coveoLogger->warning(
                        "Batch {$batchNumber}/{$totalBatches}: Chunk stream error - {$responseChunkArray->errorCode}"
                    );
                }
            }
            
            if ($uploadUri === null) {
                $retryCount++;
                if ($retryCount < $maxRetries) {
                    $delay = $this->retryHelper->calculateDelay($retryCount, $baseDelay);
                    $this->coveoLogger->warning(
                        "Chunk stream failed for batch {$batchNumber}/{$totalBatches}, " .
                        "retrying in {$delay}s (attempt {$retryCount}/{$maxRetries})..."
                    );
                    sleep($delay);
                }
            }
        }
        
        if ($uploadUri === null) {
            $this->coveoLogger->error(
                "Failed to get upload URI for batch {$batchNumber}/{$totalBatches} after {$maxRetries} retries"
            );
        }
        
        return ['uploadUri' => $uploadUri, 'retryCount' => $retryCount];
    }

    /**
     * Calculate total number of batches needed.
     *
     * @param int $totalRecordCount Total number of records.
     * @param int $batchSize Records per batch.
     * @return int Total number of batches.
     */
    public function calculateTotalBatches(int $totalRecordCount, int $batchSize): int
    {
        if ($batchSize <= 0) {
            return 1;
        }
        
        return (int)ceil($totalRecordCount / $batchSize);
    }
}
