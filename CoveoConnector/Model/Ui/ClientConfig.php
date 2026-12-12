<?php
/**
 * Builds the configuration the browser needs to start Atomic for Commerce.
 * It never contains an API key, only the token endpoint URL.
 *
 * @category: Magento
 * @package: Coveo/CoveoConnector
 * @author: Perficient and Coveo
 */

namespace Coveo\CoveoConnector\Model\Ui;

use Coveo\CoveoConnector\Helper\Config\UiConfigHelper;
use Magento\Framework\App\Config\ScopeConfigInterface;
use Magento\Store\Model\ScopeInterface;
use Magento\Store\Model\StoreManagerInterface;

class ClientConfig
{
    /**
     * @var UiConfigHelper
     */
    private $uiConfig;

    /**
     * @var StoreManagerInterface
     */
    private $storeManager;

    /**
     * @var ScopeConfigInterface
     */
    private $scopeConfig;

    /**
     * @param UiConfigHelper $uiConfig
     * @param StoreManagerInterface $storeManager
     * @param ScopeConfigInterface $scopeConfig
     */
    public function __construct(
        UiConfigHelper $uiConfig,
        StoreManagerInterface $storeManager,
        ScopeConfigInterface $scopeConfig
    ) {
        $this->uiConfig = $uiConfig;
        $this->storeManager = $storeManager;
        $this->scopeConfig = $scopeConfig;
    }

    /**
     * @param string $viewUrl URL of the page the interface is on
     * @param bool $firstRequest Run the first request on load (results page)
     * @return array
     */
    public function build(string $viewUrl, bool $firstRequest): array
    {
        $store = $this->storeManager->getStore();
        $storeId = $store->getId();

        if ($this->uiConfig->isSampleMode($storeId)) {
            $language = 'en';
            $country = 'US';
            $currency = 'USD';
        } else {
            $locale = (string)$this->scopeConfig->getValue(
                'general/locale/code',
                ScopeInterface::SCOPE_STORE,
                $storeId
            );
            $parts = explode('_', $locale);
            $language = $parts[0] !== '' ? strtolower($parts[0]) : 'en';
            $country = (string)$this->scopeConfig->getValue(
                'general/country/default',
                ScopeInterface::SCOPE_STORE,
                $storeId
            );
            if ($country === '') {
                $country = $parts[1] ?? 'US';
            }
            $currency = (string)$store->getCurrentCurrencyCode();
        }

        return [
            'organizationId' => $this->uiConfig->getUiOrganizationId($storeId),
            'trackingId' => $this->uiConfig->getUiTrackingId($storeId),
            'tokenUrl' => $store->getUrl('coveoui/token'),
            'firstRequest' => $firstRequest,
            'context' => [
                'language' => $language,
                'country' => strtoupper($country),
                'currency' => strtoupper($currency),
                'view' => ['url' => $viewUrl],
            ],
        ];
    }

    /**
     * URL of the Coveo search results page.
     *
     * @return string
     */
    public function getSearchPageUrl(): string
    {
        return $this->storeManager->getStore()->getUrl('coveoui/search');
    }
}
