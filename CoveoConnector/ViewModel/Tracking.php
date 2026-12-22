<?php
/**
 * View model for Coveo event tracking on Magento pages (product view, cart, purchase).
 * Search and click events are sent by the Atomic components themselves.
 *
 * @category: Magento
 * @package: Coveo/CoveoConnector
 * @author: Perficient and Coveo
 */

namespace Coveo\CoveoConnector\ViewModel;

use Magento\Catalog\Helper\Data as CatalogHelper;
use Magento\Checkout\Model\Session as CheckoutSession;
use Magento\Framework\App\Request\Http as HttpRequest;
use Magento\Framework\Serialize\Serializer\JsonHexTag;
use Magento\Framework\Pricing\PriceCurrencyInterface;
use Magento\Framework\Exception\LocalizedException;
use Magento\Framework\View\Element\Block\ArgumentInterface;

class Tracking implements ArgumentInterface
{
    const ACTION_PRODUCT = 'catalog_product_view';
    const ACTION_SUCCESS = 'checkout_onepage_success';

    /**
     * @var Ui
     */
    private $ui;

    /**
     * @var HttpRequest
     */
    private $request;

    /**
     * @var CatalogHelper
     */
    private $catalogHelper;

    /**
     * @var CheckoutSession
     */
    private $checkoutSession;

    /**
     * @var JsonHexTag
     */
    private $json;

    /**
     * @var PriceCurrencyInterface
     */
    private $priceCurrency;

    /**
     * @param Ui $ui
     * @param HttpRequest $request
     * @param CatalogHelper $catalogHelper
     * @param CheckoutSession $checkoutSession
     * @param JsonHexTag $json
     * @param PriceCurrencyInterface $priceCurrency
     */
    public function __construct(
        Ui $ui,
        HttpRequest $request,
        CatalogHelper $catalogHelper,
        CheckoutSession $checkoutSession,
        JsonHexTag $json,
        PriceCurrencyInterface $priceCurrency
    ) {
        $this->ui = $ui;
        $this->request = $request;
        $this->catalogHelper = $catalogHelper;
        $this->checkoutSession = $checkoutSession;
        $this->json = $json;
        $this->priceCurrency = $priceCurrency;
    }

    /**
     * Tracking is off in sample mode so the public sample org gets no fake events.
     *
     * @return bool
     */
    public function isEnabled(): bool
    {
        return $this->ui->isEnabled() && !$this->ui->isSampleMode();
    }

    /**
     * @return string
     */
    public function getHeadlessCommerceUrl(): string
    {
        return $this->ui->getHeadlessBaseUrl() . 'commerce/headless.esm.js';
    }

    /**
     * JSON for a script tag of type application/json (safe inside HTML).
     *
     * @return string
     */
    public function getPayloadJson(): string
    {
        $payload = $this->ui->getConfig(false);
        $payload['page'] = $this->getPage((string)($payload['context']['currency'] ?? ''));
        return $this->json->serialize($payload);
    }

    /**
     * What this page tells Coveo: a product view, a purchase, or nothing.
     *
     * @return array
     */
    private function getPage(string $currency): array
    {
        switch ($this->request->getFullActionName()) {
            case self::ACTION_PRODUCT:
                return $this->getProductPage($currency);
            case self::ACTION_SUCCESS:
                return $this->getPurchasePage();
            default:
                return ['type' => 'other'];
        }
    }

    /**
     * @return array
     */
    private function getProductPage(string $currency): array
    {
        $product = $this->catalogHelper->getProduct();
        if (!$product || !$product->getId()) {
            return ['type' => 'other'];
        }
        $data = [
            'productId' => (string)$product->getSku(),
            'name' => (string)$product->getName(),
        ];
        $price = $this->toEventCurrency((float)$product->getFinalPrice(), $currency);
        if ($price !== null) {
            $data['price'] = $price;
        }
        return ['type' => 'product', 'product' => $data];
    }

    /**
     * The product price is in the store's base currency. The event is labelled with the
     * currency in the Coveo context (the shopper's currency or the configured override),
     * so the price is converted to it. Without an exchange rate the price is left out
     * rather than sent with the wrong currency.
     *
     * @param float $amount Amount in the base currency
     * @param string $currency ISO code of the event currency
     * @return float|null
     */
    private function toEventCurrency(float $amount, string $currency): ?float
    {
        if ($currency === '') {
            return $amount;
        }
        try {
            return (float)$this->priceCurrency->convert($amount, null, $currency);
        } catch (LocalizedException $e) {
            return null;
        }
    }

    /**
     * @return array
     */
    private function getPurchasePage(): array
    {
        $order = $this->checkoutSession->getLastRealOrder();
        if (!$order || !$order->getId()) {
            return ['type' => 'other'];
        }
        $items = [];
        foreach ($order->getAllVisibleItems() as $item) {
            $items[] = [
                'productId' => (string)$item->getSku(),
                'name' => (string)$item->getName(),
                'price' => (float)$item->getPrice(),
                // Magento allows decimal quantities (1.5 m of cable): keep them.
                'quantity' => (float)$item->getQtyOrdered(),
            ];
        }
        return [
            'type' => 'purchase',
            'order' => [
                'id' => (string)$order->getIncrementId(),
                // Amounts below are in the order currency, so the event uses that currency.
                'currency' => (string)$order->getOrderCurrencyCode(),
                'revenue' => (float)$order->getGrandTotal(),
                'items' => $items,
            ],
        ];
    }
}
