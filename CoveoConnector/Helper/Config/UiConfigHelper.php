<?php
/**
 * Coveo Connector Storefront UI Configuration Helper.
 *
 * @category: Magento
 * @package: Coveo/CoveoConnector
 * @author: Perficient and Coveo
 */

namespace Coveo\CoveoConnector\Helper\Config;

use Magento\Framework\App\Config\ScopeConfigInterface;
use Magento\Framework\Encryption\EncryptorInterface;
use Magento\Store\Model\ScopeInterface;

/**
 * Reads the "Storefront UI" settings (Coveo Atomic for Commerce).
 */
class UiConfigHelper
{
    const XML_PATH_UI_ENABLE = 'coveoconnector/ui_tab/enable_ui';
    const XML_PATH_UI_SEARCH_API_KEY = 'coveoconnector/ui_tab/search_api_key';
    const XML_PATH_UI_SEARCH_HUB = 'coveoconnector/ui_tab/search_hub';
    const XML_PATH_UI_TRACKING_ID = 'coveoconnector/ui_tab/tracking_id';
    const XML_PATH_UI_ATOMIC_VERSION = 'coveoconnector/ui_tab/atomic_version';
    const XML_PATH_UI_TOKEN_LIFETIME = 'coveoconnector/ui_tab/token_lifetime';

    const XML_PATH_UI_SAMPLE_MODE = 'coveoconnector/ui_tab/sample_mode';
    const XML_PATH_UI_LISTING = 'coveoconnector/ui_tab/enable_listing';
    const XML_PATH_ORGANIZATION_ID = 'coveoconnector/general/organization_id';

    // Coveo's public sample organization. Published on purpose by Coveo (see
    // getSampleCommerceEngineConfiguration in @coveo/headless) for samples and docs.
    const SAMPLE_ORGANIZATION_ID = 'searchuisamples';
    const SAMPLE_ACCESS_TOKEN = 'xx564559b1-0045-48e1-953c-3addd1ee4457';
    const SAMPLE_TRACKING_ID = 'sports-ui-samples';

    const DEFAULT_ATOMIC_VERSION = 'v3';
    const DEFAULT_TOKEN_LIFETIME = 3600;
    const MAX_TOKEN_LIFETIME = 86400;

    /**
     * @var ScopeConfigInterface
     */
    private $scopeConfig;

    /**
     * @var EncryptorInterface
     */
    private $encryptor;

    /**
     * @param ScopeConfigInterface $scopeConfig
     * @param EncryptorInterface $encryptor
     */
    public function __construct(
        ScopeConfigInterface $scopeConfig,
        EncryptorInterface $encryptor
    ) {
        $this->scopeConfig = $scopeConfig;
        $this->encryptor = $encryptor;
    }

    /**
     * Is the storefront UI enabled for this store view.
     *
     * @param int|string|null $storeId
     * @return bool
     */
    public function isUiEnabled($storeId = null): bool
    {
        return (bool)$this->getValue(self::XML_PATH_UI_ENABLE, $storeId);
    }

    /**
     * Should category pages use the Coveo product listing.
     *
     * @param int|string|null $storeId
     * @return bool
     */
    public function isListingEnabled($storeId = null): bool
    {
        return (bool)$this->getValue(self::XML_PATH_UI_LISTING, $storeId);
    }

    /**
     * Is sample mode on (public Coveo sample org, testing only).
     *
     * @param int|string|null $storeId
     * @return bool
     */
    public function isSampleMode($storeId = null): bool
    {
        return (bool)$this->getValue(self::XML_PATH_UI_SAMPLE_MODE, $storeId);
    }

    /**
     * Organization ID the browser should use (the sample org in sample mode).
     *
     * @param int|string|null $storeId
     * @return string
     */
    public function getUiOrganizationId($storeId = null): string
    {
        if ($this->isSampleMode($storeId)) {
            return self::SAMPLE_ORGANIZATION_ID;
        }
        return trim((string)$this->getValue(self::XML_PATH_ORGANIZATION_ID, $storeId));
    }

    /**
     * Tracking ID the browser should use (the sample one in sample mode).
     *
     * @param int|string|null $storeId
     * @return string
     */
    public function getUiTrackingId($storeId = null): string
    {
        return $this->isSampleMode($storeId) ? self::SAMPLE_TRACKING_ID : $this->getTrackingId($storeId);
    }

    /**
     * Get the API key used to create search tokens (never sent to the browser).
     *
     * @param int|string|null $storeId
     * @return string
     */
    public function getSearchApiKey($storeId = null): string
    {
        $value = (string)$this->getValue(self::XML_PATH_UI_SEARCH_API_KEY, $storeId);
        return $value === '' ? '' : (string)$this->encryptor->decrypt($value);
    }

    /**
     * @param int|string|null $storeId
     * @return string
     */
    public function getSearchHub($storeId = null): string
    {
        return trim((string)$this->getValue(self::XML_PATH_UI_SEARCH_HUB, $storeId));
    }

    /**
     * @param int|string|null $storeId
     * @return string
     */
    public function getTrackingId($storeId = null): string
    {
        return trim((string)$this->getValue(self::XML_PATH_UI_TRACKING_ID, $storeId));
    }

    /**
     * @param int|string|null $storeId
     * @return string
     */
    public function getAtomicVersion($storeId = null): string
    {
        $version = trim((string)$this->getValue(self::XML_PATH_UI_ATOMIC_VERSION, $storeId));
        return $version === '' ? self::DEFAULT_ATOMIC_VERSION : $version;
    }

    /**
     * Token lifetime in seconds, between 60 and 24 hours.
     *
     * @param int|string|null $storeId
     * @return int
     */
    public function getTokenLifetime($storeId = null): int
    {
        $value = (int)$this->getValue(self::XML_PATH_UI_TOKEN_LIFETIME, $storeId);
        if ($value <= 0) {
            return self::DEFAULT_TOKEN_LIFETIME;
        }
        return max(60, min($value, self::MAX_TOKEN_LIFETIME));
    }

    /**
     * @param string $path
     * @param int|string|null $storeId
     * @return mixed
     */
    private function getValue(string $path, $storeId)
    {
        return $this->scopeConfig->getValue($path, ScopeInterface::SCOPE_STORE, $storeId);
    }
}
