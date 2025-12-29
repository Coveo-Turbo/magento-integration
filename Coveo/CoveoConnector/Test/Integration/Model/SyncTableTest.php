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
            ['product_id >= ?' => 999990] // Only cleanup test records
        );
    }

    public function testInsertRecordIntoSyncTable()
    {
        $tableName = $this->resourceConnection->getTableName('coveo_record_sync');
        
        $testData = [
            'product_id' => 999991,
            'store_id' => 1,
            'action' => 'add',
            'status' => 'pending',
            'created_at' => date('Y-m-d H:i:s')
        ];

        $this->connection->insert($tableName, $testData);

        // Verify insertion
        $select = $this->connection->select()
            ->from($tableName)
            ->where('product_id = ?', 999991);
        
        $result = $this->connection->fetchRow($select);

        $this->assertNotEmpty($result);
        $this->assertEquals('add', $result['action']);
        $this->assertEquals('pending', $result['status']);
    }

    public function testUpdateRecordInSyncTable()
    {
        $tableName = $this->resourceConnection->getTableName('coveo_record_sync');
        
        // Insert test record
        $this->connection->insert($tableName, [
            'product_id' => 999992,
            'store_id' => 1,
            'action' => 'add',
            'status' => 'pending',
            'created_at' => date('Y-m-d H:i:s')
        ]);

        // Update status
        $this->connection->update(
            $tableName,
            ['status' => 'synced', 'synced_at' => date('Y-m-d H:i:s')],
            ['product_id = ?' => 999992]
        );

        // Verify update
        $select = $this->connection->select()
            ->from($tableName)
            ->where('product_id = ?', 999992);
        
        $result = $this->connection->fetchRow($select);

        $this->assertEquals('synced', $result['status']);
        $this->assertNotNull($result['synced_at']);
    }

    public function testDeleteRecordFromSyncTable()
    {
        $tableName = $this->resourceConnection->getTableName('coveo_record_sync');
        
        // Insert test record
        $this->connection->insert($tableName, [
            'product_id' => 999993,
            'store_id' => 1,
            'action' => 'delete',
            'status' => 'pending',
            'created_at' => date('Y-m-d H:i:s')
        ]);

        // Delete record
        $this->connection->delete(
            $tableName,
            ['product_id = ?' => 999993]
        );

        // Verify deletion
        $select = $this->connection->select()
            ->from($tableName)
            ->where('product_id = ?', 999993);
        
        $result = $this->connection->fetchRow($select);

        $this->assertEmpty($result);
    }

    public function testQueryPendingRecords()
    {
        $tableName = $this->resourceConnection->getTableName('coveo_record_sync');
        
        // Insert multiple test records
        $this->connection->insert($tableName, [
            'product_id' => 999994,
            'store_id' => 1,
            'action' => 'add',
            'status' => 'pending',
            'created_at' => date('Y-m-d H:i:s')
        ]);
        
        $this->connection->insert($tableName, [
            'product_id' => 999995,
            'store_id' => 1,
            'action' => 'update',
            'status' => 'synced',
            'created_at' => date('Y-m-d H:i:s')
        ]);

        // Query only pending records
        $select = $this->connection->select()
            ->from($tableName)
            ->where('status = ?', 'pending')
            ->where('product_id >= ?', 999990);
        
        $results = $this->connection->fetchAll($select);

        $this->assertGreaterThanOrEqual(1, count($results));
        
        foreach ($results as $record) {
            $this->assertEquals('pending', $record['status']);
        }
    }

    public function testBulkInsertRecords()
    {
        $tableName = $this->resourceConnection->getTableName('coveo_record_sync');
        
        $records = [
            [
                'product_id' => 999996,
                'store_id' => 1,
                'action' => 'add',
                'status' => 'pending',
                'created_at' => date('Y-m-d H:i:s')
            ],
            [
                'product_id' => 999997,
                'store_id' => 1,
                'action' => 'add',
                'status' => 'pending',
                'created_at' => date('Y-m-d H:i:s')
            ],
            [
                'product_id' => 999998,
                'store_id' => 1,
                'action' => 'add',
                'status' => 'pending',
                'created_at' => date('Y-m-d H:i:s')
            ]
        ];

        $this->connection->insertMultiple($tableName, $records);

        // Verify all records were inserted
        $select = $this->connection->select()
            ->from($tableName, ['COUNT(*)'])
            ->where('product_id IN (?)', [999996, 999997, 999998]);
        
        $count = $this->connection->fetchOne($select);

        $this->assertEquals(3, $count);
    }
}
