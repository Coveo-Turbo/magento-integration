<?php
/**
 * Integration tests for coveo_record_sync table operations
 * Tests actual database CRUD operations in Magento environment
 */
namespace Coveo\CoveoConnector\Test\Integration\Model;

use Magento\TestFramework\Helper\Bootstrap;
use PHPUnit\Framework\TestCase;
use Magento\Framework\App\ResourceConnection;

class SyncTableTest extends TestCase
{
    /**
     * @var ResourceConnection
     */
    private $resourceConnection;

    /**
     * @var \Magento\Framework\DB\Adapter\AdapterInterface
     */
    private $connection;

    protected function setUp(): void
    {
        $objectManager = Bootstrap::getObjectManager();
        $this->resourceConnection = $objectManager->get(ResourceConnection::class);
        $this->connection = $this->resourceConnection->getConnection();
    }

    protected function tearDown(): void
    {
        // Clean up test data
        $this->connection->delete(
            $this->resourceConnection->getTableName('coveo_record_sync'),
            ['product_sku LIKE ?' => 'TEST-SKU-%'] // Only cleanup test records
        );
    }

    public function testInsertRecordIntoSyncTable()
    {
        $tableName = $this->resourceConnection->getTableName('coveo_record_sync');
        
        $testData = [
            'product_sku' => 'TEST-SKU-991',
            'action' => 'U',
            'sync_status' => 'pending'
        ];

        $this->connection->insert($tableName, $testData);

        // Verify insertion
        $select = $this->connection->select()
            ->from($tableName)
            ->where('product_sku = ?', 'TEST-SKU-991');
        
        $result = $this->connection->fetchRow($select);

        $this->assertNotEmpty($result);
        $this->assertEquals('U', $result['action']);
        $this->assertEquals('pending', $result['sync_status']);
    }

    public function testUpdateRecordInSyncTable()
    {
        $tableName = $this->resourceConnection->getTableName('coveo_record_sync');
        
        // Insert test record
        $this->connection->insert($tableName, [
            'product_sku' => 'TEST-SKU-992',
            'action' => 'U',
            'sync_status' => 'pending'
        ]);

        // Update status
        $this->connection->update(
            $tableName,
            ['sync_status' => 'synced'],
            ['product_sku = ?' => 'TEST-SKU-992']
        );

        // Verify update
        $select = $this->connection->select()
            ->from($tableName)
            ->where('product_sku = ?', 'TEST-SKU-992');
        
        $result = $this->connection->fetchRow($select);

        $this->assertEquals('synced', $result['sync_status']);
    }

    public function testDeleteRecordFromSyncTable()
    {
        $tableName = $this->resourceConnection->getTableName('coveo_record_sync');
        
        // Insert test record
        $this->connection->insert($tableName, [
            'product_sku' => 'TEST-SKU-993',
            'action' => 'D',
            'sync_status' => 'pending'
        ]);

        // Delete record
        $this->connection->delete(
            $tableName,
            ['product_sku = ?' => 'TEST-SKU-993']
        );

        // Verify deletion
        $select = $this->connection->select()
            ->from($tableName)
            ->where('product_sku = ?', 'TEST-SKU-993');
        
        $result = $this->connection->fetchRow($select);

        $this->assertEmpty($result);
    }

    public function testQueryPendingRecords()
    {
        $tableName = $this->resourceConnection->getTableName('coveo_record_sync');
        
        // Insert multiple test records
        $this->connection->insert($tableName, [
            'product_sku' => 'TEST-SKU-994',
            'action' => 'U',
            'sync_status' => 'pending'
        ]);
        
        $this->connection->insert($tableName, [
            'product_sku' => 'TEST-SKU-995',
            'action' => 'U',
            'sync_status' => 'synced'
        ]);

        // Query only pending records
        $select = $this->connection->select()
            ->from($tableName)
            ->where('sync_status = ?', 'pending')
            ->where('product_sku LIKE ?', 'TEST-SKU-%');
        
        $results = $this->connection->fetchAll($select);

        $this->assertGreaterThanOrEqual(1, count($results));
        
        foreach ($results as $record) {
            $this->assertEquals('pending', $record['sync_status']);
        }
    }

    public function testBulkInsertRecords()
    {
        $tableName = $this->resourceConnection->getTableName('coveo_record_sync');
        
        $records = [
            [
                'product_sku' => 'TEST-SKU-996',
                'action' => 'U',
                'sync_status' => 'pending'
            ],
            [
                'product_sku' => 'TEST-SKU-997',
                'action' => 'U',
                'sync_status' => 'pending'
            ],
            [
                'product_sku' => 'TEST-SKU-998',
                'action' => 'U',
                'sync_status' => 'pending'
            ]
        ];

        $this->connection->insertMultiple($tableName, $records);

        // Verify all records were inserted
        $select = $this->connection->select()
            ->from($tableName, ['COUNT(*)'])
            ->where('product_sku IN (?)', ['TEST-SKU-996', 'TEST-SKU-997', 'TEST-SKU-998']);
        
        $count = $this->connection->fetchOne($select);

        $this->assertEquals(3, $count);
    }
}
