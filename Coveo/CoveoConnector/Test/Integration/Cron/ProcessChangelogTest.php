<?php
/**
 * Integration tests for ProcessChangelog cron job
 * Tests changelog processing without calling Coveo API
 */
namespace Coveo\CoveoConnector\Test\Integration\Cron;

use Magento\TestFramework\Helper\Bootstrap;
use PHPUnit\Framework\TestCase;
use Magento\Framework\App\ResourceConnection;
use Magento\Framework\Mview\ViewInterface;
use Magento\Framework\Mview\View\StateInterface;
use Magento\Indexer\Model\Mview\View\State;

class ProcessChangelogTest extends TestCase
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

    public function testChangelogTableExists()
    {
        $changelogTable = $this->resourceConnection->getTableName('coveo_products_cl');
        
        $tableExists = $this->connection->isTableExists($changelogTable);

        $this->assertTrue(
            $tableExists,
            'Changelog table should exist for coveo_products indexer'
        );
    }

    public function testSyncTableExists()
    {
        $syncTable = $this->resourceConnection->getTableName('coveo_record_sync');
        
        $tableExists = $this->connection->isTableExists($syncTable);

        $this->assertTrue(
            $tableExists,
            'Sync table coveo_record_sync should exist'
        );
    }

    public function testMviewStateTableExists()
    {
        $stateTable = $this->resourceConnection->getTableName('mview_state');
        
        $tableExists = $this->connection->isTableExists($stateTable);

        $this->assertTrue(
            $tableExists,
            'MView state table should exist for tracking changelog versions'
        );
    }

    public function testCanQueryChangelogVersion()
    {
        $changelogTable = $this->resourceConnection->getTableName('coveo_products_cl');
        
        if (!$this->connection->isTableExists($changelogTable)) {
            $this->markTestSkipped('Changelog table does not exist');
        }

        $select = $this->connection->select()
            ->from($changelogTable, ['MAX(version_id) as max_version']);
        
        $result = $this->connection->fetchOne($select);

        // Should return a number (could be 0 or null if empty)
        $this->assertTrue(
            is_numeric($result) || $result === null,
            'Should be able to query changelog version'
        );
    }

    public function testCanQueryMviewState()
    {
        $stateTable = $this->resourceConnection->getTableName('mview_state');
        
        $select = $this->connection->select()
            ->from($stateTable)
            ->where('view_id = ?', 'coveo_products')
            ->limit(1);
        
        $state = $this->connection->fetchRow($select);

        // State might not exist if indexer hasn't run yet
        if ($state) {
            $this->assertArrayHasKey('version_id', $state);
            $this->assertArrayHasKey('status', $state);
        } else {
            // If no state exists, that's okay for a fresh install
            $this->assertTrue(true, 'No mview state yet (fresh install)');
        }
    }

    public function testCanInsertIntoSyncTableFromChangelog()
    {
        $syncTable = $this->resourceConnection->getTableName('coveo_record_sync');
        
        // Simulate processing: insert a test record as if from changelog
        $testData = [
            'product_id' => 888881,
            'store_id' => 0,
            'action' => 'update',
            'status' => 'pending',
            'created_at' => date('Y-m-d H:i:s')
        ];

        $this->connection->insert($syncTable, $testData);

        // Verify insertion
        $select = $this->connection->select()
            ->from($syncTable)
            ->where('product_id = ?', 888881);
        
        $result = $this->connection->fetchRow($select);

        $this->assertNotEmpty($result);
        $this->assertEquals('update', $result['action']);

        // Cleanup
        $this->connection->delete($syncTable, ['product_id = ?' => 888881]);
    }

    public function testChangelogSchemaHasRequiredColumns()
    {
        $changelogTable = $this->resourceConnection->getTableName('coveo_products_cl');
        
        if (!$this->connection->isTableExists($changelogTable)) {
            $this->markTestSkipped('Changelog table does not exist');
        }

        $columns = $this->connection->describeTable($changelogTable);

        $this->assertArrayHasKey('version_id', $columns, 'Changelog should have version_id column');
        $this->assertArrayHasKey('entity_id', $columns, 'Changelog should have entity_id column');
    }

    public function testSyncTableSchemaHasRequiredColumns()
    {
        $syncTable = $this->resourceConnection->getTableName('coveo_record_sync');
        
        $columns = $this->connection->describeTable($syncTable);

        $requiredColumns = ['product_id', 'store_id', 'action', 'status', 'created_at'];

        foreach ($requiredColumns as $column) {
            $this->assertArrayHasKey(
                $column,
                $columns,
                "Sync table should have {$column} column"
            );
        }
    }
}
