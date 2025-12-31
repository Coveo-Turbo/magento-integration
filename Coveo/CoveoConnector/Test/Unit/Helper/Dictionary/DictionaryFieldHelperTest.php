<?php
/**
 * Unit tests for DictionaryFieldHelper
 */

namespace Coveo\CoveoConnector\Test\Unit\Helper\Dictionary;

use Coveo\CoveoConnector\Helper\Dictionary\DictionaryFieldHelper;
use Coveo\CoveoConnector\Helper\Dictionary\DictionaryStoreHelper;
use Coveo\CoveoConnector\Logger\Logger as CoveoLogger;
use Magento\Framework\App\Config\ScopeConfigInterface;
use Magento\Store\Model\StoreManagerInterface;
use Magento\Catalog\Api\ProductRepositoryInterface;
use Magento\Framework\App\ResourceConnection;
use PHPUnit\Framework\TestCase;
use PHPUnit\Framework\MockObject\MockObject;

class DictionaryFieldHelperTest extends TestCase
{
    /**
     * @var DictionaryFieldHelper
     */
    private $helper;

    /**
     * @var MockObject|DictionaryStoreHelper
     */
    private $storeHelperMock;

    /**
     * @var MockObject|StoreManagerInterface
     */
    private $storeManagerMock;

    /**
     * @var MockObject|ProductRepositoryInterface
     */
    private $productRepositoryMock;

    /**
     * @var MockObject|ScopeConfigInterface
     */
    private $scopeConfigMock;

    /**
     * @var MockObject|ResourceConnection
     */
    private $resourceConnectionMock;

    /**
     * @var MockObject|CoveoLogger
     */
    private $loggerMock;

    protected function setUp(): void
    {
        $this->storeHelperMock = $this->createMock(DictionaryStoreHelper::class);
        $this->storeManagerMock = $this->createMock(StoreManagerInterface::class);
        $this->productRepositoryMock = $this->createMock(ProductRepositoryInterface::class);
        $this->scopeConfigMock = $this->createMock(ScopeConfigInterface::class);
        $this->resourceConnectionMock = $this->createMock(ResourceConnection::class);
        $this->loggerMock = $this->createMock(CoveoLogger::class);

        $this->helper = new DictionaryFieldHelper(
            $this->storeHelperMock,
            $this->storeManagerMock,
            $this->productRepositoryMock,
            $this->scopeConfigMock,
            $this->resourceConnectionMock,
            $this->loggerMock
        );
    }

    /**
     * Test normalizeBooleanValue returns null for null input
     */
    public function testNormalizeBooleanValueReturnsNullForNull(): void
    {
        $result = $this->helper->normalizeBooleanValue(null);
        $this->assertNull($result);
    }

    /**
     * Test normalizeBooleanValue returns null for empty string
     */
    public function testNormalizeBooleanValueReturnsNullForEmptyString(): void
    {
        $result = $this->helper->normalizeBooleanValue('');
        $this->assertNull($result);
        
        $result = $this->helper->normalizeBooleanValue('   ');
        $this->assertNull($result);
    }

    /**
     * Test normalizeBooleanValue returns 1 for PHP true
     */
    public function testNormalizeBooleanValueReturnsOneForTrue(): void
    {
        $result = $this->helper->normalizeBooleanValue(true);
        $this->assertEquals('1', $result);
    }

    /**
     * Test normalizeBooleanValue returns null for PHP false
     */
    public function testNormalizeBooleanValueReturnsNullForFalse(): void
    {
        $result = $this->helper->normalizeBooleanValue(false);
        $this->assertNull($result);
    }

    /**
     * Test normalizeBooleanValue handles numeric values
     */
    public function testNormalizeBooleanValueHandlesNumericValues(): void
    {
        // Non-zero is truthy
        $this->assertEquals('1', $this->helper->normalizeBooleanValue(1));
        $this->assertEquals('1', $this->helper->normalizeBooleanValue(42));
        $this->assertEquals('1', $this->helper->normalizeBooleanValue(-1));
        $this->assertEquals('1', $this->helper->normalizeBooleanValue(0.5));
        
        // Zero is falsy
        $this->assertNull($this->helper->normalizeBooleanValue(0));
        $this->assertNull($this->helper->normalizeBooleanValue(0.0));
    }

    /**
     * Test normalizeBooleanValue handles truthy string values
     */
    public function testNormalizeBooleanValueHandlesTruthyStrings(): void
    {
        $this->assertEquals('1', $this->helper->normalizeBooleanValue('1'));
        $this->assertEquals('1', $this->helper->normalizeBooleanValue('yes'));
        $this->assertEquals('1', $this->helper->normalizeBooleanValue('YES'));
        $this->assertEquals('1', $this->helper->normalizeBooleanValue('Yes'));
        $this->assertEquals('1', $this->helper->normalizeBooleanValue('true'));
        $this->assertEquals('1', $this->helper->normalizeBooleanValue('TRUE'));
    }

    /**
     * Test normalizeBooleanValue handles falsy string values
     */
    public function testNormalizeBooleanValueHandlesFalsyStrings(): void
    {
        $this->assertNull($this->helper->normalizeBooleanValue('0'));
        $this->assertNull($this->helper->normalizeBooleanValue('no'));
        $this->assertNull($this->helper->normalizeBooleanValue('NO'));
        $this->assertNull($this->helper->normalizeBooleanValue('No'));
        $this->assertNull($this->helper->normalizeBooleanValue('false'));
        $this->assertNull($this->helper->normalizeBooleanValue('FALSE'));
    }

    /**
     * Test normalizeBooleanValue handles unrecognized values
     */
    public function testNormalizeBooleanValueHandlesUnrecognizedValues(): void
    {
        $this->loggerMock->expects($this->once())
            ->method('debug')
            ->with(
                $this->stringContains('Unrecognized value'),
                $this->anything()
            );
        
        $result = $this->helper->normalizeBooleanValue('maybe');
        $this->assertNull($result);
    }

    /**
     * Test getDictionaryCache returns empty array initially
     */
    public function testGetDictionaryCacheReturnsEmptyArrayInitially(): void
    {
        $result = $this->helper->getDictionaryCache();
        $this->assertIsArray($result);
        $this->assertEmpty($result);
    }

    /**
     * Test isDictionaryCacheLoaded returns false initially
     */
    public function testIsDictionaryCacheLoadedReturnsFalseInitially(): void
    {
        $result = $this->helper->isDictionaryCacheLoaded();
        $this->assertFalse($result);
    }

    /**
     * Test clearDictionaryCache clears cache state
     */
    public function testClearDictionaryCacheClearsCacheState(): void
    {
        // First clear to ensure clean state
        $this->helper->clearDictionaryCache();
        
        // Verify state is cleared
        $this->assertEmpty($this->helper->getDictionaryCache());
        $this->assertFalse($this->helper->isDictionaryCacheLoaded());
    }

    /**
     * Test getDictionaryFieldValueCached falls back to getDictionaryFieldValue when cache not loaded
     */
    public function testGetDictionaryFieldValueCachedFallsBackWhenCacheNotLoaded(): void
    {
        $this->storeHelperMock->method('getSortedStoreIds')
            ->willReturn([]);

        // Cache is not loaded, so should fall back and return null (no stores configured)
        $result = $this->helper->getDictionaryFieldValueCached(123, 'price', 1);
        $this->assertNull($result);
    }

    /**
     * Test getCachedUrlDictionaryFieldValue delegates to getUrlDictionaryFieldValue
     */
    public function testGetCachedUrlDictionaryFieldValueDelegatesToOriginal(): void
    {
        $this->storeHelperMock->method('getSortedStoreIds')
            ->willReturn([]);

        // Should return null because no stores are configured
        $result = $this->helper->getCachedUrlDictionaryFieldValue(123, 1);
        $this->assertNull($result);
    }

    /**
     * Test preloadDictionaryValues returns early for empty product IDs
     */
    public function testPreloadDictionaryValuesReturnsEarlyForEmptyProductIds(): void
    {
        $this->storeHelperMock->method('getDictionaryFields')
            ->willReturn(['cat_price']);

        // Should not call any DB methods
        $this->resourceConnectionMock->expects($this->never())
            ->method('getConnection');

        $this->helper->preloadDictionaryValues([], 1);
        
        // Cache should be marked as loaded (empty but loaded)
        $this->assertTrue($this->helper->isDictionaryCacheLoaded());
    }

    /**
     * Test preloadDictionaryValues returns early for empty dictionary fields
     */
    public function testPreloadDictionaryValuesReturnsEarlyForEmptyDictionaryFields(): void
    {
        $this->storeHelperMock->method('getDictionaryFields')
            ->willReturn([]);

        // Should not call any DB methods
        $this->resourceConnectionMock->expects($this->never())
            ->method('getConnection');

        $this->helper->preloadDictionaryValues([1, 2, 3], 1);
        
        // Cache should be marked as loaded
        $this->assertTrue($this->helper->isDictionaryCacheLoaded());
    }

    /**
     * Test getVariantPriceDictionaries returns empty array for empty parent-child map
     */
    public function testGetVariantPriceDictionariesReturnsEmptyForEmptyInput(): void
    {
        $result = $this->helper->getVariantPriceDictionaries([], 1);
        $this->assertIsArray($result);
        $this->assertEmpty($result);
    }

    /**
     * Test getVariantPriceDictionaries returns empty for empty child IDs
     */
    public function testGetVariantPriceDictionariesReturnsEmptyForEmptyChildIds(): void
    {
        $parentChildIds = [
            100 => [] // Parent with no children
        ];

        $result = $this->helper->getVariantPriceDictionaries($parentChildIds, 1);
        $this->assertIsArray($result);
        $this->assertEmpty($result);
    }

    /**
     * Test getDictionaryFieldValue returns null when no stores configured
     */
    public function testGetDictionaryFieldValueReturnsNullWhenNoStores(): void
    {
        $this->storeHelperMock->method('getSortedStoreIds')
            ->willReturn([]);

        $result = $this->helper->getDictionaryFieldValue(123, 'price', 1);
        $this->assertNull($result);
    }

    /**
     * Test getUrlDictionaryFieldValue returns null when no stores configured
     */
    public function testGetUrlDictionaryFieldValueReturnsNullWhenNoStores(): void
    {
        $this->storeHelperMock->method('getSortedStoreIds')
            ->willReturn([]);

        $result = $this->helper->getUrlDictionaryFieldValue(123, 1);
        $this->assertNull($result);
    }
}
