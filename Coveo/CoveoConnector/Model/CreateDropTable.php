<?php
/**
 * Coveo Connector Create or Drop custom table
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
use Magento\Framework\Setup\SchemaSetupInterface;
use Magento\Framework\DB\Adapter\AdapterInterface;
use Magento\Framework\DB\Ddl\Table;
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
     * @var CoveoLogger
     */
    protected $coveoLogger;

    /**
     * @param SchemaSetupInterface $setup
     * @param CoveoLogger $coveoLogger
     */
    public function __construct(
        SchemaSetupInterface $setup,
        CoveoLogger $coveoLogger
    )
    {
        $this->setup = $setup;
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
                    'record_id',
                    Table::TYPE_INTEGER,
                    null,
                    ['identity' => true, 'nullable' => false, 'primary' => true],
                    'Coveo Record Sync Id'
                )->addColumn(
                    'product_sku',
                    Table::TYPE_TEXT,
                    100,
                    ['nullable' => true, 'default' => null],
                    'Product SKU'
                )->addColumn(
                    'parent_id',
                    Table::TYPE_INTEGER,
                    null,
                    ['nullable' => true, 'default' => null],
                    'Parent Id'
                )->addColumn(
                    'sync_status',
                    Table::TYPE_TEXT,
                    10,
                    ['nullable' => true, 'default' => null],
                    'Sync Status'
                )->addColumn(
                    'json_string',
                    Table::TYPE_TEXT,
                    '2M',
                    ['nullable' => true, 'default' => null],
                    'Product JSON String'
                )->addColumn(
                    'action',
                    Table::TYPE_TEXT,
                    2,
                    ['nullable' => true, 'default' => null],
                    'Sync Action'
                )->addColumn(
                    'timestamp',
                    Table::TYPE_TIMESTAMP,
                    null,
                    ['nullable' => false, 'default' => Table::TIMESTAMP_INIT],
                    'Timestamp'
                )->addIndex(
                    $installer->getIdxName(
                        $storeTable,
                        ['record_id']
                    ),
                    ['record_id']
                )->addIndex(
                    $installer->getIdxName(
                        'product_sku_parent_id',
                        ['product_sku','parent_id'],
                        AdapterInterface::INDEX_TYPE_UNIQUE
                    ),
                    ['product_sku','parent_id'],
                    ['type' => AdapterInterface::INDEX_TYPE_UNIQUE]
                );
                $installer->getConnection()->createTable($table);
                $installer->endSetup();
            }
        } catch (\Exception $e) {
            $this->coveoLogger->error($e->getMessage());
        }
        return true;
    }

    /**
     * Drop Table
     *
     * @param string $tableName ]
     * @return boolean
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
        }
    }
}
