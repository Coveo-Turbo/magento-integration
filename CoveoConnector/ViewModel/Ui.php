<?php
/**
 * View model for the Atomic for Commerce storefront templates.
 *
 * @category: Magento
 * @package: Coveo/CoveoConnector
 * @author: Perficient and Coveo
 */

namespace Coveo\CoveoConnector\ViewModel;

use Coveo\CoveoConnector\Helper\Config\ConfigHelper;
use Coveo\CoveoConnector\Helper\Config\UiConfigHelper;
use Coveo\CoveoConnector\Model\Ui\ClientConfig;
use Magento\Framework\Serialize\Serializer\JsonHexTag;
use Magento\Framework\UrlInterface;
use Magento\Framework\View\Element\Block\ArgumentInterface;
use Magento\Store\Model\StoreManagerInterface;

class Ui implements ArgumentInterface
{
    const ATOMIC_CDN = 'https://static.cloud.coveo.com/atomic/';
    const HEADLESS_CDN = 'https://static.cloud.coveo.com/headless/';

    /**
     * @var ConfigHelper
     */
    private $configHelper;

    /**
     * @var UiConfigHelper
     */
    private $uiConfig;

    /**
     * @var ClientConfig
     */
    private $clientConfig;

    /**
     * @var StoreManagerInterface
     */
    private $storeManager;

    /**
     * @var UrlInterface
     */
    private $url;

    /**
     * @var JsonHexTag
     */
    private $json;

    /**
     * @param ConfigHelper $configHelper
     * @param UiConfigHelper $uiConfig
     * @param ClientConfig $clientConfig
     * @param StoreManagerInterface $storeManager
     * @param UrlInterface $url
     * @param JsonHexTag $json
     */
    public function __construct(
        ConfigHelper $configHelper,
        UiConfigHelper $uiConfig,
        ClientConfig $clientConfig,
        StoreManagerInterface $storeManager,
        UrlInterface $url,
        JsonHexTag $json
    ) {
        $this->configHelper = $configHelper;
        $this->uiConfig = $uiConfig;
        $this->clientConfig = $clientConfig;
        $this->storeManager = $storeManager;
        $this->url = $url;
        $this->json = $json;
    }

    /**
     * @return bool
     */
    public function isEnabled(): bool
    {
        $storeId = $this->storeManager->getStore()->getId();
        return (bool)$this->configHelper->isActive() && $this->uiConfig->isUiEnabled($storeId);
    }

    /**
     * @return string
     */
    public function getAtomicBaseUrl(): string
    {
        $version = $this->uiConfig->getAtomicVersion($this->storeManager->getStore()->getId());
        return self::ATOMIC_CDN . rawurlencode($version) . '/';
    }

    /**
     * @return bool
     */
    public function isListingEnabled(): bool
    {
        return $this->isEnabled()
            && $this->uiConfig->isListingEnabled($this->storeManager->getStore()->getId());
    }

    /**
     * @return bool
     */
    public function isSampleMode(): bool
    {
        return $this->uiConfig->isSampleMode($this->storeManager->getStore()->getId());
    }

    /**
     * URL of the current page without query string or fragment.
     * Coveo matches listing pages by path.
     *
     * @return string
     */
    public function getViewUrl(): string
    {
        return (string)strtok($this->url->getCurrentUrl(), '?#');
    }

    /**
     * Base URL of the Headless library that matches the Atomic version.
     *
     * @return string
     */
    public function getHeadlessBaseUrl(): string
    {
        $version = $this->uiConfig->getAtomicVersion($this->storeManager->getStore()->getId());
        return self::HEADLESS_CDN . rawurlencode($version) . '/';
    }

    /**
     * Client config as JSON. Escape it with escapeHtmlAttr in the template.
     *
     * @param bool $firstRequest
     * @param string $type search or product-listing
     * @return string
     */
    public function getConfigJson(bool $firstRequest, string $type = 'search'): string
    {
        return $this->json->serialize($this->getConfig($firstRequest, $type));
    }

    /**
     * @param bool $firstRequest
     * @param string $type
     * @return array
     */
    public function getConfig(bool $firstRequest, string $type = 'search'): array
    {
        return $this->clientConfig->build($this->getViewUrl(), $firstRequest, $type);
    }

    /**
     * @return string
     */
    public function getSearchPageUrl(): string
    {
        return $this->clientConfig->getSearchPageUrl();
    }
}
