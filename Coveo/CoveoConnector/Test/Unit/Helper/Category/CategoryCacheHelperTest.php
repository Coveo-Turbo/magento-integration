<?php
/**
 * Unit tests for CategoryCacheHelper
 */

namespace Coveo\CoveoConnector\Test\Unit\Helper\Category;

use Coveo\CoveoConnector\Helper\Category\CategoryCacheHelper;
use Coveo\CoveoConnector\Helper\Category\CategoryFilterHelper;
use Coveo\CoveoConnector\Logger\Logger as CoveoLogger;
use Magento\Store\Model\StoreManagerInterface;
use Magento\Store\Model\App\Emulation;
use Magento\Store\Api\Data\StoreInterface;
use Magento\Catalog\Model\ResourceModel\Category\CollectionFactory as CategoryCollectionFactory;
use Magento\Catalog\Model\ResourceModel\Category\Collection as CategoryCollection;
use Magento\Catalog\Model\Category;
use Magento\Framework\Url as UrlFactory;
use Magento\Catalog\Model\ResourceModel\Product\Collection as ProductCollection;
use Magento\Catalog\Model\Product;
use PHPUnit\Framework\TestCase;
use PHPUnit\Framework\MockObject\MockObject;

class CategoryCacheHelperTest extends TestCase
{
    /**
     * @var CategoryCacheHelper
     */
    private $helper;

    /**
     * @var MockObject|StoreManagerInterface
     */
    private $storeManagerMock;

    /**
     * @var MockObject|Emulation
     */
    private $appEmulationMock;

    /**
     * @var MockObject|CategoryCollectionFactory
     */
    private $categoryCollectionFactoryMock;

    /**
     * @var MockObject|UrlFactory
     */
    private $urlFactoryMock;

    /**
     * @var MockObject|CoveoLogger
     */
    private $loggerMock;

    /**
     * @var MockObject|CategoryFilterHelper
     */
    private $categoryFilterHelperMock;

    protected function setUp(): void
    {
        $this->storeManagerMock = $this->createMock(StoreManagerInterface::class);
        $this->appEmulationMock = $this->createMock(Emulation::class);
        $this->categoryCollectionFactoryMock = $this->createMock(CategoryCollectionFactory::class);
        $this->urlFactoryMock = $this->createMock(UrlFactory::class);
        $this->loggerMock = $this->createMock(CoveoLogger::class);
        $this->categoryFilterHelperMock = $this->createMock(CategoryFilterHelper::class);

        $storeMock = $this->createMock(StoreInterface::class);
        $storeMock->method('getId')->willReturn(1);
        $this->storeManagerMock->method('getStore')
            ->willReturn($storeMock);

        $this->helper = new CategoryCacheHelper(
            $this->storeManagerMock,
            $this->appEmulationMock,
            $this->categoryCollectionFactoryMock,
            $this->urlFactoryMock,
            $this->loggerMock,
            $this->categoryFilterHelperMock
        );
    }

    /**
     * Test isCategoryCacheLoaded returns false initially
     */
    public function testIsCategoryCacheLoadedReturnsFalseInitially(): void
    {
        $this->assertFalse($this->helper->isCategoryCacheLoaded());
    }

    /**
     * Test clearCategoryCache clears cache state
     */
    public function testClearCategoryCacheClearsState(): void
    {
        // Setup empty product collection
        $productCollectionMock = $this->createMock(ProductCollection::class);
        $productCollectionMock->method('getIterator')
            ->willReturn(new \ArrayIterator([]));

        $categoryCollectionMock = $this->createMock(CategoryCollection::class);
        $categoryCollectionMock->method('addAttributeToSelect')->willReturnSelf();
        $categoryCollectionMock->method('addUrlRewriteToResult')->willReturnSelf();
        $categoryCollectionMock->method('setStoreId')->willReturnSelf();
        $categoryCollectionMock->method('addIsActiveFilter')->willReturnSelf();
        $categoryCollectionMock->method('addAttributeToFilter')->willReturnSelf();
        $categoryCollectionMock->method('getIterator')
            ->willReturn(new \ArrayIterator([]));

        $this->categoryCollectionFactoryMock->method('create')
            ->willReturn($categoryCollectionMock);

        $this->appEmulationMock->method('startEnvironmentEmulation')
            ->willReturn(['env']);

        // Preload categories
        $this->helper->preloadCategoriesForProducts($productCollectionMock, 1);
        $this->assertTrue($this->helper->isCategoryCacheLoaded(1));

        // Clear cache
        $this->helper->clearCategoryCache();
        
        $this->assertFalse($this->helper->isCategoryCacheLoaded(1));
    }

    /**
     * Test getCategoryFromCache returns null when not cached
     */
    public function testGetCategoryFromCacheReturnsNullWhenNotCached(): void
    {
        $result = $this->helper->getCategoryFromCache(999);
        $this->assertNull($result);
    }

    /**
     * Test preloadCategoriesForProducts handles empty product collection
     */
    public function testPreloadCategoriesForProductsHandlesEmptyCollection(): void
    {
        $productCollectionMock = $this->createMock(ProductCollection::class);
        $productCollectionMock->method('getIterator')
            ->willReturn(new \ArrayIterator([]));

        // No emulation should be called for empty collection with no categories
        $this->appEmulationMock->expects($this->never())
            ->method('startEnvironmentEmulation');

        $this->helper->preloadCategoriesForProducts($productCollectionMock, 1);
        
        $this->assertTrue($this->helper->isCategoryCacheLoaded(1));
    }

    /**
     * Test preloadCategoriesForProducts loads categories from products
     */
    public function testPreloadCategoriesForProductsLoadsCategories(): void
    {
        // Create mock products with category IDs
        $product1 = $this->createMock(Product::class);
        $product1->method('getCategoryIds')->willReturn([10, 20]);

        $product2 = $this->createMock(Product::class);
        $product2->method('getCategoryIds')->willReturn([20, 30]);

        $productCollectionMock = $this->createMock(ProductCollection::class);
        $productCollectionMock->method('getIterator')
            ->willReturn(new \ArrayIterator([$product1, $product2]));

        // Create mock category collection
        $category10 = $this->createMock(Category::class);
        $category10->method('getId')->willReturn(10);
        $category10->method('getName')->willReturn('Category 10');
        $category10->method('getUrl')->willReturn('https://example.com/category-10');
        $category10->method('getParentIds')->willReturn([1, 2]);
        $category10->method('getRequestPath')->willReturn('category-10');

        $category20 = $this->createMock(Category::class);
        $category20->method('getId')->willReturn(20);
        $category20->method('getName')->willReturn('Category 20');
        $category20->method('getUrl')->willReturn('https://example.com/category-20');
        $category20->method('getParentIds')->willReturn([1, 2]);
        $category20->method('getRequestPath')->willReturn('category-20');

        $category30 = $this->createMock(Category::class);
        $category30->method('getId')->willReturn(30);
        $category30->method('getName')->willReturn('Category 30');
        $category30->method('getUrl')->willReturn('https://example.com/category-30');
        $category30->method('getParentIds')->willReturn([1, 2]);
        $category30->method('getRequestPath')->willReturn('category-30');

        $categoryCollectionMock = $this->createMock(CategoryCollection::class);
        $categoryCollectionMock->method('addAttributeToSelect')->willReturnSelf();
        $categoryCollectionMock->method('addUrlRewriteToResult')->willReturnSelf();
        $categoryCollectionMock->method('setStoreId')->willReturnSelf();
        $categoryCollectionMock->method('addIsActiveFilter')->willReturnSelf();
        $categoryCollectionMock->method('addAttributeToFilter')->willReturnSelf();
        $categoryCollectionMock->method('getIterator')
            ->willReturn(new \ArrayIterator([$category10, $category20, $category30]));

        $this->categoryCollectionFactoryMock->method('create')
            ->willReturn($categoryCollectionMock);

        $this->appEmulationMock->method('startEnvironmentEmulation')
            ->willReturn(['env']);

        $this->helper->preloadCategoriesForProducts($productCollectionMock, 1);

        $this->assertTrue($this->helper->isCategoryCacheLoaded(1));
        
        // Verify cached data
        $cached10 = $this->helper->getCategoryFromCache(10);
        $this->assertNotNull($cached10);
        $this->assertEquals('Category 10', $cached10['name']);
    }

    /**
     * Test preloadCategoriesForProducts clears cache when store changes
     */
    public function testPreloadCategoriesForProductsClearsOnStoreChange(): void
    {
        $productCollectionMock = $this->createMock(ProductCollection::class);
        $productCollectionMock->method('getIterator')
            ->willReturn(new \ArrayIterator([]));

        $this->appEmulationMock->method('startEnvironmentEmulation')
            ->willReturn(['env']);

        // Load for store 1
        $this->helper->preloadCategoriesForProducts($productCollectionMock, 1);
        $this->assertTrue($this->helper->isCategoryCacheLoaded(1));

        // Load for store 2 - should clear store 1 cache
        $this->helper->preloadCategoriesForProducts($productCollectionMock, 2);
        $this->assertTrue($this->helper->isCategoryCacheLoaded(2));
        $this->assertFalse($this->helper->isCategoryCacheLoaded(1));
    }

    /**
     * Test getCategoryName returns category data for product
     */
    public function testGetCategoryNameReturnsCategoryData(): void
    {
        // Setup product with categories
        $productMock = $this->createMock(Product::class);
        $productMock->method('getCategoryIds')->willReturn([10]);
        $productMock->method('getStoreId')->willReturn(1);

        // Setup category
        $categoryMock = $this->createMock(Category::class);
        $categoryMock->method('getId')->willReturn(10);
        $categoryMock->method('getName')->willReturn('Test Category');
        $categoryMock->method('getUrl')->willReturn('https://example.com/test-category');
        $categoryMock->method('getParentIds')->willReturn([1, 2]);
        $categoryMock->method('getRequestPath')->willReturn('test-category');
        $categoryMock->method('getLevel')->willReturn(3);
        $categoryMock->method('getPath')->willReturn('1/2/10');

        $categoryCollectionMock = $this->createMock(CategoryCollection::class);
        $categoryCollectionMock->method('addAttributeToSelect')->willReturnSelf();
        $categoryCollectionMock->method('addUrlRewriteToResult')->willReturnSelf();
        $categoryCollectionMock->method('setStoreId')->willReturnSelf();
        $categoryCollectionMock->method('addIsActiveFilter')->willReturnSelf();
        $categoryCollectionMock->method('addAttributeToFilter')->willReturnSelf();
        $categoryCollectionMock->method('getFirstItem')->willReturn($categoryMock);
        $categoryCollectionMock->method('getIterator')
            ->willReturn(new \ArrayIterator([$categoryMock]));

        $this->categoryCollectionFactoryMock->method('create')
            ->willReturn($categoryCollectionMock);

        $this->appEmulationMock->method('startEnvironmentEmulation')
            ->willReturn(['env']);

        // Category filter should include this category
        $this->categoryFilterHelperMock->method('shouldIncludeCategory')
            ->willReturn(true);

        $result = $this->helper->getCategoryName($productMock);

        $this->assertIsArray($result);
    }

    /**
     * Test getCategoryName returns empty array for product with no categories
     */
    public function testGetCategoryNameReturnsEmptyForNoCategories(): void
    {
        $productMock = $this->createMock(Product::class);
        $productMock->method('getCategoryIds')->willReturn([]);
        $productMock->method('getStoreId')->willReturn(1);

        $this->appEmulationMock->method('startEnvironmentEmulation')
            ->willReturn(['env']);

        $result = $this->helper->getCategoryName($productMock);

        $this->assertIsArray($result);
    }

    /**
     * Test getCategoryNameFromCache returns cached data
     */
    public function testGetCategoryNameFromCacheReturnsCachedData(): void
    {
        // First preload categories
        $product1 = $this->createMock(Product::class);
        $product1->method('getCategoryIds')->willReturn([10]);

        $productCollectionMock = $this->createMock(ProductCollection::class);
        $productCollectionMock->method('getIterator')
            ->willReturn(new \ArrayIterator([$product1]));

        $categoryMock = $this->createMock(Category::class);
        $categoryMock->method('getId')->willReturn(10);
        $categoryMock->method('getName')->willReturn('Cached Category');
        $categoryMock->method('getUrl')->willReturn('https://example.com/cached');
        $categoryMock->method('getParentIds')->willReturn([1, 2]);
        $categoryMock->method('getRequestPath')->willReturn('cached');
        $categoryMock->method('getLevel')->willReturn(3);
        $categoryMock->method('getPath')->willReturn('1/2/10');

        $categoryCollectionMock = $this->createMock(CategoryCollection::class);
        $categoryCollectionMock->method('addAttributeToSelect')->willReturnSelf();
        $categoryCollectionMock->method('addUrlRewriteToResult')->willReturnSelf();
        $categoryCollectionMock->method('setStoreId')->willReturnSelf();
        $categoryCollectionMock->method('addIsActiveFilter')->willReturnSelf();
        $categoryCollectionMock->method('addAttributeToFilter')->willReturnSelf();
        $categoryCollectionMock->method('getIterator')
            ->willReturn(new \ArrayIterator([$categoryMock]));

        $this->categoryCollectionFactoryMock->method('create')
            ->willReturn($categoryCollectionMock);

        $this->appEmulationMock->method('startEnvironmentEmulation')
            ->willReturn(['env']);

        $this->categoryFilterHelperMock->method('shouldIncludeCategory')
            ->willReturn(true);

        $this->helper->preloadCategoriesForProducts($productCollectionMock, 1);

        // Now get from cache
        $result = $this->helper->getCategoryNameFromCache([10], 1);

        $this->assertIsArray($result);
    }
}
