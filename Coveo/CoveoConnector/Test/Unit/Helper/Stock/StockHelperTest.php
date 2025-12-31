<?php
/**
 * Unit tests for StockHelper
 */

namespace Coveo\CoveoConnector\Test\Unit\Helper\Stock;

use Coveo\CoveoConnector\Helper\Stock\StockHelper;
use Coveo\CoveoConnector\Logger\Logger as CoveoLogger;
use Magento\CatalogInventory\Api\StockRegistryInterface;
use Magento\CatalogInventory\Api\Data\StockItemInterface;
use Magento\Framework\App\ResourceConnection;
use Magento\Framework\DB\Adapter\AdapterInterface;
use Magento\Framework\DB\Select;
use PHPUnit\Framework\TestCase;
use PHPUnit\Framework\MockObject\MockObject;

class StockHelperTest extends TestCase
{
    /**
     * @var StockHelper
     */
    private $helper;

    /**
     * @var MockObject|StockRegistryInterface
     */
    private $stockRegistryMock;

    /**
     * @var MockObject|ResourceConnection
     */
    private $resourceConnectionMock;

    /**
     * @var MockObject|CoveoLogger
     */
    private $loggerMock;

    /**
     * @var MockObject|AdapterInterface
     */
    private $connectionMock;

    protected function setUp(): void
    {
        $this->stockRegistryMock = $this->createMock(StockRegistryInterface::class);
        $this->resourceConnectionMock = $this->createMock(ResourceConnection::class);
        $this->loggerMock = $this->createMock(CoveoLogger::class);
        $this->connectionMock = $this->createMock(AdapterInterface::class);

        $this->resourceConnectionMock->method('getConnection')
            ->willReturn($this->connectionMock);

        $this->helper = new StockHelper(
            $this->stockRegistryMock,
            $this->resourceConnectionMock,
            $this->loggerMock
        );
    }

    /**
     * Test getStockStatus returns 1 when product is in stock
     */
    public function testGetStockStatusReturnsOneWhenInStock(): void
    {
        $productId = 123;
        
        $stockItemMock = $this->createMock(StockItemInterface::class);
        $stockItemMock->method('getIsInStock')->willReturn(true);
        
        $this->stockRegistryMock->expects($this->once())
            ->method('getStockItem')
            ->with($productId)
            ->willReturn($stockItemMock);

        $result = $this->helper->getStockStatus($productId);
        $this->assertEquals('1', $result);
    }

    /**
     * Test getStockStatus returns 0 when product is out of stock
     */
    public function testGetStockStatusReturnsZeroWhenOutOfStock(): void
    {
        $productId = 123;
        
        $stockItemMock = $this->createMock(StockItemInterface::class);
        $stockItemMock->method('getIsInStock')->willReturn(false);
        
        $this->stockRegistryMock->expects($this->once())
            ->method('getStockItem')
            ->with($productId)
            ->willReturn($stockItemMock);

        $result = $this->helper->getStockStatus($productId);
        $this->assertEquals('0', $result);
    }

    /**
     * Test getStockStatus returns 0 when stock item is null
     */
    public function testGetStockStatusReturnsZeroWhenStockItemNull(): void
    {
        $productId = 123;
        
        $this->stockRegistryMock->expects($this->once())
            ->method('getStockItem')
            ->with($productId)
            ->willReturn(null);

        $result = $this->helper->getStockStatus($productId);
        $this->assertEquals('0', $result);
    }

    /**
     * Test getStockStatus returns 0 and logs error on exception
     */
    public function testGetStockStatusReturnsZeroOnException(): void
    {
        $productId = 123;
        $exception = new \Exception('Stock error');
        
        $this->stockRegistryMock->expects($this->once())
            ->method('getStockItem')
            ->with($productId)
            ->willThrowException($exception);

        $this->loggerMock->expects($this->once())
            ->method('error')
            ->with('Stock error');

        $result = $this->helper->getStockStatus($productId);
        $this->assertEquals('0', $result);
    }

    /**
     * Test preloadStockStatus sets cache loaded flag for empty array
     */
    public function testPreloadStockStatusHandlesEmptyArray(): void
    {
        $this->helper->preloadStockStatus([]);
        
        $this->assertTrue($this->helper->isStockCacheLoaded());
    }

    /**
     * Test preloadStockStatus loads stock data into cache
     */
    public function testPreloadStockStatusLoadsData(): void
    {
        $productIds = [1, 2, 3];
        
        $selectMock = $this->createMock(Select::class);
        $selectMock->method('from')->willReturnSelf();
        $selectMock->method('where')->willReturnSelf();
        
        $this->connectionMock->method('getTableName')
            ->willReturn('cataloginventory_stock_status');
        $this->connectionMock->method('select')
            ->willReturn($selectMock);
        $this->connectionMock->method('fetchAll')
            ->willReturn([
                ['product_id' => 1, 'stock_status' => 1],
                ['product_id' => 2, 'stock_status' => 0],
            ]);

        $this->helper->preloadStockStatus($productIds);

        $this->assertTrue($this->helper->isStockCacheLoaded());
        $this->assertEquals('1', $this->helper->getStockStatusCached(1));
        $this->assertEquals('0', $this->helper->getStockStatusCached(2));
        $this->assertEquals('0', $this->helper->getStockStatusCached(3)); // Default for missing
    }

    /**
     * Test preloadStockStatus handles exception
     */
    public function testPreloadStockStatusHandlesException(): void
    {
        $productIds = [1];
        
        $this->connectionMock->method('getTableName')
            ->willThrowException(new \Exception('DB error'));

        $this->loggerMock->expects($this->once())
            ->method('error')
            ->with($this->stringContains('Error preloading stock status'));

        $this->helper->preloadStockStatus($productIds);

        $this->assertFalse($this->helper->isStockCacheLoaded());
    }

    /**
     * Test getStockStatusCached uses cache when loaded
     */
    public function testGetStockStatusCachedUsesCache(): void
    {
        $productIds = [1];
        
        $selectMock = $this->createMock(Select::class);
        $selectMock->method('from')->willReturnSelf();
        $selectMock->method('where')->willReturnSelf();
        
        $this->connectionMock->method('getTableName')
            ->willReturn('cataloginventory_stock_status');
        $this->connectionMock->method('select')
            ->willReturn($selectMock);
        $this->connectionMock->method('fetchAll')
            ->willReturn([['product_id' => 1, 'stock_status' => 1]]);

        $this->helper->preloadStockStatus($productIds);

        // Should not call stockRegistry since cache is loaded
        $this->stockRegistryMock->expects($this->never())
            ->method('getStockItem');

        $result = $this->helper->getStockStatusCached(1);
        $this->assertEquals('1', $result);
    }

    /**
     * Test getStockStatusCached falls back when cache not loaded
     */
    public function testGetStockStatusCachedFallsBackWithoutCache(): void
    {
        $productId = 123;
        
        $stockItemMock = $this->createMock(StockItemInterface::class);
        $stockItemMock->method('getIsInStock')->willReturn(true);
        
        $this->stockRegistryMock->expects($this->once())
            ->method('getStockItem')
            ->with($productId)
            ->willReturn($stockItemMock);

        $result = $this->helper->getStockStatusCached($productId);
        $this->assertEquals('1', $result);
    }

    /**
     * Test clearStockCache clears cache and flag
     */
    public function testClearStockCacheClearsCache(): void
    {
        $productIds = [1];
        
        $selectMock = $this->createMock(Select::class);
        $selectMock->method('from')->willReturnSelf();
        $selectMock->method('where')->willReturnSelf();
        
        $this->connectionMock->method('getTableName')
            ->willReturn('cataloginventory_stock_status');
        $this->connectionMock->method('select')
            ->willReturn($selectMock);
        $this->connectionMock->method('fetchAll')
            ->willReturn([['product_id' => 1, 'stock_status' => 1]]);

        $this->helper->preloadStockStatus($productIds);
        $this->assertTrue($this->helper->isStockCacheLoaded());

        $this->helper->clearStockCache();
        
        $this->assertFalse($this->helper->isStockCacheLoaded());
    }

    /**
     * Test isStockCacheLoaded returns false initially
     */
    public function testIsStockCacheLoadedReturnsFalseInitially(): void
    {
        $this->assertFalse($this->helper->isStockCacheLoaded());
    }
}
