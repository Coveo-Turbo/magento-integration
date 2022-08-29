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
     * Open Strem Api call
     *
     * @param string $apiUrl
     * @param string $apiKey
     * @param string $organizationId
     * @param string $sourceId
     * @return array
     */
    public function getOpenStream($apiUrl, $apiKey, $organizationId, $sourceId)
    {
        $debugMode = $this->dataHelper->getDebugMode();
        $data = array();
        $url = $apiUrl . 'organizations/' . $organizationId . '/sources/' . $sourceId . '/stream/open';
        $client = $this->httpClientFactory->create();
        $client->setUri($url);
        $client->setConfig(['timeout' => 300]);
        $client->setHeaders(['Content-Type: application/json', 'Accept: application/json', 'Authorization: Bearer ' . $apiKey]);
        $client->setMethod(\Zend_Http_Client::POST);
        $client->setRawData(json_encode($data));
        try {
            $responseBody = $client->request()->getBody();
            if ($debugMode == 1) {
                $this->coveoLogger->info('Open Stream : ' . $responseBody);
            }
            return $responseBody;
        } catch (\Exception $e) {
            $this->coveoLogger->error($e->getMessage());
        }
    }

    /**
     * Add / Update Stream Api call
     *
     * @param string $apiUrl
     * @param string $apiKey
     * @param array $jsonData
     * @return boolean
     */
    public function getAddUpdateStream($apiUrl, $apiKey, $jsonData)
    {
        $debugMode = $this->dataHelper->getDebugMode();
        $client = $this->httpClientFactory->create();
        $client->setUri($apiUrl);
        $client->setConfig(['timeout' => 300]);
        $client->setHeaders(['Content-Type: application/octet-stream', 'x-amz-server-side-encryption: AES256']);
        $client->setMethod(\Zend_Http_Client::PUT);
        $client->setRawData($jsonData);
        try {
            $responseBody = $client->request()->getBody();
            if ($debugMode == 1) {
                $this->coveoLogger->info('Add Update Stream : ' . $responseBody);
            }
            if ($responseBody == '') {
                return true;
            }
            return false;
        } catch (\Exception $e) {
            $this->coveoLogger->error($e->getMessage());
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
        $debugMode = $this->dataHelper->getDebugMode();
        $data = array();
        $url = $apiUrl . 'organizations/' . $organizationId . '/sources/' . $sourceId . '/stream/' . $streamId . '/close';
        $client = $this->httpClientFactory->create();
        $client->setUri($url);
        $client->setConfig(['timeout' => 300]);
        $client->setHeaders(['Content-Type: application/json', 'Accept: application/json', 'Authorization: Bearer ' . $apiKey]);
        $client->setMethod(\Zend_Http_Client::POST);
        $client->setRawData(json_encode($data));
        try {
            $responseBody = $client->request()->getBody();
            if ($debugMode == 1) {
                $this->coveoLogger->info('Close Stream : ' . $responseBody);
            }
            return $responseBody;
        } catch (\Exception $e) {
            $this->coveoLogger->error($e->getMessage());
        }
    }

    /**
     * Open File Container Api call
     *
     * @param string $apiUrl
     * @param string $apiKey
     * @param string $organizationId
     * @return array
     */
    public function getOpenFileContainer($apiUrl, $apiKey, $organizationId)
    {
        $debugMode = $this->dataHelper->getDebugMode();
        $data = array();
        $url = $apiUrl . 'organizations/' . $organizationId . '/files?useVirtualHostedStyleUrl=true';
        $client = $this->httpClientFactory->create();
        $client->setUri($url);
        $client->setConfig(['timeout' => 300]);
        $client->setHeaders(['Content-Type: application/json', 'Accept: application/json', 'Authorization: Bearer ' . $apiKey]);
        $client->setMethod(\Zend_Http_Client::POST);
        $client->setRawData(json_encode($data));
        try {
            $responseBody = $client->request()->getBody();
            if ($debugMode == 1) {
                $this->coveoLogger->info('Open File Container : ' . $responseBody);
            }
            return $responseBody;
        } catch (\Exception $e) {
            $this->coveoLogger->error($e->getMessage());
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
        $debugMode = $this->dataHelper->getDebugMode();
        $client = $this->httpClientFactory->create();
        $client->setUri($apiUrl);
        $client->setConfig(['timeout' => 300]);
        $client->setHeaders(['Content-Type: application/octet-stream', 'x-amz-server-side-encryption: AES256']);
        $client->setMethod(\Zend_Http_Client::PUT);
        $client->setRawData($jsonData);
        try {
            $responseBody = $client->request()->getBody();
            if ($debugMode == 1) {
                $this->coveoLogger->info('File Update Container : ' . $responseBody);
            }
            if ($responseBody == '') {
                return true;
            }
            return false;
        } catch (\Exception $e) {
            $this->coveoLogger->error($e->getMessage());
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
        $debugMode = $this->dataHelper->getDebugMode();
        $data = array();
        $url = $apiUrl . 'organizations/' . $organizationId . '/sources/' . $sourceId . '/stream/update?fileId=' . $fieldId;
        $client = $this->httpClientFactory->create();
        $client->setUri($url);
        $client->setConfig(['timeout' => 300]);
        $client->setHeaders(['Content-Type: application/json', 'Accept: application/json', 'Authorization: Bearer ' . $apiKey]);
        $client->setMethod(\Zend_Http_Client::PUT);
        $client->setRawData(json_encode($data));
        try {
            $responseBody = $client->request()->getBody();
            if ($debugMode == 1) {
                $this->coveoLogger->info('Close File Container : ' . $responseBody);
            }
            return $responseBody;
        } catch (\Exception $e) {
            $this->coveoLogger->error($e->getMessage());
        }
    }

    public function getFileContainer($apiUrl, $apiKey, $organizationId, $sourceId)
    {
        $data = array();
        // $url = $apiUrl."push/v1/organizations/".$organizationId."/sources/perficientmagentoconnectoryrmgtdm1-v5terpszrm5opsu6oevc5skeom/stream/open";
        $url = "https://api.cloud.coveo.com/push/v1/organizations/" . $organizationId . "/files?useVirtualHostedStyleUrl=true";
        $client = $this->httpClientFactory->create();
        $client->setUri($url);
        $client->setConfig(['timeout' => 300]);
        $client->setHeaders(['Content-Type: application/json', 'Accept: application/json', 'Authorization: Bearer ' . $apiKey]);
        $client->setMethod(\Zend_Http_Client::POST);
        $client->setRawData(json_encode($data));
        try {
            $responseBody = $client->request()->getBody();
            $openStreamArray = json_decode($responseBody);

            $productDataArray['documentId'] = 'https://magento2-dev.local/index.php/catalog/product/view/id/1/s/joust-duffle-bag/';
            $productDataArray['operator'] = 'fieldValueReplace';
            $productDataArray['field'] = "ec_price";
            $productDataArray['value'] = 23.50;

            $productDataArray1[] = $productDataArray;
            $jsonData['partialUpdate'] = $productDataArray1;

            file_put_contents(BP . '/var/log/jsonData.log', __FILE__ . ' > ' . __LINE__ . print_r(json_encode($jsonData), true) . PHP_EOL, FILE_APPEND);

            $client2 = $this->httpClientFactory->create();
            $client2->setUri($openStreamArray->uploadUri);
            $client2->setConfig(['timeout' => 300]);
            $client2->setHeaders(['Content-Type: application/octet-stream', 'x-amz-server-side-encryption: AES256']);
            $client2->setMethod(\Zend_Http_Client::PUT);
            $client2->setRawData(json_encode($jsonData));
            $responseBody2 = $client2->request()->getBody();

            file_put_contents(BP . '/var/log/jsonData.log', __FILE__ . ' > ' . __LINE__ . print_r(json_encode($jsonData), true) . PHP_EOL, FILE_APPEND);
            file_put_contents(BP . '/var/log/getFileContainer.log', __FILE__ . ' > ' . __LINE__ . print_r($responseBody2, true) . PHP_EOL, FILE_APPEND);

            $url3 = $apiUrl . 'organizations/' . $organizationId . '/sources/' . $sourceId . '/stream/update?fileId=' . $openStreamArray->fileId;
            $client3 = $this->httpClientFactory->create();
            $client3->setUri($url3);
            $client3->setConfig(['timeout' => 300]);
            $client3->setHeaders(['Content-Type: application/json', 'Accept: application/json', 'Authorization: Bearer ' . $apiKey]);
            $client3->setMethod(\Zend_Http_Client::PUT);
            $client3->setRawData(json_encode($data));
            $responseBody3 = $client3->request()->getBody();
            file_put_contents(BP . '/var/log/getFileContainer.log', __FILE__ . ' > ' . __LINE__ . print_r($responseBody3, true) . PHP_EOL, FILE_APPEND);
            return $responseBody;
        } catch (\Exception $e) {
            file_put_contents(BP . '/var/log/error.log', __FILE__ . ' > ' . __LINE__ . print_r($e->getMessage(), true) . PHP_EOL, FILE_APPEND);
        }
    }
}
