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
use Coveo\CoveoConnector\Helper\Product\SharedCatalogProcessor;
use Coveo\CoveoConnector\Helper\Sync\CoveoSyncUploader;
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

    /**
     * @var SharedCatalogProcessor|\PHPUnit\Framework\MockObject\MockObject
     */
    private $sharedCatalogProcessorMock;

    /**
     * @var CoveoSyncUploader|\PHPUnit\Framework\MockObject\MockObject
     */
    private $coveoSyncUploaderMock;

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
        $this->sharedCatalogProcessorMock = $this->createMock(SharedCatalogProcessor::class);
        $this->coveoSyncUploaderMock = $this->createMock(CoveoSyncUploader::class);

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
                'parentChildProcessor' => $this->parentChildProcessorMock,
                'sharedCatalogProcessor' => $this->sharedCatalogProcessorMock,
                'coveoSyncUploader' => $this->coveoSyncUploaderMock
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
    // getSyncToCoveoSource Tests (Delegation)
    // ==========================================

    /**
     * Test getSyncToCoveoSource delegates to CoveoSyncUploader
     */
    public function testGetSyncToCoveoSourceCallsStreamApi()
    {
        $apiUrl = 'https://upload.url/stream';
        $apiKey = 'test-api-key';
        $productData = [
            ['ec_sku' => 'SKU001', 'ec_name' => 'Product 1'],
            ['ec_sku' => 'SKU002', 'ec_name' => 'Product 2']
        ];

        $this->coveoSyncUploaderMock
            ->expects($this->once())
            ->method('uploadToStream')
            ->with($productData, $apiUrl, $apiKey)
            ->willReturn(true);

        $result = $this->productSync->getSyncToCoveoSource($productData, $apiUrl, $apiKey);

        $this->assertTrue($result);
    }

    /**
     * Test getSyncToCoveoSource delegates to CoveoSyncUploader for normal payload
     */
    public function testGetSyncToCoveoSourceCallsStreamApiForNormalPayload()
    {
        $apiUrl = 'https://upload.url/stream';
        $apiKey = 'test-api-key';
        $productData = [['ec_sku' => 'SKU001']];

        $this->coveoSyncUploaderMock
            ->expects($this->once())
            ->method('uploadToStream')
            ->with($productData, $apiUrl, $apiKey)
            ->willReturn(true);

        $result = $this->productSync->getSyncToCoveoSource($productData, $apiUrl, $apiKey);

        $this->assertTrue($result);
    }

    /**
     * Test getSyncToCoveoSource returns false when helper returns false
     */
    public function testGetSyncToCoveoSourceHandlesException()
    {
        $apiUrl = 'https://upload.url/stream';
        $apiKey = 'test-api-key';
        $productData = [['ec_sku' => 'SKU001']];

        $this->coveoSyncUploaderMock
            ->expects($this->once())
            ->method('uploadToStream')
            ->with($productData, $apiUrl, $apiKey)
            ->willReturn(false);

        $result = $this->productSync->getSyncToCoveoSource($productData, $apiUrl, $apiKey);

        $this->assertFalse($result);
    }

    /**
     * Test getSyncToCoveoSource delegates to CoveoSyncUploader (cat_ removal is now in helper)
     */
    public function testGetSyncToCoveoSourceRemovesCatContainer()
    {
        $apiUrl = 'https://upload.url/stream';
        $apiKey = 'test-api-key';
        $productData = [
            [
                'ec_sku' => 'SKU001',
                'ec_name' => 'Product 1',
                'cat_' => ['some_category_data' => 'value']  // Removal now handled in helper
            ]
        ];

        $this->coveoSyncUploaderMock
            ->expects($this->once())
            ->method('uploadToStream')
            ->with($productData, $apiUrl, $apiKey)
            ->willReturn(true);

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
                $this->parentChildProcessorMock,
                $this->sharedCatalogProcessorMock,
                $this->coveoSyncUploaderMock
            ])
            ->onlyMethods($methods)
            ->getMock();
    }

    // ==========================================
    // getDeltaSyncToCoveoSource Tests
    // ==========================================
    // getDeltaSyncToCoveoSource Tests (Delegation)
    // ==========================================

    /**
     * Test getDeltaSyncToCoveoSource delegates to CoveoSyncUploader and returns false on stop
     */
    public function testGetDeltaSyncReturnsEarlyWhenStopRequested()
    {
        $this->coveoSyncUploaderMock
            ->expects($this->once())
            ->method('deltaSyncToFileContainer')
            ->with('url', 'key', 'org', 'src', 'table', $this->syncProgressMock)
            ->willReturn(false);

        $result = $this->productSync->getDeltaSyncToCoveoSource('url', 'key', 'org', 'src', 'table');

        $this->assertFalse($result);
    }

    /**
     * Test getDeltaSyncToCoveoSource delegates to CoveoSyncUploader
     */
    public function testGetDeltaSyncWithNoPendingRecords()
    {
        $this->coveoSyncUploaderMock
            ->expects($this->once())
            ->method('deltaSyncToFileContainer')
            ->with('url', 'key', 'org', 'src', 'test_table', $this->syncProgressMock)
            ->willReturn(true);

        $result = $this->productSync->getDeltaSyncToCoveoSource('url', 'key', 'org', 'src', 'test_table');

        $this->assertTrue($result);
    }

    /**
     * Test getDeltaSyncToCoveoSource delegates to CoveoSyncUploader
     */
    public function testGetDeltaSyncCallsFileContainerApiOnSuccess()
    {
        $this->coveoSyncUploaderMock
            ->expects($this->once())
            ->method('deltaSyncToFileContainer')
            ->with('url', 'key', 'org', 'src', 'test_table', $this->syncProgressMock)
            ->willReturn(true);

        $result = $this->productSync->getDeltaSyncToCoveoSource('url', 'key', 'org', 'src', 'test_table');

        $this->assertTrue($result);
    }

    // ==========================================
    // disableProductToCoveo Tests (Delegation)
    // ==========================================

    /**
     * Test disableProductToCoveo delegates to CoveoSyncUploader
     */
    public function testDisableProductWithNoPendingRecords()
    {
        $this->coveoSyncUploaderMock
            ->expects($this->once())
            ->method('deleteProductsViaFileContainer')
            ->with('url', 'key', 'org', 'src', 'test_table')
            ->willReturn(true);

        // disableProductToCoveo returns bool, but we only verify mock expectations are met
        $this->productSync->disableProductToCoveo('url', 'key', 'org', 'src', 'test_table');
    }

    /**
     * Test disableProductToCoveo delegates to CoveoSyncUploader
     */
    public function testDisableProductCallsFileContainerApiOnSuccess()
    {
        $this->coveoSyncUploaderMock
            ->expects($this->once())
            ->method('deleteProductsViaFileContainer')
            ->with('url', 'key', 'org', 'src', 'test_table')
            ->willReturn(true);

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
        $expectedSkus = [
            ['sku' => 'SKU-001'],
            ['sku' => 'SKU-002']
        ];
        
        $this->sharedCatalogProcessorMock
            ->expects($this->once())
            ->method('getSharedCatalogSkus')
            ->with(5)
            ->willReturn($expectedSkus);
        
        $result = $this->productSync->getSharedCatalogSkus(5);
        
        $this->assertIsArray($result);
        $this->assertCount(2, $result);
        $this->assertEquals($expectedSkus, $result);
    }

    public function testGetSharedCatalogSkusReturnsEmptyForCommunityEdition()
    {
        $this->sharedCatalogProcessorMock
            ->expects($this->once())
            ->method('getSharedCatalogSkus')
            ->with(5)
            ->willReturn([]);
        
        $result = $this->productSync->getSharedCatalogSkus(5);
        
        $this->assertIsArray($result);
        $this->assertEmpty($result);
    }

    public function testGetSharedCatalogSkusHandlesException()
    {
        $this->sharedCatalogProcessorMock
            ->expects($this->once())
            ->method('getSharedCatalogSkus')
            ->with(5)
            ->willReturn(null);
        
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

    // ==========================================
    // runDeltaSync Tests
    // ==========================================

    /**
     * Test runDeltaSync for updates
     */
    public function testRunDeltaSyncUpdates()
    {
        $this->configHelperMock->method('getApiKey')->willReturn('key');
        $this->configHelperMock->method('getSourceId')->willReturn('src');
        $this->configHelperMock->method('getCategoryApiUrl')->willReturn('url');
        $this->configHelperMock->method('getOrganizationId')->willReturn('org');
        
        $this->sharedCatalogProcessorMock->method('isSharedCatalogAvailable')->willReturn(false);

        $this->coveoSyncUploaderMock
            ->expects($this->once())
            ->method('deltaSyncToFileContainer')
            ->with('url', 'key', 'org', 'src', Constants::COVEO_RECORD_TABLE, $this->syncProgressMock)
            ->willReturn(true);

        $this->productSync->runDeltaSync('U');
    }

    /**
     * Test runDeltaSync for deletes
     */
    public function testRunDeltaSyncDeletes()
    {
        $this->configHelperMock->method('getApiKey')->willReturn('key');
        $this->configHelperMock->method('getSourceId')->willReturn('src');
        $this->configHelperMock->method('getCategoryApiUrl')->willReturn('url');
        $this->configHelperMock->method('getOrganizationId')->willReturn('org');
        
        $this->sharedCatalogProcessorMock->method('isSharedCatalogAvailable')->willReturn(false);

        $this->coveoSyncUploaderMock
            ->expects($this->once())
            ->method('deleteProductsViaFileContainer')
            ->with('url', 'key', 'org', 'src', Constants::COVEO_RECORD_TABLE)
            ->willReturn(true);

        $this->productSync->runDeltaSync('D');
    }

    /**
     * Test runStoreLevelDeltaSync
     */
    public function testRunStoreLevelDeltaSync()
    {
        $this->syncProgressMock->method('isFullSyncRunning')->willReturn(false);
        $this->syncProgressMock->method('acquireDeltaSyncLock')->willReturn(true);
        $this->configHelperMock->method('isActive')->willReturn(true);
        $this->configHelperMock->method('getApiKey')->willReturn('key');
        $this->configHelperMock->method('getSourceId')->willReturn('src');
        $this->configHelperMock->method('getCategoryApiUrl')->willReturn('url');
        $this->configHelperMock->method('getOrganizationId')->willReturn('org');

        $this->coveoSyncUploaderMock
            ->expects($this->once())
            ->method('deltaSyncToFileContainer')
            ->willReturn(true);
        
        $this->coveoSyncUploaderMock
            ->expects($this->once())
            ->method('deleteProductsViaFileContainer')
            ->willReturn(true);

        $result = $this->productSync->runStoreLevelDeltaSync();
        $this->assertTrue($result);
    }

    /**
     * Test runSharedCatalogDeltaSync
     */
    public function testRunSharedCatalogDeltaSync()
    {
        $this->syncProgressMock->method('isFullSyncRunning')->willReturn(false);
        $this->syncProgressMock->method('acquireDeltaSyncLock')->willReturn(true);
        $this->configHelperMock->method('isActive')->willReturn(true);
        $this->sharedCatalogProcessorMock->method('isSharedCatalogAvailable')->willReturn(true);
        
        $sharedCatalogData = [
            [
                Constants::ENTITY_ID => 1,
                Constants::COVEO_API_KEY => 'key1',
                Constants::COVEO_SOURCE_ID => 'src1',
                Constants::NAME => 'Catalog 1'
            ]
        ];
        $this->sharedCatalogProcessorMock->method('getAllSharedCatalog')->willReturn($sharedCatalogData);
        $this->configHelperMock->method('getCategoryApiUrl')->willReturn('url');
        $this->configHelperMock->method('getOrganizationId')->willReturn('org');

        $this->coveoSyncUploaderMock
            ->expects($this->once())
            ->method('deltaSyncToFileContainer')
            ->with('url', 'key1', 'org', 'src1', Constants::COVEO_RECORD_SHARED_CATALOG_TABLE . '1', $this->syncProgressMock)
            ->willReturn(true);
        
        $this->coveoSyncUploaderMock
            ->expects($this->once())
            ->method('deleteProductsViaFileContainer')
            ->with('url', 'key1', 'org', 'src1', Constants::COVEO_RECORD_SHARED_CATALOG_TABLE . '1')
            ->willReturn(true);

        $result = $this->productSync->runSharedCatalogDeltaSync();
        $this->assertTrue($result);
    }
}
}
