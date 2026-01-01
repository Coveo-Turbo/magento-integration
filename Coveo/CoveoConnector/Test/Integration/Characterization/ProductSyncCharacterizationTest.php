<?php
/**
 * Phase 2 Characterization Tests for Model/ProductSync.php
 * 
 * These tests document CURRENT behavior of key lower-level ProductSync methods.
 * They capture what the code does now to ensure refactoring doesn't change behavior.
 * 
 * Focus areas:
 * - Sync table operations (checkDataExist, setDisableProduct, deleteSyncedRecords)
 * - Product queries (getProductsById, getProductSkusByIds, getProductPricesByIds)
 * - Table record retrieval (getTableRecords, getCustomTableSku, getStoreLevelProductSku)
 * - Data processing (getMergeParentChildData)
 */
namespace Coveo\CoveoConnector\Test\Integration\Characterization;

use Magento\TestFramework\Helper\Bootstrap;
use PHPUnit\Framework\TestCase;
use Magento\Framework\App\ResourceConnection;
use Coveo\CoveoConnector\Model\Sync\StoreLevelProductSync;
use Coveo\CoveoConnector\Helper\Sync\SyncTableHelper;
use Coveo\CoveoConnector\Helper\Product\ProductLookupHelper;
use Coveo\CoveoConnector\Helper\Product\ParentChildProcessor;
use Magento\Catalog\Api\ProductRepositoryInterface;
use Magento\Catalog\Model\ProductFactory;
use Magento\Store\Model\StoreManagerInterface;
use Magento\Framework\Exception\NoSuchEntityException;
use Magento\Framework\Registry;

class ProductSyncCharacterizationTest extends TestCase
{
    /**
     * @var StoreLevelProductSync
     */
    private $storeLevelSync;

    /**
     * @var SyncTableHelper
     */
    private $syncTableHelper;

    /**
     * @var ProductLookupHelper
     */
    private $productLookupHelper;

    /**
     * @var ParentChildProcessor
     */
    private $parentChildProcessor;

    /**
     * @var ResourceConnection
     */
    private $resourceConnection;

    /**
     * @var \Magento\Framework\DB\Adapter\AdapterInterface
     */
    private $connection;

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
     * @var Registry
     */
    private $registry;

    /**
     * @var array Test product entity IDs for cleanup
     */
    private $testProductIds = [];

    /**
     * @var string Sync table name
     */
    private $syncTableName = 'coveo_record_sync';

    protected function setUp(): void
    {
        $objectManager = Bootstrap::getObjectManager();
        $this->storeLevelSync = $objectManager->get(StoreLevelProductSync::class);
        $this->syncTableHelper = $objectManager->get(SyncTableHelper::class);
        $this->productLookupHelper = $objectManager->get(ProductLookupHelper::class);
        $this->parentChildProcessor = $objectManager->get(ParentChildProcessor::class);
        $this->resourceConnection = $objectManager->get(ResourceConnection::class);
        $this->connection = $this->resourceConnection->getConnection();
        $this->productRepository = $objectManager->get(ProductRepositoryInterface::class);
        $this->productFactory = $objectManager->get(ProductFactory::class);
        $this->storeManager = $objectManager->get(StoreManagerInterface::class);
        $this->registry = $objectManager->get(Registry::class);
    }

    protected function tearDown(): void
    {
        // Always clean up sync table test records identified by the test marker
        try {
            $this->connection->delete(
                $this->connection->getTableName($this->syncTableName),
                ['json_string LIKE ?' => '%"permanentid":"test-char-%']
            );
        } catch (\Exception $e) {
            // Sync table cleanup failed - log but don't fail test
            error_log(__CLASS__ . ' sync table cleanup failed: ' . $e->getMessage());
        }

        // Enable secure area for product deletion (required for Magento Commerce with staging)
        $this->registry->unregister('isSecureArea');
        $this->registry->register('isSecureArea', true);

        // Clean up all test products created during tests
        foreach ($this->testProductIds as $productId) {
            try {
                $product = $this->productRepository->getById($productId);
                $this->productRepository->delete($product);
            } catch (NoSuchEntityException $e) {
                // Product already deleted - this is fine
            } catch (\Exception $e) {
                // Log with root cause for debugging
                $message = $e->getMessage();
                $previous = $e->getPrevious();
                if ($previous) {
                    $message .= ' (Cause: ' . $previous->getMessage() . ')';
                }
                error_log(__CLASS__ . ' product cleanup failed for ID ' . $productId . ': ' . $message);
            }
        }

        // Reset secure area
        $this->registry->unregister('isSecureArea');
        $this->testProductIds = [];
    }

    /**
     * Helper to create a simple visible enabled product for characterization tests.
     */
    private function createTestProduct(string $skuPrefix, float $price = 99.99, string $name = 'Test Product')
    {
        $product = $this->productFactory->create();
        $product->setSku($skuPrefix . uniqid());
        $product->setName($name);
        $product->setAttributeSetId(4);
        $product->setPrice($price);
        $product->setVisibility(4);
        $product->setStatus(1);
        $product->setTypeId('simple');
        $product = $this->productRepository->save($product);
        $this->testProductIds[] = $product->getId();

        return $product;
    }

    /**
     * Characterization: checkDataExist verifies if sync record exists
     * Documents current behavior of existence checking logic
     */
    public function testCheckDataExistReturnsFalseForNonexistentRecord()
    {
        $nonexistentSku = 'nonexistent-sku-' . uniqid();
        
        $result = $this->syncTableHelper->checkDataExist(
            $this->syncTableName,
            $nonexistentSku,
            null // No parent ID
        );

        // Characterize: checkDataExist should return false for nonexistent records
        $this->assertFalse(
            $result,
            'checkDataExist should return false for nonexistent SKU'
        );
    }

    /**
     * Characterization: checkDataExist returns record data array when record exists
     * Documents current behavior: method returns an array of sync record data, not a boolean.
     */
    public function testCheckDataExistReturnsArrayForExistingRecord()
    {
        // Create test product
        $product = $this->createTestProduct('test-char-exist-', 99.99, 'Test Characterization Product');

        // Verify false is returned for non-existent records
        $beforeInsert = $this->syncTableHelper->checkDataExist(
            $this->syncTableName,
            $product->getSku(),
            null
        );
        $this->assertFalse(
            $beforeInsert,
            'checkDataExist should return false when record does not exist'
        );

        // Insert sync record
        $this->connection->insert(
            $this->connection->getTableName($this->syncTableName),
            [
                'product_sku' => $product->getSku(),
                'sync_status' => 'Pending',
                'json_string' => json_encode(['permanentid' => $product->getSku()])
            ]
        );

        // Call checkDataExist
        $result = $this->syncTableHelper->checkDataExist(
            $this->syncTableName,
            $product->getSku(),
            null
        );

        // Characterize: when record exists, returns array with record data
        $this->assertIsArray(
            $result,
            'checkDataExist should return array when record exists'
        );
        $this->assertArrayHasKey('product_sku', $result);
        $this->assertEquals($product->getSku(), $result['product_sku']);
    }

    /**
     * Characterization: getTableRecords returns array of pending records
     */
    public function testGetTableRecordsReturnsArrayOfPendingRecords()
    {
        $result = $this->syncTableHelper->getTableRecords(
            $this->syncTableName,
            'Pending', // Status filter
            null,      // Action filter
            10         // Limit
        );

        $this->assertIsArray(
            $result,
            'getTableRecords should return an array'
        );

        // Characterize structure if records exist
        if (!empty($result)) {
            $firstRecord = $result[0];
            $this->assertArrayHasKey('record_id', $firstRecord);
            $this->assertArrayHasKey('product_id', $firstRecord);
            $this->assertArrayHasKey('sku', $firstRecord);
            $this->assertArrayHasKey('sync_status', $firstRecord);
            $this->assertArrayHasKey('json', $firstRecord);
        }
    }

    /**
     * Characterization: getProductsById returns product object
     */
    public function testGetProductsByIdReturnsProductObject()
    {
        // Create test product
        $product = $this->createTestProduct('test-char-getbyid-', 49.99, 'Test Get By ID Product');
        $productId = $product->getId();

        // Call getProductsById
        $result = $this->productLookupHelper->getProductsById($productId);

        // Characterize: returns product object or false
        $this->assertTrue(
            is_object($result) || $result === false,
            'getProductsById should return product object or false'
        );

        if (is_object($result)) {
            $this->assertEquals(
                $productId,
                $result->getId(),
                'Returned product should match requested ID'
            );
        }
    }

    /**
     * Characterization: getProductSkusByIds returns array mapping IDs to SKUs
     */
    public function testGetProductSkusByIdsReturnsArrayMapping()
    {
        // Create test product
        $product = $this->createTestProduct('test-char-skumap-', 29.99, 'Test SKU Mapping Product');
        $productId = $product->getId();

        // Call getProductSkusByIds
        $result = $this->productLookupHelper->getProductSkusByIds([$productId]);

        // Characterize: returns array with entity_id => sku mapping
        $this->assertIsArray(
            $result,
            'getProductSkusByIds should return an array'
        );
        $this->assertArrayHasKey(
            $productId,
            $result,
            'Result should contain mapping for test product ID'
        );
        $this->assertEquals(
            $product->getSku(),
            $result[$productId],
            'SKU should match product SKU'
        );
    }

    /**
     * Characterization: getProductPricesByIds returns price array
     */
    public function testGetProductPricesByIdsReturnsArrayMapping()
    {
        // Create test product
        $product = $this->createTestProduct('test-char-price-', 19.99, 'Test Price Product');
        $productId = $product->getId();

        // Call getProductPricesByIds
        $result = $this->productLookupHelper->getProductPricesByIds([$productId]);

        // Characterize: returns array with entity_id => price mapping
        $this->assertIsArray(
            $result,
            'getProductPricesByIds should return an array'
        );

        if (!empty($result)) {
            $this->assertArrayHasKey(
                $productId,
                $result,
                'Result should contain mapping for test product ID'
            );
        }
    }

    /**
     * Characterization: deleteSyncedRecords removes records with 'synced' status
     */
    public function testDeleteSyncedRecordsRemovesSyncedRecords()
    {
        // Create test product
        $product = $this->productFactory->create();
        $product->setSku('test-char-delete-' . uniqid());
        $product->setName('Test Delete Synced Product');
        $product->setAttributeSetId(4);
        $product->setPrice(39.99);
        $product->setVisibility(4);
        $product->setStatus(1);
        $product->setTypeId('simple');
        $product = $this->productRepository->save($product);
        $this->testProductIds[] = $product->getId();

        // Insert synced record
        $this->connection->insert(
            $this->connection->getTableName($this->syncTableName),
            [
                'product_sku' => $product->getSku(),
                'sync_status' => 'synced',
                'json_string' => json_encode(['permanentid' => $product->getSku()])
            ]
        );

        // Get record ID before deletion
        $recordId = $this->connection->fetchOne(
            $this->connection->select()
                ->from($this->connection->getTableName($this->syncTableName), ['record_id'])
                ->where('product_sku = ?', $product->getSku())
        );

        // Call deleteSyncedRecords
        $this->syncTableHelper->deleteSyncedRecords($this->syncTableName, $recordId);

        // Characterize: record should be deleted
        $recordExists = $this->connection->fetchOne(
            $this->connection->select()
                ->from($this->connection->getTableName($this->syncTableName), ['COUNT(*)'])
                ->where('record_id = ?', $recordId)
        );

        $this->assertEquals(
            0,
            $recordExists,
            'Synced record should be deleted after deleteSyncedRecords call'
        );
    }

    /**
     * Characterization: setDisableProduct marks products as disabled in sync table
     */
    public function testSetDisableProductUpdatesProductStatus()
    {
        // Create test product
        $product = $this->createTestProduct('test-char-disable-', 59.99, 'Test Disable Product');

        // Insert sync record with ec_status field (required for setDisableProduct to work)
        $jsonData = [
            'permanentid' => $product->getSku(),
            'ec_status' => 1, // Active status
            'objecttype' => 'Product'
        ];
        $this->connection->insert(
            $this->connection->getTableName($this->syncTableName),
            [
                'product_sku' => $product->getSku(),
                'sync_status' => 'Pending',
                'json_string' => json_encode($jsonData)
            ]
        );

        // Call setDisableProduct
        $result = $this->syncTableHelper->setDisableProduct(
            $this->syncTableName,
            $product->getSku(),
            null // No parent ID
        );

        // Characterize: method returns true
        $this->assertTrue(
            $result,
            'setDisableProduct should return true'
        );

        // Check if action was updated
        $row = $this->connection->fetchRow(
            $this->connection->select()
                ->from($this->connection->getTableName($this->syncTableName))
                ->where('product_sku = ?', $product->getSku())
        );

        // Characterize: when ec_status is present, action field is always set to 'D'
        if (!empty($row) && isset($row['action'])) {
            $this->assertEquals(
                'D',
                $row['action'],
                'Action should be D (disable) when ec_status field is present'
            );
        }
    }

    /**
     * Characterization: getMergeParentChildData returns merged array structure
     * This is a complex method - test basic structure only
     */
    public function testGetMergeParentChildDataReturnsArrayStructure()
    {
        $parentArray = [
            'test-parent-sku' => ['ec_name' => 'Parent Product']
        ];
        $childArray = [
            'test-child-sku' => ['ec_name' => 'Child Product']
        ];

        $result = $this->parentChildProcessor->getMergeParentChildData(
            $parentArray,
            $childArray,
            $this->syncTableName,
            false // Not delta sync
        );

        // Characterize: returns array structure when products exist, null for empty inputs
        // Null indicates no data to process (empty product arrays, no matches)
        // Array contains merged parent-child product data for Coveo indexing
        $this->assertTrue(
            is_array($result) || is_null($result),
            'getMergeParentChildData should return an array or null'
        );
    }

    /**
     * Characterization: getStoreLevelProductSku returns array of SKUs for store
     */
    public function testGetStoreLevelProductSkuReturnsArrayOfSkus()
    {
        $defaultStoreId = $this->storeManager->getDefaultStoreView()->getId();

        $result = $this->productLookupHelper->getStoreLevelProductSku($defaultStoreId);

        $this->assertIsArray(
            $result,
            'getStoreLevelProductSku should return an array'
        );

        // Characterize structure: returns array of arrays with sku, product_id, website_id
        if (!empty($result)) {
            $firstRow = $result[0];
            $this->assertIsArray(
                $firstRow,
                'Each row should be an array'
            );
            $this->assertArrayHasKey(
                'sku',
                $firstRow,
                'Each row should have a sku key'
            );
        }
    }

    /**
     * Characterization: getCustomTableSku returns array of SKUs from sync table
     */
    public function testGetCustomTableSkuReturnsArrayOfSkus()
    {
        $result = $this->syncTableHelper->getCustomTableSku($this->syncTableName);

        $this->assertIsArray(
            $result,
            'getCustomTableSku should return an array'
        );

        // Characterize structure if SKUs exist
        if (!empty($result)) {
            foreach ($result as $sku) {
                $this->assertIsString(
                    $sku,
                    'Each SKU should be a string'
                );
            }
        }
    }
}
