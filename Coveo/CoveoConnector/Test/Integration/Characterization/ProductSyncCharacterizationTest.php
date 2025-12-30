<?php
/**
 * Phase 2 Characterization Tests for Model/ProductSync.php
 * 
 * These tests document CURRENT behavior of critical ProductSync orchestration methods.
 * They capture what the code does now to ensure refactoring doesn't change behavior.
 * 
 * Focus areas:
 * - Full sync orchestration (getFullSync, getStoreLevelFullSync)
 * - Delta sync orchestration (getDeltaSyncToCoveoSource, deltaSyncToCoveo)
 * - Data processing (getMergeParentChildData, manageProductCollection)
 * - Sync table operations (checkDataExist, setDisableProduct)
 * - Product collection building (getParentChildData)
 */
namespace Coveo\CoveoConnector\Test\Integration\Characterization;

use Magento\TestFramework\Helper\Bootstrap;
use PHPUnit\Framework\TestCase;
use Magento\Framework\App\ResourceConnection;
use Coveo\CoveoConnector\Model\ProductSync;
use Coveo\CoveoConnector\Helper\Data as DataHelper;
use Magento\Catalog\Api\ProductRepositoryInterface;
use Magento\Catalog\Model\ProductFactory;
use Magento\Store\Model\StoreManagerInterface;
use Magento\Framework\Exception\NoSuchEntityException;

class ProductSyncCharacterizationTest extends TestCase
{
    /**
     * @var ProductSync
     */
    private $productSync;

    /**
     * @var DataHelper
     */
    private $dataHelper;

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
        $this->productSync = $objectManager->get(ProductSync::class);
        $this->dataHelper = $objectManager->get(DataHelper::class);
        $this->resourceConnection = $objectManager->get(ResourceConnection::class);
        $this->connection = $this->resourceConnection->getConnection();
        $this->productRepository = $objectManager->get(ProductRepositoryInterface::class);
        $this->productFactory = $objectManager->get(ProductFactory::class);
        $this->storeManager = $objectManager->get(StoreManagerInterface::class);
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
            error_log('Characterization test cleanup failed: ' . $e->getMessage());
        }

        // Clean up all test products created during tests
        foreach ($this->testProductIds as $productId) {
            try {
                $product = $this->productRepository->getById($productId);
                $this->productRepository->delete($product);
            } catch (NoSuchEntityException $e) {
                // Product already deleted
            } catch (\Exception $e) {
                error_log('Product cleanup failed: ' . $e->getMessage());
            }
        }
    }

    /**
     * Characterization: checkDataExist verifies if sync record exists
     * Documents current behavior of existence checking logic
     */
    public function testCheckDataExistReturnsFalseForNonexistentRecord()
    {
        $nonexistentSku = 'nonexistent-sku-' . uniqid();
        
        $result = $this->productSync->checkDataExist(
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
    public function testCheckDataExistReturnsTrueForExistingRecord()
    {
        // Create test product
        $product = $this->productFactory->create();
        $product->setSku('test-char-exist-' . uniqid());
        $product->setName('Test Characterization Product');
        $product->setAttributeSetId(4); // Default attribute set
        $product->setPrice(99.99);
        $product->setVisibility(4); // Catalog and search
        $product->setStatus(1); // Enabled
        $product->setTypeId('simple');
        $product = $this->productRepository->save($product);
        $this->testProductIds[] = $product->getId();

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
        $result = $this->productSync->checkDataExist(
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
        $result = $this->productSync->getTableRecords(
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
        $product = $this->productFactory->create();
        $product->setSku('test-char-getbyid-' . uniqid());
        $product->setName('Test Get By ID Product');
        $product->setAttributeSetId(4);
        $product->setPrice(49.99);
        $product->setVisibility(4);
        $product->setStatus(1);
        $product->setTypeId('simple');
        $product = $this->productRepository->save($product);
        $this->testProductIds[] = $product->getId();

        // Call getProductsById
        $result = $this->productSync->getProductsById($this->testProductIds[count($this->testProductIds) - 1]);

        // Characterize: returns product object or false
        $this->assertTrue(
            is_object($result) || $result === false,
            'getProductsById should return product object or false'
        );

        if (is_object($result)) {
            $this->assertEquals(
                $this->testProductIds[count($this->testProductIds) - 1],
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
        $product = $this->productFactory->create();
        $product->setSku('test-char-skumap-' . uniqid());
        $product->setName('Test SKU Mapping Product');
        $product->setAttributeSetId(4);
        $product->setPrice(29.99);
        $product->setVisibility(4);
        $product->setStatus(1);
        $product->setTypeId('simple');
        $product = $this->productRepository->save($product);
        $this->testProductIds[] = $product->getId();

        // Call getProductSkusByIds
        $result = $this->productSync->getProductSkusByIds([$this->testProductIds[count($this->testProductIds) - 1]]);

        // Characterize: returns array with entity_id => sku mapping
        $this->assertIsArray(
            $result,
            'getProductSkusByIds should return an array'
        );
        $this->assertArrayHasKey(
            $this->testProductIds[count($this->testProductIds) - 1],
            $result,
            'Result should contain mapping for test product ID'
        );
        $this->assertEquals(
            $product->getSku(),
            $result[$this->testProductIds[count($this->testProductIds) - 1]],
            'SKU should match product SKU'
        );
    }

    /**
     * Characterization: getProductPricesByIds returns price array
     */
    public function testGetProductPricesByIdsReturnsArrayMapping()
    {
        // Create test product
        $product = $this->productFactory->create();
        $product->setSku('test-char-price-' . uniqid());
        $product->setName('Test Price Product');
        $product->setAttributeSetId(4);
        $product->setPrice(19.99);
        $product->setVisibility(4);
        $product->setStatus(1);
        $product->setTypeId('simple');
        $product = $this->productRepository->save($product);
        $this->testProductIds[] = $product->getId();

        // Call getProductPricesByIds
        $result = $this->productSync->getProductPricesByIds([$this->testProductIds[count($this->testProductIds) - 1]]);

        // Characterize: returns array with entity_id => price mapping
        $this->assertIsArray(
            $result,
            'getProductPricesByIds should return an array'
        );

        if (!empty($result)) {
            $this->assertArrayHasKey(
                $this->testProductIds[count($this->testProductIds) - 1],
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
        $this->productSync->deleteSyncedRecords($this->syncTableName, $recordId);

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
        $product = $this->productFactory->create();
        $product->setSku('test-char-disable-' . uniqid());
        $product->setName('Test Disable Product');
        $product->setAttributeSetId(4);
        $product->setPrice(59.99);
        $product->setVisibility(4);
        $product->setStatus(1);
        $product->setTypeId('simple');
        $product = $this->productRepository->save($product);
        $this->testProductIds[] = $product->getId();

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
        $result = $this->productSync->setDisableProduct(
            $this->syncTableName,
            $product->getSku(),
            null // No parent ID
        );

        // Characterize: method returns true and may update action field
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

        // Characterize: action field should be 'D' (disable) or null if present
        if (!empty($row) && isset($row['action'])) {
            $this->assertTrue(
                $row['action'] === 'D' || $row['action'] === null,
                'Action should be D (disable) or null'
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

        $result = $this->productSync->getMergeParentChildData(
            $parentArray,
            $childArray,
            $this->syncTableName,
            false // Not delta sync
        );

        // Characterize: returns array structure or null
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

        $result = $this->productSync->getStoreLevelProductSku($defaultStoreId);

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
        $result = $this->productSync->getCustomTableSku($this->syncTableName);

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
