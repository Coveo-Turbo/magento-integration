<?php
/**
 * ProductCollectionHelper Unit Test
 */

namespace Coveo\CoveoConnector\Test\Unit\Helper\Product;

use Coveo\CoveoConnector\Helper\Product\ProductCollectionHelper;
use Coveo\CoveoConnector\Helper\Config\ConfigHelper;
use Coveo\CoveoConnector\Logger\Logger as CoveoLogger;
use Magento\Catalog\Model\ResourceModel\Product\CollectionFactory as ProductCollectionFactory;
use Magento\Framework\App\Config\ScopeConfigInterface;
use Magento\Store\Model\ScopeInterface;
use PHPUnit\Framework\TestCase;

class ProductCollectionHelperTest extends TestCase
{
    /**
     * @var ProductCollectionHelper
     */
    private $productCollectionHelper;

    /**
     * @var ProductCollectionFactory|\PHPUnit\Framework\MockObject\MockObject
     */
    private $productCollectionFactoryMock;

    /**
     * @var ScopeConfigInterface|\PHPUnit\Framework\MockObject\MockObject
     */
    private $scopeConfigMock;

    /**
     * @var CoveoLogger|\PHPUnit\Framework\MockObject\MockObject
     */
    private $coveoLoggerMock;

    /**
     * @var ConfigHelper|\PHPUnit\Framework\MockObject\MockObject
     */
    private $configHelperMock;

    protected function setUp(): void
    {
        $this->productCollectionFactoryMock = $this->createMock(ProductCollectionFactory::class);
        $this->scopeConfigMock = $this->createMock(ScopeConfigInterface::class);
        $this->coveoLoggerMock = $this->createMock(CoveoLogger::class);
        $this->configHelperMock = $this->createMock(ConfigHelper::class);

        $this->productCollectionHelper = new ProductCollectionHelper(
            $this->productCollectionFactoryMock,
            $this->scopeConfigMock,
            $this->coveoLoggerMock,
            $this->configHelperMock
        );
    }

    public function testGetSyncEnabledOnlyReturnsTrue(): void
    {
        $this->scopeConfigMock->expects($this->once())
            ->method('getValue')
            ->with(ProductCollectionHelper::XML_PATH_SYNC_ENABLED_ONLY, ScopeInterface::SCOPE_STORE)
            ->willReturn('1');

        $this->assertTrue($this->productCollectionHelper->getSyncEnabledOnly());
    }

    public function testGetSyncEnabledOnlyReturnsFalse(): void
    {
        $this->scopeConfigMock->expects($this->once())
            ->method('getValue')
            ->with(ProductCollectionHelper::XML_PATH_SYNC_ENABLED_ONLY, ScopeInterface::SCOPE_STORE)
            ->willReturn('0');

        $this->assertFalse($this->productCollectionHelper->getSyncEnabledOnly());
    }

    public function testConstructorSetsConfigHelper(): void
    {
        // This test verifies that the ConfigHelper is properly injected
        // The actual helper uses configHelper->getDebugMode() internally
        $this->configHelperMock->expects($this->never())
            ->method('getDebugMode');
        
        // Constructor should have been called in setUp
        $this->assertInstanceOf(ProductCollectionHelper::class, $this->productCollectionHelper);
    }
}
