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

    protected function setUp(): void
    {
        $this->dataHelperMock = $this->createMock(Data::class);
        $this->loggerMock = $this->createMock(CoveoLogger::class);
        $this->productRepositoryMock = $this->createMock(ProductRepository::class);
        $this->resourceConnectionMock = $this->createMock(ResourceConnection::class);
        $this->streamApiMock = $this->createMock(CoveoStreamApi::class);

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
                'syncProgress' => $this->createMock(SyncProgress::class)
            ]
        );
    }

    public function testProductSyncCanBeInstantiated()
    {
        $this->assertInstanceOf(
            ProductSync::class,
            $this->productSync,
            'ProductSync should be instantiable with all dependencies'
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
}
