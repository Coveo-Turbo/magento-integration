<?php
/**
 * Unit tests for ProductUrlHelper
 */

namespace Coveo\CoveoConnector\Test\Unit\Helper\Product;

use Coveo\CoveoConnector\Helper\Product\ProductUrlHelper;
use Coveo\CoveoConnector\Logger\Logger as CoveoLogger;
use Magento\Store\Model\StoreManagerInterface;
use Magento\Store\Model\App\Emulation;
use Magento\Store\Model\Store;
use Magento\Store\Api\Data\StoreInterface;
use Magento\Framework\App\Config\ScopeConfigInterface;
use Magento\Store\Model\ScopeInterface;
use Magento\Framework\UrlInterface;
use Magento\Catalog\Helper\Image as ImageHelper;
use Magento\Catalog\Model\Product;
use PHPUnit\Framework\TestCase;
use PHPUnit\Framework\MockObject\MockObject;

class ProductUrlHelperTest extends TestCase
{
    /**
     * @var ProductUrlHelper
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
     * @var MockObject|ScopeConfigInterface
     */
    private $scopeConfigMock;

    /**
     * @var MockObject|UrlInterface
     */
    private $frontUrlModelMock;

    /**
     * @var MockObject|ImageHelper
     */
    private $imageHelperMock;

    /**
     * @var MockObject|CoveoLogger
     */
    private $loggerMock;

    protected function setUp(): void
    {
        $this->storeManagerMock = $this->createMock(StoreManagerInterface::class);
        $this->appEmulationMock = $this->createMock(Emulation::class);
        $this->scopeConfigMock = $this->createMock(ScopeConfigInterface::class);
        $this->frontUrlModelMock = $this->createMock(UrlInterface::class);
        $this->imageHelperMock = $this->createMock(ImageHelper::class);
        $this->loggerMock = $this->createMock(CoveoLogger::class);

        $this->helper = new ProductUrlHelper(
            $this->storeManagerMock,
            $this->appEmulationMock,
            $this->scopeConfigMock,
            $this->frontUrlModelMock,
            $this->imageHelperMock,
            $this->loggerMock
        );
    }

    /**
     * Test buildProductSeoUrl builds correct URL with suffix
     */
    public function testBuildProductSeoUrlWithSuffix(): void
    {
        $productMock = $this->createMock(Product::class);
        $productMock->method('getStoreId')->willReturn(1);
        $productMock->method('getData')
            ->with('url_key')
            ->willReturn('my-product');

        $storeMock = $this->getMockBuilder(Store::class)
            ->disableOriginalConstructor()
            ->onlyMethods(['getBaseUrl'])
            ->getMock();
        $storeMock->method('getBaseUrl')
            ->with(\Magento\Framework\UrlInterface::URL_TYPE_WEB)
            ->willReturn('https://example.com/');

        $this->storeManagerMock->method('getStore')
            ->with(1)
            ->willReturn($storeMock);

        $this->scopeConfigMock->method('getValue')
            ->with('catalog/seo/product_url_suffix', ScopeInterface::SCOPE_STORE, 1)
            ->willReturn('.html');

        $result = $this->helper->buildProductSeoUrl($productMock);
        $this->assertEquals('https://example.com/my-product.html', $result);
    }

    /**
     * Test buildProductSeoUrl builds correct URL without suffix
     */
    public function testBuildProductSeoUrlWithoutSuffix(): void
    {
        $productMock = $this->createMock(Product::class);
        $productMock->method('getStoreId')->willReturn(1);
        $productMock->method('getData')
            ->with('url_key')
            ->willReturn('my-product');

        $storeMock = $this->getMockBuilder(Store::class)
            ->disableOriginalConstructor()
            ->onlyMethods(['getBaseUrl'])
            ->getMock();
        $storeMock->method('getBaseUrl')
            ->willReturn('https://example.com/');

        $this->storeManagerMock->method('getStore')
            ->with(1)
            ->willReturn($storeMock);

        $this->scopeConfigMock->method('getValue')
            ->willReturn(null);

        $result = $this->helper->buildProductSeoUrl($productMock);
        $this->assertEquals('https://example.com/my-product', $result);
    }

    /**
     * Test buildProductSeoUrl falls back when no url_key
     */
    public function testBuildProductSeoUrlFallsBackWhenNoUrlKey(): void
    {
        $productMock = $this->createMock(Product::class);
        $productMock->method('getStoreId')->willReturn(null);
        $productMock->method('getData')
            ->with('url_key')
            ->willReturn(null);
        $productMock->method('getId')->willReturn(123);

        $storeMock = $this->createMock(StoreInterface::class);
        $storeMock->method('getId')->willReturn(1);

        $this->storeManagerMock->method('getStore')
            ->willReturn($storeMock);

        $this->frontUrlModelMock->method('getUrl')
            ->willReturn('https://example.com/catalog/product/view/id/123');

        $result = $this->helper->buildProductSeoUrl($productMock);
        $this->assertEquals('https://example.com/catalog/product/view/id/123', $result);
    }

    /**
     * Test buildProductSeoUrl handles exception gracefully
     */
    public function testBuildProductSeoUrlHandlesException(): void
    {
        $productMock = $this->createMock(Product::class);
        $productMock->method('getStoreId')->willReturn(1);
        $productMock->method('getData')
            ->with('url_key')
            ->willReturn('my-product');
        $productMock->method('getId')->willReturn(123);

        $this->storeManagerMock->method('getStore')
            ->with(1)
            ->willThrowException(new \Exception('Store error'));

        $this->loggerMock->expects($this->once())
            ->method('debug')
            ->with($this->stringContains('Failed to build SEO URL'));

        $this->frontUrlModelMock->method('getUrl')
            ->willReturn('https://example.com/catalog/product/view/id/123');

        $result = $this->helper->buildProductSeoUrl($productMock);
        $this->assertNotEmpty($result);
    }

    /**
     * Test getProductUrl returns correct URL
     */
    public function testGetProductUrlReturnsCorrectUrl(): void
    {
        $productMock = $this->createMock(Product::class);
        $productMock->method('getId')->willReturn(123);

        $this->frontUrlModelMock->expects($this->once())
            ->method('getUrl')
            ->with('catalog/product/view', $this->callback(function ($params) {
                return $params['_nosid'] === true && $params['id'] === 123;
            }))
            ->willReturn('https://example.com/catalog/product/view/id/123');

        $result = $this->helper->getProductUrl($productMock);
        $this->assertEquals('https://example.com/catalog/product/view/id/123', $result);
    }

    /**
     * Test getProductUrl calls callback on exception
     */
    public function testGetProductUrlCallsCallbackOnException(): void
    {
        $productMock = $this->createMock(Product::class);
        $productMock->method('getId')
            ->willThrowException(new \Exception('Product error'));

        $callbackCalled = false;
        $callback = function ($message, $type, $data) use (&$callbackCalled) {
            $callbackCalled = true;
            $this->assertEquals('Product error', $message);
            $this->assertEquals('error', $type);
        };

        $this->frontUrlModelMock->method('getUrl')->willReturn('fallback-url');

        $this->helper->getProductUrl($productMock, $callback);
        $this->assertTrue($callbackCalled);
    }

    /**
     * Test getProductImageUrl returns image URL
     */
    public function testGetProductImageUrlReturnsImageUrl(): void
    {
        $productMock = $this->createMock(Product::class);
        $productMock->method('getStoreId')->willReturn(1);

        $this->appEmulationMock->expects($this->once())
            ->method('startEnvironmentEmulation')
            ->with(1, \Magento\Framework\App\Area::AREA_FRONTEND, true)
            ->willReturn(['initial' => 'environment']);

        $this->appEmulationMock->expects($this->once())
            ->method('stopEnvironmentEmulation')
            ->with(['initial' => 'environment']);

        $this->imageHelperMock->expects($this->once())
            ->method('init')
            ->with($productMock, 'product_base_image')
            ->willReturnSelf();
        $this->imageHelperMock->expects($this->once())
            ->method('getUrl')
            ->willReturn('https://example.com/media/catalog/product/image.jpg');

        $result = $this->helper->getProductImageUrl($productMock, 'product_base_image');
        $this->assertEquals('https://example.com/media/catalog/product/image.jpg', $result);
    }

    /**
     * Test getProductImageUrl returns empty string on exception
     */
    public function testGetProductImageUrlReturnsEmptyOnException(): void
    {
        $productMock = $this->createMock(Product::class);
        $productMock->method('getStoreId')
            ->willThrowException(new \Exception('Image error'));

        $this->loggerMock->expects($this->once())
            ->method('error')
            ->with('Image error');

        $result = $this->helper->getProductImageUrl($productMock, 'product_base_image');
        $this->assertEquals('', $result);
    }

    /**
     * Test getProductImageUrl calls callback on exception
     */
    public function testGetProductImageUrlCallsCallbackOnException(): void
    {
        $productMock = $this->createMock(Product::class);
        $productMock->method('getStoreId')
            ->willThrowException(new \Exception('Image error'));

        $callbackCalled = false;
        $callback = function ($message, $type, $data) use (&$callbackCalled) {
            $callbackCalled = true;
        };

        $this->helper->getProductImageUrl($productMock, 'product_base_image', $callback);
        $this->assertTrue($callbackCalled);
    }

    /**
     * Test getProductImageUrl uses default store when product has no store ID
     */
    public function testGetProductImageUrlUsesDefaultStore(): void
    {
        $productMock = $this->createMock(Product::class);
        $productMock->method('getStoreId')->willReturn(null);

        $storeMock = $this->createMock(StoreInterface::class);
        $storeMock->method('getId')->willReturn(2);

        $this->storeManagerMock->method('getStore')
            ->willReturn($storeMock);

        $this->appEmulationMock->expects($this->once())
            ->method('startEnvironmentEmulation')
            ->with(2, \Magento\Framework\App\Area::AREA_FRONTEND, true)
            ->willReturn(null);

        $this->imageHelperMock->method('init')->willReturnSelf();
        $this->imageHelperMock->method('getUrl')
            ->willReturn('https://example.com/image.jpg');

        $result = $this->helper->getProductImageUrl($productMock, 'product_base_image');
        $this->assertEquals('https://example.com/image.jpg', $result);
    }
}
