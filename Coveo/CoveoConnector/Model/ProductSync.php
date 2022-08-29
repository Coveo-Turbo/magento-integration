<?php
/**
 * Coveo Connector Product Data Sync model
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
use Magento\Framework\Stdlib\DateTime\DateTime;
use Magento\Bundle\Api\ProductLinkManagementInterface;
use Magento\Store\Api\StoreRepositoryInterface;
use Magento\Framework\App\ResourceConnection;
use Magento\Catalog\Model\ProductRepository;
use Coveo\CoveoConnector\Helper\Data;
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
     * @var Data
     */
    protected $dataHelper;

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
     * @param ProductLinkManagementInterface $productLinkManagement
     * @param StoreRepositoryInterface $storeRepository
     * @param ProductRepository $productRepository
     * @param Data $dataHelper
     * @param CoveoStreamApi $coveoStreamApi
     * @param DateTime $dateTime
     * @param CoveoLogger $coveoLogger
     * @param ResourceConnection $resourceConnection
     */
    public function __construct(
        ProductLinkManagementInterface $productLinkManagement,
        StoreRepositoryInterface $storeRepository,
        ProductRepository $productRepository,
        Data $dataHelper,
        CoveoStreamApi $coveoStreamApi,
        DateTime $dateTime,
        CoveoLogger $coveoLogger,
        ResourceConnection $resourceConnection
    )
    {
        $this->productLinkManagement = $productLinkManagement;
        $this->storeRepository = $storeRepository;
        $this->productRepository = $productRepository;
        $this->dataHelper = $dataHelper;
        $this->coveoStreamApi = $coveoStreamApi;
        $this->dateTime = $dateTime;
        $this->coveoLogger = $coveoLogger;
        $this->resourceConnection = $resourceConnection;
    }

    /**
     * Store Product Data Full Sync
     *
     * @return array
     */
    public function getFullSync()
    {
        try {
            $debugMode = $this->dataHelper->getDebugMode();
            $isEnabled = $this->dataHelper->isActive();
            if ($isEnabled) {
                foreach ($this->storeRepository->getList() as $store) {
                    if ($store->getId() == 0) continue;
                    $dataIndex = $this->dataHelper->getDataIndex($store->getId());
                    if ($dataIndex) {
                        $apiKey = $this->dataHelper->getApiKey($store->getId());
                        $apiUrl = $this->dataHelper->getCategoryApiUrl($store->getId());
                        $sourceId = $this->dataHelper->getSourceId($store->getId());
                        $organizationId = $this->dataHelper->getOrganizationId($store->getId());
                        $productCollection = $this->dataHelper->getProducts($store->getId());
                        $tableName = Data::COVEO_RECORD_TABLE . $store->getCode();
                        if ($apiKey != '' && $sourceId != '') {
                            if ($productCollection->count()) {
                                $productCollectionArray = $this->getParentChildData($productCollection);
                                foreach ($productCollectionArray[Data::UNSET_CHILD_ARRAY] as $child) {
                                    unset($productCollectionArray[Data::PARENT_PRODUCT_ARRAY][$child]);
                                }
                                $productDataArray = $this->getMergeParentChildData($productCollectionArray[Data::PARENT_PRODUCT_ARRAY], $productCollectionArray[Data::CHILD_PRODUCT_ARRAY], $tableName);
                                if (count($productDataArray) > 0) {
                                    $this->getSyncToCoveoSource($productDataArray, $apiUrl, $apiKey, $organizationId, $sourceId, $tableName);
                                }
                            } else {
                                if ($debugMode == 1) {
                                    $this->coveoLogger->info('We can\'t find products.');
                                }
                            }
                        } else {
                            $this->coveoLogger->info('Please add credential to Coveo fields for Store : ' . $store->getCode());
                        }
                    } else {
                        $this->coveoLogger->info('Please enable product data index from backend configuration.');
                    }
                }
            } else {
                $this->coveoLogger->info('Please enable module from backend configuration.');
            }
            return true;
        } catch (\Exception $e) {
            $this->coveoLogger->error($e->getMessage());
        }
    }

    /**
     * Shared Catalog Product Data Full Sync
     *
     * @param int $sharedCatalogId
     * @return array
     */
    public function getSharedCatalogFullSync($sharedCatalogId)
    {
        try {
            $isEnabled = $this->dataHelper->isActive();
            if ($isEnabled) {
                $sharedCatalog = $this->getSharedCatalog($sharedCatalogId);
                $sharedCatalogProductData = $sharedCatalog[Data::SHAREDCATALOGDATA];
                $getCredential = $sharedCatalog[Data::CREDENTIAL];
                $tableName = Data::COVEO_RECORD_SHARED_CATALOG_TABLE . $sharedCatalogId;
                if (!empty($sharedCatalogProductData)) {
                    $parentProductArray = array();
                    $childProductArray = array();
                    $unsetChildArray = array();
                    $coveoSourceId = $getCredential[Data::COVEO_SOURCE_ID];
                    $apiKey = $getCredential[Data::COVEO_API_KEY];
                    $sourceId = $getCredential[Data::COVEO_SOURCE_ID];
                    $apiUrl = $this->dataHelper->getCategoryApiUrl();
                    $organizationId = $this->dataHelper->getOrganizationId();
                    if ($apiKey != '' && $coveoSourceId != '') {
                        foreach ($sharedCatalogProductData as $productSku) {
                            $productCollection = $this->dataHelper->getProductsBySku($productSku);
                            $productCollectionArray = $this->getParentChildData($productCollection);
                            foreach ($productCollectionArray as $key => $productdata) {
                                if ($key == Data::PARENT_PRODUCT_ARRAY) {
                                    foreach ($productdata as $key => $product) {
                                        if (count($product) > 2) {
                                            $parentProductArray[Data::PARENT_PRODUCT_ARRAY][$key] = $product;
                                        }
                                    }
                                }
                                if ($key == Data::CHILD_PRODUCT_ARRAY) {
                                    foreach ($productdata as $key => $product) {
                                        $childProductArray[Data::CHILD_PRODUCT_ARRAY][$key] = $product;
                                    }
                                }
                                if ($key == Data::UNSET_CHILD_ARRAY) {
                                    foreach ($productdata as $key => $product) {
                                        $unsetChildArray[Data::UNSET_CHILD_ARRAY][$key] = $product;
                                    }
                                }
                            }
                        }
                        if (count($childProductArray[Data::CHILD_PRODUCT_ARRAY]) > 0) {
                            foreach ($childProductArray[Data::CHILD_PRODUCT_ARRAY] as $key => $productCollection) {
                                $keyArray = explode('_', $key);
                                if (array_key_exists($keyArray[0], $parentProductArray[Data::PARENT_PRODUCT_ARRAY])) {
                                    $childProductArray[Data::CHILD_PRODUCT_ARRAY][$key] = $parentProductArray[Data::PARENT_PRODUCT_ARRAY][$keyArray[0]];
                                    $childProductArray[Data::CHILD_PRODUCT_ARRAY][$key][Data::OBJECTTYPE] = Data::VARIANT;
                                    $childProductArray[Data::CHILD_PRODUCT_ARRAY][$key][Data::EC_PARENT_ID] = $keyArray[1];
                                }
                            }
                        }
                        foreach ($unsetChildArray[Data::UNSET_CHILD_ARRAY] as $child) {
                            unset($parentProductArray[Data::PARENT_PRODUCT_ARRAY][$child]);
                        }
                        $productDataArray = $this->getMergeParentChildData($parentProductArray[Data::PARENT_PRODUCT_ARRAY], $childProductArray[Data::CHILD_PRODUCT_ARRAY], $tableName);
                        if (count($productDataArray) > 0) {
                            $this->getSyncToCoveoSource($productDataArray, $apiUrl, $apiKey, $organizationId, $sourceId, $tableName);
                        }
                    } else {
                        $this->coveoLogger->info('Please add credential to Coveo fields for Shared Catalog : ' . $getCredential[Data::NAME]);
                    }
                }
            } else {
                $this->coveoLogger->info('Please enable module from backend configuration.');
            }
            return true;
        } catch (\Exception $e) {
            $this->coveoLogger->error($e->getMessage());
        }
    }

    /**
     * create array of parent child product
     *
     * @param array $productCollection
     * @return array
     */
    public function getParentChildData($productCollection)
    {
        try {
            $parentProductArray = array();
            $childProductArray = array();
            $unsetChildArray = array();
            foreach ($productCollection as $product) {
                $parentProductArray[$product->getEntityId()] = $this->dataHelper->getParentProducts($product, Data::PRODUCT);
                $groupChildren = $product->getTypeInstance(true)->getAssociatedProducts($product);
                $parentProductArray[$product->getEntityId()][Data::EC_PARENT_ID] = $product->getEntityId();
                if (count($groupChildren) > 0) {
                    foreach ($groupChildren as $child) {
                        $parentProductArray[$child->getId()][Data::OBJECTTYPE] = Data::VARIANT;
                        $parentProductArray[$child->getId()][Data::EC_PARENT_ID] = $product->getEntityId();
                        $childProductArray[$child->getId() . '_' . $product->getEntityId()] = $parentProductArray[$child->getId()];
                        $unsetChildArray[$child->getId()] = $child->getId();
                    }
                }
                if ($product->getTypeId() == Data::CONFIGURABLE) {
                    $configurableChildren = $product->getTypeInstance()->getUsedProducts($product);
                    if (count($configurableChildren) > 0) {
                        foreach ($configurableChildren as $child) {
                            $parentProductArray[$child->getId()][Data::OBJECTTYPE] = Data::VARIANT;
                            $parentProductArray[$child->getId()][Data::EC_PARENT_ID] = $product->getEntityId();
                            $childProductArray[$child->getId() . '_' . $product->getEntityId()] = $parentProductArray[$child->getId()];
                            $unsetChildArray[$child->getId()] = $child->getId();
                        }
                    }
                }
                if ($product->getTypeId() == Data::BUNDLE) {
                    $bundleChildren = $this->productLinkManagement->getChildren($product->getSku());

                    if (count($bundleChildren) > 0) {
                        foreach ($bundleChildren as $child) {
                            $parentProductArray[$child->getEntityId()][Data::OBJECTTYPE] = Data::VARIANT;
                            $parentProductArray[$child->getEntityId()][Data::EC_PARENT_ID] = $product->getEntityId();
                            $childProductArray[$child->getEntityId() . '_' . $product->getEntityId()] = $parentProductArray[$child->getEntityId()];
                            $unsetChildArray[$child->getEntityId()] = $child->getEntityId();
                        }
                    } else {
                        $typeInstance = $product->getTypeInstance();
                        $requiredChildrenIds = $typeInstance->getChildrenIds($product->getEntityId(), false);
                        foreach ($requiredChildrenIds as $Childrenkey => $Childrenvalue) {
                            foreach ($Childrenvalue as $key => $value) {
                                $parentProductArray[$value][Data::OBJECTTYPE] = Data::VARIANT;
                                $parentProductArray[$value][Data::EC_PARENT_ID] = $product->getEntityId();
                                $childProductArray[$value . '_' . $product->getEntityId()] = $parentProductArray[$value];
                                $unsetChildArray[$value] = $value;
                            }
                        }
                    }
                }
            }
            $productCollectionArray[Data::PARENT_PRODUCT_ARRAY] = $parentProductArray;
            $productCollectionArray[Data::CHILD_PRODUCT_ARRAY] = $childProductArray;
            $productCollectionArray[Data::UNSET_CHILD_ARRAY] = $unsetChildArray;
            return $productCollectionArray;
        } catch (\Exception $e) {
            $this->coveoLogger->error($e->getMessage());
        }
    }

    /**
     * Merge array of parent child product and sync to database table
     *
     * @param array $parentProductArray
     * @param array $childProductArray
     * @param string $tableName
     * @return array
     */
    public function getMergeParentChildData($parentProductArray, $childProductArray, $tableName, $deltaSync = null, $sharedCatalogPrice = null)
    {
        try {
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
                if (array_key_exists(Data::CHILD_PRODUCT_ARRAY, $childProductArray)) {
                    foreach ($childProductArray[Data::CHILD_PRODUCT_ARRAY] as $key => $productData) {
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
                            $productDataDecodeArray = (array)json_decode($tableRecord[Data::JSON_STRING]);
                            $documentId = explode('?', $productDataDecodeArray[Data::DOCUMENTID]);
                            $productDataDecodeArray[Data::DOCUMENTID] = $documentId[0] . '?' . Data::VARIANT . '=' . $productDataDecodeArray[Data::EC_SKUS] . '_' . $keyArray[1];
                            $productDataDecodeArray[Data::OBJECTTYPE] = Data::VARIANT;
                            $productDataDecodeArray[Data::EC_PARENT_ID] = $keyArray[1];
                            if ($sharedCatalogPrice) {
                                $productDataDecodeArray[Data::CAT_SC_CUSTOM_PRICE] = $sharedCatalogPrice;
                            }
                            $data = [
                                Data::PRODUCT_SKU => $productDataDecodeArray[Data::EC_SKUS],
                                Data::SYNC_STATUS => Data::PENDING,
                                Data::TIMESTAMP => $this->dateTime->gmtDate(),
                                Data::ACTION => 'U',
                                Data::JSON_STRING => json_encode($productDataDecodeArray),
                                Data::PARENT_ID => $keyArray[1],
                            ];
                            if ($productType == 'grouped' || $productType == 'bundle') {
                                if (empty($ParentChildTableRecord)) {
                                    $checkChildTableRecord = $this->checkDataExist($tableName, $productDataDecodeArray[Data::EC_SKUS], $keyArray[1]);
                                    if (empty($checkChildTableRecord)) {
                                        $productDataDecodeArray[Data::NEW_RECORD] = 1;
                                        $data[Data::JSON_STRING] = json_encode($productDataDecodeArray);
                                        $connection->insert($tableName, $data);
                                    }
                                }
                            } else {
                                if ($tableRecord[Data::PARENT_ID] == null) {
                                    $connection->update($connection->getTableName($tableName), $data, [Data::RECORD_ID . ' = ?' => $tableRecord[Data::RECORD_ID]]);
                                } else {
                                    $checkTableRecord = $this->checkDataExist($tableName, $productDataDecodeArray[Data::EC_SKUS], $keyArray[1]);
                                    if (empty($checkTableRecord)) {
                                        $productDataDecodeArray[Data::NEW_RECORD] = 1;
                                        $data[Data::JSON_STRING] = json_encode($productDataDecodeArray);
                                        $connection->insert($tableName, $data);
                                    } else {
                                        $connection->update($connection->getTableName($tableName), $data, [Data::RECORD_ID . ' = ?' => $checkTableRecord[Data::RECORD_ID]]);

                                    }

                                }
                            }

                        } else {
                            $childProductData = $this->dataHelper->getParentProducts($productData);
                            $childProductData[Data::DOCUMENTID] = $childProductData[Data::DOCUMENTID] . '?' . Data::VARIANT . '=' . $childProductData[Data::EC_SKUS] . '_' . $keyArray[1];
                            $childProductData[Data::OBJECTTYPE] = Data::VARIANT;
                            $childProductData[Data::EC_PARENT_ID] = $keyArray[1];
                            $childProductData[Data::NEW_RECORD] = 1;
                            if ($sharedCatalogPrice) {
                                $childProductData[Data::CAT_SC_CUSTOM_PRICE] = $sharedCatalogPrice;
                            }
                            $data[Data::JSON_STRING] = json_encode($childProductData);
                            $data = [
                                Data::PRODUCT_SKU => $childProductData[Data::EC_SKUS],
                                Data::SYNC_STATUS => Data::PENDING,
                                Data::TIMESTAMP => $this->dateTime->gmtDate(),
                                Data::ACTION => 'U',
                                Data::JSON_STRING => json_encode($childProductData),
                                Data::PARENT_ID => $keyArray[1],
                            ];
                            $connection->insert($tableName, $data);
                        }
                    }
                }
            }
            foreach ($parentChildArray as $key => $productData) {
                if (count($productData) <= 2) continue;
                if ($productData[Data::OBJECTTYPE] == Data::VARIANT) {
                    $documentId = explode('?', $productData[Data::DOCUMENTID]);
                    $productData[Data::DOCUMENTID] = $documentId[0] . '?' . Data::VARIANT . '=' . $productData[Data::EC_SKUS] . '_' . $productData[Data::EC_PARENT_ID];
                }
                if ($sharedCatalogPrice) {
                    $productData[Data::CAT_SC_CUSTOM_PRICE] = $sharedCatalogPrice;
                }
                $productDataArray[] = $productData;
                try {
                    $connection->getTableName($tableName);
                    $data = [
                        Data::PRODUCT_SKU => $productData[Data::EC_SKUS],
                        Data::SYNC_STATUS => Data::PENDING,
                        Data::TIMESTAMP => $this->dateTime->gmtDate(),
                        Data::ACTION => 'U',
                        Data::JSON_STRING => json_encode($productData),
                    ];
                    if ($productData[Data::OBJECTTYPE] == Data::VARIANT) {
                        $data[Data::PARENT_ID] = $productData[Data::EC_PARENT_ID];
                        $parentId = $productData[Data::EC_PARENT_ID];
                    }
                    if ($deltaSync) {
                        $tableRecord = $this->checkDataExist($tableName, $data[Data::PRODUCT_SKU], $parentId);
                        if (!empty($tableRecord)) {
                            $connection->update($connection->getTableName($tableName), $data, [Data::RECORD_ID . ' = ?' => $tableRecord[Data::RECORD_ID]]);
                        } else {
                            $productData[Data::NEW_RECORD] = 1;
                            $data[Data::JSON_STRING] = json_encode($productData);
                            $connection->insert($tableName, $data);
                        }
                        $this->unsetChildFromParent($tableName, $productData[Data::EC_PARENT_ID], $availableChildDataArray);
                    } else {
                        $connection->insert($tableName, $data);
                    }
                } catch (\Exception $e) {
                    $this->coveoLogger->error($e->getMessage());
                }
            }
            return $productDataArray;
        } catch (\Exception $e) {
            $this->coveoLogger->error($e->getMessage());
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
     * @return bool
     */
    public function getSyncToCoveoSource($productDataArray, $apiUrl, $apiKey, $organizationId, $sourceId, $tableName = null)
    {
        try {
            $debugMode = $this->dataHelper->getDebugMode();
            $addOrUpdateArray[Data::ADDORUPDATE] = $productDataArray;
            $openStream = $this->coveoStreamApi->getOpenStream($apiUrl, $apiKey, $organizationId, $sourceId);
            if ($openStream != null) {
                $openStreamArray = json_decode($openStream);
                $this->coveoStreamApi->getAddUpdateStream($openStreamArray->uploadUri, $apiKey, json_encode($addOrUpdateArray));
                $closeStream = $this->coveoStreamApi->getCloseStream($apiUrl, $apiKey, $organizationId, $openStreamArray->streamId, $sourceId);
                if ($closeStream == 'null') {
                    if ($tableName) {
                        $this->updateSyncTableData($tableName);
                    }
                }
            }
            if ($debugMode == 1) {
                //$this->coveoLogger->info('Json Product Array : ' . json_encode($addOrUpdateArray));
            }
        } catch (\Exception $e) {
            $this->coveoLogger->error($e->getMessage());
        }
        return true;
    }

    /**
     * Delta Sync of product data to Coveo Sources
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
            $debugMode = $this->dataHelper->getDebugMode();
            $productDataArray = $this->getTableRecords($tableName, Data::PENDING, 'U');
            if (!empty($productDataArray)) {
                $getProductDataArray = array();
                $getNewProductDataArray = array();
                $updateProducts = array();
                foreach ($productDataArray as $productData) {
                    $productDataDecodeArray = (array)json_decode($productData[Data::JSON_STRING]);
                    $setProductDataArray = array();
                    $documentId = $productDataDecodeArray[Data::DOCUMENTID];
                    $updateProducts[] = $productData[Data::RECORD_ID];
                    if (array_key_exists(Data::NEW_RECORD, $productDataDecodeArray)) {
                        unset($productDataDecodeArray[Data::NEW_RECORD]);
                        $getNewProductDataArray[] = $productDataDecodeArray;
                        $setProductDataArray[Data::DOCUMENTID] = $documentId;
                        $setProductDataArray[Data::OPERATOR] = Data::FIELD_VALUE_REPLACE;
                        $setProductDataArray[Data::FIELD] = Data::EC_SKUS;
                        $setProductDataArray[Data::VALUE] = $productDataDecodeArray[Data::EC_SKUS];
                        $getProductDataArray[] = $setProductDataArray;
                    } else {
                        unset($productDataDecodeArray[Data::DOCUMENTID], $productDataDecodeArray[Data::PARMANENTID]);
                        if ($productDataDecodeArray[Data::OBJECTTYPE] == Data::PRODUCT) {
                            unset($productDataDecodeArray[Data::EC_PARENT_ID]);
                        }
                        foreach ($productDataDecodeArray as $key => $productDataDecode) {
                            $setProductDataArray[Data::DOCUMENTID] = $documentId;
                            $setProductDataArray[Data::OPERATOR] = Data::FIELD_VALUE_REPLACE;
                            $setProductDataArray[Data::FIELD] = $key;
                            $setProductDataArray[Data::VALUE] = $productDataDecode;
                            $getProductDataArray[] = $setProductDataArray;
                        }
                    }
                }
                $partialUpdateArray[Data::PARTIAL_UPDATE] = $getProductDataArray;
                if (!empty($getNewProductDataArray)) {
                    $addOrUpdateArray[Data::ADDORUPDATE] = $getNewProductDataArray;
                    $jsonArray = json_encode(array_merge($addOrUpdateArray, $partialUpdateArray), JSON_UNESCAPED_SLASHES);
                } else {
                    $jsonArray = json_encode($partialUpdateArray, JSON_UNESCAPED_SLASHES);
                }
                $openStream = $this->coveoStreamApi->getOpenFileContainer($apiUrl, $apiKey, $organizationId);
                if ($openStream != null) {
                    $openStreamArray = json_decode($openStream);
                    $this->coveoStreamApi->getFileUpdateContainer($openStreamArray->uploadUri, $jsonArray);
                    $closeStream = $this->coveoStreamApi->getCloseFileContainer($apiUrl, $apiKey, $organizationId, $openStreamArray->fileId, $sourceId);
                    if ($closeStream == 'null') {
                        if ($tableName) {
                            foreach ($updateProducts as $recordId) {
                                $this->updateSyncTableData($tableName, $recordId);
                            }
                        }
                    }
                }
            }
            if ($debugMode == 1) {
                //$this->coveoLogger->info('Json Product Array : ' . json_encode($addOrUpdateArray));
            }
        } catch (\Exception $e) {
            $this->coveoLogger->error($e->getMessage());
        }
        return true;
    }

    /**
     * Shared Catalog Data by Shared Catalog ID
     *
     * @param int $sharedCatalogId
     * @return array
     */
    public function getSharedCatalog($sharedCatalogId)
    {
        try {
            $connection = $this->resourceConnection->getConnection();
            $isTableExist = $connection->isTableExists(Data::SHARED_CATALOG_TABLE);
            $sharedCatalogArray[Data::SHAREDCATALOGDATA] = array();
            $sharedCatalogArray[Data::CREDENTIAL] = array();
            if ($isTableExist) {
                $select = $connection->select()
                    ->from(['SD' => Data::SHARED_CATALOG_TABLE], ['SD.' . Data::COVEO_API_KEY, 'SD.' . Data::COVEO_SOURCE_ID, 'SD.' . Data::NAME])
                    ->join(['SDP' => Data::SHARED_CATALOG_PRODUCT_ITEM_TABLE], 'SDP.' . Data::CUSTOMER_GROUP_ID . ' = SD.' . Data::CUSTOMER_GROUP_ID, ['SDP.' . Data::SKU])
                    ->where('SD.' . Data::ENTITY_ID . ' = ?', $sharedCatalogId);
                $sharedCatalogArray[Data::SHAREDCATALOGDATA] = $connection->fetchAll($select);
                $sharedCatalogArray[Data::CREDENTIAL] = $connection->fetchRow($select);
            }
            return $sharedCatalogArray;
        } catch (\Exception $e) {
            $this->coveoLogger->error($e->getMessage());
        }
    }

    /**
     * Shared Catalog Data
     *
     * @return array
     */
    public function getAllSharedCatalog()
    {
        try {
            $connection = $this->resourceConnection->getConnection();
            $isTableExist = $connection->isTableExists(Data::SHARED_CATALOG_TABLE);
            $sharedCatalogArray = array();
            if ($isTableExist) {
                $select = $connection->select()
                    ->from(Data::SHARED_CATALOG_TABLE);
                $sharedCatalogArray = $connection->fetchAll($select);
            }
            return $sharedCatalogArray;
        } catch (\Exception $e) {
            $this->coveoLogger->error($e->getMessage());
        }
    }

    /**
     * Update custom coveo sync table record
     *
     * @param int $tableName
     * @param int|null $recordId
     * @return bool
     */
    public function updateSyncTableData($tableName, $recordId = null)
    {
        try {
            $connection = $this->resourceConnection->getConnection();
            if ($recordId) {
                $tableData = $this->checkDataExist($tableName, null, null, null, $recordId);
                if (!empty($tableData)) {
                    $jsonArray = (array)json_decode($tableData[Data::JSON_STRING]);
                    if (array_key_exists(Data::NEW_RECORD, $jsonArray)) {
                        unset($jsonArray[Data::NEW_RECORD]);
                    }
                    $connection->update($connection->getTableName($tableName), [Data::SYNC_STATUS => Data::COMPLETED, Data::JSON_STRING => json_encode($jsonArray), Data::TIMESTAMP => $this->dateTime->gmtDate()], [Data::RECORD_ID . ' = ?' => $recordId]);
                }
            } else {
                $connection->update($connection->getTableName($tableName), [Data::SYNC_STATUS => Data::COMPLETED, Data::TIMESTAMP => $this->dateTime->gmtDate()], [Data::SYNC_STATUS . ' = ?' => Data::PENDING]);
            }
        } catch (\Exception $e) {
            $this->coveoLogger->error($e->getMessage());
        }
        return true;
    }

    /**
     * Check for data if exist or not
     *
     * @param string $tableName
     * @param string $sku
     * @param int $parentId
     * @param string|null $AllRow
     * @return array|null
     */
    public function checkDataExist($tableName, $sku, $parentId, $AllRow = null, $recordId = null)
    {
        try {
            $connection = $this->resourceConnection->getConnection();
            $select = $connection->select()
                ->from($tableName, [Data::PRODUCT_SKU, Data::PARENT_ID, Data::JSON_STRING, Data::RECORD_ID]);
            if ($sku) {
                $select->where(Data::PRODUCT_SKU . ' = ?', $sku);
            }
            if ($parentId) {
                $select->where(Data::PARENT_ID . ' = ?', $parentId);
            }
            if ($recordId) {
                $select->where(Data::RECORD_ID . ' = ?', $recordId);
            }
            if ($AllRow) {
                $recordArray = $connection->fetchAll($select);
            } else {
                $recordArray = $connection->fetchRow($select);
            }
            return $recordArray;
        } catch (\Exception $e) {
            $this->coveoLogger->error($e->getMessage());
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
                $productData = (array)json_decode($tableRecord[Data::JSON_STRING]);
                if (array_key_exists(Data::CAT . Data::STATUS, $productData)) {
                    $productData[Data::CAT . Data::STATUS] = 0;
                    $connection = $this->resourceConnection->getConnection();
                    $connection->update($connection->getTableName($tableName), [Data::SYNC_STATUS => Data::PENDING, Data::ACTION => 'D', Data::TIMESTAMP => $this->dateTime->gmtDate(), Data::JSON_STRING => json_encode($productData)], [Data::RECORD_ID . ' = ?' => $tableRecord[Data::RECORD_ID]]);
                    if ($productData[Data::OBJECTTYPE] == Data::PRODUCT) {
                        $productId = $productData[Data::PARMANENTID];
                        $tableChildRecordArray = $this->checkDataExist($tableName, null, $productId, 'All');
                        if (!empty($tableChildRecordArray)) {
                            foreach ($tableChildRecordArray as $tableChildRecord) {
                                $productChildData = (array)json_decode($tableChildRecord[Data::JSON_STRING]);
                                if (array_key_exists(Data::CAT . Data::STATUS, $productChildData)) {
                                    $productChildData[Data::CAT . Data::STATUS] = 0;
                                    $connection->update($connection->getTableName($tableName), [Data::SYNC_STATUS => Data::PENDING, Data::ACTION => 'D', Data::TIMESTAMP => $this->dateTime->gmtDate(), Data::JSON_STRING => json_encode($productChildData)], [Data::RECORD_ID . ' = ?' => $tableChildRecord[Data::RECORD_ID]]);
                                }
                            }
                        }
                    }

                }
            }
            return true;
        } catch (\Exception $e) {
            $this->coveoLogger->error($e->getMessage());
        }
    }

    /**
     * Get table record
     *
     * @param string $tableName
     * @param string|null $status
     * @return array|null
     */
    public function getTableRecords($tableName, $status = null, $action = null)
    {
        try {
            $connection = $this->resourceConnection->getConnection();
            $select = $connection->select()
                ->from($tableName);
            if ($status) {
                $select->where(Data::SYNC_STATUS . ' = ?', $status);
            }
            if ($action) {
                $select->where(Data::ACTION . ' = ?', $action);
            }
            $recordArray = $connection->fetchAll($select);
            return $recordArray;
        } catch (\Exception $e) {
            $this->coveoLogger->error($e->getMessage());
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
        }
    }

    /**
     * Disable deleted product to Coveo Sources
     *
     * @return bool
     */
    public function disableProductToCoveo($apiUrl, $apiKey, $organizationId, $sourceId, $tableName)
    {
        try {
            $productDataArray = $this->getTableRecords($tableName, Data::PENDING, 'D');
            if (!empty($productDataArray)) {
                $getProductDataArray = array();
                $updateProducts = array();
                $setProductDataArray = array();
                foreach ($productDataArray as $productData) {
                    $productDataDecodeArray = (array)json_decode($productData[Data::JSON_STRING]);
                    $updateProducts[] = $productData[Data::RECORD_ID];
                    $setProductDataArray[Data::DOCUMENTID] = $productDataDecodeArray[Data::DOCUMENTID];
                    $setProductDataArray[Data::OPERATOR] = Data::FIELD_VALUE_REPLACE;
                    $setProductDataArray[Data::FIELD] = Data::CAT . Data::STATUS;
                    $setProductDataArray[Data::VALUE] = 0;
                    $getProductDataArray[] = $setProductDataArray;
                }
                $partialUpdateArray[Data::PARTIAL_UPDATE] = $getProductDataArray;

                $openStream = $this->coveoStreamApi->getOpenFileContainer($apiUrl, $apiKey, $organizationId);
                if ($openStream != null) {
                    $openStreamArray = json_decode($openStream);
                    $this->coveoStreamApi->getFileUpdateContainer($openStreamArray->uploadUri, json_encode($partialUpdateArray, JSON_UNESCAPED_SLASHES));
                    $closeStream = $this->coveoStreamApi->getCloseFileContainer($apiUrl, $apiKey, $organizationId, $openStreamArray->fileId, $sourceId);
                    if ($closeStream == 'null') {
                        if ($tableName) {
                            foreach ($updateProducts as $recordId) {
                                $this->updateSyncTableData($tableName, $recordId);
                            }
                        }
                    }
                }
            }
        } catch (\Exception $e) {
            $this->coveoLogger->error($e->getMessage());
        }
    }

    /**
     * Delta Sync to Coveo
     *
     * @return void
     */
    public function deltaSyncToCoveo($sync)
    {
        try {
            foreach ($this->storeRepository->getList() as $store) {
                if ($store->getId() == 0) continue;
                $apiKey = $this->dataHelper->getApiKey($store->getId());
                $sourceId = $this->dataHelper->getSourceId($store->getId());
                $apiUrl = $this->dataHelper->getCategoryApiUrl($store->getId());
                $organizationId = $this->dataHelper->getOrganizationId($store->getId());
                $tableName = Data::COVEO_RECORD_TABLE . $store->getCode();
                if ($apiKey != '' && $sourceId != '') {
                    if ($sync == 'U') {
                        $this->getDeltaSyncToCoveoSource($apiUrl, $apiKey, $organizationId, $sourceId, $tableName);
                    }
                    if ($sync == 'D') {
                        $this->disableProductToCoveo($apiUrl, $apiKey, $organizationId, $sourceId, $tableName);
                    }
                }
            }
            $sharedCatalogData = $this->getAllSharedCatalog();
            if (!empty($sharedCatalogData)) {
                foreach ($sharedCatalogData as $sharedCatalog) {
                    $apiKey = $sharedCatalog[Data::COVEO_API_KEY];
                    $sourceId = $sharedCatalog[Data::COVEO_SOURCE_ID];
                    $apiUrl = $this->dataHelper->getCategoryApiUrl();
                    $organizationId = $this->dataHelper->getOrganizationId();
                    $tableName = Data::COVEO_RECORD_SHARED_CATALOG_TABLE . $sharedCatalog[Data::ENTITY_ID];
                    if ($apiKey != '' && $sourceId != '') {
                        if ($sync == 'U') {
                            $this->getDeltaSyncToCoveoSource($apiUrl, $apiKey, $organizationId, $sourceId, $tableName);
                        }
                        if ($sync == 'D') {
                            $this->disableProductToCoveo($apiUrl, $apiKey, $organizationId, $sourceId, $tableName);
                        }
                    }
                }
            }
        } catch (\Exception $e) {
            $this->coveoLogger->error($e->getMessage());
        }
    }

    /**
     * Manage Product Data Collection
     *
     * @param array $productCollectionArray
     * @param int $productId
     * @param string $sku
     * $param string $tableName
     * @return void
     */
    public function manageProductCollection($productCollectionArray, $productId, $sku, $tableName, $sharedCatalogPrice = null)
    {
        try {
            $parentProductArray = array();
            $childProductArray = array();
            $unsetChildArray = array();
            foreach ($productCollectionArray as $key => $productdata) {
                if ($key == Data::PARENT_PRODUCT_ARRAY) {
                    foreach ($productdata as $key => $product) {
                        if (count($product) > 2) {
                            $parentProductArray[Data::PARENT_PRODUCT_ARRAY][$key] = $product;
                        }
                    }
                }
                if ($key == Data::CHILD_PRODUCT_ARRAY) {
                    foreach ($productdata as $key => $product) {
                        $childProductArray[Data::CHILD_PRODUCT_ARRAY][$key] = $product;
                    }
                }
                if ($key == Data::UNSET_CHILD_ARRAY) {
                    foreach ($productdata as $key => $product) {
                        $unsetChildArray[Data::UNSET_CHILD_ARRAY][$key] = $product;
                    }
                }
            }
            if (array_key_exists(Data::CHILD_PRODUCT_ARRAY, $childProductArray)) {
                if (count($childProductArray[Data::CHILD_PRODUCT_ARRAY]) > 0) {
                    foreach ($childProductArray[Data::CHILD_PRODUCT_ARRAY] as $key => $productCollection) {
                        $keyArray = explode('_', $key);
                        if (array_key_exists($keyArray[0], $parentProductArray[Data::PARENT_PRODUCT_ARRAY])) {
                            $childProductArray[Data::CHILD_PRODUCT_ARRAY][$key] = $parentProductArray[Data::PARENT_PRODUCT_ARRAY][$keyArray[0]];
                            $childProductArray[Data::CHILD_PRODUCT_ARRAY][$key][Data::OBJECTTYPE] = Data::VARIANT;
                            $childProductArray[Data::CHILD_PRODUCT_ARRAY][$key][Data::EC_PARENT_ID] = $keyArray[1];
                        }
                    }
                }
            }
            if (array_key_exists(Data::UNSET_CHILD_ARRAY, $unsetChildArray)) {
                foreach ($unsetChildArray[Data::UNSET_CHILD_ARRAY] as $child) {
                    unset($parentProductArray[Data::PARENT_PRODUCT_ARRAY][$child]);
                }
            }
            $productDataArray = $parentProductArray[Data::PARENT_PRODUCT_ARRAY];
            $productConfigurableIDS = $this->dataHelper->getConfigurableParentIds($productId);
            $unsetArray = array();
            if (!empty($productConfigurableIDS)) {
                foreach ($productConfigurableIDS as $parentId) {
                    $unsetArray[$productId] = $productId;
                    $productDataArray[$sku . '_' . $parentId] = $productDataArray[$productId];
                    $productDataArray[$sku . '_' . $parentId][Data::OBJECTTYPE] = Data::VARIANT;
                    $productDataArray[$sku . '_' . $parentId][Data::EC_PARENT_ID] = $parentId;
                    $productDataArray[$sku . '_' . $parentId][Data::DOCUMENTID] = $productDataArray[$sku . '_' . $parentId][Data::DOCUMENTID] . '?' . Data::VARIANT . '=' . $productDataArray[$sku . '_' . $parentId][Data::EC_SKUS] . '_' . $productDataArray[$sku . '_' . $parentId][Data::EC_PARENT_ID];
                }
            }
            $productBundleIDS = $this->dataHelper->getBundleParentIds($productId);
            if (!empty($productBundleIDS)) {
                foreach ($productBundleIDS as $parentId) {
                    $unsetArray[$productId] = $productId;
                    $productDataArray[$sku . '_' . $parentId] = $productDataArray[$productId];
                    $productDataArray[$sku . '_' . $parentId][Data::OBJECTTYPE] = Data::VARIANT;
                    $productDataArray[$sku . '_' . $parentId][Data::EC_PARENT_ID] = $parentId;
                    $productDataArray[$sku . '_' . $parentId][Data::DOCUMENTID] = $productDataArray[$sku . '_' . $parentId][Data::DOCUMENTID] . '?' . Data::VARIANT . '=' . $productDataArray[$sku . '_' . $parentId][Data::EC_SKUS] . '_' . $productDataArray[$sku . '_' . $parentId][Data::EC_PARENT_ID];
                }
            }
            $productGroupIDS = $this->dataHelper->getGroupedParentIds($productId);
            if (!empty($productGroupIDS)) {
                foreach ($productGroupIDS as $parentId) {
                    $unsetArray[$productId] = $productId;
                    $productDataArray[$sku . '_' . $parentId] = $productDataArray[$productId];
                    $productDataArray[$sku . '_' . $parentId][Data::OBJECTTYPE] = Data::VARIANT;
                    $productDataArray[$sku . '_' . $parentId][Data::EC_PARENT_ID] = $parentId;
                    $productDataArray[$sku . '_' . $parentId][Data::DOCUMENTID] = $productDataArray[$sku . '_' . $parentId][Data::DOCUMENTID] . '?' . Data::VARIANT . '=' . $productDataArray[$sku . '_' . $parentId][Data::EC_SKUS] . '_' . $productDataArray[$sku . '_' . $parentId][Data::EC_PARENT_ID];
                }
            }
            if (!empty($unsetArray)) {
                foreach ($unsetArray as $child) {
                    unset($productDataArray[$child]);
                }
            }
            $dataArray = $this->getMergeParentChildData($productDataArray, $childProductArray, $tableName, 'DeltaSync', $sharedCatalogPrice);
        } catch (\Exception $e) {
            $this->coveoLogger->error($e->getMessage());
        }
    }

    /**
     * Shared Catalog SKUs by Shared Catalog ID
     *
     * @param int $sharedCatalogId
     * @return array
     */
    public function getSharedCatalogSkus($sharedCatalogId)
    {
        try {
            $connection = $this->resourceConnection->getConnection();
            $isTableExist = $connection->isTableExists(Data::SHARED_CATALOG_TABLE);
            $sharedCatalogSkuData = array();
            if ($isTableExist) {
                $select = $connection->select()
                    ->from(['SD' => Data::SHARED_CATALOG_TABLE], ['SDP.' . Data::SKU])
                    ->join(['SDP' => Data::SHARED_CATALOG_PRODUCT_ITEM_TABLE], 'SDP.' . Data::CUSTOMER_GROUP_ID . ' = SD.' . Data::CUSTOMER_GROUP_ID, ['SDP.' . Data::SKU])
                    ->where('SD.' . Data::ENTITY_ID . ' = ?', $sharedCatalogId);
                $sharedCatalogSkuData = $connection->fetchAll($select);
            }
            return $sharedCatalogSkuData;
        } catch (\Exception $e) {
            $this->coveoLogger->error($e->getMessage());
        }
    }

    /**
     * Unset Child from parent Product
     *
     * @param string $tableName
     * @param int $tableName
     * @param array $childProductArray
     * @return array
     */
    public function unsetChildFromParent($tableName, $parentId, $childProductArray)
    {
        try {
            $connection = $this->resourceConnection->getConnection();
            $select = $connection->select()
                ->from($tableName, [Data::PRODUCT_SKU, Data::PARENT_ID, Data::JSON_STRING, Data::RECORD_ID, Data::ACTION]);
            if ($parentId) {
                $select->where(Data::PARENT_ID . ' = ?', $parentId);
            }
            $tableRecordArray = $connection->fetchAll($select);
            if (!empty($tableRecordArray)) {
                foreach ($tableRecordArray as $tableRecord) {
                    $productCollection = $this->dataHelper->getProductsBySku($tableRecord[Data::PRODUCT_SKU]);
                    foreach ($productCollection as $product) {
                        $productDataDecodeArray = (array)json_decode($tableRecord[Data::JSON_STRING]);
                        if (array_key_exists(Data::CAT . Data::STATUS, $productDataDecodeArray)) {
                            if ($product->getStatus() == 1) {
                                $productDataDecodeArray[Data::CAT . Data::STATUS] = 1;
                                $connection->update($connection->getTableName($tableName), [Data::SYNC_STATUS => Data::PENDING, Data::ACTION => 'U', Data::TIMESTAMP => $this->dateTime->gmtDate(), Data::JSON_STRING => json_encode($productDataDecodeArray)], [Data::RECORD_ID . ' = ?' => $tableRecord[Data::RECORD_ID]]);
                            }
                            if ($product->getStatus() != 1 && $tableRecord[Data::ACTION] == 'U') {
                                $this->setDisableProduct($tableName, $tableRecord[Data::PRODUCT_SKU], $parentId);
                            }
                        }
                    }
                    if (!array_key_exists($tableRecord[Data::PRODUCT_SKU], $childProductArray)) {
                        $this->setDisableProduct($tableName, $tableRecord[Data::PRODUCT_SKU], $parentId);
                    }
                }
            }
        } catch (\Exception $e) {
            $this->coveoLogger->error($e->getMessage());
        }
    }
}
