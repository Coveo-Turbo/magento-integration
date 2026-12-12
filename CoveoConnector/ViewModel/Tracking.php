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
     * @param Ui $ui
     * @param HttpRequest $request
     * @param CatalogHelper $catalogHelper
     * @param CheckoutSession $checkoutSession
     * @param JsonHexTag $json
     */
    public function __construct(
        Ui $ui,
        HttpRequest $request,
        CatalogHelper $catalogHelper,
        CheckoutSession $checkoutSession,
        JsonHexTag $json
    ) {
        $this->ui = $ui;
        $this->request = $request;
        $this->catalogHelper = $catalogHelper;
        $this->checkoutSession = $checkoutSession;
        $this->json = $json;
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
        $payload['page'] = $this->getPage();
        return $this->json->serialize($payload);
    }

    /**
     * What this page tells Coveo: a product view, a purchase, or nothing.
     *
     * @return array
     */
    private function getPage(): array
    {
        switch ($this->request->getFullActionName()) {
            case self::ACTION_PRODUCT:
                return $this->getProductPage();
            case self::ACTION_SUCCESS:
                return $this->getPurchasePage();
            default:
                return ['type' => 'other'];
        }
    }

    /**
     * @return array
     */
    private function getProductPage(): array
    {
        $product = $this->catalogHelper->getProduct();
        if (!$product || !$product->getId()) {
            return ['type' => 'other'];
        }
        return [
            'type' => 'product',
            'product' => [
                'productId' => (string)$product->getSku(),
                'name' => (string)$product->getName(),
                'price' => (float)$product->getFinalPrice(),
            ],
        ];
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
                'quantity' => (int)$item->getQtyOrdered(),
            ];
        }
        return [
            'type' => 'purchase',
            'order' => [
                'id' => (string)$order->getIncrementId(),
                'revenue' => (float)$order->getGrandTotal(),
                'items' => $items,
            ],
        ];
    }
}
