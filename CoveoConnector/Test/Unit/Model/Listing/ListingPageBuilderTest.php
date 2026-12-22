<?php
/**
 * ListingPageBuilder Unit Test
 */

namespace Coveo\CoveoConnector\Test\Unit\Model\Listing;

use Coveo\CoveoConnector\Model\Listing\ListingPageBuilder;
use PHPUnit\Framework\TestCase;

class ListingPageBuilderTest extends TestCase
{
    /** @var ListingPageBuilder */
    private $builder;

    private $category = [
        'id' => 42,
        'name' => 'Drills',
        'path' => 'Power Tools|Drills',
        'url' => 'https://shop.test/power-tools/drills.html',
    ];

    protected function setUp(): void
    {
        $this->builder = new ListingPageBuilder();
    }

    public function testBuildsListingPage(): void
    {
        $page = $this->builder->build($this->category, 'Magento', 'default', 'site', 'ec_category');

        $this->assertSame('Magento [default] Power Tools > Drills (#42)', $page['name']);
        $this->assertSame('site', $page['trackingId']);
        $this->assertSame([['url' => 'https://shop.test/power-tools/drills.html']], $page['patterns']);
        $this->assertSame(
            [[
                'fieldName' => 'ec_category',
                'operator' => 'isExactly',
                'value' => ['type' => 'string', 'value' => 'Power Tools|Drills'],
            ]],
            $page['pageRules'][0]['filters']
        );
    }

    public function testParsesOnlyOwnPages(): void
    {
        $name = 'Magento [default] Power Tools > Drills (#42)';
        $this->assertSame(42, $this->builder->parseOwnedCategoryId($name, 'Magento', 'default'));
        $this->assertNull($this->builder->parseOwnedCategoryId($name, 'Magento', 'fr'));
        $this->assertNull($this->builder->parseOwnedCategoryId('Summer sale', 'Magento', 'default'));
        $this->assertNull($this->builder->parseOwnedCategoryId('Magento [default] Hand made', 'Magento', 'default'));
    }

    public function testLongNamesAreCutTo255(): void
    {
        $category = $this->category;
        $category['path'] = str_repeat('Very long category name|', 20) . 'Leaf';
        $name = $this->builder->buildName($category, 'Magento', 'default');

        $this->assertLessThanOrEqual(255, mb_strlen($name));
        $this->assertSame(42, $this->builder->parseOwnedCategoryId($name, 'Magento', 'default'));
        $this->assertStringEndsWith('Leaf (#42)', $name);
    }

    public function testDiffersIgnoresIdsAndTrailingSlash(): void
    {
        $wanted = $this->builder->build($this->category, 'Magento', 'default', 'site', 'ec_category');
        $existing = $wanted;
        $existing['id'] = 'abc';
        $existing['patterns'] = [['url' => 'https://shop.test/power-tools/drills.html/']];
        $existing['pageRules'][0]['id'] = 'r1';

        $this->assertFalse($this->builder->differs($existing, $wanted));
    }

    public function testDiffersWhenUrlOrPathChanges(): void
    {
        $wanted = $this->builder->build($this->category, 'Magento', 'default', 'site', 'ec_category');

        $moved = $wanted;
        $moved['patterns'] = [['url' => 'https://shop.test/drills.html']];
        $this->assertTrue($this->builder->differs($moved, $wanted));

        $renamed = $wanted;
        $renamed['pageRules'][0]['filters'][0]['value']['value'] = 'Tools|Drills';
        $this->assertTrue($this->builder->differs($renamed, $wanted));
    }
}
