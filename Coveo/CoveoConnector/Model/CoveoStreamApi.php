<?php
/**
 * Coveo Connector stream api model
 *
 * @category: Magento
 * @package: Coveo/CoveoConnector
 * @copyright: Copyright © 2022 Magento, Inc. All rights reserved.
 * SSee COPYING.txt for license details.
 * @author: Perficient and Coveo
 * @keywords: Module Coveo_CoveoConnector
 */

namespace Coveo\CoveoConnector\Model;

use Magento\Framework\HTTP\Client\Curl;
use Coveo\CoveoConnector\Helper\Email\EmailHelper;
use Coveo\CoveoConnector\Api\Constants;
use Coveo\CoveoConnector\Helper\Config\ConfigHelper;
use Coveo\CoveoConnector\Helper\Product\ProductCollectionHelper;
use Coveo\CoveoConnector\Logger\Logger as CoveoLogger;
use Magento\Framework\App\Filesystem\DirectoryList;
use Magento\Framework\Filesystem;

/**
 * Class CoveoStreamApi
 * @package Coveo\CoveoConnector\Model
 */
class CoveoStreamApi
{
    /**
     * @var EmailHelper
     */
    protected $emailHelper;

    /**
     * @var ConfigHelper
     */
    protected $configHelper;

    /**
     * @var Curl
     */
    protected $curl;

    /**
     * @var CoveoLogger
     */
    protected $coveoLogger;

    /**
     * @var Filesystem
     */
    protected $filesystem;

    /**
     * @var ProductCollectionHelper
     */
    protected $productCollectionHelper;

    /**
     * @var int
     */
    private static $requestCounter = 0;

    /**
     * @param EmailHelper $emailHelper
     * @param ConfigHelper $configHelper
     * @param Curl $curl
     * @param CoveoLogger $coveoLogger
     * @param Filesystem $filesystem
     * @param ProductCollectionHelper $productCollectionHelper
     */
    public function __construct(
        EmailHelper $emailHelper,
        ConfigHelper $configHelper,
        Curl $curl,
        CoveoLogger $coveoLogger,
        Filesystem $filesystem,
        ProductCollectionHelper $productCollectionHelper
    )
    {
        $this->emailHelper = $emailHelper;
        $this->configHelper = $configHelper;
        $this->curl = $curl;
        $this->coveoLogger = $coveoLogger;
        $this->filesystem = $filesystem;
        $this->productCollectionHelper = $productCollectionHelper;
    }

    /**
     * Reset cURL options that can leak between requests.
     * 
     * The same Curl instance is reused for all API calls. Some methods set
     * CURLOPT_CUSTOMREQUEST to PUT or POST, and that option persists across calls.
     * This can cause unexpected HTTP methods (e.g., a POST becoming a PUT) if not reset.
     * 
     * Call this at the start of each public request method to ensure a clean state.
     *
     * @return void
     */
    protected function resetCurlState()
    {
        // Reset custom request method - this is the main source of state leaks
        // Setting to null tells cURL to use the default method for the request type
        $this->curl->setOption(CURLOPT_CUSTOMREQUEST, null);
        // Clear any leftover POST fields from previous requests
        $this->curl->setOption(CURLOPT_POSTFIELDS, null);
    }

    /**
     * Save JSON request to file for debugging
     *
     * @param string $jsonData
     * @param string $prefix
     * @param int|null $httpStatus
     * @return string|null File path if saved, null otherwise
     */
    protected function saveRequestToFile($jsonData, $prefix = 'request', $httpStatus = null)
    {
        try {
            $varDir = $this->filesystem->getDirectoryWrite(DirectoryList::VAR_DIR);
            $debugDir = 'coveo_requests';
            
            // Create directory if it doesn't exist
            if (!$varDir->isDirectory($debugDir)) {
                $varDir->create($debugDir);
            }
            
            // Generate filename with timestamp and counter
            self::$requestCounter++;
            $timestamp = date('Y-m-d_His');
            $statusSuffix = $httpStatus ? '_status' . $httpStatus : '';
            $filename = sprintf(
                '%s/%s_%s_%03d%s.json',
                $debugDir,
                $prefix,
                $timestamp,
                self::$requestCounter,
                $statusSuffix
            );
            
            // Pretty print JSON for readability
            $jsonDecoded = json_decode($jsonData, true);
            $prettyJson = json_encode($jsonDecoded, JSON_PRETTY_PRINT | JSON_UNESCAPED_SLASHES);
            
            // Write to file
            $varDir->writeFile($filename, $prettyJson ?: $jsonData);
            
            $fullPath = $varDir->getAbsolutePath($filename);
            return $fullPath;
            
        } catch (\Exception $e) {
            $this->coveoLogger->error('Failed to save request file: ' . $e->getMessage());
            return null;
        }
    }

    /**
     * Open Stream Api call
     *
     * @param string $apiUrl
     * @param string $apiKey
     * @param string $organizationId
     * @param string $sourceId
     * @return string|false
     */
    public function getOpenStream($apiUrl, $apiKey, $organizationId, $sourceId)
    {
        $this->resetCurlState();
        try {
            $debugMode = $this->productCollectionHelper->getDebugMode();
            
            // Construct the full URL for opening the stream
            $openUrl = $apiUrl . 'organizations/' . $organizationId . '/sources/' . $sourceId . '/stream/open';
            
            if ($debugMode == 1) {
                $this->coveoLogger->info('Open Stream - Request URL: ' . $openUrl);
                $this->coveoLogger->info('Open Stream - API KEY: ' . substr($apiKey, 0, 8) . '...[masked]');
                $this->coveoLogger->info('Open Stream - Organization ID: ' . $organizationId);
                $this->coveoLogger->info('Open Stream - Source ID: ' . $sourceId);
            }
            
            $this->curl->setHeaders([
                'Content-Type' => 'application/json',
                'Authorization' => 'Bearer ' . $apiKey
            ]);
            $this->curl->setTimeout(300);
            
            $this->curl->post($openUrl, '{}');
            
            $responseBody = $this->curl->getBody();
            $httpStatus = $this->curl->getStatus();
            
            if ($debugMode == 1) {
                $this->coveoLogger->info('Open Stream - Response Status: ' . $httpStatus);
                $this->coveoLogger->info('Open Stream - Response Body: ' . $responseBody);
            }
            
            if ($httpStatus == 200 || $httpStatus == 201) {
                return $responseBody;
            }
            
            if ($debugMode == 1) {
                $this->coveoLogger->error('Open Stream - Failed with status: ' . $httpStatus);
            }
            return false;
        } catch (\Exception $e) {
            $this->coveoLogger->error('Open Stream - Exception: ' . $e->getMessage());
            $this->emailHelper->sendEmail($e->getMessage(), Constants::ERROR, null);
        }
        return false;
    }

    /**
     * Add / Update Stream Api call
     *
     * @param string $apiUrl
     * @param string $apiKey
     * @param string $jsonData
     * @return boolean
     */
    public function getAddUpdateStream($apiUrl, $apiKey, $jsonData)
    {
        $this->resetCurlState();
        try {
            $debugMode = $this->productCollectionHelper->getDebugMode();
            
            if ($debugMode == 1) {
                $this->coveoLogger->info('Add Update Stream - Request URL: ' . $apiUrl);
                $this->coveoLogger->info('Add Update Stream - Data size: ' . strlen($jsonData) . ' bytes');
                // Log first 500 characters of data for debugging (truncate to avoid huge logs)
                $dataPreview = strlen($jsonData) > 500 ? substr($jsonData, 0, 500) . '...[truncated]' : $jsonData;
                $this->coveoLogger->info('Add Update Stream - Data preview: ' . $dataPreview);
            }
            
            $this->curl->setHeaders([
                'Content-Type' => 'application/octet-stream',
                'x-amz-server-side-encryption' => 'AES256'
            ]);
            $this->curl->setTimeout(300);
            
            // Use custom cURL options for PUT request with raw body
            $this->curl->setOption(CURLOPT_CUSTOMREQUEST, 'PUT');
            $this->curl->setOption(CURLOPT_POSTFIELDS, $jsonData);
            $this->curl->get($apiUrl); // This will actually be a PUT due to CURLOPT_CUSTOMREQUEST
            
            $responseBody = $this->curl->getBody();
            $httpStatus = $this->curl->getStatus();
            
            if ($debugMode == 1) {
                $this->coveoLogger->info('Add Update Stream - Response Status: ' . $httpStatus);
                $this->coveoLogger->info('Add Update Stream - Response Body: ' . $responseBody);
            }
            
            // Save request to file if there's an error (always) or debug mode is enabled
            if ($httpStatus >= 400) {
                $savedFile = $this->saveRequestToFile($jsonData, 'add_update_stream', $httpStatus);
                if ($savedFile) {
                    $this->coveoLogger->error('Add Update Stream - Error response (HTTP ' . $httpStatus . '). Request saved to: ' . $savedFile);
                }
            } elseif ($debugMode == 1) {
                $savedFile = $this->saveRequestToFile($jsonData, 'add_update_stream', $httpStatus);
                if ($savedFile) {
                    $this->coveoLogger->info('Add Update Stream - Request saved to: ' . $savedFile);
                }
            }
            
            if (empty($responseBody)) {
                return true;
            }
            return false;
        } catch (\Exception $e) {
            $this->coveoLogger->error('Add Update Stream - Exception: ' . $e->getMessage());
            // Try to save the request data even on exception
            try {
                $savedFile = $this->saveRequestToFile($jsonData, 'add_update_stream_exception', 0);
                if ($savedFile) {
                    $this->coveoLogger->error('Add Update Stream - Exception occurred. Request saved to: ' . $savedFile);
                }
            } catch (\Exception $saveException) {
                // Ignore save errors
            }
            $this->emailHelper->sendEmail($e->getMessage(), Constants::ERROR, null);
        }
        return false;
    }

    /**
     * Close Stream Api call
     *
     * @param string $apiUrl
     * @param string $apiKey
     * @param string $organizationId
     * @param string $sourceId
     * @param string $streamId
     * @return boolean
     */
    public function getCloseStream($apiUrl, $apiKey, $organizationId, $sourceId, $streamId)
    {
        $this->resetCurlState();
        try {
            $debugMode = $this->productCollectionHelper->getDebugMode();
            
            // Construct the full URL for closing the stream
            $closeUrl = $apiUrl . 'organizations/' . $organizationId . '/sources/' . $sourceId . '/stream/' . $streamId . '/close';
            
            if ($debugMode == 1) {
                $this->coveoLogger->info('Close Stream - Request URL: ' . $closeUrl);
                $this->coveoLogger->info('Close Stream - Organization ID: ' . $organizationId);
                $this->coveoLogger->info('Close Stream - Stream ID: ' . $streamId);
                $this->coveoLogger->info('Close Stream - Source ID: ' . $sourceId);
            }
            
            $this->curl->setHeaders([
                'Authorization' => 'Bearer ' . $apiKey,
                'Content-Type' => 'application/json'
            ]);
            $this->curl->setTimeout(300);
            
            $this->curl->setOption(CURLOPT_CUSTOMREQUEST, 'POST');
            $this->curl->get($closeUrl); // This will actually be a POST due to CURLOPT_CUSTOMREQUEST
            
            $responseBody = $this->curl->getBody();
            $httpStatus = $this->curl->getStatus();
            
            if ($debugMode == 1) {
                $this->coveoLogger->info('Close Stream - Status Code: ' . $httpStatus);
                $this->coveoLogger->info('Close Stream - Response: ' . $responseBody);
            }
            
            if ($httpStatus == 200 || $httpStatus == 202) {
                return true;
            }
            
            if ($debugMode == 1) {
                $this->coveoLogger->error('Close Stream - Failed with status: ' . $httpStatus);
            }
            return false;
            
        } catch (\Exception $e) {
            $this->coveoLogger->error('Close Stream - Exception: ' . $e->getMessage());
            $this->emailHelper->sendEmail($e->getMessage(), Constants::ERROR, null);
        }
        
        return false;
    }

    /**
     * get chunk for opened stream
     *
     * @param string $apiUrl
     * @param string $apiKey
     * @param string $organizationId
     * @param string $sourceId
     * @param string $streamId
     * @return string|boolean
     */
    public function getChunkForStream($apiUrl, $apiKey, $organizationId, $sourceId, $streamId)
    {
        $this->resetCurlState();
        try {
            $debugMode = $this->productCollectionHelper->getDebugMode();
            
            // Construct the full URL for getting chunk for stream
            $chunkUrl = $apiUrl . 'organizations/' . $organizationId . '/sources/' . $sourceId . '/stream/' . $streamId . '/chunk';
            
            if ($debugMode == 1) {
                $this->coveoLogger->info('Chunk Stream - Request URL: ' . $chunkUrl);
                $this->coveoLogger->info('Chunk Stream - Organization ID: ' . $organizationId);
                $this->coveoLogger->info('Chunk Stream - Source ID: ' . $sourceId);
                $this->coveoLogger->info('Chunk Stream - Stream ID: ' . $streamId);
            }
            
            $this->curl->setHeaders([
                'Authorization' => 'Bearer ' . $apiKey,
                'Content-Type' => 'application/json'
            ]);
            $this->curl->setTimeout(300);
            
            $this->curl->setOption(CURLOPT_CUSTOMREQUEST, 'POST');
            $this->curl->get($chunkUrl); // This will actually be a POST due to CURLOPT_CUSTOMREQUEST
            
            $responseBody = $this->curl->getBody();
            $httpStatus = $this->curl->getStatus();
            
            if ($debugMode == 1) {
                $this->coveoLogger->info('Chunk Stream - Response Status: ' . $httpStatus);
                $this->coveoLogger->info('Chunk Stream - Response Body: ' . $responseBody);
            }
            
            // Return response body for both success (200) and error codes (429, etc.)
            // This allows calling code to handle rate limiting and other errors
            if ($httpStatus == 200) {
                return $responseBody;
            }
            
            // For non-200 status, still return the body so caller can parse error details
            if (!empty($responseBody)) {
                if ($debugMode == 1) {
                    $this->coveoLogger->error('Chunk Stream - Failed with status: ' . $httpStatus);
                }
                return $responseBody;
            }
            
            if ($debugMode == 1) {
                $this->coveoLogger->error('Chunk Stream - Failed with status: ' . $httpStatus);
            }
            return false;
        } catch (\Exception $e) {
            $this->coveoLogger->error('Chunk Stream - Exception: ' . $e->getMessage());
            $this->emailHelper->sendEmail($e->getMessage(), Constants::ERROR, null);
        }
        return false;
    }

    /**
     * Open File Container Api call
     *
     * @param string $apiUrl
     * @param string $apiKey
     * @param string $organizationId
     * @return string
     */
    public function getOpenFileContainer($apiUrl, $apiKey, $organizationId)
    {
        $this->resetCurlState();
        try {
            $debugMode = $this->productCollectionHelper->getDebugMode();
            $EnableEmailDeltaSync = $this->configHelper->getEnableEmailDelta();
            $data = array();
            $url = $apiUrl . 'organizations/' . $organizationId . '/files?useVirtualHostedStyleUrl=true';
            
            $this->curl->setHeaders([
                'Content-Type' => 'application/json',
                'Accept' => 'application/json',
                'Authorization' => 'Bearer ' . $apiKey
            ]);
            $this->curl->setTimeout(300);

            // POST to create a new file container
            $this->curl->post($url, json_encode($data));
            
            $responseBody = $this->curl->getBody();
            $httpStatus = $this->curl->getStatus();
            
            if ($debugMode == 1) {
                $this->coveoLogger->info("getOpenFileContainer - URL: $url, HTTP Status: $httpStatus, Response: " . substr($responseBody, 0, 500));
            }
            if ($EnableEmailDeltaSync == 1) {
                $this->emailHelper->sendEmail('Open File Container : ' . $responseBody, Constants::SUCCESS, null);
            }
            return $responseBody;
        } catch (\Exception $e) {
            $this->coveoLogger->error($e->getMessage());
            $this->emailHelper->sendEmail($e->getMessage(), Constants::ERROR, null);
        }
    }

    /**
     * File Upload container Api call
     *
     * @param string $apiUrl
     * @param array $jsonData
     * @return boolean
     */
    public function getFileUpdateContainer($apiUrl, $jsonData)
    {
        $this->resetCurlState();
        try {
            $debugMode = $this->productCollectionHelper->getDebugMode();
            
            $this->curl->setHeaders([
                'Content-Type' => 'application/octet-stream',
                'x-amz-server-side-encryption' => 'AES256'
            ]);
            $this->curl->setTimeout(300);
            
            $this->curl->setOption(CURLOPT_CUSTOMREQUEST, 'PUT');
            $this->curl->setOption(CURLOPT_POSTFIELDS, $jsonData);
            $this->curl->get($apiUrl); // This will actually be a PUT due to CURLOPT_CUSTOMREQUEST
            
            $responseBody = $this->curl->getBody();
            $httpStatus = $this->curl->getStatus();
            
            if ($debugMode == 1) {
                $this->coveoLogger->info('File Update Container : ' . $responseBody);
                //$this->dataHelper->getSendEmail('Open Update Container Successfully done ' . $responseBody,Data::SUCCESS, null);
            }
            
            // Save request to file if there's an error (always) or debug mode is enabled
            if ($httpStatus >= 400) {
                $savedFile = $this->saveRequestToFile($jsonData, 'file_update_container', $httpStatus);
                if ($savedFile) {
                    $this->coveoLogger->error('File Update Container - Error response (HTTP ' . $httpStatus . '). Request saved to: ' . $savedFile);
                }
            } elseif ($debugMode == 1) {
                $savedFile = $this->saveRequestToFile($jsonData, 'file_update_container', $httpStatus);
                if ($savedFile) {
                    $this->coveoLogger->info('File Update Container - Request saved to: ' . $savedFile);
                }
            }
            
            if (empty($responseBody)) {
                return true;
            }
            return false;
        } catch (\Exception $e) {
            $this->coveoLogger->error($e->getMessage());
            // Try to save the request data even on exception
            try {
                $savedFile = $this->saveRequestToFile($jsonData, 'file_update_container_exception', 0);
                if ($savedFile) {
                    $this->coveoLogger->error('File Update Container - Exception occurred. Request saved to: ' . $savedFile);
                }
            } catch (\Exception $saveException) {
                // Ignore save errors
            }
            $this->emailHelper->sendEmail($e->getMessage(), Constants::ERROR, null);
        }
        return false;
    }

    /**
     * Close Stream Api call
     *
     * @param string $apiUrl
     * @param string $apiKey
     * @param string $organizationId
     * @param string $fieldId
     * @param string $sourceId
     * @return null
     */
    public function getCloseFileContainer($apiUrl, $apiKey, $organizationId, $fieldId, $sourceId)
    {
        $this->resetCurlState();
        try {
            $debugMode = $this->productCollectionHelper->getDebugMode();
            $EnableEmailDeltaSync = $this->configHelper->getEnableEmailDelta();
            $data = array();
            $url = $apiUrl . 'organizations/' . $organizationId . '/sources/' . $sourceId . '/stream/update?fileId=' . $fieldId;
            
            $this->curl->setHeaders([
                'Content-Type' => 'application/json',
                'Accept' => 'application/json',
                'Authorization' => 'Bearer ' . $apiKey
            ]);
            $this->curl->setTimeout(300);
            
            $this->curl->setOption(CURLOPT_CUSTOMREQUEST, 'PUT');
            $this->curl->setOption(CURLOPT_POSTFIELDS, json_encode($data));
            $this->curl->get($url); // This will actually be a PUT due to CURLOPT_CUSTOMREQUEST
            
            $responseBody = $this->curl->getBody();
            
            if ($debugMode == 1) {
                $this->coveoLogger->info('Close File Container : ' . $responseBody);
            }
            if ($EnableEmailDeltaSync == 1) {
                $this->emailHelper->sendEmail('Delta sync done successfully.', Constants::SUCCESS, null);
            }
            return $responseBody;
        } catch (\Exception $e) {
            $this->coveoLogger->error($e->getMessage());
            $this->emailHelper->sendEmail($e->getMessage(), Constants::ERROR, null);
        }
    }
}
