<?php
/**
 * Unit tests for ParentChildProcessor item-group scenarios.
 */

namespace Coveo\CoveoConnector\Test\Unit\Helper\Product;

use Coveo\CoveoConnector\Api\Constants;
use Coveo\CoveoConnector\Helper\Config\ConfigHelper;
use Coveo\CoveoConnector\Helper\Dictionary\DictionaryFieldHelper;
use Coveo\CoveoConnector\Helper\Dictionary\DictionaryStoreHelper;
use Coveo\CoveoConnector\Helper\Email\EmailHelper;
use Coveo\CoveoConnector\Helper\Product\ParentChildProcessor;
use Coveo\CoveoConnector\Helper\Product\ParentProductHelper;
use Coveo\CoveoConnector\Helper\Product\ProductCollectionHelper;
use Coveo\CoveoConnector\Helper\Product\ProductDataBuilder;
use Coveo\CoveoConnector\Helper\Product\ProductLookupHelper;
use Coveo\CoveoConnector\Helper\Sync\SyncTableHelper;
use Coveo\CoveoConnector\Logger\Logger as CoveoLogger;
use Magento\Bundle\Api\ProductLinkManagementInterface;
use Magento\Catalog\Model\Product;
use Magento\Framework\App\ResourceConnection;
use Magento\Framework\Stdlib\DateTime\DateTime;
use PHPUnit\Framework\MockObject\MockObject;
use PHPUnit\Framework\TestCase;

class ParentChildProcessorTest extends TestCase
{
    /** @var ProductDataBuilder|MockObject */
    private $productDataBuilderMock;

    /** @var ConfigHelper|MockObject */
    private $configHelperMock;

    /** @var DictionaryStoreHelper|MockObject */
    private $dictionaryStoreHelperMock;

    /** @var CoveoLogger|MockObject */
    private $loggerMock;

    /** @var ParentChildProcessor */
    private $processor;

    protected function setUp(): void
    {
        $this->productDataBuilderMock = $this->createMock(ProductDataBuilder::class);
        $this->configHelperMock = $this->createMock(ConfigHelper::class);
        $this->dictionaryStoreHelperMock = $this->createMock(DictionaryStoreHelper::class);
        $this->loggerMock = $this->createMock(CoveoLogger::class);

        $this->processor = new ParentChildProcessor(
            $this->createMock(ProductLinkManagementInterface::class),
            $this->createMock(ResourceConnection::class),
            $this->createMock(EmailHelper::class),
            $this->configHelperMock,
            $this->productDataBuilderMock,
            $this->createMock(ProductLookupHelper::class),
            $this->createMock(ProductCollectionHelper::class),
            $this->createMock(ParentProductHelper::class),
            $this->dictionaryStoreHelperMock,
            $this->createMock(DictionaryFieldHelper::class),
            $this->createMock(SyncTableHelper::class),
            $this->createMock(DateTime::class),
            $this->loggerMock
        );

        $this->configHelperMock->method('getUseItemGroupId')->willReturn(true);
        $this->configHelperMock->method('getDebugMode')->willReturn(0);
        $this->dictionaryStoreHelperMock->method('isDictionaryField')->willReturn(false);
    }

    public function testGetParentChildDataSimpleWithoutParentKeepsSingleProduct(): void
    {
        $typeInstance = new class {
            public function getAssociatedProducts($product): array
            {
                return [];
            }
        };

        $simple = $this->getMockBuilder(Product::class)
            ->disableOriginalConstructor()
            ->onlyMethods(['getEntityId', 'getTypeId', 'getTypeInstance'])
            ->getMock();
        $simple->method('getEntityId')->willReturn(101);
        $simple->method('getTypeId')->willReturn('simple');
        $simple->method('getTypeInstance')->willReturn($typeInstance);

        $this->productDataBuilderMock->method('build')->willReturn([
            Constants::DOCUMENTID => 'product://101',
            Constants::EC_SKUS => 'SKU101',
            Constants::OBJECTTYPE => Constants::PRODUCT,
            Constants::EC_ITEM_GROUP_ID => 101,
        ]);

        $result = $this->processor->getParentChildData([$simple], 1);

        $this->assertArrayHasKey(Constants::PARENT_PRODUCT_ARRAY, $result);
        $this->assertArrayHasKey(101, $result[Constants::PARENT_PRODUCT_ARRAY]);
        $this->assertSame(101, $result[Constants::PARENT_PRODUCT_ARRAY][101][Constants::EC_PARENT_ID]);
        $this->assertSame(101, $result[Constants::PARENT_PRODUCT_ARRAY][101][Constants::EC_ITEM_GROUP_ID]);
        $this->assertEmpty($result[Constants::CHILD_PRODUCT_ARRAY]);
        $this->assertEmpty($result['standaloneProductArray']);
    }

    public function testGetParentChildDataConfigurableChildNotVisibleCreatesGroupedVariantOnly(): void
    {
        $child = $this->getMockBuilder(Product::class)
            ->disableOriginalConstructor()
            ->onlyMethods(['getId', 'getEntityId', 'getVisibility', 'getSku', 'getFinalPrice'])
            ->getMock();
        $child->method('getId')->willReturn(201);
        $child->method('getEntityId')->willReturn(201);
        $child->method('getVisibility')->willReturn(1);
        $child->method('getSku')->willReturn('SKU201');
        $child->method('getFinalPrice')->willReturn(10.0);

        $typeInstance = new class ($child) {
            /** @var Product */
            private $child;

            public function __construct(Product $child)
            {
                $this->child = $child;
            }

            public function getAssociatedProducts($product): array
            {
                return [];
            }

            public function getUsedProducts($product): array
            {
                return [$this->child];
            }
        };

        $configurable = $this->getMockBuilder(Product::class)
            ->disableOriginalConstructor()
            ->onlyMethods(['getEntityId', 'getTypeId', 'getTypeInstance'])
            ->getMock();
        $configurable->method('getEntityId')->willReturn(200);
        $configurable->method('getTypeId')->willReturn(Constants::CONFIGURABLE);
        $configurable->method('getTypeInstance')->willReturn($typeInstance);

        $this->productDataBuilderMock->method('build')->willReturnCallback(function ($product) {
            if ($product->getEntityId() === 200) {
                return [
                    Constants::DOCUMENTID => 'product://200',
                    Constants::EC_SKUS => 'SKU200',
                    Constants::OBJECTTYPE => Constants::PRODUCT,
                    Constants::EC_ITEM_GROUP_ID => 200,
                ];
            }

            return [
                Constants::DOCUMENTID => 'product://201',
                Constants::EC_SKUS => 'SKU201',
                Constants::OBJECTTYPE => Constants::PRODUCT,
                Constants::EC_ITEM_GROUP_ID => 201,
            ];
        });

        $result = $this->processor->getParentChildData([$configurable], 1);

        $childKey = '201_200';
        $this->assertArrayHasKey($childKey, $result[Constants::CHILD_PRODUCT_ARRAY]);
        $this->assertSame(Constants::VARIANT, $result[Constants::CHILD_PRODUCT_ARRAY][$childKey][Constants::OBJECTTYPE]);
        $this->assertSame(200, $result[Constants::CHILD_PRODUCT_ARRAY][$childKey][Constants::EC_ITEM_GROUP_ID]);
        $this->assertArrayNotHasKey('201' . Constants::STANDALONE_DOCID_SUFFIX, $result['standaloneProductArray']);
        $this->assertArrayHasKey(201, $result[Constants::UNSET_CHILD_ARRAY]);
    }

    public function testGetParentChildDataConfigurableChildVisibleCreatesGroupedAndStandaloneProducts(): void
    {
        $child = $this->getMockBuilder(Product::class)
            ->disableOriginalConstructor()
            ->onlyMethods(['getId', 'getEntityId', 'getVisibility', 'getSku', 'getFinalPrice'])
            ->getMock();
        $child->method('getId')->willReturn(301);
        $child->method('getEntityId')->willReturn(301);
        $child->method('getVisibility')->willReturn(4);
        $child->method('getSku')->willReturn('SKU301');
        $child->method('getFinalPrice')->willReturn(12.0);

        $typeInstance = new class ($child) {
            /** @var Product */
            private $child;

            public function __construct(Product $child)
            {
                $this->child = $child;
            }

            public function getAssociatedProducts($product): array
            {
                return [];
            }

            public function getUsedProducts($product): array
            {
                return [$this->child];
            }
        };

        $configurable = $this->getMockBuilder(Product::class)
            ->disableOriginalConstructor()
            ->onlyMethods(['getEntityId', 'getTypeId', 'getTypeInstance'])
            ->getMock();
        $configurable->method('getEntityId')->willReturn(300);
        $configurable->method('getTypeId')->willReturn(Constants::CONFIGURABLE);
        $configurable->method('getTypeInstance')->willReturn($typeInstance);

        $this->productDataBuilderMock->method('build')->willReturnCallback(function ($product) {
            if ($product->getEntityId() === 300) {
                return [
                    Constants::DOCUMENTID => 'product://300',
                    Constants::EC_SKUS => 'SKU300',
                    Constants::OBJECTTYPE => Constants::PRODUCT,
                    Constants::EC_ITEM_GROUP_ID => 300,
                ];
            }

            return [
                Constants::DOCUMENTID => 'product://301',
                Constants::EC_SKUS => 'SKU301',
                Constants::OBJECTTYPE => Constants::PRODUCT,
                Constants::EC_ITEM_GROUP_ID => 301,
            ];
        });

        $result = $this->processor->getParentChildData([$configurable], 1);

        $groupedKey = '301_300';
        $standaloneKey = '301' . Constants::STANDALONE_DOCID_SUFFIX;

        $this->assertArrayHasKey($groupedKey, $result[Constants::CHILD_PRODUCT_ARRAY]);
        $this->assertSame(Constants::PRODUCT, $result[Constants::CHILD_PRODUCT_ARRAY][$groupedKey][Constants::OBJECTTYPE]);
        $this->assertSame(300, $result[Constants::CHILD_PRODUCT_ARRAY][$groupedKey][Constants::EC_ITEM_GROUP_ID]);

        $this->assertArrayHasKey($standaloneKey, $result['standaloneProductArray']);
        $this->assertSame(Constants::PRODUCT, $result['standaloneProductArray'][$standaloneKey][Constants::OBJECTTYPE]);
        $this->assertSame(301, $result['standaloneProductArray'][$standaloneKey][Constants::EC_PARENT_ID]);
        $this->assertSame(301, $result['standaloneProductArray'][$standaloneKey][Constants::EC_ITEM_GROUP_ID]);
        $this->assertSame('product://301' . Constants::STANDALONE_DOCID_SUFFIX, $result['standaloneProductArray'][$standaloneKey][Constants::DOCUMENTID]);
        $this->assertArrayNotHasKey($standaloneKey, $result[Constants::PARENT_PRODUCT_ARRAY]);
    }

    public function testGetParentChildDataCollectionWithConfigurableAndVisibleChildQueuesGroupedAndStandalone(): void
    {
        $child = $this->getMockBuilder(Product::class)
            ->disableOriginalConstructor()
            ->onlyMethods(['getId', 'getEntityId', 'getVisibility', 'getSku', 'getFinalPrice', 'getTypeId', 'getTypeInstance'])
            ->getMock();
        $child->method('getId')->willReturn(401);
        $child->method('getEntityId')->willReturn(401);
        $child->method('getVisibility')->willReturn(4);
        $child->method('getSku')->willReturn('SKU401');
        $child->method('getFinalPrice')->willReturn(15.0);
        $child->method('getTypeId')->willReturn('simple');
        $child->method('getTypeInstance')->willReturn(new class {
            public function getAssociatedProducts($product): array
            {
                return [];
            }
        });

        $typeInstance = new class ($child) {
            /** @var Product */
            private $child;

            public function __construct(Product $child)
            {
                $this->child = $child;
            }

            public function getAssociatedProducts($product): array
            {
                return [];
            }

            public function getUsedProducts($product): array
            {
                return [$this->child];
            }
        };

        $configurable = $this->getMockBuilder(Product::class)
            ->disableOriginalConstructor()
            ->onlyMethods(['getEntityId', 'getTypeId', 'getTypeInstance'])
            ->getMock();
        $configurable->method('getEntityId')->willReturn(400);
        $configurable->method('getTypeId')->willReturn(Constants::CONFIGURABLE);
        $configurable->method('getTypeInstance')->willReturn($typeInstance);

        $this->productDataBuilderMock->method('build')->willReturnCallback(function ($product) {
            if ($product->getEntityId() === 400) {
                return [
                    Constants::DOCUMENTID => 'product://400',
                    Constants::EC_SKUS => 'SKU400',
                    Constants::OBJECTTYPE => Constants::PRODUCT,
                    Constants::EC_ITEM_GROUP_ID => 400,
                ];
            }

            return [
                Constants::DOCUMENTID => 'product://401',
                Constants::EC_SKUS => 'SKU401',
                Constants::OBJECTTYPE => Constants::PRODUCT,
                Constants::EC_ITEM_GROUP_ID => 401,
            ];
        });

        $result = $this->processor->getParentChildData([$configurable, $child], 1);

        $groupedKey = '401_400';
        $standaloneKey = '401' . Constants::STANDALONE_DOCID_SUFFIX;

        $this->assertArrayHasKey(401, $result[Constants::UNSET_CHILD_ARRAY]);
        $this->assertSame(401, $result[Constants::PARENT_PRODUCT_ARRAY][401][Constants::EC_ITEM_GROUP_ID]);
        $this->assertArrayHasKey($groupedKey, $result[Constants::CHILD_PRODUCT_ARRAY]);
        $this->assertSame(400, $result[Constants::CHILD_PRODUCT_ARRAY][$groupedKey][Constants::EC_ITEM_GROUP_ID]);
        $this->assertArrayHasKey($standaloneKey, $result['standaloneProductArray']);
        $this->assertSame(401, $result['standaloneProductArray'][$standaloneKey][Constants::EC_ITEM_GROUP_ID]);
    }

    public function testGetParentChildDataCollectionWithConfigurableAndNonVisibleChildQueuesSingleVariant(): void
    {
        $child = $this->getMockBuilder(Product::class)
            ->disableOriginalConstructor()
            ->onlyMethods(['getId', 'getEntityId', 'getVisibility', 'getSku', 'getFinalPrice', 'getTypeId', 'getTypeInstance'])
            ->getMock();
        $child->method('getId')->willReturn(501);
        $child->method('getEntityId')->willReturn(501);
        $child->method('getVisibility')->willReturn(1);
        $child->method('getSku')->willReturn('SKU501');
        $child->method('getFinalPrice')->willReturn(11.0);
        $child->method('getTypeId')->willReturn('simple');
        $child->method('getTypeInstance')->willReturn(new class {
            public function getAssociatedProducts($product): array
            {
                return [];
            }
        });

        $typeInstance = new class ($child) {
            /** @var Product */
            private $child;

            public function __construct(Product $child)
            {
                $this->child = $child;
            }

            public function getAssociatedProducts($product): array
            {
                return [];
            }

            public function getUsedProducts($product): array
            {
                return [$this->child];
            }
        };

        $configurable = $this->getMockBuilder(Product::class)
            ->disableOriginalConstructor()
            ->onlyMethods(['getEntityId', 'getTypeId', 'getTypeInstance'])
            ->getMock();
        $configurable->method('getEntityId')->willReturn(500);
        $configurable->method('getTypeId')->willReturn(Constants::CONFIGURABLE);
        $configurable->method('getTypeInstance')->willReturn($typeInstance);

        $this->productDataBuilderMock->method('build')->willReturnCallback(function ($product) {
            if ($product->getEntityId() === 500) {
                return [
                    Constants::DOCUMENTID => 'product://500',
                    Constants::EC_SKUS => 'SKU500',
                    Constants::OBJECTTYPE => Constants::PRODUCT,
                    Constants::EC_ITEM_GROUP_ID => 500,
                ];
            }

            return [
                Constants::DOCUMENTID => 'product://501',
                Constants::EC_SKUS => 'SKU501',
                Constants::OBJECTTYPE => Constants::PRODUCT,
                Constants::EC_ITEM_GROUP_ID => 501,
            ];
        });

        $result = $this->processor->getParentChildData([$configurable, $child], 1);

        $groupedKey = '501_500';
        $standaloneKey = '501' . Constants::STANDALONE_DOCID_SUFFIX;

        $this->assertArrayHasKey(501, $result[Constants::UNSET_CHILD_ARRAY]);
        $this->assertSame(501, $result[Constants::PARENT_PRODUCT_ARRAY][501][Constants::EC_ITEM_GROUP_ID]);
        $this->assertArrayHasKey($groupedKey, $result[Constants::CHILD_PRODUCT_ARRAY]);
        $this->assertSame(Constants::VARIANT, $result[Constants::CHILD_PRODUCT_ARRAY][$groupedKey][Constants::OBJECTTYPE]);
        $this->assertSame(500, $result[Constants::CHILD_PRODUCT_ARRAY][$groupedKey][Constants::EC_ITEM_GROUP_ID]);
        $this->assertArrayNotHasKey($standaloneKey, $result['standaloneProductArray']);
    }
}
