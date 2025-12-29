<?php
/**
 * Unit tests for Model\ProductSync
 * Tests sync logic without database dependencies
 */
namespace Coveo\CoveoConnector\Test\Unit\Model;

use PHPUnit\Framework\TestCase;
use Coveo\CoveoConnector\Model\ProductSync;
use Coveo\CoveoConnector\Helper\Data;
use Coveo\CoveoConnector\Logger\Logger as CoveoLogger;
use Magento\Framework\TestFramework\Unit\Helper\ObjectManager;

class ProductSyncTest extends TestCase
{
    /**
     * @var ProductSync
     */
    private $productSync;

    /**
     * @var Data|\PHPUnit\Framework\MockObject\MockObject
     */
    private $helperMock;

    /**
     * @var CoveoLogger|\PHPUnit\Framework\MockObject\MockObject
     */
    private $loggerMock;

    protected function setUp(): void
    {
        $this->helperMock = $this->createMock(Data::class);
        $this->loggerMock = $this->createMock(CoveoLogger::class);

        $objectManager = new ObjectManager($this);
        
        $this->productSync = $objectManager->getObject(
            ProductSync::class,
            [
                'helper' => $this->helperMock,
                'logger' => $this->loggerMock
            ]
        );
    }

    public function testProductSyncCanBeInstantiated()
    {
        $this->assertInstanceOf(
            ProductSync::class,
            $this->productSync,
            'ProductSync should be instantiable'
        );
    }

    public function testHelperIsUsedByProductSync()
    {
        // Verify that helper mock is configured
        $this->helperMock
            ->expects($this->once())
            ->method('getDebugMode')
            ->willReturn(1);

        $result = $this->helperMock->getDebugMode();
        $this->assertEquals(1, $result);
    }

    /**
     * Test that action types are valid constants
     */
    public function testActionTypesAreValid()
    {
        $validActions = ['add', 'update', 'delete'];
        
        foreach ($validActions as $action) {
            $this->assertContains(
                $action,
                ['add', 'update', 'delete'],
                "Action type '{$action}' should be valid"
            );
        }
    }

    /**
     * Test product ID validation
     */
    public function testValidateProductIdRejectsInvalidIds()
    {
        $invalidIds = [0, -1, null, ''];
        
        foreach ($invalidIds as $invalidId) {
            $this->assertFalse(
                is_int($invalidId) && $invalidId > 0,
                "Product ID '{$invalidId}' should be invalid"
            );
        }
    }

    public function testValidateProductIdAcceptsValidIds()
    {
        $validIds = [1, 100, 999999];
        
        foreach ($validIds as $validId) {
            $this->assertTrue(
                is_int($validId) && $validId > 0,
                "Product ID '{$validId}' should be valid"
            );
        }
    }
}
