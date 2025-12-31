<?php
/**
 * Coveo Connector Shared Catalog Processor Helper
 *
 * Handles shared catalog data retrieval for B2B Commerce.
 * Provides Community Edition compatibility by returning empty results when
 * SharedCatalog tables don't exist.
 *
 * @category: Magento
 * @package: Coveo/CoveoConnector
 * @copyright: Copyright © 2025 Coveo Solutions Inc. All rights reserved.
 * @author: Coveo
 * @keywords: Module Coveo_CoveoConnector
 */

namespace Coveo\CoveoConnector\Helper\Product;

use Magento\Framework\App\Helper\AbstractHelper;
use Magento\Framework\App\Helper\Context;
use Magento\Framework\App\ResourceConnection;
use Coveo\CoveoConnector\Api\Constants;
use Coveo\CoveoConnector\Helper\Email\EmailHelper;
use Coveo\CoveoConnector\Logger\Logger as CoveoLogger;

/**
 * Class SharedCatalogProcessor
 *
 * Extracts shared catalog operations from ProductSync for better separation of concerns.
 * Handles B2B Commerce shared catalog data queries with Community Edition fallback.
 *
 * @package Coveo\CoveoConnector\Helper\Product
 */
class SharedCatalogProcessor extends AbstractHelper
{
    /**
     * @var ResourceConnection
     */
    private $resourceConnection;

    /**
     * @var EmailHelper
     */
    protected $emailHelper;

    /**
     * @var CoveoLogger
     */
    protected $coveoLogger;

    /**
     * SharedCatalogProcessor constructor.
     *
     * @param Context $context
     * @param ResourceConnection $resourceConnection
     * @param EmailHelper $emailHelper
     * @param CoveoLogger $coveoLogger
     */
    public function __construct(
        Context $context,
        ResourceConnection $resourceConnection,
        EmailHelper $emailHelper,
        CoveoLogger $coveoLogger
    ) {
        $this->resourceConnection = $resourceConnection;
        $this->emailHelper = $emailHelper;
        $this->coveoLogger = $coveoLogger;
        parent::__construct($context);
    }

    /**
     * Shared Catalog Data by Shared Catalog ID (Community Edition Compatible).
     *
     * @param int $sharedCatalogId
     * @return array|null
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
            return null;
        }
    }

    /**
     * Get all Shared Catalog Data (Community Edition Compatible).
     *
     * @return array|null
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
            return null;
        }
    }

    /**
     * Get Shared Catalog SKUs by Shared Catalog ID (Community Edition Compatible).
     *
     * @param int $sharedCatalogId
     * @return array|null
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
            return null;
        }
    }

    /**
     * Check if shared catalog table exists (B2B Commerce feature).
     *
     * @return bool
     */
    public function isSharedCatalogAvailable()
    {
        try {
            $connection = $this->resourceConnection->getConnection();
            return $connection->isTableExists(Constants::SHARED_CATALOG_TABLE);
        } catch (\Exception $e) {
            $this->coveoLogger->error($e->getMessage());
            return false;
        }
    }
}
