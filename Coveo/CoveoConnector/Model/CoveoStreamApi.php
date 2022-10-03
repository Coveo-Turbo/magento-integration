<?php
/**
 * Coveo Connector stream api model
 *
 * @category: Magento
 * @package: Coveo/CoveoConnector
 * @copyright: Copyright © 2022 Magento, Inc. All rights reserved.
 * SSee COPYING.txt for license details.
 * @author: Perficient Developer <prajapati.anantkumar@perficient.com>
 * @keywords: Module Coveo_CoveoConnector
 */

namespace Coveo\CoveoConnector\Model;

use Magento\Framework\Model\AbstractModel;
use Magento\Framework\HTTP\ZendClientFactory;
use Coveo\CoveoConnector\Helper\Data;
use Coveo\CoveoConnector\Logger\Logger as CoveoLogger;

/**
 * Class CoveoStreamApi
 * @package Coveo\CoveoConnector\Model
 */
class CoveoStreamApi extends AbstractModel
{
    /**
     * @var Data
     */
    protected $dataHelper;

    /**
     * @var ZendClientFactory
     */
    protected $httpClientFactory;

    /**
     * @param Data $dataHelper
     * @param ZendClientFactory $httpClientFactory
     * @param CoveoLogger $coveoLogger
     */
    public function __construct(
        Data $dataHelper,
        ZendClientFactory $httpClientFactory,
        CoveoLogger $coveoLogger
    )
    {
        $this->dataHelper = $dataHelper;
        $this->httpClientFactory = $httpClientFactory;
        $this->coveoLogger = $coveoLogger;
    }

    /**
     * Open Stream Api call
     *
     * @param string $apiUrl
     * @param string $apiKey
     * @param string $organizationId
     * @param string $sourceId
     * @return string
     */
    public function getOpenStream($apiUrl, $apiKey, $organizationId, $sourceId)
    {
        try {
            $debugMode = $this->dataHelper->getDebugMode();
            $data = array();
            $url = $apiUrl . 'organizations/' . $organizationId . '/sources/' . $sourceId . '/stream/open';
            $client = $this->httpClientFactory->create();
            $client->setUri($url);
            $client->setConfig(['timeout' => 300]);
            $client->setHeaders(['Content-Type: application/json', 'Accept: application/json', 'Authorization: Bearer ' . $apiKey]);
            $client->setMethod(\Zend_Http_Client::POST);
            $client->setRawData(json_encode($data));
            $responseBody = $client->request()->getBody();
            if ($debugMode == 1) {
                $this->coveoLogger->info('Open Stream : ' . $responseBody);
                //$this->dataHelper->getSendEmail('Open Stream : ' . $responseBody,Data::SUCCESS, null);
            }
            return $responseBody;
        } catch (\Exception $e) {
            $this->coveoLogger->error($e->getMessage());
            $this->dataHelper->getSendEmail($e->getMessage(),Data::ERROR, null);
        }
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
        try {
            $debugMode = $this->dataHelper->getDebugMode();
            $client = $this->httpClientFactory->create();
            $client->setUri($apiUrl);
            $client->setConfig(['timeout' => 300]);
            $client->setHeaders(['Content-Type: application/octet-stream', 'x-amz-server-side-encryption: AES256']);
            $client->setMethod(\Zend_Http_Client::PUT);
            $client->setRawData($jsonData);
            $responseBody = $client->request()->getBody();
            if ($debugMode == 1) {
                $this->coveoLogger->info('Add Update Stream : ' . $responseBody);
                //$this->dataHelper->getSendEmail('Add Update Stream Successfully done.',Data::SUCCESS, null);
            }
            if (empty($responseBody)) {
                return true;
            }
            return false;
        } catch (\Exception $e) {
            $this->coveoLogger->error($e->getMessage());
            $this->dataHelper->getSendEmail($e->getMessage(),Data::ERROR, null);
        }
        return false;
    }

    /**
     * Close Stream Api call
     *
     * @param string $apiUrl
     * @param string $apiKey
     * @param string $organizationId
     * @param string $streamId
     * @param string $sourceId
     * @return null
     */
    public function getCloseStream($apiUrl, $apiKey, $organizationId, $streamId, $sourceId)
    {
        try {
            $debugMode = $this->dataHelper->getDebugMode();
            $data = array();
            $url = $apiUrl . 'organizations/' . $organizationId . '/sources/' . $sourceId . '/stream/' . $streamId . '/close';
            $client = $this->httpClientFactory->create();
            $client->setUri($url);
            $client->setConfig(['timeout' => 300]);
            $client->setHeaders(['Content-Type: application/json', 'Accept: application/json', 'Authorization: Bearer ' . $apiKey]);
            $client->setMethod(\Zend_Http_Client::POST);
            $client->setRawData(json_encode($data));
            $responseBody = $client->request()->getBody();
            if ($debugMode == 1) {
                $this->coveoLogger->info('Close Stream : ' . $responseBody);
                $this->dataHelper->getSendEmail('Full sync done successfully.',Data::SUCCESS, null);
            }
            return $responseBody;
        } catch (\Exception $e) {
            $this->coveoLogger->error($e->getMessage());
            $this->dataHelper->getSendEmail($e->getMessage(),Data::ERROR, null);
        }
    }

    /**
     * get chunk for opened stream
     *
     * @param string $apiUrl
     * @param string $apiKey
     * @param string $organizationId
     * @param string $sourceId
     * @param string $streamId
     * @return string | null
     */
    public function getChunkForStream($apiUrl, $apiKey, $organizationId, $sourceId, $streamId)
    {
        try {
            $url = $apiUrl . 'organizations/' . $organizationId . '/sources/' . $sourceId
                . '/stream/' . $streamId . '/chunk';
            $client = $this->httpClientFactory->create();
            $client->setUri($url);
            $client->setConfig(['timeout' => 300]);
            $client->setHeaders(
                ['Content-Type: application/json', 'Accept: application/json', 'Authorization: Bearer ' . $apiKey]
            );
            $client->setMethod(\Zend_Http_Client::POST);
            $client->setRawData('{}');
            $responseChunk = $client->request()->getBody();
            return $responseChunk;
        } catch (\Exception $e) {
            $this->coveoLogger->error($e->getMessage());
            $this->dataHelper->getSendEmail($e->getMessage(),Data::ERROR, null);
        }
        return null;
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
        try {
            $debugMode = $this->dataHelper->getDebugMode();
            $EnableEmailDeltaSync = $this->dataHelper->getEnableEmailDelta();
            $data = array();
            $url = $apiUrl . 'organizations/' . $organizationId . '/files?useVirtualHostedStyleUrl=true';
            $client = $this->httpClientFactory->create();
            $client->setUri($url);
            $client->setConfig(['timeout' => 300]);
            $client->setHeaders(['Content-Type: application/json', 'Accept: application/json', 'Authorization: Bearer ' . $apiKey]);
            $client->setMethod(\Zend_Http_Client::POST);
            $client->setRawData(json_encode($data));
            $responseBody = $client->request()->getBody();
            if ($debugMode == 1) {
                $this->coveoLogger->info('Open File Container : ' . $responseBody);
            }
            if ($EnableEmailDeltaSync == 1) {
                $this->dataHelper->getSendEmail('Open File Container : ' . $responseBody,Data::SUCCESS, null);
            }
            return $responseBody;
        } catch (\Exception $e) {
            $this->coveoLogger->error($e->getMessage());
            $this->dataHelper->getSendEmail($e->getMessage(),Data::ERROR, null);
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
        try {
            $debugMode = $this->dataHelper->getDebugMode();
            $client = $this->httpClientFactory->create();
            $client->setUri($apiUrl);
            $client->setConfig(['timeout' => 300]);
            $client->setHeaders(['Content-Type: application/octet-stream', 'x-amz-server-side-encryption: AES256']);
            $client->setMethod(\Zend_Http_Client::PUT);
            $client->setRawData($jsonData);
            $responseBody = $client->request()->getBody();
            if ($debugMode == 1) {
                $this->coveoLogger->info('File Update Container : ' . $responseBody);
                //$this->dataHelper->getSendEmail('Open Update Container Successfully done ' . $responseBody,Data::SUCCESS, null);

            }
            if (empty($responseBody)) {
                return true;
            }
            return false;
        } catch (\Exception $e) {
            $this->coveoLogger->error($e->getMessage());
            $this->dataHelper->getSendEmail($e->getMessage(),Data::ERROR, null);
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
        try {
            $debugMode = $this->dataHelper->getDebugMode();
            $EnableEmailDeltaSync = $this->dataHelper->getEnableEmailDelta();
            $data = array();
            $url = $apiUrl . 'organizations/' . $organizationId . '/sources/' . $sourceId . '/stream/update?fileId=' . $fieldId;
            $client = $this->httpClientFactory->create();
            $client->setUri($url);
            $client->setConfig(['timeout' => 300]);
            $client->setHeaders(['Content-Type: application/json', 'Accept: application/json', 'Authorization: Bearer ' . $apiKey]);
            $client->setMethod(\Zend_Http_Client::PUT);
            $client->setRawData(json_encode($data));
            $responseBody = $client->request()->getBody();
            if ($debugMode == 1) {
                $this->coveoLogger->info('Close File Container : ' . $responseBody);
            }
            if ($EnableEmailDeltaSync == 1) {
                $this->dataHelper->getSendEmail('Delta sync done successfully.',Data::SUCCESS, null);
            }
            return $responseBody;
        } catch (\Exception $e) {
            $this->coveoLogger->error($e->getMessage());
            $this->dataHelper->getSendEmail($e->getMessage(),Data::ERROR, null);
        }
    }
}
