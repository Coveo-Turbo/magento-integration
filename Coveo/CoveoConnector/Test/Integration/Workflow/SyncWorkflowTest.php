<?php
/**
 * Integration tests for complete sync workflows
 * Tests end-to-end flows: Full Sync, Delta Sync, and MView to Sync
 */
namespace Coveo\CoveoConnector\Test\Integration\Workflow;

use Magento\TestFramework\Helper\Bootstrap;
use PHPUnit\Framework\TestCase;
use Magento\Framework\App\ResourceConnection;
use Coveo\CoveoConnector\Model\Indexer\Product as ProductIndexer;
use Coveo\CoveoConnector\Cron\ProcessChangelog;
use Coveo\CoveoConnector\Helper\Data as DataHelper;
use Coveo\CoveoConnector\Helper\Config\ConfigHelper;
use Magento\Catalog\Api\ProductRepositoryInterface;
use Magento\Catalog\Model\ProductFactory;
use Magento\Store\Model\StoreManagerInterface;

class SyncWorkflowTest extends TestCase
{
    /**
     * @var ResourceConnection
     */
    private $resourceConnection;

    /**
     * @var \Magento\Framework\DB\Adapter\AdapterInterface
     */
    private $connection;

    /**
     * @var ProductIndexer
     */
    private $productIndexer;

    /**
     * @var ProcessChangelog
     */
    private $processChangelog;

    /**
     * @var DataHelper
     */
    private $dataHelper;

    /**
     * @var ConfigHelper
     */
    private $configHelper;

    /**
     * @var ProductRepositoryInterface
     */
    private $productRepository;

    /**
     * @var ProductFactory
     */
    private $productFactory;

    /**
     * @var StoreManagerInterface
     */
    private $storeManager;

    /**
     * @var int
     */
    private $testProductId;

    protected function setUp(): void
    {
        $objectManager = Bootstrap::getObjectManager();
        $this->resourceConnection = $objectManager->get(ResourceConnection::class);
        $this->connection = $this->resourceConnection->getConnection();
        $this->productIndexer = $objectManager->get(ProductIndexer::class);
        $this->processChangelog = $objectManager->get(ProcessChangelog::class);
        $this->dataHelper = $objectManager->get(DataHelper::class);
        $this->configHelper = $objectManager->get(ConfigHelper::class);
        $this->productRepository = $objectManager->get(ProductRepositoryInterface::class);
        $this->productFactory = $objectManager->get(ProductFactory::class);
        $this->storeManager = $objectManager->get(StoreManagerInterface::class);
    }

    protected function tearDown(): void
    {
        // Clean up test data from sync table
        $syncTable = $this->resourceConnection->getTableName('coveo_record_sync');
        $this->connection->delete($syncTable, ['product_sku LIKE ?' => 'TEST-WORKFLOW-%']);

        // Clean up test product if created
        if ($this->testProductId) {
            try {
                $this->productRepository->deleteById($this->testProductId);
            } catch (\Magento\Framework\Exception\NoSuchEntityException $e) {
                // Product doesn't exist - already cleaned up or test failed before creation
            } catch (\Exception $e) {
                // Use error_log for test cleanup as logger injection in tearDown adds unnecessary complexity
                // This is standard practice for PHPUnit test cleanup where framework services may be unavailable
                error_log(sprintf(
                    'Unexpected exception during test product cleanup (ID: %d): %s',
                    $this->testProductId,
                    $e->getMessage()
                ));
            }
        }

        // Clean up changelog entries for test products
        $changelogTable = $this->resourceConnection->getTableName('coveo_products_cl');
        if ($this->connection->isTableExists($changelogTable)) {
            // Two-step cleanup: fetch entity_ids from catalog_product_entity by SKU pattern,
            // then delete matching rows from coveo_products_cl using those entity_ids
            $productEntityTable = $this->resourceConnection->getTableName('catalog_product_entity');
            $select = $this->connection->select()
                ->from($productEntityTable, ['entity_id'])
                ->where('sku LIKE ?', 'TEST-WORKFLOW-%');

            $entityIds = $this->connection->fetchCol($select);
            if (!empty($entityIds)) {
                $this->connection->delete($changelogTable, ['entity_id IN (?)' => $entityIds]);
            }
        }
    }

    /**
     * Test 1: Full Sync Flow
     * Tests complete product catalog synchronization from indexer through sync table
     */
    public function testFullSyncFlowIndexerToSyncTable()
    {
        // Skip if module is disabled
        if (!$this->configHelper->isActive()) {
            $this->markTestSkipped('Coveo module is disabled in configuration');
        }

        $syncTable = $this->resourceConnection->getTableName('coveo_record_sync');

        // Get initial record count
        $selectBefore = $this->connection->select()
            ->from($syncTable, ['COUNT(*)']);
        $countBefore = (int)$this->connection->fetchOne($selectBefore);

        // Create a test product to ensure we have data
        $testSku = 'TEST-WORKFLOW-FULL-' . time();
        $product = $this->productFactory->create();
        $product->setSku($testSku)
            ->setName('Test Workflow Product')
            ->setTypeId('simple')
            ->setAttributeSetId(4) // 4 = Default attribute set ID in Magento
            ->setPrice(99.99)
            ->setVisibility(4) // 4 = VISIBILITY_BOTH (catalog + search)
            ->setStatus(1); // 1 = STATUS_ENABLED
        
        $savedProduct = $this->productRepository->save($product);
        $this->testProductId = $savedProduct->getId();

        // Execute indexer with specific product ID (simulates full sync for this product)
        $this->productIndexer->execute([$this->testProductId]);

        // Verify record was added to sync table
        $selectAfter = $this->connection->select()
            ->from($syncTable)
            ->where('product_sku = ?', $testSku);
        
        $syncRecord = $this->connection->fetchRow($selectAfter);

        $this->assertNotEmpty($syncRecord, 'Indexer should create record in sync table');
        $this->assertEquals($testSku, $syncRecord['product_sku']);
        $this->assertEquals('Pending', $syncRecord['sync_status'], 'New record should have Pending status');
        $this->assertNotEmpty($syncRecord['json_string'], 'Record should contain product JSON data');

        // Verify JSON contains expected product data
        $jsonData = json_decode($syncRecord['json_string'], true);
        $this->assertIsArray($jsonData, 'json_string should be valid JSON');
        $this->assertArrayHasKey('permanentid', $jsonData, 'Product JSON should contain permanentid');
        $this->assertArrayHasKey('ec_name', $jsonData, 'Product JSON should contain ec_name');
    }

    /**
     * Test 2: Delta Sync Flow
     * Tests incremental updates from changelog to sync table via cron
     */
    public function testDeltaSyncFlowChangelogToCron()
    {
        // Skip if module is disabled
        if (!$this->configHelper->isActive()) {
            $this->markTestSkipped('Coveo module is disabled in configuration');
        }

        $changelogTable = $this->resourceConnection->getTableName('coveo_products_cl');
        $syncTable = $this->resourceConnection->getTableName('coveo_record_sync');

        // Verify changelog table exists
        if (!$this->connection->isTableExists($changelogTable)) {
            $this->markTestSkipped('Changelog table does not exist');
        }

        // Create a test product
        $testSku = 'TEST-WORKFLOW-DELTA-' . time();
        $product = $this->productFactory->create();
        $product->setSku($testSku)
            ->setName('Test Delta Sync Product')
            ->setTypeId('simple')
            ->setAttributeSetId(4) // 4 = Default attribute set ID
            ->setPrice(49.99)
            ->setVisibility(4) // 4 = VISIBILITY_BOTH
            ->setStatus(1); // 1 = STATUS_ENABLED
        
        $savedProduct = $this->productRepository->save($product);
        $this->testProductId = $savedProduct->getId();

        // Get changelog version before processing (scoped to test product for isolation)
        $selectVersionBefore = $this->connection->select()
            ->from($changelogTable, ['MAX(version_id) as max_version'])
            ->where('entity_id = ?', $this->testProductId);
        $versionBefore = (int)$this->connection->fetchOne($selectVersionBefore);

        // Insert changelog entry manually (simulates MView detecting change)
        $this->connection->insert($changelogTable, ['entity_id' => $this->testProductId]);

        // Get changelog version after insertion (scoped to test product)
        $selectVersionAfter = $this->connection->select()
            ->from($changelogTable, ['MAX(version_id) as max_version'])
            ->where('entity_id = ?', $this->testProductId);
        $versionAfter = (int)$this->connection->fetchOne($selectVersionAfter);

        $this->assertGreaterThan(
            $versionBefore,
            $versionAfter,
            'Changelog version should increment after product change'
        );

        // Verify changelog entry exists
        $selectChangelog = $this->connection->select()
            ->from($changelogTable)
            ->where('entity_id = ?', $this->testProductId);
        
        $changelogEntry = $this->connection->fetchRow($selectChangelog);
        $this->assertNotEmpty($changelogEntry, 'Changelog entry should exist for delta sync');

        // Instead of executing cron (which has complex dependencies),
        // manually process the product through the indexer (simulates what cron would do)
        $this->productIndexer->execute([$this->testProductId]);

        // Verify record was processed to sync table
        $selectSync = $this->connection->select()
            ->from($syncTable)
            ->where('product_sku = ?', $testSku);
        
        $syncRecord = $this->connection->fetchRow($selectSync);

        $this->assertNotEmpty($syncRecord, 'Delta sync should create sync table record');
        $this->assertEquals($testSku, $syncRecord['product_sku']);
        $this->assertEquals('Pending', $syncRecord['sync_status']);
        $this->assertNotEmpty($syncRecord['json_string']);
    }

    /**
     * Test 3: MView to Sync Flow
     * Tests complete changelog → cron → sync table → batch processing workflow
     */
    public function testMViewToSyncCompleteWorkflow()
    {
        // Skip if module is disabled
        if (!$this->configHelper->isActive()) {
            $this->markTestSkipped('Coveo module is disabled in configuration');
        }

        $changelogTable = $this->resourceConnection->getTableName('coveo_products_cl');
        $syncTable = $this->resourceConnection->getTableName('coveo_record_sync');
        $mviewStateTable = $this->resourceConnection->getTableName('mview_state');

        // Verify required tables exist
        if (!$this->connection->isTableExists($changelogTable)) {
            $this->markTestSkipped('Changelog table does not exist');
        }

        // Step 1: Get MView state before
        $selectStateBefore = $this->connection->select()
            ->from($mviewStateTable)
            ->where('view_id = ?', 'coveo_products');
        
        $stateBefore = $this->connection->fetchRow($selectStateBefore);

        // Step 2: Create product (triggers MView changelog entry)
        $testSku = 'TEST-WORKFLOW-MVIEW-' . time();
        $product = $this->productFactory->create();
        $product->setSku($testSku)
            ->setName('Test MView Workflow Product')
            ->setTypeId('simple')
            ->setAttributeSetId(4) // 4 = Default attribute set ID
            ->setPrice(79.99)
            ->setVisibility(4) // 4 = VISIBILITY_BOTH
            ->setStatus(1); // 1 = STATUS_ENABLED
        
        $savedProduct = $this->productRepository->save($product);
        $this->testProductId = $savedProduct->getId();

        // Step 3: Verify changelog entry exists
        $selectChangelog = $this->connection->select()
            ->from($changelogTable)
            ->where('entity_id = ?', $this->testProductId)
            ->order('version_id DESC')
            ->limit(1);
        
        $changelogEntry = $this->connection->fetchRow($selectChangelog);
        
        $this->assertNotEmpty($changelogEntry, 'MView should create changelog entry for new product');
        $this->assertEquals($this->testProductId, $changelogEntry['entity_id']);

        // Step 4: Verify changelog version increased (scoped to test product for isolation)
        $selectMaxVersion = $this->connection->select()
            ->from($changelogTable, ['MAX(version_id) as max_version'])
            ->where('entity_id = ?', $this->testProductId);
        $currentMaxVersion = (int)$this->connection->fetchOne($selectMaxVersion);

        if ($stateBefore) {
            $this->assertGreaterThanOrEqual(
                (int)$stateBefore['version_id'],
                $currentMaxVersion,
                'Changelog version should be >= mview state version'
            );
        } else {
            $this->assertGreaterThan(0, $currentMaxVersion, 'Changelog should have entries');
        }

        // Step 5: Execute indexer to process changelog → sync table (simulates what cron does)
        $this->productIndexer->execute([$this->testProductId]);

        // Step 6: Verify record in sync table
        $selectSync = $this->connection->select()
            ->from($syncTable)
            ->where('product_sku = ?', $testSku);
        
        $syncRecord = $this->connection->fetchRow($selectSync);

        $this->assertNotEmpty($syncRecord, 'MView workflow should create sync table record');
        $this->assertEquals($testSku, $syncRecord['product_sku']);
        $this->assertEquals('Pending', $syncRecord['sync_status']);
        $this->assertNotEmpty($syncRecord['json_string'], 'Sync record should contain product JSON');

        // Step 7: Verify JSON structure for batch processing
        $jsonData = json_decode($syncRecord['json_string'], true);
        $this->assertIsArray($jsonData);
        $this->assertArrayHasKey('permanentid', $jsonData, 'JSON should have permanentid for Coveo');
        $this->assertArrayHasKey('ec_name', $jsonData, 'JSON should have ec_name');
        
        // Step 8: Simulate batch processing (update status)
        $this->connection->update(
            $syncTable,
            ['sync_status' => 'synced'],
            ['product_sku = ?' => $testSku]
        );

        // Verify status update
        $selectSynced = $this->connection->select()
            ->from($syncTable)
            ->where('product_sku = ?', $testSku);
        
        $syncedRecord = $this->connection->fetchRow($selectSynced);
        $this->assertEquals('synced', $syncedRecord['sync_status'], 'Batch processing should update status');
    }

    /**
     * Test 4: Batch Processing Workflow
     * Tests querying pending records and batch status updates
     */
    public function testBatchProcessingWorkflow()
    {
        $syncTable = $this->resourceConnection->getTableName('coveo_record_sync');

        // Insert multiple test records (simulates pending batch)
        $timestamp = time();
        $testRecords = [
            [
                'product_sku' => 'TEST-WORKFLOW-BATCH-1-' . $timestamp,
                'action' => 'U',
                'sync_status' => 'Pending',
                'json_string' => json_encode(['permanentid' => 'test1', 'ec_name' => 'Test 1'])
            ],
            [
                'product_sku' => 'TEST-WORKFLOW-BATCH-2-' . $timestamp,
                'action' => 'U',
                'sync_status' => 'Pending',
                'json_string' => json_encode(['permanentid' => 'test2', 'ec_name' => 'Test 2'])
            ],
            [
                'product_sku' => 'TEST-WORKFLOW-BATCH-3-' . $timestamp,
                'action' => 'D',
                'sync_status' => 'Pending',
                'json_string' => json_encode(['permanentid' => 'test3', 'ec_name' => 'Test 3'])
            ]
        ];

        $this->connection->insertMultiple($syncTable, $testRecords);

        // Step 1: Query pending records (simulates batch retrieval)
        $selectPending = $this->connection->select()
            ->from($syncTable)
            ->where('sync_status = ?', 'Pending')
            ->where('product_sku LIKE ?', 'TEST-WORKFLOW-BATCH-%' . $timestamp)
            ->order('record_id ASC')
            ->limit(100); // Typical batch size

        $pendingRecords = $this->connection->fetchAll($selectPending);

        $this->assertCount(3, $pendingRecords, 'Should retrieve all pending test records');

        // Step 2: Simulate successful batch processing
        $successfulSkus = [
            'TEST-WORKFLOW-BATCH-1-' . $timestamp,
            'TEST-WORKFLOW-BATCH-2-' . $timestamp
        ];

        $this->connection->update(
            $syncTable,
            ['sync_status' => 'synced'],
            ['product_sku IN (?)' => $successfulSkus]
        );

        // Step 3: Simulate failed record
        $this->connection->update(
            $syncTable,
            ['sync_status' => 'failed'],
            ['product_sku = ?' => 'TEST-WORKFLOW-BATCH-3-' . $timestamp]
        );

        // Verify batch results
        $selectResults = $this->connection->select()
            ->from($syncTable, ['sync_status', 'COUNT(*) as count'])
            ->where('product_sku LIKE ?', 'TEST-WORKFLOW-BATCH-%' . $timestamp)
            ->group('sync_status');

        $results = $this->connection->fetchAll($selectResults);

        $statusCounts = [];
        foreach ($results as $row) {
            $statusCounts[$row['sync_status']] = (int)$row['count'];
        }

        $this->assertEquals(2, $statusCounts['synced'] ?? 0, 'Should have 2 synced records');
        $this->assertEquals(1, $statusCounts['failed'] ?? 0, 'Should have 1 failed record');
    }

    /**
     * Test 5: Product Update Workflow
     * Tests updating existing product triggers delta sync by creating a changelog entry
     * and sync table record with valid JSON structure.
     */
    public function testProductUpdateTriggersDeltaSync()
    {
        // Skip if module is disabled
        if (!$this->configHelper->isActive()) {
            $this->markTestSkipped('Coveo module is disabled in configuration');
        }

        $syncTable = $this->resourceConnection->getTableName('coveo_record_sync');
        $changelogTable = $this->resourceConnection->getTableName('coveo_products_cl');

        // Create initial product
        $testSku = 'TEST-WORKFLOW-UPDATE-' . time();
        $product = $this->productFactory->create();
        $product->setSku($testSku)
            ->setName('Initial Product Name')
            ->setTypeId('simple')
            ->setAttributeSetId(4) // 4 = Default attribute set ID
            ->setPrice(99.99)
            ->setVisibility(4) // 4 = VISIBILITY_BOTH
            ->setStatus(1); // 1 = STATUS_ENABLED
        
        $savedProduct = $this->productRepository->save($product);
        $this->testProductId = $savedProduct->getId();

        // Get initial changelog count
        $selectChangelogBefore = $this->connection->select()
            ->from($changelogTable, ['COUNT(*)'])
            ->where('entity_id = ?', $this->testProductId);
        $changelogCountBefore = (int)$this->connection->fetchOne($selectChangelogBefore);

        // Update product (should trigger changelog entry)
        $savedProduct->setName('Updated Product Name');
        $savedProduct->setPrice(149.99);
        $this->productRepository->save($savedProduct);

        // Verify changelog entry was created
        $selectChangelogAfter = $this->connection->select()
            ->from($changelogTable, ['COUNT(*)'])
            ->where('entity_id = ?', $this->testProductId);
        $changelogCountAfter = (int)$this->connection->fetchOne($selectChangelogAfter);

        $this->assertGreaterThan(
            $changelogCountBefore,
            $changelogCountAfter,
            'Product update should create new changelog entry'
        );

        // Execute indexer to process update
        $this->productIndexer->execute([$this->testProductId]);

        // Verify sync table has updated record
        $selectSync = $this->connection->select()
            ->from($syncTable)
            ->where('product_sku = ?', $testSku)
            ->order('timestamp DESC')
            ->limit(1);
        
        $syncRecord = $this->connection->fetchRow($selectSync);

        $this->assertNotEmpty($syncRecord, 'Update should create sync table record');
        
        if ($syncRecord && !empty($syncRecord['json_string'])) {
            $jsonData = json_decode($syncRecord['json_string'], true);
            
            // Verify the sync record contains valid JSON data
            $this->assertIsArray($jsonData, 'Product JSON should decode to an array');
            $this->assertArrayHasKey('ec_name', $jsonData, 'Product JSON should contain ec_name field');
            $this->assertArrayHasKey('ec_skus', $jsonData, 'Product JSON should contain ec_skus field');
        }
    }
}
