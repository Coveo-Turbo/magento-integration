<?php
/**
 * Coveo Connector Dictionary Store Helper.
 *
 * @category: Magento
 * @package: Coveo/CoveoConnector
 * @copyright: Copyright © 2022 Magento, Inc. All rights reserved.
 * See COPYING.txt for license details.
 * @author: Perficient and Coveo
 * @keywords: Module Coveo_CoveoConnector
 */

namespace Coveo\CoveoConnector\Helper\Dictionary;

use Magento\Framework\App\Config\ScopeConfigInterface;
use Magento\Store\Model\StoreManagerInterface;

/**
 * Class DictionaryStoreHelper
 * Handles store configuration and dictionary field settings
 * 
 * Split from DictionaryHelper to reduce class size and improve single responsibility.
 * Contains only configuration reading and store resolution methods.
 * 
 * @package Coveo\CoveoConnector\Helper\Dictionary
 */
class DictionaryStoreHelper
{
    const XML_PATH_DICTIONARY_FIELDS = 'coveoconnector/field_configuration_tab/dictionary_fields';
    const XML_PATH_DICTIONARY_STORES = 'coveoconnector/store_sync_tab/dictionary_stores';
    const CAT = 'cat_';

    /**
     * @var ScopeConfigInterface
     */
    protected $scopeConfig;

    /**
     * @var StoreManagerInterface
     */
    protected $storeManager;

    /**
     * Cached dictionary fields (config value doesn't change during request)
     * @var array|null
     */
    private $cachedDictionaryFields = null;

    /**
     * @param ScopeConfigInterface $scopeConfig
     * @param StoreManagerInterface $storeManager
     */
    public function __construct(
        ScopeConfigInterface $scopeConfig,
        StoreManagerInterface $storeManager
    ) {
        $this->scopeConfig = $scopeConfig;
        $this->storeManager = $storeManager;
    }

    /**
     * Get the field prefix (for example ec_), as configured in General settings.
     *
     * @return string
     */
    public function getCatPrefix()
    {
        $value = strtolower(trim((string)$this->scopeConfig->getValue(
            'coveoconnector/general/field_prefix',
            ScopeConfigInterface::SCOPE_TYPE_DEFAULT
        )));
        return preg_match('/^[a-z][a-z0-9_]*_$/', $value) ? $value : 'ec_';
    }

    /**
     * Get Dictionary Fields - attributes that should include values from all stores
     *
     * @return array
     */
    public function getDictionaryFields()
    {
        // Use cached value if available (config doesn't change during request)
        if ($this->cachedDictionaryFields !== null) {
            return $this->cachedDictionaryFields;
        }

        $fields = $this->scopeConfig->getValue(
            self::XML_PATH_DICTIONARY_FIELDS,
            ScopeConfigInterface::SCOPE_TYPE_DEFAULT
        );
        
        if (empty($fields)) {
            $this->cachedDictionaryFields = [];
            return $this->cachedDictionaryFields;
        }
        
        $this->cachedDictionaryFields = array_map('trim', explode(',', $fields));
        return $this->cachedDictionaryFields;
    }

    /**
     * Get Store Views to include in dictionary field values
     *
     * @param int|null $primaryStoreId Primary store ID (will be injected when called from parent helper)
     * @return array Array of store IDs, empty means all stores
     */
    public function getDictionaryStores($primaryStoreId = null)
    {
        $stores = $this->scopeConfig->getValue(
            self::XML_PATH_DICTIONARY_STORES,
            ScopeConfigInterface::SCOPE_TYPE_DEFAULT
        );
        
        if (empty($stores)) {
            // Return all store IDs if not configured
            $allStoreIds = [];
            foreach ($this->storeManager->getStores() as $store) {
                $allStoreIds[] = $store->getId();
            }
            return $allStoreIds;
        }
        
        return array_filter(array_map('trim', explode(',', $stores)));
    }

    /**
     * Check if an attribute is configured as a dictionary field
     * Dictionary fields are stored with cat_ prefix in config
     *
     * @param string $attributeCode The Magento attribute code (without cat_ prefix)
     * @return bool
     */
    public function isDictionaryField($attributeCode)
    {
        // Saved values are attribute codes. Values saved by earlier versions carry a prefix
        // (cat_price, ec_price), so every saved value is reduced to its attribute code first.
        return in_array($attributeCode, array_map([$this, 'normalizeFieldCode'], $this->getDictionaryFields()), true);
    }

    /**
     * Reduce a saved dictionary value to the Magento attribute code.
     * Earlier versions saved "cat_price" or "ec_price"; the current version saves "price".
     * Strips the configured prefix, then ec_, then cat_ (one of them, if the rest is not empty).
     *
     * @param string $value
     * @return string
     */
    public function normalizeFieldCode($value)
    {
        $value = trim((string)$value);
        foreach (array_unique([$this->getCatPrefix(), 'ec_', self::CAT]) as $prefix) {
            if (strpos($value, $prefix) === 0 && strlen($value) > strlen($prefix)) {
                return substr($value, strlen($prefix));
            }
        }
        return $value;
    }

    /**
     * Build sorted store IDs with primary store first
     * This is a common pattern used by field helpers
     *
     * @param int $primaryStoreId
     * @return array Sorted store IDs with primary store first, unique values
     */
    public function getSortedStoreIds($primaryStoreId)
    {
        $dictionaryStoreIds = $this->getDictionaryStores($primaryStoreId);
        return array_unique(array_merge([$primaryStoreId], $dictionaryStoreIds));
    }

    /**
     * Build store code map from store IDs
     *
     * @param array $storeIds Array of store IDs
     * @return array Associative array [storeId => storeCode]
     */
    public function getStoreCodeMap(array $storeIds)
    {
        $storeCodeMap = [];
        foreach ($storeIds as $storeId) {
            try {
                $store = $this->storeManager->getStore($storeId);
                $storeCodeMap[$storeId] = $store->getCode();
            } catch (\Exception $e) {
                continue;
            }
        }
        return $storeCodeMap;
    }

    /**
     * Build store-to-website map from store IDs
     *
     * @param array $storeIds Array of store IDs
     * @return array Associative array [storeId => websiteId]
     */
    public function getStoreWebsiteMap(array $storeIds)
    {
        $storeWebsiteMap = [];
        foreach ($storeIds as $storeId) {
            try {
                $store = $this->storeManager->getStore($storeId);
                $storeWebsiteMap[$storeId] = (int)$store->getWebsiteId();
            } catch (\Exception $e) {
                continue;
            }
        }
        return $storeWebsiteMap;
    }

    /**
     * Get store by ID (wrapper for storeManager)
     *
     * @param int $storeId
     * @return \Magento\Store\Api\Data\StoreInterface
     */
    public function getStore($storeId)
    {
        return $this->storeManager->getStore($storeId);
    }

    /**
     * Clear cached dictionary fields (for testing)
     *
     * @return void
     */
    public function clearCache()
    {
        $this->cachedDictionaryFields = null;
    }
}
