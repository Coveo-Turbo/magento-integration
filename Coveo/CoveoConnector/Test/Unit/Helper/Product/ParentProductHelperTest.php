<?php
/**
 * Unit tests for ParentProductHelper
 */

namespace Coveo\CoveoConnector\Test\Unit\Helper\Product;

use Coveo\CoveoConnector\Helper\Product\ParentProductHelper;
use Coveo\CoveoConnector\Logger\Logger as CoveoLogger;
use Magento\ConfigurableProduct\Model\Product\Type\Configurable;
use Magento\Bundle\Model\Product\Type as BundleType;
use Magento\GroupedProduct\Model\Product\Type\Grouped;
use Magento\GroupedProduct\Model\ResourceModel\Product\Link;
use PHPUnit\Framework\TestCase;
use PHPUnit\Framework\MockObject\MockObject;

class ParentProductHelperTest extends TestCase
{
    /**
     * @var ParentProductHelper
     */
    private $helper;

    /**
     * @var MockObject|Configurable
     */
    private $configurableMock;

    /**
     * @var MockObject|BundleType
     */
    private $bundleMock;

    /**
     * @var MockObject|Grouped
     */
    private $groupedMock;

    /**
     * @var MockObject|CoveoLogger
     */
    private $loggerMock;

    protected function setUp(): void
    {
        $this->configurableMock = $this->createMock(Configurable::class);
        $this->bundleMock = $this->createMock(BundleType::class);
        $this->groupedMock = $this->createMock(Grouped::class);
        $this->loggerMock = $this->createMock(CoveoLogger::class);

        $this->helper = new ParentProductHelper(
            $this->configurableMock,
            $this->bundleMock,
            $this->groupedMock,
            $this->loggerMock
        );
    }

    /**
     * Test getConfigurableParentIds returns parent IDs
     */
    public function testGetConfigurableParentIdsReturnsParentIds(): void
    {
        $productId = 123;
        $parentIds = [10, 20];

        $this->configurableMock->expects($this->once())
            ->method('getParentIdsByChild')
            ->with($productId)
            ->willReturn($parentIds);

        $result = $this->helper->getConfigurableParentIds($productId);
        $this->assertEquals($parentIds, $result);
    }

    /**
     * Test getConfigurableParentIds returns null on exception
     */
    public function testGetConfigurableParentIdsReturnsNullOnException(): void
    {
        $productId = 123;
        $exception = new \Exception('Configurable error');

        $this->configurableMock->expects($this->once())
            ->method('getParentIdsByChild')
            ->willThrowException($exception);

        $this->loggerMock->expects($this->once())
            ->method('error')
            ->with('Configurable error');

        $result = $this->helper->getConfigurableParentIds($productId);
        $this->assertNull($result);
    }

    /**
     * Test getConfigurableParentIds calls callback on exception
     */
    public function testGetConfigurableParentIdsCallsCallbackOnException(): void
    {
        $productId = 123;
        $exception = new \Exception('Configurable error');
        $callbackCalled = false;

        $this->configurableMock->expects($this->once())
            ->method('getParentIdsByChild')
            ->willThrowException($exception);

        $callback = function ($message, $type, $data) use (&$callbackCalled) {
            $callbackCalled = true;
            $this->assertEquals('Configurable error', $message);
            $this->assertEquals('error', $type);
        };

        $this->helper->getConfigurableParentIds($productId, $callback);
        $this->assertTrue($callbackCalled);
    }

    /**
     * Test getBundleParentIds returns parent IDs
     */
    public function testGetBundleParentIdsReturnsParentIds(): void
    {
        $productId = 123;
        $parentIds = [30, 40];

        $this->bundleMock->expects($this->once())
            ->method('getParentIdsByChild')
            ->with($productId)
            ->willReturn($parentIds);

        $result = $this->helper->getBundleParentIds($productId);
        $this->assertEquals($parentIds, $result);
    }

    /**
     * Test getBundleParentIds returns null on exception
     */
    public function testGetBundleParentIdsReturnsNullOnException(): void
    {
        $productId = 123;

        $this->bundleMock->expects($this->once())
            ->method('getParentIdsByChild')
            ->willThrowException(new \Exception('Bundle error'));

        $this->loggerMock->expects($this->once())
            ->method('error')
            ->with('Bundle error');

        $result = $this->helper->getBundleParentIds($productId);
        $this->assertNull($result);
    }

    /**
     * Test getGroupedParentIds returns parent IDs
     */
    public function testGetGroupedParentIdsReturnsParentIds(): void
    {
        $productId = 123;
        $parentIds = [50, 60];

        $this->groupedMock->expects($this->once())
            ->method('getParentIdsByChild')
            ->with($productId, Link::LINK_TYPE_GROUPED)
            ->willReturn($parentIds);

        $result = $this->helper->getGroupedParentIds($productId);
        $this->assertEquals($parentIds, $result);
    }

    /**
     * Test getGroupedParentIds returns null on exception
     */
    public function testGetGroupedParentIdsReturnsNullOnException(): void
    {
        $productId = 123;

        $this->groupedMock->expects($this->once())
            ->method('getParentIdsByChild')
            ->willThrowException(new \Exception('Grouped error'));

        $this->loggerMock->expects($this->once())
            ->method('error')
            ->with('Grouped error');

        $result = $this->helper->getGroupedParentIds($productId);
        $this->assertNull($result);
    }

    /**
     * Test getAllParentIds returns merged unique IDs
     */
    public function testGetAllParentIdsReturnsMergedUniqueIds(): void
    {
        $productId = 123;

        $this->configurableMock->method('getParentIdsByChild')
            ->with($productId)
            ->willReturn([10, 20]);

        $this->bundleMock->method('getParentIdsByChild')
            ->with($productId)
            ->willReturn([20, 30]); // 20 is duplicate

        $this->groupedMock->method('getParentIdsByChild')
            ->with($productId, Link::LINK_TYPE_GROUPED)
            ->willReturn([30, 40]); // 30 is duplicate

        $result = $this->helper->getAllParentIds($productId);
        
        // Should contain unique values only
        $this->assertCount(4, $result);
        $this->assertContains(10, $result);
        $this->assertContains(20, $result);
        $this->assertContains(30, $result);
        $this->assertContains(40, $result);
    }

    /**
     * Test getAllParentIds returns empty array when no parents
     */
    public function testGetAllParentIdsReturnsEmptyArrayWhenNoParents(): void
    {
        $productId = 123;

        $this->configurableMock->method('getParentIdsByChild')
            ->willReturn([]);
        $this->bundleMock->method('getParentIdsByChild')
            ->willReturn([]);
        $this->groupedMock->method('getParentIdsByChild')
            ->willReturn([]);

        $result = $this->helper->getAllParentIds($productId);
        $this->assertIsArray($result);
        $this->assertEmpty($result);
    }

    /**
     * Test getAllParentIds handles null returns gracefully
     */
    public function testGetAllParentIdsHandlesNullReturns(): void
    {
        $productId = 123;

        $this->configurableMock->method('getParentIdsByChild')
            ->willReturn(null);
        $this->bundleMock->method('getParentIdsByChild')
            ->willReturn([10]);
        $this->groupedMock->method('getParentIdsByChild')
            ->willReturn(null);

        $result = $this->helper->getAllParentIds($productId);
        $this->assertEquals([10], $result);
    }

    /**
     * Test isChildProduct returns true when has parents
     */
    public function testIsChildProductReturnsTrueWhenHasParents(): void
    {
        $productId = 123;

        $this->configurableMock->method('getParentIdsByChild')
            ->willReturn([10]);
        $this->bundleMock->method('getParentIdsByChild')
            ->willReturn([]);
        $this->groupedMock->method('getParentIdsByChild')
            ->willReturn([]);

        $result = $this->helper->isChildProduct($productId);
        $this->assertTrue($result);
    }

    /**
     * Test isChildProduct returns false when no parents
     */
    public function testIsChildProductReturnsFalseWhenNoParents(): void
    {
        $productId = 123;

        $this->configurableMock->method('getParentIdsByChild')
            ->willReturn([]);
        $this->bundleMock->method('getParentIdsByChild')
            ->willReturn([]);
        $this->groupedMock->method('getParentIdsByChild')
            ->willReturn([]);

        $result = $this->helper->isChildProduct($productId);
        $this->assertFalse($result);
    }
}
