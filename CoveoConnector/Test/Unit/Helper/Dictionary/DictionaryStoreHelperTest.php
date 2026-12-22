<?php
/**
 * Unit tests for DictionaryStoreHelper
 */

namespace Coveo\CoveoConnector\Test\Unit\Helper\Dictionary;

use Coveo\CoveoConnector\Helper\Dictionary\DictionaryStoreHelper;
use Magento\Framework\App\Config\ScopeConfigInterface;
use Magento\Store\Model\StoreManagerInterface;
use Magento\Store\Api\Data\StoreInterface;
use PHPUnit\Framework\TestCase;
use PHPUnit\Framework\MockObject\MockObject;

class DictionaryStoreHelperTest extends TestCase
{
    /**
     * @var DictionaryStoreHelper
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

    protected function setUp(): void
    {
        $this->scopeConfigMock = $this->createMock(ScopeConfigInterface::class);
        $this->storeManagerMock = $this->createMock(StoreManagerInterface::class);

        $this->helper = new DictionaryStoreHelper(
            $this->scopeConfigMock,
            $this->storeManagerMock
        );
    }

    /**
     * Test getDictionaryFields returns empty array when config is empty
     */
    public function testGetDictionaryFieldsReturnsEmptyArrayWhenConfigEmpty(): void
    {
        $this->scopeConfigMock->expects($this->once())
            ->method('getValue')
            ->with(
                DictionaryStoreHelper::XML_PATH_DICTIONARY_FIELDS,
                ScopeConfigInterface::SCOPE_TYPE_DEFAULT
            )
            ->willReturn(null);

        $result = $this->helper->getDictionaryFields();
        $this->assertIsArray($result);
        $this->assertEmpty($result);
    }

    /**
     * Test getDictionaryFields returns parsed fields from config
     */
    public function testGetDictionaryFieldsReturnsParsedFields(): void
    {
        $this->scopeConfigMock->expects($this->once())
            ->method('getValue')
            ->with(
                DictionaryStoreHelper::XML_PATH_DICTIONARY_FIELDS,
                ScopeConfigInterface::SCOPE_TYPE_DEFAULT
            )
            ->willReturn('cat_price, cat_name, cat_description');

        $result = $this->helper->getDictionaryFields();
        $this->assertEquals(['cat_price', 'cat_name', 'cat_description'], $result);
    }

    /**
     * Test getDictionaryFields caches results
     */
    public function testGetDictionaryFieldsCachesResults(): void
    {
        $this->scopeConfigMock->expects($this->once())
            ->method('getValue')
            ->willReturn('cat_price');

        // Call twice, config should only be read once
        $result1 = $this->helper->getDictionaryFields();
        $result2 = $this->helper->getDictionaryFields();
        
        $this->assertEquals($result1, $result2);
    }

    /**
     * Test getDictionaryStores returns all stores when config is empty
     */
    public function testGetDictionaryStoresReturnsAllStoresWhenConfigEmpty(): void
    {
        $this->scopeConfigMock->expects($this->once())
            ->method('getValue')
            ->with(
                DictionaryStoreHelper::XML_PATH_DICTIONARY_STORES,
                ScopeConfigInterface::SCOPE_TYPE_DEFAULT
            )
            ->willReturn(null);

        $store1 = $this->createMock(StoreInterface::class);
        $store1->method('getId')->willReturn(1);
        $store2 = $this->createMock(StoreInterface::class);
        $store2->method('getId')->willReturn(2);

        $this->storeManagerMock->expects($this->once())
            ->method('getStores')
            ->willReturn([$store1, $store2]);

        $result = $this->helper->getDictionaryStores();
        $this->assertEquals([1, 2], $result);
    }

    /**
     * Test getDictionaryStores returns configured stores
     */
    public function testGetDictionaryStoresReturnsConfiguredStores(): void
    {
        $this->scopeConfigMock->expects($this->once())
            ->method('getValue')
            ->with(
                DictionaryStoreHelper::XML_PATH_DICTIONARY_STORES,
                ScopeConfigInterface::SCOPE_TYPE_DEFAULT
            )
            ->willReturn('1, 3, 5');

        $result = $this->helper->getDictionaryStores();
        $this->assertEquals(['1', '3', '5'], $result);
    }

    /**
     * Test isDictionaryField returns true for configured field
     */
    public function testIsDictionaryFieldReturnsTrueForConfiguredField(): void
    {
        $this->scopeConfigMock->method('getValue')
            ->willReturn('cat_price, cat_name');

        $result = $this->helper->isDictionaryField('price');
        $this->assertTrue($result);
    }

    /**
     * Test isDictionaryField returns false for non-configured field
     */
    public function testIsDictionaryFieldReturnsFalseForNonConfiguredField(): void
    {
        $this->scopeConfigMock->method('getValue')
            ->willReturn('cat_price, cat_name');

        $result = $this->helper->isDictionaryField('description');
        $this->assertFalse($result);
    }

    /**
     * Test getCatPrefix returns the correct prefix
     */
    public function testGetCatPrefixReturnsCorrectPrefix(): void
    {
        // Nothing saved: the default prefix is ec_
        $this->assertEquals('ec_', $this->helper->getCatPrefix());
    }

    /**
     * Test getCatPrefix returns the configured prefix and ignores bad values
     */
    public function testGetCatPrefixUsesConfiguredPrefix(): void
    {
        $this->scopeConfigMock->method('getValue')->willReturnOnConsecutiveCalls('cat_', 'Bad Prefix', '');
        $this->assertEquals('cat_', $this->helper->getCatPrefix());
        $this->assertEquals('ec_', $this->helper->getCatPrefix());
        $this->assertEquals('ec_', $this->helper->getCatPrefix());
    }

    /**
     * Test normalizeFieldCode reduces saved values to attribute codes
     */
    public function testNormalizeFieldCode(): void
    {
        $this->assertSame('price', $this->helper->normalizeFieldCode('price'));
        $this->assertSame('price', $this->helper->normalizeFieldCode('ec_price'));
        $this->assertSame('price', $this->helper->normalizeFieldCode(' cat_price '));
        $this->assertSame('ec_', $this->helper->normalizeFieldCode('ec_'), 'A bare prefix is left alone');
    }

    /**
     * Test isDictionaryField with plain attribute codes, as the setting saves them now
     */
    public function testIsDictionaryFieldWithPlainCodes(): void
    {
        $this->scopeConfigMock->method('getValue')->willReturnCallback(function ($path) {
            return $path === DictionaryStoreHelper::XML_PATH_DICTIONARY_FIELDS ? 'price,special_price' : null;
        });
        $this->assertTrue($this->helper->isDictionaryField('price'));
        $this->assertTrue($this->helper->isDictionaryField('special_price'));
        $this->assertFalse($this->helper->isDictionaryField('cost'));
    }

    /**
     * Test isDictionaryField accepts the configured prefix and the old cat_ prefix
     */
    public function testIsDictionaryFieldAcceptsCurrentAndLegacyPrefix(): void
    {
        $this->scopeConfigMock->method('getValue')->willReturnCallback(function ($path) {
            return $path === DictionaryStoreHelper::XML_PATH_DICTIONARY_FIELDS ? 'ec_price,cat_cost' : null;
        });
        $this->assertTrue($this->helper->isDictionaryField('price'));
        $this->assertTrue($this->helper->isDictionaryField('cost'));
        $this->assertFalse($this->helper->isDictionaryField('weight'));
    }

    /**
     * Test getSortedStoreIds returns primary store first
     */
    public function testGetSortedStoreIdsReturnsPrimaryStoreFirst(): void
    {
        $this->scopeConfigMock->method('getValue')
            ->willReturn('2, 3');

        $result = $this->helper->getSortedStoreIds(1);
        
        // Primary store (1) should be first, followed by configured stores
        $this->assertEquals(1, $result[0]);
        $this->assertContains('2', $result);
        $this->assertContains('3', $result);
    }

    /**
     * Test getSortedStoreIds returns unique values
     */
    public function testGetSortedStoreIdsReturnsUniqueValues(): void
    {
        $this->scopeConfigMock->method('getValue')
            ->willReturn('1, 2, 3'); // 1 is also primary store

        $result = $this->helper->getSortedStoreIds(1);
        
        // Should have unique values only
        $uniqueResult = array_unique($result);
        $this->assertEquals(count($uniqueResult), count($result));
    }

    /**
     * Test getStoreCodeMap builds correct map
     */
    public function testGetStoreCodeMapBuildsCorrectMap(): void
    {
        $store1 = $this->createMock(StoreInterface::class);
        $store1->method('getCode')->willReturn('default');
        
        $store2 = $this->createMock(StoreInterface::class);
        $store2->method('getCode')->willReturn('french');

        $this->storeManagerMock->method('getStore')
            ->willReturnMap([
                [1, $store1],
                [2, $store2]
            ]);

        $result = $this->helper->getStoreCodeMap([1, 2]);
        
        $this->assertEquals(['1' => 'default', '2' => 'french'], $result);
    }

    /**
     * Test getStoreCodeMap handles exceptions gracefully
     */
    public function testGetStoreCodeMapHandlesExceptions(): void
    {
        $store1 = $this->createMock(StoreInterface::class);
        $store1->method('getCode')->willReturn('default');

        $this->storeManagerMock->method('getStore')
            ->willReturnCallback(function ($storeId) use ($store1) {
                if ($storeId === 1) {
                    return $store1;
                }
                throw new \Exception('Store not found');
            });

        $result = $this->helper->getStoreCodeMap([1, 999]);
        
        // Should only have the valid store
        $this->assertCount(1, $result);
        $this->assertEquals('default', $result[1]);
    }

    /**
     * Test getStoreWebsiteMap builds correct map
     */
    public function testGetStoreWebsiteMapBuildsCorrectMap(): void
    {
        $store1 = $this->createMock(StoreInterface::class);
        $store1->method('getWebsiteId')->willReturn(1);
        
        $store2 = $this->createMock(StoreInterface::class);
        $store2->method('getWebsiteId')->willReturn(2);

        $this->storeManagerMock->method('getStore')
            ->willReturnMap([
                [1, $store1],
                [2, $store2]
            ]);

        $result = $this->helper->getStoreWebsiteMap([1, 2]);
        
        $this->assertEquals([1 => 1, 2 => 2], $result);
    }

    /**
     * Test clearCache resets cached dictionary fields
     */
    public function testClearCacheResetsCachedFields(): void
    {
        $this->scopeConfigMock->expects($this->exactly(2))
            ->method('getValue')
            ->with(
                DictionaryStoreHelper::XML_PATH_DICTIONARY_FIELDS,
                ScopeConfigInterface::SCOPE_TYPE_DEFAULT
            )
            ->willReturn('cat_price');

        // First call caches the result
        $this->helper->getDictionaryFields();
        
        // Clear cache
        $this->helper->clearCache();
        
        // Second call should read config again
        $this->helper->getDictionaryFields();
    }
}
