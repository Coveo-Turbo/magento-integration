<?php
/**
 * Copyright 2025 Coveo Solutions Inc.
 */

declare(strict_types=1);

namespace Coveo\CoveoConnector\Helper\Sync;

use Coveo\CoveoConnector\Api\Constants;
use Coveo\CoveoConnector\Helper\Email\EmailHelper;
use Coveo\CoveoConnector\Logger\Logger as CoveoLogger;
use Coveo\CoveoConnector\Model\CoveoStreamApi;
use Coveo\CoveoConnector\Helper\Config\ConfigHelper;

/**
 * Helper class for uploading product data to Coveo.
 *
 * Handles the actual data transfer to Coveo via Stream API and File Container API.
 * Extracted from ProductSync.php to isolate Coveo API interaction logic.
 */
class CoveoSyncUploader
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
     * @var EmailHelper
     */
    protected $emailHelper;

    /**
     * @var ConfigHelper
     */
    protected $configHelper;

    /**
     * @var SyncTableHelper
     */
    protected $syncTableHelper;

    /**
     * Constructor.
     *
     * @param CoveoStreamApi $coveoStreamApi
     * @param CoveoLogger $coveoLogger
     * @param EmailHelper $emailHelper
     * @param ConfigHelper $configHelper
     * @param SyncTableHelper $syncTableHelper
     */
    public function __construct(
        CoveoStreamApi $coveoStreamApi,
        CoveoLogger $coveoLogger,
        EmailHelper $emailHelper,
        ConfigHelper $configHelper,
        SyncTableHelper $syncTableHelper
    ) {
        $this->coveoStreamApi = $coveoStreamApi;
        $this->coveoLogger = $coveoLogger;
        $this->emailHelper = $emailHelper;
        $this->configHelper = $configHelper;
        $this->syncTableHelper = $syncTableHelper;
    }

    /**
     * Upload product data to Coveo Stream.
     *
     * Used during full sync to upload batches of product data to an open stream.
     * Note: Uses foreach by reference to modify the local array copy (removes CAT container).
     *
     * @param array $productDataArray Array of product data to upload.
     * @param string $uploadUri The upload URI from the stream or chunk.
     * @param string $apiKey The Coveo API key.
     * @return bool True on success, false on error.
     */
    public function uploadToStream(array $productDataArray, string $uploadUri, string $apiKey): bool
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
                $this->coveoStreamApi->getAddUpdateStream($uploadUri, $apiKey, $addOrUpdateJson);
            } else {
                $msg = __('Json payload size for Coveo is more than ' . Constants::MAX_JSON_PAYLOAD_SIZE_IN_MB . ' MB');
                $this->coveoLogger->error($msg);
                $this->emailHelper->sendEmail($msg, Constants::ERROR, null);
                return false;
            }
        } catch (\Exception $e) {
            $this->coveoLogger->error($e->getMessage());
            $this->emailHelper->sendEmail($e->getMessage(), Constants::ERROR, null);
            return false;
        }
        return true;
    }

    /**
     * Delta sync product data to Coveo via File Container API.
     *
     * Uses File Container API (not Stream API) to do partial updates without replacing
     * the entire catalog. Stream API replaces the entire source when closed, while
     * File Container API only updates the documents included in the file.
     *
     * @param string $apiUrl The Coveo API URL.
     * @param string $apiKey The Coveo API key.
     * @param string $organizationId The Coveo organization ID.
     * @param string $sourceId The Coveo source ID.
     * @param string|null $tableName The sync table name.
     * @param \Coveo\CoveoConnector\Model\SyncProgress|null $syncProgress Progress tracker for stop detection.
     * @return bool True on success, false on error.
     */
    public function deltaSyncToFileContainer(
        string $apiUrl,
        string $apiKey,
        string $organizationId,
        string $sourceId,
        ?string $tableName = null,
        ?\Coveo\CoveoConnector\Model\SyncProgress $syncProgress = null
    ): bool {
        try {
            // Check if stop was requested before starting
            if ($syncProgress !== null && $syncProgress->shouldStop()) {
                $this->coveoLogger->info("Delta sync skipped: Stop was requested");
                return false;
            }

            $debugMode = $this->configHelper->getDebugMode();
            if ($debugMode == 1) {
                $this->coveoLogger->info("deltaSyncToFileContainer called for table: $tableName, status: " . Constants::PENDING . ", action: U");
            }
            $allProductDataArray = $this->syncTableHelper->getTableRecords($tableName, Constants::PENDING, 'U');
            if ($debugMode == 1) {
                $this->coveoLogger->info("Found " . count($allProductDataArray) . " pending records in $tableName");
            }
            if (!empty($allProductDataArray)) {
                // Collect all products to update in a single file container operation
                $addOrUpdateProducts = [];
                $updateProducts = [];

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
                $addOrUpdateArray = [];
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
                                    $this->syncTableHelper->deleteSyncedRecords($tableName, $updateProducts);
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
            return false;
        }
        return true;
    }

    /**
     * Delete products from Coveo via File Container API.
     *
     * Uses File Container API (not Stream API) to delete products without replacing
     * the entire catalog.
     *
     * @param string $apiUrl The Coveo API URL.
     * @param string $apiKey The Coveo API key.
     * @param string $organizationId The Coveo organization ID.
     * @param string $sourceId The Coveo source ID.
     * @param string $tableName The sync table name.
     * @return bool True on success, false on error.
     */
    public function deleteProductsViaFileContainer(
        string $apiUrl,
        string $apiKey,
        string $organizationId,
        string $sourceId,
        string $tableName
    ): bool {
        try {
            $debugMode = $this->configHelper->getDebugMode();
            if ($debugMode == 1) {
                $this->coveoLogger->info("deleteProductsViaFileContainer called for table: $tableName");
            }
            $productDataArray = $this->syncTableHelper->getTableRecords($tableName, Constants::PENDING, 'D');
            if ($debugMode == 1) {
                $this->coveoLogger->info("Found " . count($productDataArray) . " pending deletion records in $tableName");
            }
            if (!empty($productDataArray)) {
                $getProductDataArray = [];
                $updateProducts = [];
                foreach ($productDataArray as $productData) {
                    $jsonString = $productData[Constants::JSON_STRING] ?? '{}';
                    $productDataDecodeArray = (array)json_decode($jsonString);
                    $updateProducts[] = $productData[Constants::RECORD_ID];
                    $setProductDataArray = [];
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
                                $this->syncTableHelper->deleteSyncedRecords($tableName, $updateProducts);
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
            return false;
        }
        return true;
    }
}
