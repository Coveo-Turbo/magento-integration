<?php
/**
 * CategoryFilterHelper Unit Test
 */

namespace Coveo\CoveoConnector\Test\Unit\Helper\Category;

use Coveo\CoveoConnector\Helper\Category\CategoryFilterHelper;
use Magento\Framework\App\Config\ScopeConfigInterface;
use Magento\Catalog\Model\Category;
use PHPUnit\Framework\TestCase;

class CategoryFilterHelperTest extends TestCase
{
    /**
     * @var CategoryFilterHelper
     */
    private $categoryFilterHelper;

    /**
     * @var ScopeConfigInterface|\PHPUnit\Framework\MockObject\MockObject
     */
    private $scopeConfigMock;

    protected function setUp(): void
    {
        $this->scopeConfigMock = $this->createMock(ScopeConfigInterface::class);
        $this->categoryFilterHelper = new CategoryFilterHelper($this->scopeConfigMock);
    }

    public function testIsCategoryFilterEnabledReturnsTrue(): void
    {
        $this->scopeConfigMock->expects($this->once())
            ->method('getValue')
            ->with(
                CategoryFilterHelper::XML_PATH_CATEGORY_FILTER_ENABLED,
                ScopeConfigInterface::SCOPE_TYPE_DEFAULT
            )
            ->willReturn('1');

        $this->assertTrue($this->categoryFilterHelper->isCategoryFilterEnabled());
    }

    public function testIsCategoryFilterEnabledReturnsFalse(): void
    {
        $this->scopeConfigMock->expects($this->once())
            ->method('getValue')
            ->with(
                CategoryFilterHelper::XML_PATH_CATEGORY_FILTER_ENABLED,
                ScopeConfigInterface::SCOPE_TYPE_DEFAULT
            )
            ->willReturn('0');

        $this->assertFalse($this->categoryFilterHelper->isCategoryFilterEnabled());
    }

    public function testGetCategoryFilterAttribute(): void
    {
        $attributeCode = 'is_active';

        $this->scopeConfigMock->expects($this->once())
            ->method('getValue')
            ->with(
                CategoryFilterHelper::XML_PATH_CATEGORY_FILTER_ATTRIBUTE,
                ScopeConfigInterface::SCOPE_TYPE_DEFAULT
            )
            ->willReturn($attributeCode);

        $this->assertEquals($attributeCode, $this->categoryFilterHelper->getCategoryFilterAttribute());
    }

    public function testGetCategoryFilterActionReturnsInclude(): void
    {
        $this->scopeConfigMock->expects($this->once())
            ->method('getValue')
            ->with(
                CategoryFilterHelper::XML_PATH_CATEGORY_FILTER_ACTION,
                ScopeConfigInterface::SCOPE_TYPE_DEFAULT
            )
            ->willReturn('include');

        $this->assertEquals('include', $this->categoryFilterHelper->getCategoryFilterAction());
    }

    public function testGetCategoryFilterActionReturnsExclude(): void
    {
        $this->scopeConfigMock->expects($this->once())
            ->method('getValue')
            ->with(
                CategoryFilterHelper::XML_PATH_CATEGORY_FILTER_ACTION,
                ScopeConfigInterface::SCOPE_TYPE_DEFAULT
            )
            ->willReturn('exclude');

        $this->assertEquals('exclude', $this->categoryFilterHelper->getCategoryFilterAction());
    }

    public function testGetCategoryFilterCondition(): void
    {
        $this->scopeConfigMock->expects($this->once())
            ->method('getValue')
            ->with(
                CategoryFilterHelper::XML_PATH_CATEGORY_FILTER_CONDITION,
                ScopeConfigInterface::SCOPE_TYPE_DEFAULT
            )
            ->willReturn('1');

        $this->assertEquals('1', $this->categoryFilterHelper->getCategoryFilterCondition());
    }

    public function testShouldIncludeCategoryWithFilterDisabled(): void
    {
        $this->scopeConfigMock->expects($this->once())
            ->method('getValue')
            ->with(
                CategoryFilterHelper::XML_PATH_CATEGORY_FILTER_ENABLED,
                ScopeConfigInterface::SCOPE_TYPE_DEFAULT
            )
            ->willReturn('0');

        $categoryMock = $this->createMock(Category::class);
        
        // When filter is disabled, all categories should be included
        $this->assertTrue($this->categoryFilterHelper->shouldIncludeCategory($categoryMock));
    }

    public function testShouldIncludeCategoryWithIncludeActionMatching(): void
    {
        $this->scopeConfigMock->expects($this->exactly(4))
            ->method('getValue')
            ->willReturnMap([
                [CategoryFilterHelper::XML_PATH_CATEGORY_FILTER_ENABLED, ScopeConfigInterface::SCOPE_TYPE_DEFAULT, null, '1'],
                [CategoryFilterHelper::XML_PATH_CATEGORY_FILTER_ATTRIBUTE, ScopeConfigInterface::SCOPE_TYPE_DEFAULT, null, 'is_active'],
                [CategoryFilterHelper::XML_PATH_CATEGORY_FILTER_ACTION, ScopeConfigInterface::SCOPE_TYPE_DEFAULT, null, 'include'],
                [CategoryFilterHelper::XML_PATH_CATEGORY_FILTER_CONDITION, ScopeConfigInterface::SCOPE_TYPE_DEFAULT, null, '1'],
            ]);

        $categoryMock = $this->createMock(Category::class);
        $categoryMock->expects($this->once())
            ->method('getData')
            ->with('is_active')
            ->willReturn('1');
        
        $this->assertTrue($this->categoryFilterHelper->shouldIncludeCategory($categoryMock));
    }

    public function testShouldIncludeCategoryWithIncludeActionNotMatching(): void
    {
        $this->scopeConfigMock->expects($this->exactly(4))
            ->method('getValue')
            ->willReturnMap([
                [CategoryFilterHelper::XML_PATH_CATEGORY_FILTER_ENABLED, ScopeConfigInterface::SCOPE_TYPE_DEFAULT, null, '1'],
                [CategoryFilterHelper::XML_PATH_CATEGORY_FILTER_ATTRIBUTE, ScopeConfigInterface::SCOPE_TYPE_DEFAULT, null, 'is_active'],
                [CategoryFilterHelper::XML_PATH_CATEGORY_FILTER_ACTION, ScopeConfigInterface::SCOPE_TYPE_DEFAULT, null, 'include'],
                [CategoryFilterHelper::XML_PATH_CATEGORY_FILTER_CONDITION, ScopeConfigInterface::SCOPE_TYPE_DEFAULT, null, '1'],
            ]);

        $categoryMock = $this->createMock(Category::class);
        $categoryMock->expects($this->once())
            ->method('getData')
            ->with('is_active')
            ->willReturn('0');
        
        $this->assertFalse($this->categoryFilterHelper->shouldIncludeCategory($categoryMock));
    }

    public function testShouldIncludeCategoryWithExcludeActionMatching(): void
    {
        $this->scopeConfigMock->expects($this->exactly(4))
            ->method('getValue')
            ->willReturnMap([
                [CategoryFilterHelper::XML_PATH_CATEGORY_FILTER_ENABLED, ScopeConfigInterface::SCOPE_TYPE_DEFAULT, null, '1'],
                [CategoryFilterHelper::XML_PATH_CATEGORY_FILTER_ATTRIBUTE, ScopeConfigInterface::SCOPE_TYPE_DEFAULT, null, 'is_active'],
                [CategoryFilterHelper::XML_PATH_CATEGORY_FILTER_ACTION, ScopeConfigInterface::SCOPE_TYPE_DEFAULT, null, 'exclude'],
                [CategoryFilterHelper::XML_PATH_CATEGORY_FILTER_CONDITION, ScopeConfigInterface::SCOPE_TYPE_DEFAULT, null, '1'],
            ]);

        $categoryMock = $this->createMock(Category::class);
        $categoryMock->expects($this->once())
            ->method('getData')
            ->with('is_active')
            ->willReturn('1');
        
        // Exclude action with matching condition should return false
        $this->assertFalse($this->categoryFilterHelper->shouldIncludeCategory($categoryMock));
    }

    public function testShouldIncludeCategoryWithExcludeActionNotMatching(): void
    {
        $this->scopeConfigMock->expects($this->exactly(4))
            ->method('getValue')
            ->willReturnMap([
                [CategoryFilterHelper::XML_PATH_CATEGORY_FILTER_ENABLED, ScopeConfigInterface::SCOPE_TYPE_DEFAULT, null, '1'],
                [CategoryFilterHelper::XML_PATH_CATEGORY_FILTER_ATTRIBUTE, ScopeConfigInterface::SCOPE_TYPE_DEFAULT, null, 'is_active'],
                [CategoryFilterHelper::XML_PATH_CATEGORY_FILTER_ACTION, ScopeConfigInterface::SCOPE_TYPE_DEFAULT, null, 'exclude'],
                [CategoryFilterHelper::XML_PATH_CATEGORY_FILTER_CONDITION, ScopeConfigInterface::SCOPE_TYPE_DEFAULT, null, '1'],
            ]);

        $categoryMock = $this->createMock(Category::class);
        $categoryMock->expects($this->once())
            ->method('getData')
            ->with('is_active')
            ->willReturn('0');
        
        // Exclude action with non-matching condition should return true
        $this->assertTrue($this->categoryFilterHelper->shouldIncludeCategory($categoryMock));
    }
}
