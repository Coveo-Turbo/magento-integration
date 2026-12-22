<?php
/**
 * Tracking view model Unit Test
 */

namespace Coveo\CoveoConnector\Test\Unit\ViewModel;

use Coveo\CoveoConnector\ViewModel\Tracking;
use Coveo\CoveoConnector\ViewModel\Ui;
use Magento\Catalog\Helper\Data as CatalogHelper;
use Magento\Checkout\Model\Session as CheckoutSession;
use Magento\Framework\Pricing\PriceCurrencyInterface;
use Magento\Framework\App\Request\Http as HttpRequest;
use Magento\Framework\Serialize\Serializer\JsonHexTag;
use PHPUnit\Framework\MockObject\MockObject;
use PHPUnit\Framework\TestCase;

class TrackingTest extends TestCase
{
    /** @var Ui|MockObject */
    private $ui;
    /** @var HttpRequest|MockObject */
    private $request;
    /** @var CatalogHelper|MockObject */
    private $catalog;
    /** @var CheckoutSession|MockObject */
    private $checkout;
    /** @var PriceCurrencyInterface|MockObject */
    private $priceCurrency;
    /** @var Tracking */
    private $tracking;

    protected function setUp(): void
    {
        $this->ui = $this->createMock(Ui::class);
        $this->ui->method('getConfig')->willReturn([
            'organizationId' => 'myorg',
            'tokenUrl' => 'https://s/t',
            'context' => ['currency' => 'USD'],
        ]);
        $this->priceCurrency = $this->createMock(PriceCurrencyInterface::class);
        $this->priceCurrency->method('convert')->willReturnCallback(function ($amount, $scope, $currency) {
            return $currency === 'USD' ? $amount * 2 : $amount;
        });
        $this->request = $this->createMock(HttpRequest::class);
        $this->catalog = $this->createMock(CatalogHelper::class);
        $this->checkout = $this->getMockBuilder(CheckoutSession::class)
            ->disableOriginalConstructor()
            ->onlyMethods(['getLastRealOrder'])
            ->getMock();

        $this->tracking = new Tracking(
            $this->ui,
            $this->request,
            $this->catalog,
            $this->checkout,
            new JsonHexTag(new \Magento\Framework\Serialize\Serializer\Json()),
            $this->priceCurrency
        );
    }

    private function payload(): array
    {
        // JsonHexTag escapes < > & ' " as hex, which json_decode reads back normally.
        return json_decode($this->tracking->getPayloadJson(), true);
    }

    public function testDisabledInSampleMode(): void
    {
        $this->ui->method('isEnabled')->willReturn(true);
        $this->ui->method('isSampleMode')->willReturn(true);
        $this->assertFalse($this->tracking->isEnabled());
    }

    public function testEnabledWhenUiOnAndNotSample(): void
    {
        $this->ui->method('isEnabled')->willReturn(true);
        $this->ui->method('isSampleMode')->willReturn(false);
        $this->assertTrue($this->tracking->isEnabled());
    }

    public function testOtherPage(): void
    {
        $this->request->method('getFullActionName')->willReturn('cms_index_index');
        $data = $this->payload();
        $this->assertSame('other', $data['page']['type']);
        $this->assertSame('myorg', $data['organizationId']);
    }

    public function testProductPage(): void
    {
        $product = $this->getMockBuilder(\Magento\Catalog\Model\Product::class)
            ->disableOriginalConstructor()
            ->onlyMethods(['getId', 'getSku', 'getName', 'getFinalPrice'])
            ->getMock();
        $product->method('getId')->willReturn(5);
        $product->method('getSku')->willReturn('SKU-5');
        $product->method('getName')->willReturn('Drill <b>');
        $product->method('getFinalPrice')->willReturn(19.5);
        $this->catalog->method('getProduct')->willReturn($product);
        $this->request->method('getFullActionName')->willReturn('catalog_product_view');

        $data = $this->payload();

        $this->assertSame('product', $data['page']['type']);
        $this->assertSame('SKU-5', $data['page']['product']['productId']);
        $this->assertSame('Drill <b>', $data['page']['product']['name']);
        $this->assertEquals(39.0, $data['page']['product']['price'], 'Converted to the event currency');
    }

    public function testProductPriceIsLeftOutWithoutAnExchangeRate(): void
    {
        $priceCurrency = $this->createMock(PriceCurrencyInterface::class);
        $priceCurrency->method('convert')->willThrowException(new \Magento\Framework\Exception\LocalizedException(__('No rate')));
        $tracking = new Tracking(
            $this->ui,
            $this->request,
            $this->catalog,
            $this->checkout,
            new JsonHexTag(new \Magento\Framework\Serialize\Serializer\Json()),
            $priceCurrency
        );
        $product = $this->getMockBuilder(\Magento\Catalog\Model\Product::class)
            ->disableOriginalConstructor()
            ->onlyMethods(['getId', 'getSku', 'getName', 'getFinalPrice'])
            ->getMock();
        $product->method('getId')->willReturn(5);
        $product->method('getSku')->willReturn('SKU-5');
        $product->method('getName')->willReturn('Drill');
        $product->method('getFinalPrice')->willReturn(10.0);
        $this->catalog->method('getProduct')->willReturn($product);
        $this->request->method('getFullActionName')->willReturn('catalog_product_view');

        $data = json_decode($tracking->getPayloadJson(), true);

        $this->assertSame('product', $data['page']['type']);
        $this->assertArrayNotHasKey('price', $data['page']['product']);
    }

    public function testPurchasePage(): void
    {
        $item = $this->getMockBuilder(\Magento\Sales\Model\Order\Item::class)
            ->disableOriginalConstructor()
            ->onlyMethods(['getSku', 'getName', 'getPrice', 'getQtyOrdered'])
            ->getMock();
        $item->method('getSku')->willReturn('SKU-1');
        $item->method('getName')->willReturn('Hammer');
        $item->method('getPrice')->willReturn(10.0);
        $item->method('getQtyOrdered')->willReturn(2.0);
        $order = $this->getMockBuilder(\Magento\Sales\Model\Order::class)
            ->disableOriginalConstructor()
            ->onlyMethods(['getId', 'getIncrementId', 'getGrandTotal', 'getAllVisibleItems', 'getOrderCurrencyCode'])
            ->getMock();
        $order->method('getId')->willReturn(9);
        $order->method('getIncrementId')->willReturn('000000009');
        $order->method('getGrandTotal')->willReturn(23.0);
        $order->method('getOrderCurrencyCode')->willReturn('AUD');
        $order->method('getAllVisibleItems')->willReturn([$item]);
        $this->checkout->method('getLastRealOrder')->willReturn($order);
        $this->request->method('getFullActionName')->willReturn('checkout_onepage_success');

        $data = $this->payload();

        $this->assertSame('purchase', $data['page']['type']);
        $this->assertSame('000000009', $data['page']['order']['id']);
        $this->assertSame('AUD', $data['page']['order']['currency'], 'Purchase uses the order currency');
        $this->assertEquals(23.0, $data['page']['order']['revenue']);
        $this->assertEquals(
            [['productId' => 'SKU-1', 'name' => 'Hammer', 'price' => 10.0, 'quantity' => 2]],
            $data['page']['order']['items']
        );
    }

    public function testPurchasePageKeepsDecimalQuantities(): void
    {
        $item = $this->getMockBuilder(\Magento\Sales\Model\Order\Item::class)
            ->disableOriginalConstructor()
            ->onlyMethods(['getSku', 'getName', 'getPrice', 'getQtyOrdered'])
            ->getMock();
        $item->method('getSku')->willReturn('CABLE');
        $item->method('getName')->willReturn('Cable per metre');
        $item->method('getPrice')->willReturn(4.0);
        $item->method('getQtyOrdered')->willReturn('0.5');
        $order = $this->getMockBuilder(\Magento\Sales\Model\Order::class)
            ->disableOriginalConstructor()
            ->onlyMethods(['getId', 'getIncrementId', 'getGrandTotal', 'getAllVisibleItems', 'getOrderCurrencyCode'])
            ->getMock();
        $order->method('getId')->willReturn(10);
        $order->method('getIncrementId')->willReturn('000000010');
        $order->method('getGrandTotal')->willReturn(2.0);
        $order->method('getOrderCurrencyCode')->willReturn('AUD');
        $order->method('getAllVisibleItems')->willReturn([$item]);
        $this->checkout->method('getLastRealOrder')->willReturn($order);
        $this->request->method('getFullActionName')->willReturn('checkout_onepage_success');

        $data = $this->payload();

        $this->assertSame(0.5, $data['page']['order']['items'][0]['quantity']);
    }

    public function testPurchasePageWithoutOrderIsOther(): void
    {
        $this->checkout->method('getLastRealOrder')->willReturn(null);
        $this->request->method('getFullActionName')->willReturn('checkout_onepage_success');
        $this->assertSame('other', $this->payload()['page']['type']);
    }
}
