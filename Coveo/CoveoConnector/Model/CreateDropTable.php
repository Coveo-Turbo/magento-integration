<?php
/**
 * Coveo Connector Create or Drop custom table
 *
 * @category: Magento
 * @package: Coveo/CoveoConnector
 * @copyright: Copyright © 2022 Magento, Inc. All rights reserved.
 * SSee COPYING.txt for license details.
 * @author: Perficient and Coveo
 * @keywords: Module Coveo_CoveoConnector
 */

namespace Coveo\CoveoConnector\Model;

use Magento\Framework\Model\AbstractModel;
use Magento\Framework\Setup\SchemaSetupInterface;
use Magento\Framework\DB\Adapter\AdapterInterface;
use Magento\Framework\DB\Ddl\Table;
use Coveo\CoveoConnector\Helper\Email\EmailHelper;
use Coveo\CoveoConnector\Api\Constants;
use Coveo\CoveoConnector\Logger\Logger as CoveoLogger;

/**
 * Class CreateDropTable
 * @package Coveo\CoveoConnector\Model
 */
class CreateDropTable extends AbstractModel
{
    /**
     * @var SchemaSetupInterface
     */
    protected $setup;

    /**
     * @var EmailHelper
     */
    protected $emailHelper;

    /**
     * @var CoveoLogger
     */
    protected $coveoLogger;

    /**
     * @param SchemaSetupInterface $setup
     * @param EmailHelper $emailHelper
     * @param CoveoLogger $coveoLogger
     */
    public function __construct(
        SchemaSetupInterface $setup,
        EmailHelper $emailHelper,
        CoveoLogger $coveoLogger
    )
    {
        $this->setup = $setup;
        $this->emailHelper = $emailHelper;
        $this->coveoLogger = $coveoLogger;
    }

    /**
     * Create new table
     *
     * @param string $tableName
     * @return boolean
     */
    public function getCreateTable($tableName)
    {
        try {
            $installer = $this->setup;
            $installer->startSetup();
            if (!$installer->tableExists($tableName)) {
                $installer = $this->setup;
                $installer->startSetup();
                $storeTable = $installer->getTable($tableName);
                $table = $installer->getConnection()->newTable(
                    $storeTable
                )->addColumn(
                    Constants::RECORD_ID,
                    Table::TYPE_INTEGER,
                    null,
                    ['identity' => true, 'nullable' => false, 'primary' => true],
                    'Coveo Record Sync Id'
                )->addColumn(
                    Constants::PRODUCT_SKU,
                    Table::TYPE_TEXT,
                    100,
                    ['nullable' => true, 'default' => null],
                    'Product SKU'
                )->addColumn(
                    Constants::PARENT_ID,
                    Table::TYPE_INTEGER,
                    null,
                    ['nullable' => true, 'default' => null],
                    'Parent Id'
                )->addColumn(
                    Constants::SYNC_STATUS,
                    Table::TYPE_TEXT,
                    10,
                    ['nullable' => true, 'default' => null],
                    'Sync Status'
                )->addColumn(
                    Constants::JSON_STRING,
                    Table::TYPE_TEXT,
                    '2M',
                    ['nullable' => true, 'default' => null],
                    'Product JSON String'
                )->addColumn(
                    Constants::ACTION,
                    Table::TYPE_TEXT,
                    2,
                    ['nullable' => true, 'default' => null],
                    'Sync Action'
                )->addColumn(
                    Constants::TIMESTAMP,
                    Table::TYPE_TIMESTAMP,
                    null,
                    ['nullable' => false, 'default' => Table::TIMESTAMP_INIT],
                    'Timestamp'
                )->addIndex(
                    $installer->getIdxName(
                        $storeTable,
                        [Constants::RECORD_ID]
                    ),
                    [Constants::RECORD_ID]
                )->addIndex(
                    $installer->getIdxName(
                        'product_sku_parent_id',
                        [Constants::PRODUCT_SKU, Constants::PARENT_ID],
                        AdapterInterface::INDEX_TYPE_UNIQUE
                    ),
                    [Constants::PRODUCT_SKU, Constants::PARENT_ID],
                    ['type' => AdapterInterface::INDEX_TYPE_UNIQUE]
                );
                $installer->getConnection()->createTable($table);
                $installer->endSetup();
            }
        } catch (\Exception $e) {
            $this->coveoLogger->error($e->getMessage());
            $this->emailHelper->sendEmail($e->getMessage(), Constants::ERROR, null);
        }
        return true;
    }

    /**
     * Drop Table
     *
     * @param string $tableName ]
     * @return void
     */
    public function getDropTable($tableName)
    {
        try {
            $installer = $this->setup;
            $installer->startSetup();
            if ($installer->tableExists($tableName)) {
                $installer->getConnection()->dropTable($installer->getTable($tableName));
            }
            $installer->endSetup();
        } catch (\Exception $e) {
            $this->coveoLogger->error($e->getMessage());
            $this->emailHelper->sendEmail($e->getMessage(), Constants::ERROR, null);
        }
    }
}
