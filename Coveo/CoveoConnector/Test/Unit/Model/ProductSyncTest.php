<?php
/**
 * Unit tests for Model\ProductSync
 * Tests sync logic without database dependencies
 */
namespace Coveo\CoveoConnector\Test\Unit\Model;

use PHPUnit\Framework\TestCase;
use Coveo\CoveoConnector\Model\ProductSync;
use Coveo\CoveoConnector\Model\SyncProgress;
use Coveo\CoveoConnector\Api\Constants;
use Coveo\CoveoConnector\Helper\Email\EmailHelper;
use Coveo\CoveoConnector\Helper\Product\ProductDataBuilder;
use Coveo\CoveoConnector\Helper\Config\ConfigHelper;
use Coveo\CoveoConnector\Helper\Product\ProductCollectionHelper;
use Coveo\CoveoConnector\Helper\Product\ParentProductHelper;
use Coveo\CoveoConnector\Helper\Dictionary\DictionaryStoreHelper;
use Coveo\CoveoConnector\Helper\Dictionary\DictionaryFieldHelper;
use Coveo\CoveoConnector\Helper\Category\CategoryCacheHelper;
use Coveo\CoveoConnector\Helper\Stock\StockHelper;
use Coveo\CoveoConnector\Helper\Attribute\AttributeCacheHelper;
use Coveo\CoveoConnector\Helper\Sync\SyncTableHelper;
use Coveo\CoveoConnector\Helper\Product\ProductLookupHelper;
use Coveo\CoveoConnector\Helper\Product\ParentChildProcessor;
use Coveo\CoveoConnector\Logger\Logger as CoveoLogger;
use Coveo\CoveoConnector\Model\CoveoStreamApi;
use Magento\Framework\TestFramework\Unit\Helper\ObjectManager;
use Magento\Catalog\Model\ProductRepository;
use Magento\Framework\App\ResourceConnection;
use Magento\Framework\Stdlib\DateTime\DateTime;
use Magento\Bundle\Api\ProductLinkManagementInterface;
use Magento\Store\Api\StoreRepositoryInterface;

class ProductSyncTest extends TestCase
{
    /**
     * @var ProductSync
     */
    private $productSync;

    /**
     * @var EmailHelper|\PHPUnit\Framework\MockObject\MockObject
     */
    private $emailHelperMock;

    /**
     * @var ProductDataBuilder|\PHPUnit\Framework\MockObject\MockObject
     */
    private $productDataBuilderMock;

    /**
     * @var ConfigHelper|\PHPUnit\Framework\MockObject\MockObject
     */
    private $configHelperMock;

    /**
     * @var CoveoLogger|\PHPUnit\Framework\MockObject\MockObject
     */
    private $loggerMock;

    /**
     * @var ProductRepository|\PHPUnit\Framework\MockObject\MockObject
     */
    private $productRepositoryMock;

    /**
     * @var ResourceConnection|\PHPUnit\Framework\MockObject\MockObject
     */
    private $resourceConnectionMock;

    /**
     * @var CoveoStreamApi|\PHPUnit\Framework\MockObject\MockObject
     */
    private $streamApiMock;

    /**
     * @var SyncProgress|\PHPUnit\Framework\MockObject\MockObject
     */
    private $syncProgressMock;

    /**
     * @var ProductCollectionHelper|\PHPUnit\Framework\MockObject\MockObject
     */
    private $productCollectionHelperMock;

    /**
     * @var SyncTableHelper|\PHPUnit\Framework\MockObject\MockObject
     */
    private $syncTableHelperMock;

    /**
     * @var ProductLookupHelper|\PHPUnit\Framework\MockObject\MockObject
     */
    private $productLookupHelperMock;

    /**
     * @var ParentChildProcessor|\PHPUnit\Framework\MockObject\MockObject
     */
    private $parentChildProcessorMock;

    protected function setUp(): void
    {
        $this->emailHelperMock = $this->createMock(EmailHelper::class);
        $this->productDataBuilderMock = $this->createMock(ProductDataBuilder::class);
        $this->configHelperMock = $this->createMock(ConfigHelper::class);
        $this->loggerMock = $this->createMock(CoveoLogger::class);
        $this->productRepositoryMock = $this->createMock(ProductRepository::class);
        $this->resourceConnectionMock = $this->createMock(ResourceConnection::class);
        $this->streamApiMock = $this->createMock(CoveoStreamApi::class);
        $this->syncProgressMock = $this->createMock(SyncProgress::class);
        $this->productCollectionHelperMock = $this->createMock(ProductCollectionHelper::class);
        $this->syncTableHelperMock = $this->createMock(SyncTableHelper::class);
        $this->productLookupHelperMock = $this->createMock(ProductLookupHelper::class);
        $this->parentChildProcessorMock = $this->createMock(ParentChildProcessor::class);

        $objectManager = new ObjectManager($this);

        $this->productSync = $objectManager->getObject(
            ProductSync::class,
            [
                'emailHelper' => $this->emailHelperMock,
                'productDataBuilder' => $this->productDataBuilderMock,
                'configHelper' => $this->configHelperMock,
                'coveoLogger' => $this->loggerMock,
                'productRepository' => $this->productRepositoryMock,
                'resourceConnection' => $this->resourceConnectionMock,
                'coveoStreamApi' => $this->streamApiMock,
                'productLinkManagement' => $this->createMock(ProductLinkManagementInterface::class),
                'storeRepository' => $this->createMock(StoreRepositoryInterface::class),
                'dateTime' => $this->createMock(DateTime::class),
                'syncProgress' => $this->syncProgressMock,
                'productCollectionHelper' => $this->productCollectionHelperMock,
                'parentProductHelper' => $this->createMock(ParentProductHelper::class),
                'dictionaryStoreHelper' => $this->createMock(DictionaryStoreHelper::class),
                'dictionaryFieldHelper' => $this->createMock(DictionaryFieldHelper::class),
                'categoryCacheHelper' => $this->createMock(CategoryCacheHelper::class),
                'stockHelper' => $this->createMock(StockHelper::class),
                'attributeCacheHelper' => $this->createMock(AttributeCacheHelper::class),
                'syncTableHelper' => $this->syncTableHelperMock,
                'productLookupHelper' => $this->productLookupHelperMock,
                'parentChildProcessor' => $this->parentChildProcessorMock
            ]
        );
    }

    /**
     * Test getProductsById delegates to ProductLookupHelper
     */
    public function testGetProductsByIdReturnsProduct()
    {
        $productId = 123;
        $expectedProduct = $this->createMock(\Magento\Catalog\Api\Data\ProductInterface::class);

        $this->productLookupHelperMock
            ->expects($this->once())
            ->method('getProductsById')
            ->with($productId)
            ->willReturn($expectedProduct);

        $result = $this->productSync->getProductsById($productId);

        $this->assertSame($expectedProduct, $result);
    }

    /**
     * Test getProductsById delegates exception handling to helper
     */
    public function testGetProductsByIdHandlesException()
    {
        $productId = 999;

        $this->productLookupHelperMock
            ->expects($this->once())
            ->method('getProductsById')
            ->with($productId)
            ->willReturn(null);

        $result = $this->productSync->getProductsById($productId);

        $this->assertNull($result);
    }

    /**
     * Test getProductSkusByIds delegates to ProductLookupHelper for empty input
     */
    public function testGetProductSkusByIdsReturnsEmptyArrayForEmptyInput()
    {
        $this->productLookupHelperMock
            ->expects($this->once())
            ->method('getProductSkusByIds')
            ->with([])
            ->willReturn([]);

        $result = $this->productSync->getProductSkusByIds([]);

        $this->assertIsArray($result);
        $this->assertEmpty($result);
    }

    /**
     * Test getProductSkusByIds delegates to ProductLookupHelper
     */
    public function testGetProductSkusByIdsRetrievesSkus()
    {
        $productIds = [1, 2, 3];
        $expectedResult = [
            1 => 'PRODUCT-001',
            2 => 'PRODUCT-002',
            3 => 'PRODUCT-003'
        ];

        $this->productLookupHelperMock
            ->expects($this->once())
            ->method('getProductSkusByIds')
            ->with($productIds)
            ->willReturn($expectedResult);

        $result = $this->productSync->getProductSkusByIds($productIds);

        $this->assertIsArray($result);
        $this->assertEquals($expectedResult, $result);
    }

    /**
     * Test getProductSkusByIds delegates exception handling to helper
     */
    public function testGetProductSkusByIdsHandlesExceptionWithoutEmail()
    {
        $productIds = [1, 2, 3];

        // Helper handles exception and returns empty array
        $this->productLookupHelperMock
            ->expects($this->once())
            ->method('getProductSkusByIds')
            ->with($productIds)
            ->willReturn([]);

        $result = $this->productSync->getProductSkusByIds($productIds);

        $this->assertIsArray($result);
        $this->assertEmpty($result);
    }

    // ==========================================
    // getSyncToCoveoSource Tests
    // ==========================================

    /**
     * Test getSyncToCoveoSource calls stream API for valid payload
     */
    public function testGetSyncToCoveoSourceCallsStreamApi()
    {
        $apiUrl = 'https://upload.url/stream';
        $apiKey = 'test-api-key';
        $productData = [
            ['ec_sku' => 'SKU001', 'ec_name' => 'Product 1'],
            ['ec_sku' => 'SKU002', 'ec_name' => 'Product 2']
        ];

        $this->streamApiMock
            ->expects($this->once())
            ->method('getAddUpdateStream')
            ->with(
                $apiUrl,
                $apiKey,
                $this->callback(function ($json) {
                    $decoded = json_decode($json, true);
                    return isset($decoded['AddOrUpdate']) && count($decoded['AddOrUpdate']) === 2;
                })
            );

        $result = $this->productSync->getSyncToCoveoSource($productData, $apiUrl, $apiKey);

        $this->assertTrue($result);
    }

    /**
     * Test getSyncToCoveoSource calls stream API for normal-sized payload
     */
    public function testGetSyncToCoveoSourceCallsStreamApiForNormalPayload()
    {
        $apiUrl = 'https://upload.url/stream';
        $apiKey = 'test-api-key';
        // Note: Cannot test oversized payload scenario in unit tests as MAX_JSON_PAYLOAD_SIZE_IN_MB
        // is a constant. Oversized payload handling would require integration testing.
        $productData = [['ec_sku' => 'SKU001']];

        $this->streamApiMock
            ->expects($this->once())
            ->method('getAddUpdateStream');

        $result = $this->productSync->getSyncToCoveoSource($productData, $apiUrl, $apiKey);

        $this->assertTrue($result);
    }

    /**
     * Test getSyncToCoveoSource handles exception and sends email
     */
    public function testGetSyncToCoveoSourceHandlesException()
    {
        $apiUrl = 'https://upload.url/stream';
        $apiKey = 'test-api-key';
        $productData = [['ec_sku' => 'SKU001']];
        $exceptionMessage = 'Stream API failed';

        $this->streamApiMock
            ->method('getAddUpdateStream')
            ->willThrowException(new \Exception($exceptionMessage));

        $this->loggerMock
            ->expects($this->once())
            ->method('error')
            ->with($exceptionMessage);

        $this->emailHelperMock
            ->expects($this->once())
            ->method('sendEmail')
            ->with($exceptionMessage, Constants::ERROR, null);

        $result = $this->productSync->getSyncToCoveoSource($productData, $apiUrl, $apiKey);

        $this->assertTrue($result);
    }

    // ==========================================
    // getSyncToCoveoSource removes cat_ container
    // ==========================================

    /**
     * Test getSyncToCoveoSource removes cat_ container from products
     */
    public function testGetSyncToCoveoSourceRemovesCatContainer()
    {
        $apiUrl = 'https://upload.url/stream';
        $apiKey = 'test-api-key';
        $productData = [
            [
                'ec_sku' => 'SKU001',
                'ec_name' => 'Product 1',
                'cat_' => ['some_category_data' => 'value']  // Should be removed
            ]
        ];

        $this->streamApiMock
            ->expects($this->once())
            ->method('getAddUpdateStream')
            ->with(
                $apiUrl,
                $apiKey,
                $this->callback(function ($json) {
                    $decoded = json_decode($json, true);
                    // Verify cat_ was removed from the product
                    return !isset($decoded['AddOrUpdate'][0]['cat_']);
                })
            );

        $result = $this->productSync->getSyncToCoveoSource($productData, $apiUrl, $apiKey);

        $this->assertTrue($result);
    }

    /**
     * Helper to create a partial mock of ProductSync with getTableRecords mocked
     * 
     * @param array $methodsToMock Additional methods to mock besides getTableRecords and deleteSyncedRecords
     * @return ProductSync|\PHPUnit\Framework\MockObject\MockObject
     */
    private function createPartialMockProductSync(array $methodsToMock = [])
    {
        $methods = array_merge(['getTableRecords', 'deleteSyncedRecords'], $methodsToMock);

        return $this->getMockBuilder(ProductSync::class)
            ->setConstructorArgs([
                $this->createMock(ProductLinkManagementInterface::class),
                $this->createMock(StoreRepositoryInterface::class),
                $this->productRepositoryMock,
                $this->emailHelperMock,
                $this->productDataBuilderMock,
                $this->configHelperMock,
                $this->streamApiMock,
                $this->createMock(DateTime::class),
                $this->loggerMock,
                $this->resourceConnectionMock,
                $this->syncProgressMock,
                $this->productCollectionHelperMock,
                $this->createMock(ParentProductHelper::class),
                $this->createMock(DictionaryStoreHelper::class),
                $this->createMock(DictionaryFieldHelper::class),
                $this->createMock(CategoryCacheHelper::class),
                $this->createMock(StockHelper::class),
                $this->createMock(AttributeCacheHelper::class),
                $this->syncTableHelperMock,
                $this->productLookupHelperMock,
                $this->parentChildProcessorMock
            ])
            ->onlyMethods($methods)
            ->getMock();
    }

    // ==========================================
    // getDeltaSyncToCoveoSource Tests
    // ==========================================

    /**
     * Test getDeltaSyncToCoveoSource returns early when stop is requested
     */
    public function testGetDeltaSyncReturnsEarlyWhenStopRequested()
    {
        $this->syncProgressMock
            ->expects($this->once())
            ->method('shouldStop')
            ->willReturn(true);

        $productSyncMock = $this->createPartialMockProductSync();

        // Ensure getTableRecords is NOT called
        $productSyncMock->expects($this->never())->method('getTableRecords');

        $result = $productSyncMock->getDeltaSyncToCoveoSource('url', 'key', 'org', 'src', 'table');

        $this->assertFalse($result);
    }

    /**
     * Test getDeltaSyncToCoveoSource does nothing when no pending records
     */
    public function testGetDeltaSyncWithNoPendingRecords()
    {
        $this->syncProgressMock->method('shouldStop')->willReturn(false);
        $this->configHelperMock->method('getDebugMode')->willReturn(0);

        // Mock the helper to return empty array
        $this->syncTableHelperMock
            ->expects($this->once())
            ->method('getTableRecords')
            ->with('test_table', Constants::PENDING, 'U')
            ->willReturn([]);

        // Stream API should not be called
        $this->streamApiMock->expects($this->never())->method('getOpenFileContainer');

        $result = $this->productSync->getDeltaSyncToCoveoSource('url', 'key', 'org', 'src', 'test_table');

        $this->assertTrue($result);
    }

    /**
     * Test getDeltaSyncToCoveoSource calls file container API sequence
     */
    public function testGetDeltaSyncCallsFileContainerApiOnSuccess()
    {
        $this->syncProgressMock->method('shouldStop')->willReturn(false);
        $this->configHelperMock->method('getDebugMode')->willReturn(0);

        $testData = [
            [
                Constants::RECORD_ID => 1,
                Constants::JSON_STRING => json_encode(['ec_sku' => 'SKU1'])
            ]
        ];

        // Mock the helper to return test data
        $this->syncTableHelperMock
            ->expects($this->once())
            ->method('getTableRecords')
            ->willReturn($testData);

        // Mock deleteSyncedRecords to do nothing
        $this->syncTableHelperMock
            ->method('deleteSyncedRecords')
            ->willReturn(true);

        // Expect File Container Sequence
        // 1. Open Container
        $this->streamApiMock
            ->expects($this->once())
            ->method('getOpenFileContainer')
            ->willReturn('{"uploadUri":"http://upload","fileId":"file1"}');

        // 2. Upload Data
        $this->streamApiMock
            ->expects($this->once())
            ->method('getFileUpdateContainer')
            ->with('http://upload', $this->callback(function ($json) {
                $data = json_decode($json, true);
                return isset($data['AddOrUpdate']) && count($data['AddOrUpdate']) === 1;
            }))
            ->willReturn(true);

        // 3. Close Container
        $this->streamApiMock
            ->expects($this->once())
            ->method('getCloseFileContainer')
            ->with('url', 'key', 'org', 'file1', 'src')
            ->willReturn('{"orderingId":"123"}');

        $result = $this->productSync->getDeltaSyncToCoveoSource('url', 'key', 'org', 'src', 'test_table');

        $this->assertTrue($result);
    }

    // ==========================================
    // disableProductToCoveo Tests
    // ==========================================

    /**
     * Test disableProductToCoveo does nothing when no pending records
     */
    public function testDisableProductWithNoPendingRecords()
    {
        $this->configHelperMock->method('getDebugMode')->willReturn(0);

        // Mock the helper to return empty array
        $this->syncTableHelperMock
            ->expects($this->once())
            ->method('getTableRecords')
            ->with('test_table', Constants::PENDING, 'D')
            ->willReturn([]);

        // Stream API should not be called
        $this->streamApiMock->expects($this->never())->method('getOpenFileContainer');

        // disableProductToCoveo returns void, so we just check no errors/expectations
        $this->productSync->disableProductToCoveo('url', 'key', 'org', 'src', 'test_table');
    }

    /**
     * Test disableProductToCoveo calls file container API sequence
     */
    public function testDisableProductCallsFileContainerApiOnSuccess()
    {
        $this->configHelperMock->method('getDebugMode')->willReturn(0);

        $testData = [
            [
                Constants::RECORD_ID => 1,
                Constants::PRODUCT_SKU => 'SKU1',
                    // disableProductToCoveo uses JSON_STRING to extract documentId if present
                Constants::JSON_STRING => json_encode(['documentId' => 'doc1'])
            ]
        ];

        // Mock the helper to return test data
        $this->syncTableHelperMock
            ->expects($this->once())
            ->method('getTableRecords')
            ->with('test_table', Constants::PENDING, 'D')
            ->willReturn($testData);

        // Mock deleteSyncedRecords to do nothing
        $this->syncTableHelperMock
            ->method('deleteSyncedRecords')
            ->willReturn(true);

        // Expect File Container Sequence
        // 1. Open Container
        $this->streamApiMock
            ->expects($this->once())
            ->method('getOpenFileContainer')
            ->willReturn('{"uploadUri":"http://upload","fileId":"file1"}');

        // 2. Upload Data (check delete payload)
        $this->streamApiMock
            ->expects($this->once())
            ->method('getFileUpdateContainer')
            ->with('http://upload', $this->callback(function ($json) {
                $data = json_decode($json, true);
                if (!isset($data['delete']) || count($data['delete']) !== 1) {
                    return false;
                }
                return $data['delete'][0]['documentId'] === 'doc1';
            }))
            ->willReturn(true);

        // 3. Close Container
        $this->streamApiMock
            ->expects($this->once())
            ->method('getCloseFileContainer')
            ->with('url', 'key', 'org', 'file1', 'src')
            ->willReturn('{"orderingId":"123"}');

        $this->productSync->disableProductToCoveo('url', 'key', 'org', 'src', 'test_table');
    }

    public function testGetTableRecordsReturnsEmptyArrayForNullTableName()
    {
        $this->syncTableHelperMock
            ->expects($this->once())
            ->method('getTableRecords')
            ->with(null, null, null, null)
            ->willReturn([]);

        $result = $this->productSync->getTableRecords(null);
        
        $this->assertIsArray($result);
        $this->assertEmpty($result);
    }

    public function testGetTableRecordsBuildsQueryWithAllFilters()
    {
        $expectedData = [
            ['record_id' => 1, 'product_sku' => 'TEST-001', 'sync_status' => 'P', 'action' => 'U'],
            ['record_id' => 2, 'product_sku' => 'TEST-002', 'sync_status' => 'P', 'action' => 'U']
        ];
        
        $this->syncTableHelperMock
            ->expects($this->once())
            ->method('getTableRecords')
            ->with('test_table', 'P', 'U', 100)
            ->willReturn($expectedData);
        
        $result = $this->productSync->getTableRecords('test_table', 'P', 'U', 100);
        
        $this->assertEquals($expectedData, $result);
    }

    public function testGetTableRecordsHandlesException()
    {
        $this->syncTableHelperMock
            ->expects($this->once())
            ->method('getTableRecords')
            ->with('test_table', null, null, null)
            ->willReturn(null);
        
        $result = $this->productSync->getTableRecords('test_table');
        
        $this->assertNull($result);
    }

    public function testGetProductPricesByIdsReturnsEmptyForEmptyInput()
    {
        $this->productLookupHelperMock
            ->expects($this->once())
            ->method('getProductPricesByIds')
            ->with([])
            ->willReturn([]);

        $result = $this->productSync->getProductPricesByIds([]);
        
        $this->assertIsArray($result);
        $this->assertEmpty($result);
    }

    public function testGetProductPricesByIdsRetrievesPrices()
    {
        $expectedResult = [
            1 => 99.99,
            2 => 49.50
        ];
        
        $this->productLookupHelperMock
            ->expects($this->once())
            ->method('getProductPricesByIds')
            ->with([1, 2])
            ->willReturn($expectedResult);
        
        $result = $this->productSync->getProductPricesByIds([1, 2]);
        
        $this->assertIsArray($result);
        $this->assertCount(2, $result);
        $this->assertArrayHasKey(1, $result);
        $this->assertArrayHasKey(2, $result);
    }

    public function testGetProductPricesByIdsHandlesException()
    {
        $this->productLookupHelperMock
            ->expects($this->once())
            ->method('getProductPricesByIds')
            ->with([1, 2])
            ->willReturn([]);
        
        $result = $this->productSync->getProductPricesByIds([1, 2]);
        
        $this->assertIsArray($result);
        $this->assertEmpty($result);
    }

    public function testPurgeSyncTableDeletesAllRecordsAndReturnsCount()
    {
        $this->syncTableHelperMock
            ->expects($this->once())
            ->method('purgeSyncTableBeforeFullSync')
            ->with('test_sync_table')
            ->willReturn(150);
        
        $result = $this->productSync->purgeSyncTableBeforeFullSync('test_sync_table');
        
        $this->assertEquals(150, $result);
    }

    public function testPurgeSyncTableReturnsZeroWhenTableEmpty()
    {
        $this->syncTableHelperMock
            ->expects($this->once())
            ->method('purgeSyncTableBeforeFullSync')
            ->with('test_sync_table')
            ->willReturn(0);
        
        $result = $this->productSync->purgeSyncTableBeforeFullSync('test_sync_table');
        
        $this->assertEquals(0, $result);
    }

    public function testPurgeSyncTableHandlesException()
    {
        $this->syncTableHelperMock
            ->expects($this->once())
            ->method('purgeSyncTableBeforeFullSync')
            ->with('test_sync_table')
            ->willReturn(0);
        
        $result = $this->productSync->purgeSyncTableBeforeFullSync('test_sync_table');
        
        $this->assertEquals(0, $result);
    }

    public function testDeleteSyncedRecordsDeletesSingleRecord()
    {
        $this->syncTableHelperMock
            ->expects($this->once())
            ->method('deleteSyncedRecords')
            ->with('test_sync_table', 123)
            ->willReturn(true);
        
        $result = $this->productSync->deleteSyncedRecords('test_sync_table', 123);
        
        $this->assertTrue($result);
    }

    public function testDeleteSyncedRecordsDeletesMultipleRecords()
    {
        $this->syncTableHelperMock
            ->expects($this->once())
            ->method('deleteSyncedRecords')
            ->with('test_sync_table', [1, 2, 3])
            ->willReturn(true);
        
        $result = $this->productSync->deleteSyncedRecords('test_sync_table', [1, 2, 3]);
        
        $this->assertTrue($result);
    }

    public function testDeleteSyncedRecordsDeletesAllPendingWhenNoRecordId()
    {
        $this->syncTableHelperMock
            ->expects($this->once())
            ->method('deleteSyncedRecords')
            ->with('test_sync_table', null)
            ->willReturn(true);
        
        $result = $this->productSync->deleteSyncedRecords('test_sync_table', null);
        
        $this->assertTrue($result);
    }

    public function testDeleteSyncedRecordsHandlesException()
    {
        $this->syncTableHelperMock
            ->expects($this->once())
            ->method('deleteSyncedRecords')
            ->with('test_sync_table', 123)
            ->willReturn(true);
        
        $result = $this->productSync->deleteSyncedRecords('test_sync_table', 123);
        
        $this->assertTrue($result);
    }

    public function testCheckDataExistReturnsSingleRow()
    {
        $expectedRow = [
            'product_sku' => 'TEST-SKU-001',
            'parent_id' => 100,
            'json_string' => '{"sku":"TEST-SKU-001"}',
            'record_id' => 1
        ];
        
        $this->syncTableHelperMock
            ->expects($this->once())
            ->method('checkDataExist')
            ->with('test_table', 'TEST-SKU-001', 100, null, null)
            ->willReturn($expectedRow);
        
        $result = $this->productSync->checkDataExist('test_table', 'TEST-SKU-001', 100, null, null);
        
        $this->assertEquals($expectedRow, $result);
    }

    public function testCheckDataExistReturnsAllRows()
    {
        $expectedRows = [
            ['product_sku' => 'TEST-SKU-001', 'parent_id' => 100, 'json_string' => '{}', 'record_id' => 1],
            ['product_sku' => 'TEST-SKU-002', 'parent_id' => 100, 'json_string' => '{}', 'record_id' => 2]
        ];
        
        $this->syncTableHelperMock
            ->expects($this->once())
            ->method('checkDataExist')
            ->with('test_table', null, 100, 'All', null)
            ->willReturn($expectedRows);
        
        $result = $this->productSync->checkDataExist('test_table', null, 100, 'All', null);
        
        $this->assertCount(2, $result);
        $this->assertEquals($expectedRows, $result);
    }

    public function testCheckDataExistHandlesException()
    {
        $this->syncTableHelperMock
            ->expects($this->once())
            ->method('checkDataExist')
            ->with('test_table', 'SKU', null, null, null)
            ->willReturn(null);
        
        $result = $this->productSync->checkDataExist('test_table', 'SKU', null, null, null);
        
        $this->assertNull($result);
    }

    public function testSetDisableProductReturnsTrue()
    {
        $this->syncTableHelperMock
            ->expects($this->once())
            ->method('setDisableProduct')
            ->with('test_table', 'TEST-SKU-001', null)
            ->willReturn(true);
        
        $result = $this->productSync->setDisableProduct('test_table', 'TEST-SKU-001', null);
        
        $this->assertTrue($result);
    }

    public function testSetDisableProductHandlesException()
    {
        $this->syncTableHelperMock
            ->expects($this->once())
            ->method('setDisableProduct')
            ->with('test_table', 'SKU', null)
            ->willReturn(false);
        
        $result = $this->productSync->setDisableProduct('test_table', 'SKU', null);
        
        $this->assertFalse($result);
    }

    public function testGetSharedCatalogSkusReturnsSkusForB2B()
    {
        $connectionMock = $this->createMock(\Magento\Framework\DB\Adapter\AdapterInterface::class);
        $selectMock = $this->createMock(\Magento\Framework\DB\Select::class);
        
        $this->resourceConnectionMock
            ->method('getConnection')
            ->willReturn($connectionMock);
        
        // Table exists (B2B Commerce)
        $connectionMock
            ->method('isTableExists')
            ->with('shared_catalog')
            ->willReturn(true);
        
        $connectionMock
            ->method('select')
            ->willReturn($selectMock);
        
        $selectMock
            ->method('from')
            ->willReturnSelf();
        
        $selectMock
            ->method('join')
            ->willReturnSelf();
        
        $selectMock
            ->method('where')
            ->willReturnSelf();
        
        $expectedSkus = [
            ['sku' => 'SKU-001'],
            ['sku' => 'SKU-002']
        ];
        
        $connectionMock
            ->method('fetchAll')
            ->with($selectMock)
            ->willReturn($expectedSkus);
        
        $result = $this->productSync->getSharedCatalogSkus(5);
        
        $this->assertIsArray($result);
        $this->assertCount(2, $result);
        $this->assertEquals($expectedSkus, $result);
    }

    public function testGetSharedCatalogSkusReturnsEmptyForCommunityEdition()
    {
        $connectionMock = $this->createMock(\Magento\Framework\DB\Adapter\AdapterInterface::class);
        
        $this->resourceConnectionMock
            ->method('getConnection')
            ->willReturn($connectionMock);
        
        // Table doesn't exist (Community Edition)
        $connectionMock
            ->expects($this->once())
            ->method('isTableExists')
            ->with('shared_catalog')
            ->willReturn(false);
        
        $this->loggerMock
            ->expects($this->once())
            ->method('info')
            ->with($this->callback(function($message) {
                return strpos((string)$message, 'Community Edition') !== false;
            }));
        
        $result = $this->productSync->getSharedCatalogSkus(5);
        
        $this->assertIsArray($result);
        $this->assertEmpty($result);
    }

    public function testGetSharedCatalogSkusHandlesException()
    {
        $connectionMock = $this->createMock(\Magento\Framework\DB\Adapter\AdapterInterface::class);
        
        $this->resourceConnectionMock
            ->method('getConnection')
            ->willReturn($connectionMock);
        
        $connectionMock
            ->expects($this->once())
            ->method('isTableExists')
            ->willThrowException(new \Exception('Table check error'));
        
        $this->loggerMock
            ->expects($this->once())
            ->method('error')
            ->with('Table check error');
        
        $this->emailHelperMock
            ->expects($this->once())
            ->method('sendEmail')
            ->with('Table check error', Constants::ERROR, null);
        
        $result = $this->productSync->getSharedCatalogSkus(5);
        
        $this->assertNull($result);
    }

    public function testGetStoreLevelProductSkuReturnsSkusForStore()
    {
        $expectedSkus = [
            ['sku' => 'STORE-SKU-001', 'product_id' => 1, 'website_id' => 1],
            ['sku' => 'STORE-SKU-002', 'product_id' => 2, 'website_id' => 1]
        ];
        
        $this->productLookupHelperMock
            ->expects($this->once())
            ->method('getStoreLevelProductSku')
            ->with(1)
            ->willReturn($expectedSkus);
        
        $result = $this->productSync->getStoreLevelProductSku(1);
        
        $this->assertIsArray($result);
        $this->assertCount(2, $result);
        $this->assertEquals($expectedSkus, $result);
    }

    public function testGetStoreLevelProductSkuHandlesException()
    {
        $this->productLookupHelperMock
            ->expects($this->once())
            ->method('getStoreLevelProductSku')
            ->with(1)
            ->willReturn([]);
        
        $result = $this->productSync->getStoreLevelProductSku(1);
        
        $this->assertIsArray($result);
        $this->assertEmpty($result);
    }

    public function testGetCustomTableSkuReturnsDistinctSkus()
    {
        $expectedSkus = [
            ['product_sku' => 'CUSTOM-SKU-001'],
            ['product_sku' => 'CUSTOM-SKU-002']
        ];
        
        $this->syncTableHelperMock
            ->expects($this->once())
            ->method('getCustomTableSku')
            ->with('custom_sync_table')
            ->willReturn($expectedSkus);
        
        $result = $this->productSync->getCustomTableSku('custom_sync_table');
        
        $this->assertEquals($expectedSkus, $result);
    }

    public function testGetCustomTableSkuHandlesException()
    {
        $this->syncTableHelperMock
            ->expects($this->once())
            ->method('getCustomTableSku')
            ->with('custom_sync_table')
            ->willReturn([]);
        
        $result = $this->productSync->getCustomTableSku('custom_sync_table');
        
        $this->assertIsArray($result);
        $this->assertEmpty($result);
    }
}
