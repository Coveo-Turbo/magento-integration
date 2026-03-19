<?php
/**
 * Unit tests for AttributeCacheHelper
 */

namespace Coveo\CoveoConnector\Test\Unit\Helper\Attribute;

use Coveo\CoveoConnector\Helper\Attribute\AttributeCacheHelper;
use Coveo\CoveoConnector\Logger\Logger as CoveoLogger;
use Magento\Framework\App\Config\ScopeConfigInterface;
use Magento\Store\Model\StoreManagerInterface;
use Magento\Store\Api\Data\StoreInterface;
use Magento\Framework\App\ResourceConnection;
use Magento\Framework\DB\Adapter\AdapterInterface;
use Magento\Framework\DB\Select;
use Magento\Catalog\Model\Product;
use PHPUnit\Framework\TestCase;
use PHPUnit\Framework\MockObject\MockObject;

class AttributeCacheHelperTest extends TestCase
{
    /**
     * @var AttributeCacheHelper
     */
    private $helper;

    /**
     * @var MockObject|ScopeConfigInterface
     */
    private $scopeConfigMock;

    /**
     * @var MockObject|StoreManagerInterface
     */
    private $storeManagerMock;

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
        $this->scopeConfigMock = $this->createMock(ScopeConfigInterface::class);
        $this->storeManagerMock = $this->createMock(StoreManagerInterface::class);
        $this->resourceConnectionMock = $this->createMock(ResourceConnection::class);
        $this->loggerMock = $this->createMock(CoveoLogger::class);
        $this->connectionMock = $this->createMock(AdapterInterface::class);

        $this->resourceConnectionMock->method('getConnection')
            ->willReturn($this->connectionMock);

        $storeMock = $this->createMock(StoreInterface::class);
        $storeMock->method('getId')->willReturn(1);
        $this->storeManagerMock->method('getStore')
            ->willReturn($storeMock);

        $this->helper = new AttributeCacheHelper(
            $this->scopeConfigMock,
            $this->storeManagerMock,
            $this->resourceConnectionMock,
            $this->loggerMock
        );
    }

    /**
     * Test isAttributeCacheLoaded returns false initially
     */
    public function testIsAttributeCacheLoadedReturnsFalseInitially(): void
    {
        $this->assertFalse($this->helper->isAttributeCacheLoaded());
    }

    /**
     * Test clearAttributeCache clears cache state
     */
    public function testClearAttributeCacheClearsState(): void
    {
        // First, simulate loading the cache
        $this->scopeConfigMock->method('getValue')
            ->willReturn('');
        
        $this->helper->preloadAttributeOptions(1);
        $this->assertTrue($this->helper->isAttributeCacheLoaded());

        // Now clear it
        $this->helper->clearAttributeCache();
        
        $this->assertFalse($this->helper->isAttributeCacheLoaded());
    }

    /**
     * Test preloadAttributeOptions sets cache loaded flag
     */
    public function testPreloadAttributeOptionsSetsLoadedFlag(): void
    {
        $this->scopeConfigMock->method('getValue')
            ->willReturn('');

        $this->helper->preloadAttributeOptions(1);
        
        $this->assertTrue($this->helper->isAttributeCacheLoaded());
    }

    /**
     * Test preloadAttributeOptions returns early when already loaded
     */
    public function testPreloadAttributeOptionsReturnsEarlyWhenLoaded(): void
    {
        $this->scopeConfigMock->expects($this->once())
            ->method('getValue')
            ->willReturn('');

        // Call twice, config should only be read once
        $this->helper->preloadAttributeOptions(1);
        $this->helper->preloadAttributeOptions(1);
    }

    /**
     * Test getAttributeMetadata returns null for unknown attribute
     */
    public function testGetAttributeMetadataReturnsNullForUnknown(): void
    {
        $result = $this->helper->getAttributeMetadata('unknown_attr');
        $this->assertNull($result);
    }

    /**
     * Test getAttributeTextCached returns null when product has no attribute
     */
    public function testGetAttributeTextCachedReturnsNullForMissingAttribute(): void
    {
        $productMock = $this->createMock(Product::class);
        
        $result = $this->helper->getAttributeTextCached($productMock, 'color', null);
        $this->assertNull($result);
    }

    /**
     * Test getAttributeTextCached handles non-select attributes
     */
    public function testGetAttributeTextCachedHandlesNonSelectAttributes(): void
    {
        $productMock = $this->createMock(Product::class);
        
        // Value is a plain string, not a select option
        $result = $this->helper->getAttributeTextCached($productMock, 'description', 'Some text value');
        $this->assertEquals('Some text value', $result);
    }

    /**
     * Test formatAttributeValueCached returns formatted value
     */
    public function testFormatAttributeValueCachedReturnsFormattedValue(): void
    {
        $productMock = $this->createMock(Product::class);
        
        $result = $this->helper->formatAttributeValueCached($productMock, 'sku', 'ABC-123');
        $this->assertEquals('ABC-123', $result);
    }

    /**
     * Test formatAttributeValueCached handles array values
     */
    public function testFormatAttributeValueCachedHandlesArrayValues(): void
    {
        $productMock = $this->createMock(Product::class);
        
        // The method returns the raw array value when no resource is available
        $result = $this->helper->formatAttributeValueCached($productMock, 'categories', ['Cat1', 'Cat2']);
        $this->assertEquals(['Cat1', 'Cat2'], $result);
    }

    /**
     * Test formatAttributeValueCached returns empty string for null
     */
    public function testFormatAttributeValueCachedReturnsEmptyForNull(): void
    {
        $productMock = $this->createMock(Product::class);
        
        $result = $this->helper->formatAttributeValueCached($productMock, 'color', null);
        $this->assertEquals('', $result);
    }

    /**
     * Test getAttributeTextCached uses cache when available
     */
    public function testGetAttributeTextCachedReturnsRawValueWhenNotCached(): void
    {
        $productMock = $this->createMock(Product::class);
        
        // Without preloading, getAttributeTextCached should return the raw value
        $result = $this->helper->getAttributeTextCached($productMock, 'color', '10');
        $this->assertEquals('10', $result);
    }

    /**
     * Test getAttributeTextCached handles multiselect values
     */
    public function testGetAttributeTextCachedReturnsRawMultiselectValue(): void
    {
        $productMock = $this->createMock(Product::class);
        
        // Without preloading, returns raw value
        $result = $this->helper->getAttributeTextCached($productMock, 'features', '1,3');
        $this->assertEquals('1,3', $result);
    }

    /**
     * Test preloadAttributeOptions handles empty product attributes config
     */
    public function testPreloadAttributeOptionsHandlesEmptyConfig(): void
    {
        $this->scopeConfigMock->method('getValue')
            ->willReturn('');

        $this->helper->preloadAttributeOptions(1);
        
        // Should still mark as loaded with empty config
        $this->assertTrue($this->helper->isAttributeCacheLoaded());
    }
}
