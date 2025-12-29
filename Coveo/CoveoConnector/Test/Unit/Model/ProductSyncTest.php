<?php
/**
 * Unit tests for Model\ProductSync
 * Tests sync logic without database dependencies
 */
namespace Coveo\CoveoConnector\Test\Unit\Model;

use PHPUnit\Framework\TestCase;
use Coveo\CoveoConnector\Model\ProductSync;
use Coveo\CoveoConnector\Model\SyncProgress;
use Coveo\CoveoConnector\Helper\Data;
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
     * @var Data|\PHPUnit\Framework\MockObject\MockObject
     */
    private $dataHelperMock;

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

    protected function setUp(): void
    {
        $this->dataHelperMock = $this->createMock(Data::class);
        $this->loggerMock = $this->createMock(CoveoLogger::class);
        $this->productRepositoryMock = $this->createMock(ProductRepository::class);
        $this->resourceConnectionMock = $this->createMock(ResourceConnection::class);
        $this->streamApiMock = $this->createMock(CoveoStreamApi::class);
        $this->syncProgressMock = $this->createMock(SyncProgress::class);

        $objectManager = new ObjectManager($this);

        $this->productSync = $objectManager->getObject(
            ProductSync::class,
            [
                'dataHelper' => $this->dataHelperMock,
                'coveoLogger' => $this->loggerMock,
                'productRepository' => $this->productRepositoryMock,
                'resourceConnection' => $this->resourceConnectionMock,
                'coveoStreamApi' => $this->streamApiMock,
                'productLinkManagement' => $this->createMock(ProductLinkManagementInterface::class),
                'storeRepository' => $this->createMock(StoreRepositoryInterface::class),
                'dateTime' => $this->createMock(DateTime::class),
                'syncProgress' => $this->syncProgressMock
            ]
        );
    }

    /**
     * Test getProductsById returns product when found
     */
    public function testGetProductsByIdReturnsProduct()
    {
        $productId = 123;
        $expectedProduct = $this->createMock(\Magento\Catalog\Api\Data\ProductInterface::class);

        $this->productRepositoryMock
            ->expects($this->once())
            ->method('getById')
            ->with($productId)
            ->willReturn($expectedProduct);

        $result = $this->productSync->getProductsById($productId);

        $this->assertSame($expectedProduct, $result);
    }

    /**
     * Test getProductsById handles exception and logs error
     */
    public function testGetProductsByIdHandlesException()
    {
        $productId = 999;
        $exceptionMessage = 'Product not found';

        $this->productRepositoryMock
            ->expects($this->once())
            ->method('getById')
            ->with($productId)
            ->willThrowException(new \Exception($exceptionMessage));

        $this->loggerMock
            ->expects($this->once())
            ->method('error')
            ->with($exceptionMessage);

        $this->dataHelperMock
            ->expects($this->once())
            ->method('getSendEmail')
            ->with($exceptionMessage, Data::ERROR, null);

        $result = $this->productSync->getProductsById($productId);

        $this->assertNull($result);
    }

    /**
     * Test getProductSkusByIds returns empty array for empty input
     */
    public function testGetProductSkusByIdsReturnsEmptyArrayForEmptyInput()
    {
        $result = $this->productSync->getProductSkusByIds([]);

        $this->assertIsArray($result);
        $this->assertEmpty($result);
    }

    /**
     * Test getProductSkusByIds retrieves SKUs from database
     */
    public function testGetProductSkusByIdsRetrievesSkus()
    {
        $productIds = [1, 2, 3];
        $expectedData = [
            ['entity_id' => 1, 'sku' => 'PRODUCT-001'],
            ['entity_id' => 2, 'sku' => 'PRODUCT-002'],
            ['entity_id' => 3, 'sku' => 'PRODUCT-003']
        ];

        $connectionMock = $this->createMock(\Magento\Framework\DB\Adapter\AdapterInterface::class);
        $selectMock = $this->createMock(\Magento\Framework\DB\Select::class);

        $this->resourceConnectionMock
            ->expects($this->once())
            ->method('getConnection')
            ->willReturn($connectionMock);

        $connectionMock
            ->expects($this->once())
            ->method('getTableName')
            ->with('catalog_product_entity')
            ->willReturn('catalog_product_entity');

        $connectionMock
            ->expects($this->once())
            ->method('select')
            ->willReturn($selectMock);

        $selectMock
            ->expects($this->once())
            ->method('from')
            ->with('catalog_product_entity', ['entity_id', 'sku'])
            ->willReturnSelf();

        $selectMock
            ->expects($this->once())
            ->method('where')
            ->with('entity_id IN (?)', $productIds)
            ->willReturnSelf();

        $connectionMock
            ->expects($this->once())
            ->method('fetchAll')
            ->with($selectMock)
            ->willReturn($expectedData);

        $result = $this->productSync->getProductSkusByIds($productIds);

        $this->assertIsArray($result);
        $this->assertEquals([
            1 => 'PRODUCT-001',
            2 => 'PRODUCT-002',
            3 => 'PRODUCT-003'
        ], $result);
    }

    /**
     * Test getProductSkusByIds handles exceptions without sending email
     */
    public function testGetProductSkusByIdsHandlesExceptionWithoutEmail()
    {
        $productIds = [1, 2, 3];
        $exceptionMessage = 'Database connection error';

        $connectionMock = $this->createMock(\Magento\Framework\DB\Adapter\AdapterInterface::class);

        $this->resourceConnectionMock
            ->expects($this->once())
            ->method('getConnection')
            ->willReturn($connectionMock);

        $connectionMock
            ->expects($this->once())
            ->method('getTableName')
            ->willThrowException(new \Exception($exceptionMessage));

        // Should log error
        $this->loggerMock
            ->expects($this->once())
            ->method('error')
            ->with($this->stringContains($exceptionMessage));

        // Should NOT send email (unlike getProductsById)
        $this->dataHelperMock
            ->expects($this->never())
            ->method('getSendEmail');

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

        $this->dataHelperMock
            ->expects($this->once())
            ->method('getSendEmail')
            ->with($exceptionMessage, Data::ERROR, null);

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
                $this->dataHelperMock,
                $this->streamApiMock,
                $this->createMock(DateTime::class),
                $this->loggerMock,
                $this->resourceConnectionMock,
                $this->syncProgressMock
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
        $this->dataHelperMock->method('getDebugMode')->willReturn(0);

        $productSyncMock = $this->createPartialMockProductSync();

        $productSyncMock->expects($this->once())
            ->method('getTableRecords')
            ->with('test_table', Data::PENDING, 'U')
            ->willReturn([]);

        // Stream API should not be called
        $this->streamApiMock->expects($this->never())->method('getOpenFileContainer');

        $result = $productSyncMock->getDeltaSyncToCoveoSource('url', 'key', 'org', 'src', 'test_table');

        $this->assertTrue($result);
    }

    /**
     * Test getDeltaSyncToCoveoSource calls file container API sequence
     */
    public function testGetDeltaSyncCallsFileContainerApiOnSuccess()
    {
        $this->syncProgressMock->method('shouldStop')->willReturn(false);
        $this->dataHelperMock->method('getDebugMode')->willReturn(0);

        $productSyncMock = $this->createPartialMockProductSync();

        $testData = [
            [
                Data::RECORD_ID => 1,
                Data::JSON_STRING => json_encode(['ec_sku' => 'SKU1'])
            ]
        ];

        $productSyncMock->expects($this->once())
            ->method('getTableRecords')
            ->willReturn($testData);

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

        // 4. Delete synced records
        $productSyncMock->expects($this->once())
            ->method('deleteSyncedRecords')
            ->with('test_table', [1]);

        $result = $productSyncMock->getDeltaSyncToCoveoSource('url', 'key', 'org', 'src', 'test_table');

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
        $this->dataHelperMock->method('getDebugMode')->willReturn(0);

        $productSyncMock = $this->createPartialMockProductSync();

        $productSyncMock->expects($this->once())
            ->method('getTableRecords')
            ->with('test_table', Data::PENDING, 'D')
            ->willReturn([]);

        // Stream API should not be called
        $this->streamApiMock->expects($this->never())->method('getOpenFileContainer');

        // disableProductToCoveo returns void, so we just check no errors/expectations
        $productSyncMock->disableProductToCoveo('url', 'key', 'org', 'src', 'test_table');
    }

    /**
     * Test disableProductToCoveo calls file container API sequence
     */
    public function testDisableProductCallsFileContainerApiOnSuccess()
    {
        $this->dataHelperMock->method('getDebugMode')->willReturn(0);

        $productSyncMock = $this->createPartialMockProductSync();

        $testData = [
            [
                Data::RECORD_ID => 1,
                Data::PRODUCT_SKU => 'SKU1',
                    // disableProductToCoveo uses JSON_STRING to extract documentId if present
                Data::JSON_STRING => json_encode(['documentId' => 'doc1'])
            ]
        ];

        $productSyncMock->expects($this->once())
            ->method('getTableRecords')
            ->with('test_table', Data::PENDING, 'D')
            ->willReturn($testData);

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

        // 4. Delete synced records
        $productSyncMock->expects($this->once())
            ->method('deleteSyncedRecords')
            ->with('test_table', [1]);

        $productSyncMock->disableProductToCoveo('url', 'key', 'org', 'src', 'test_table');
    }
}
