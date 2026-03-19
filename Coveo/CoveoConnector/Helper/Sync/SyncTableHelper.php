<?php
/**
 * Sync Table Helper
 *
 * Handles all CRUD operations for the Coveo sync table.
 * Extracted from ProductSync.php as part of refactoring effort.
 *
 * @category: Magento
 * @package: Coveo/CoveoConnector
 * @copyright: Copyright © 2022-2025 Magento, Inc. All rights reserved.
 * @author: Perficient and Coveo
 */

namespace Coveo\CoveoConnector\Helper\Sync;

use Magento\Framework\App\ResourceConnection;
use Magento\Framework\Stdlib\DateTime\DateTime;
use Coveo\CoveoConnector\Api\Constants;
use Coveo\CoveoConnector\Helper\Config\ConfigHelper;
use Coveo\CoveoConnector\Helper\Email\EmailHelper;
use Coveo\CoveoConnector\Logger\Logger as CoveoLogger;

/**
 * Class SyncTableHelper
 *
 * Provides methods for managing the Coveo sync table:
 * - Creating sync tables
 * - Querying records
 * - Checking if data exists
 * - Deleting synced records
 * - Purging tables before full sync
 * - Disabling products
 */
class SyncTableHelper
{
    /**
     * @var ResourceConnection
     */
    private $resourceConnection;

    /**
     * @var DateTime
     */
    private $dateTime;

    /**
     * @var ConfigHelper
     */
    private $configHelper;

    /**
     * @var EmailHelper
     */
    private $emailHelper;

    /**
     * @var CoveoLogger
     */
    private $coveoLogger;

    /**
     * Constructor
     *
     * @param ResourceConnection $resourceConnection
     * @param DateTime $dateTime
     * @param ConfigHelper $configHelper
     * @param EmailHelper $emailHelper
     * @param CoveoLogger $coveoLogger
     */
    public function __construct(
        ResourceConnection $resourceConnection,
        DateTime $dateTime,
        ConfigHelper $configHelper,
        EmailHelper $emailHelper,
        CoveoLogger $coveoLogger
    ) {
        $this->resourceConnection = $resourceConnection;
        $this->dateTime = $dateTime;
        $this->configHelper = $configHelper;
        $this->emailHelper = $emailHelper;
        $this->coveoLogger = $coveoLogger;
    }

    /**
     * Ensure sync table exists, create if missing
     *
     * @param string $tableName
     * @return void
     */
    public function ensureSyncTableExists($tableName)
    {
        try {
            $connection = $this->resourceConnection->getConnection();
            if (!$connection->isTableExists($tableName)) {
                $this->coveoLogger->info("Creating sync table: {$tableName}");
                $table = $connection->newTable($tableName)
                    ->addColumn(
                        Constants::RECORD_ID,
                        \Magento\Framework\DB\Ddl\Table::TYPE_INTEGER,
                        null,
                        ['identity' => true, 'nullable' => false, 'primary' => true],
                        'Coveo Record Sync Id'
                    )
                    ->addColumn(
                        Constants::PRODUCT_SKU,
                        \Magento\Framework\DB\Ddl\Table::TYPE_TEXT,
                        100,
                        ['nullable' => true, 'default' => null],
                        'Product SKU'
                    )
                    ->addColumn(
                        Constants::PARENT_ID,
                        \Magento\Framework\DB\Ddl\Table::TYPE_INTEGER,
                        null,
                        ['nullable' => true, 'default' => null],
                        'Parent Id'
                    )
                    ->addColumn(
                        Constants::SYNC_STATUS,
                        \Magento\Framework\DB\Ddl\Table::TYPE_TEXT,
                        10,
                        ['nullable' => true, 'default' => null],
                        'Sync Status'
                    )
                    ->addColumn(
                        Constants::JSON_STRING,
                        \Magento\Framework\DB\Ddl\Table::TYPE_TEXT,
                        '2M',
                        ['nullable' => true, 'default' => null],
                        'Product JSON String'
                    )
                    ->addColumn(
                        Constants::ACTION,
                        \Magento\Framework\DB\Ddl\Table::TYPE_TEXT,
                        2,
                        ['nullable' => true, 'default' => null],
                        'Sync Action'
                    )
                    ->addColumn(
                        Constants::TIMESTAMP,
                        \Magento\Framework\DB\Ddl\Table::TYPE_TIMESTAMP,
                        null,
                        ['nullable' => false, 'default' => \Magento\Framework\DB\Ddl\Table::TIMESTAMP_INIT],
                        'Timestamp'
                    )
                    ->addIndex(
                        $connection->getIndexName($tableName, [Constants::PRODUCT_SKU, Constants::PARENT_ID], \Magento\Framework\DB\Adapter\AdapterInterface::INDEX_TYPE_UNIQUE),
                        [Constants::PRODUCT_SKU, Constants::PARENT_ID],
                        ['type' => \Magento\Framework\DB\Adapter\AdapterInterface::INDEX_TYPE_UNIQUE]
                    );
                $connection->createTable($table);
                $this->coveoLogger->info("Sync table created: {$tableName}");
            }
        } catch (\Exception $e) {
            $this->coveoLogger->error("Error creating sync table: " . $e->getMessage());
        }
    }

    /**
     * Get table records
     *
     * @param string $tableName
     * @param string|null $status
     * @param string|null $action
     * @param int|null $limit
     * @return array|null
     */
    public function getTableRecords($tableName, $status = null, $action = null, $limit = null)
    {
        try {
            $recordArray = array();
            if ($tableName) {
                $connection = $this->resourceConnection->getConnection();
                $select = $connection->select()
                    ->from($tableName);
                if ($status) {
                    $select->where(Constants::SYNC_STATUS . ' = ?', $status);
                }
                if ($action) {
                    $select->where(Constants::ACTION . ' = ?', $action);
                }
                if ($limit) {
                    $select->limit($limit);
                }
                $recordArray = $connection->fetchAll($select);
            }

            return $recordArray;
        } catch (\Exception $e) {
            $this->coveoLogger->error($e->getMessage());
            $this->emailHelper->sendEmail($e->getMessage(), Constants::ERROR, null);            return [];        }
    }

    /**
     * Check if data exists
     *
     * @param string $tableName
     * @param string|null $sku
     * @param int|string|null $parentId Use Constants::PARENT_ID_IS_NULL to apply explicit parent_id IS NULL filter.
     * @param string|null $allRow
     * @param int|null $recordId
     * @return array|false|null
     */
    public function checkDataExist($tableName, $sku, $parentId, $allRow = null, $recordId = null)
    {
        try {
            $isNullParentFilter = ($parentId === Constants::PARENT_ID_IS_NULL);

            if (($sku === null || $sku === '') && ($parentId === null || $parentId === '') && !$recordId) {
                return false;
            }

            $connection = $this->resourceConnection->getConnection();
            $resolvedTableName = $connection->getTableName($tableName);
            $select = $connection->select()
                ->from($resolvedTableName, [Constants::PRODUCT_SKU, Constants::PARENT_ID, Constants::JSON_STRING, Constants::RECORD_ID]);
            if ($sku) {
                $select->where(Constants::PRODUCT_SKU . ' = ?', $sku);
            }
            if ($isNullParentFilter) {
                $select->where(Constants::PARENT_ID . ' IS NULL');
            } elseif ($parentId !== null && $parentId !== '') {
                $select->where(Constants::PARENT_ID . ' = ?', $parentId);
            }
            if ($recordId) {
                $select->where(Constants::RECORD_ID . ' = ?', $recordId);
            }
            if ($allRow) {
                $recordArray = $connection->fetchAll($select);
            } else {
                $recordArray = $connection->fetchRow($select);
            }
            return $recordArray;
        } catch (\Exception $e) {
            $this->coveoLogger->error($e->getMessage());
            $this->emailHelper->sendEmail($e->getMessage(), Constants::ERROR, null);
            return null;
        }
    }

    /**
     * Delete synced records from the sync table
     *
     * After successful sync to Coveo, records are deleted rather than marked
     * as "Completed" to keep the table clean and prevent unbounded growth.
     *
     * @param string $tableName
     * @param int|array|null $recordId Single record ID, array of record IDs, or null to delete all pending
     * @return bool
     */
    public function deleteSyncedRecords($tableName, $recordId = null)
    {
        try {
            $connection = $this->resourceConnection->getConnection();
            $table = $connection->getTableName($tableName);
            
            if ($recordId) {
                if (is_array($recordId)) {
                    // Batch delete multiple records
                    $deletedCount = $connection->delete($table, [Constants::RECORD_ID . ' IN (?)' => $recordId]);
                    if ($this->configHelper->getDebugMode() == 1) {
                        $this->coveoLogger->info("Deleted {$deletedCount} record(s) from sync table after successful sync");
                    }
                } else {
                    // Delete specific record after successful sync
                    $deletedCount = $connection->delete($table, [Constants::RECORD_ID . ' = ?' => $recordId]);
                    if ($this->configHelper->getDebugMode() == 1) {
                        $this->coveoLogger->info("Deleted {$deletedCount} record(s) with record_id {$recordId} from sync table after successful sync");
                    }
                }
            } else {
                // Delete all pending records (they were just synced)
                $deletedCount = $connection->delete($table, [Constants::SYNC_STATUS . ' = ?' => Constants::PENDING]);
                $this->coveoLogger->info("Deleted {$deletedCount} synced records from {$tableName}");
            }
        } catch (\Exception $e) {
            $this->coveoLogger->error($e->getMessage());
            $this->emailHelper->sendEmail($e->getMessage(), Constants::ERROR, null);
        }
        return true;
    }

    /**
     * Purge sync table BEFORE full sync starts
     * 
     * Full sync will push ALL products to Coveo, making any existing delta
     * sync records redundant. This clears the table so only changes made
     * DURING the full sync will remain for subsequent delta syncs.
     *
     * @param string $tableName
     * @return int Number of records purged
     */
    public function purgeSyncTableBeforeFullSync($tableName)
    {
        try {
            $connection = $this->resourceConnection->getConnection();
            $table = $connection->getTableName($tableName);
            
            // Count all records before purge
            $select = $connection->select()
                ->from($table, ['count' => new \Zend_Db_Expr('COUNT(*)')]);
            $totalRecords = (int)$connection->fetchOne($select);
            
            if ($totalRecords > 0) {
                // Delete ALL records - full sync will cover everything
                // Any new changes during sync will be added by observers
                $deletedCount = $connection->delete($table);
                
                $this->coveoLogger->info("Purged all {$deletedCount} records from {$tableName} before full sync");
                return $deletedCount;
            } else {
                $this->coveoLogger->info("Delta sync table {$tableName} already empty");
                return 0;
            }
        } catch (\Exception $e) {
            $this->coveoLogger->error("Error purging sync table before full sync: " . $e->getMessage());
            $this->emailHelper->sendEmail($e->getMessage(), Constants::ERROR, null);
            return 0;
        }
    }

    /**
     * Set product as disabled in the sync table
     *
     * @param string $tableName
     * @param string $sku
     * @param int|null $parentId
     * @return bool
     */
    public function setDisableProduct($tableName, $sku, $parentId = null)
    {
        try {
            $tableRecordArray = $this->checkDataExist($tableName, $sku, $parentId, 'All');
            if (!empty($tableRecordArray)) {
                $connection = $this->resourceConnection->getConnection();
                foreach ($tableRecordArray as $tableRecord) {
                    $productData = (array)json_decode($tableRecord[Constants::JSON_STRING]);
                    if (!array_key_exists(Constants::CAT . Constants::STATUS, $productData)) {
                        continue;
                    }

                    $productData[Constants::CAT . Constants::STATUS] = 0;
                    $connection->update(
                        $connection->getTableName($tableName),
                        [
                            Constants::SYNC_STATUS => Constants::PENDING,
                            Constants::ACTION => 'D',
                            Constants::TIMESTAMP => $this->dateTime->gmtDate(),
                            Constants::JSON_STRING => json_encode($productData)
                        ],
                        [Constants::RECORD_ID . ' = ?' => $tableRecord[Constants::RECORD_ID]]
                    );

                    if ($productData[Constants::OBJECTTYPE] == Constants::PRODUCT) {
                        $parentIdentifier = null;
                        if (!empty($productData[Constants::EC_ENTITY_ID])) {
                            $parentIdentifier = (int)$productData[Constants::EC_ENTITY_ID];
                        } elseif (!empty($productData[Constants::DOCUMENTID])
                            && preg_match('/^product:\/\/(\d+)/', (string)$productData[Constants::DOCUMENTID], $matches)) {
                            $parentIdentifier = (int)$matches[1];
                        } elseif (!empty($productData[Constants::PERMANENTID])
                            && ctype_digit((string)$productData[Constants::PERMANENTID])) {
                            // Backward compatibility for older payloads where permanentid carried entity_id.
                            $parentIdentifier = (int)$productData[Constants::PERMANENTID];
                        }

                        $tableChildRecordArray = [];
                        if ($parentIdentifier !== null) {
                            $tableChildRecordArray = $this->checkDataExist($tableName, null, $parentIdentifier, 'All');
                        }
                        if (!empty($tableChildRecordArray)) {
                            foreach ($tableChildRecordArray as $tableChildRecord) {
                                $productChildData = (array)json_decode($tableChildRecord[Constants::JSON_STRING]);
                                if (array_key_exists(Constants::CAT . Constants::STATUS, $productChildData)) {
                                    $productChildData[Constants::CAT . Constants::STATUS] = 0;
                                    $connection->update(
                                        $connection->getTableName($tableName),
                                        [
                                            Constants::SYNC_STATUS => Constants::PENDING,
                                            Constants::ACTION => 'D',
                                            Constants::TIMESTAMP => $this->dateTime->gmtDate(),
                                            Constants::JSON_STRING => json_encode($productChildData)
                                        ],
                                        [Constants::RECORD_ID . ' = ?' => $tableChildRecord[Constants::RECORD_ID]]
                                    );
                                }
                            }
                        }
                    }
                }
            }
            return true;
        } catch (\Exception $e) {
            $this->coveoLogger->error($e->getMessage());
            $this->emailHelper->sendEmail($e->getMessage(), Constants::ERROR, null);
            return false;
        }
    }

    /**
     * Get custom table SKUs
     *
     * Retrieves distinct product SKUs from a custom sync table.
     * Used primarily for shared catalog sync table operations.
     *
     * @param string $tableName
     * @return array
     */
    public function getCustomTableSku($tableName)
    {
        try {
            $connection = $this->resourceConnection->getConnection();
            $select = $connection->select()
                ->from($tableName, ['DISTINCT(' . Constants::PRODUCT_SKU . ')']);
            return $connection->fetchAll($select);
        } catch (\Exception $e) {
            $this->coveoLogger->error($e->getMessage());
            $this->emailHelper->sendEmail($e->getMessage(), Constants::ERROR, null);
            return [];
        }
    }
}
