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
     * JSON for a data attribute. Escape it with escapeHtmlAttr in the template.
     *
     * @param bool $firstRequest
     * @return string
     */
    public function getConfigJson(bool $firstRequest): string
    {
        return $this->json->serialize($this->clientConfig->build($this->url->getCurrentUrl(), $firstRequest));
    }

    /**
     * @return string
     */
    public function getSearchPageUrl(): string
    {
        return $this->clientConfig->getSearchPageUrl();
    }
}
