<?php
/**
 * CategoryProvider path building Unit Test
 */

namespace Coveo\CoveoConnector\Test\Unit\Model\Listing;

use Coveo\CoveoConnector\Helper\Category\CategoryFilterHelper;
use Coveo\CoveoConnector\Model\Listing\CategoryProvider;
use Magento\Catalog\Model\ResourceModel\Category\CollectionFactory;
use Magento\Store\Model\App\Emulation;
use Magento\Store\Model\StoreManagerInterface;
use PHPUnit\Framework\TestCase;

class CategoryProviderTest extends TestCase
{
    private function provider(): CategoryProvider
    {
        return new CategoryProvider(
            $this->createMock(CollectionFactory::class),
            $this->createMock(StoreManagerInterface::class),
            $this->createMock(Emulation::class),
            $this->createMock(CategoryFilterHelper::class)
        );
    }

    private function cat(string $name, string $path, bool $included = true, string $url = 'u'): array
    {
        return ['name' => $name, 'path' => $path, 'included' => $included, 'url' => 'https://s/' . $url];
    }

    public function testBuildsNamePathsWithoutRoot(): void
    {
        $result = $this->provider()->buildPaths([
            3 => $this->cat('Power Tools', '1/2/3', true, 'power-tools'),
            4 => $this->cat('Drills', '1/2/3/4', true, 'power-tools/drills'),
        ], 2);

        $this->assertSame([
            ['id' => 3, 'name' => 'Power Tools', 'path' => 'Power Tools', 'url' => 'https://s/power-tools'],
            ['id' => 4, 'name' => 'Drills', 'path' => 'Power Tools|Drills', 'url' => 'https://s/power-tools/drills'],
        ], $result);
    }

    public function testStoreRootWithAnotherIdKeepsItsNameInThePath(): void
    {
        // Root 30 is named "Store Root". The product sync indexes "Store Root|Drills".
        $result = $this->provider()->buildPaths([
            30 => $this->cat('Store Root', '1/30', true, 'store-root'),
            31 => $this->cat('Drills', '1/30/31', true, 'drills'),
        ], 30);

        $this->assertSame([31], array_column($result, 'id'));
        $this->assertSame('Store Root|Drills', $result[0]['path']);
    }

    public function testExcludedStoreRootSkipsEverythingBelowIt(): void
    {
        $result = $this->provider()->buildPaths([
            30 => $this->cat('Store Root', '1/30', false),
            31 => $this->cat('Drills', '1/30/31'),
        ], 30);

        $this->assertSame([], $result);
    }

    public function testSkipsExcludedCategoryAndItsChildren(): void
    {
        $result = $this->provider()->buildPaths([
            3 => $this->cat('Hidden', '1/2/3', false),
            4 => $this->cat('Child', '1/2/3/4'),
            5 => $this->cat('Shown', '1/2/5'),
        ], 2);

        $this->assertSame([5], array_column($result, 'id'));
    }

    public function testSkipsChildOfInactiveParent(): void
    {
        // Parent 3 is not in the list (inactive), so 4 is skipped.
        $result = $this->provider()->buildPaths([4 => $this->cat('Child', '1/2/3/4')], 2);
        $this->assertSame([], $result);
    }

    public function testSkipsCategoryWithoutUrl(): void
    {
        $category = $this->cat('No URL', '1/2/3');
        $category['url'] = '';
        $this->assertSame([], $this->provider()->buildPaths([3 => $category], 2));
    }
}
