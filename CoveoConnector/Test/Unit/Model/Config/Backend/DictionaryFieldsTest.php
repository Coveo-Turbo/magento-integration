<?php
/**
 * DictionaryFields backend model Unit Test
 */

namespace Coveo\CoveoConnector\Test\Unit\Model\Config\Backend;

use Coveo\CoveoConnector\Model\Config\Backend\DictionaryFields;
use Magento\Framework\App\Config\ScopeConfigInterface;
use PHPUnit\Framework\TestCase;

class DictionaryFieldsTest extends TestCase
{
    private function model(string $configuredPrefix = ''): DictionaryFields
    {
        $model = $this->getMockBuilder(DictionaryFields::class)
            ->disableOriginalConstructor()
            ->onlyMethods([])
            ->getMock();
        $config = $this->createMock(ScopeConfigInterface::class);
        $config->method('getValue')->willReturn($configuredPrefix);
        $property = new \ReflectionProperty(\Magento\Framework\App\Config\Value::class, '_config');
        $property->setAccessible(true);
        $property->setValue($model, $config);
        return $model;
    }

    public function testOldPrefixedValuesBecomeAttributeCodes(): void
    {
        $this->assertSame('price,special_price', $this->model()->normalize('cat_price,ec_special_price'));
    }

    public function testPlainCodesStayAndDuplicatesAreDropped(): void
    {
        $this->assertSame('price,cost', $this->model()->normalize('price, cost ,cat_price'));
    }

    public function testConfiguredPrefixIsStripped(): void
    {
        $this->assertSame('price', $this->model('shop_')->normalize('shop_price'));
    }

    public function testListFromMultiselectPost(): void
    {
        $this->assertSame('price,msrp', $this->model()->normalize(['cat_price', 'msrp', '']));
    }

    public function testEmptyValues(): void
    {
        $this->assertSame('', $this->model()->normalize(null));
        $this->assertSame('', $this->model()->normalize(''));
    }
}
