<?php
/**
 * Coveo Connector Dictionary Helper.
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
use Magento\Catalog\Api\ProductRepositoryInterface;
use Magento\Framework\App\ResourceConnection;
use Coveo\CoveoConnector\Logger\Logger as CoveoLogger;

/**
 * Class DictionaryHelper
 * Facade class for dictionary field operations - delegates to specialized helpers
 * 
 * This class maintains backward compatibility with existing code while delegating
 * actual work to DictionaryStoreHelper (config/store operations) and 
 * DictionaryFieldHelper (field value operations).
 * 
 * @package Coveo\CoveoConnector\Helper\Dictionary
 * @deprecated Use DictionaryStoreHelper and DictionaryFieldHelper directly for new code
 */
class DictionaryHelper
{
    const XML_PATH_DICTIONARY_FIELDS = 'coveoconnector/field_configuration_tab/dictionary_fields';
    const XML_PATH_DICTIONARY_STORES = 'coveoconnector/store_sync_tab/dictionary_stores';
    const URL_KEY = 'url_key';
    const CAT = 'cat_';

    /**
     * @var DictionaryStoreHelper
     */
    protected $storeHelper;

    /**
     * @var DictionaryFieldHelper
     */
    protected $fieldHelper;

    /**
     * @param ScopeConfigInterface $scopeConfig
     * @param StoreManagerInterface $storeManager
     * @param ProductRepositoryInterface $productRepository
     * @param ResourceConnection $resourceConnection
     * @param CoveoLogger $coveoLogger
     * @param DictionaryStoreHelper|null $storeHelper
     * @param DictionaryFieldHelper|null $fieldHelper
     */
    public function __construct(
        ScopeConfigInterface $scopeConfig,
        StoreManagerInterface $storeManager,
        ProductRepositoryInterface $productRepository,
        ResourceConnection $resourceConnection,
        CoveoLogger $coveoLogger,
        DictionaryStoreHelper $storeHelper = null,
        DictionaryFieldHelper $fieldHelper = null
    ) {
        // Create helpers if not injected (for backward compatibility with di.xml)
        if ($storeHelper === null) {
            $storeHelper = new DictionaryStoreHelper($scopeConfig, $storeManager);
        }
        $this->storeHelper = $storeHelper;
        
        if ($fieldHelper === null) {
            $fieldHelper = new DictionaryFieldHelper(
                $this->storeHelper,
                $storeManager,
                $productRepository,
                $scopeConfig,
                $resourceConnection,
                $coveoLogger
            );
        }
        $this->fieldHelper = $fieldHelper;
    }

    /**
     * Get Dictionary Fields - attributes that should include values from all stores
     *
     * @return array
     */
    public function getDictionaryFields()
    {
        return $this->storeHelper->getDictionaryFields();
    }

    /**
     * Get Store Views to include in dictionary field values
     *
     * @param int|null $primaryStoreId Primary store ID (will be injected when called from parent helper)
     * @return array Array of store IDs, empty means all stores
     */
    public function getDictionaryStores($primaryStoreId = null)
    {
        return $this->storeHelper->getDictionaryStores($primaryStoreId);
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
        return $this->storeHelper->isDictionaryField($attributeCode);
    }

    /**
     * Build dictionary field value for a product attribute across all configured stores
     * Returns an object with store codes as keys and attribute values as values
     *
     * @param int $productId
     * @param string $attributeCode
     * @param int $primaryStoreId
     * @return array|null Dictionary object or null if no values found
     */
    public function getDictionaryFieldValue($productId, $attributeCode, $primaryStoreId)
    {
        return $this->fieldHelper->getDictionaryFieldValue($productId, $attributeCode, $primaryStoreId);
    }

    /**
     * Build dictionary field value for product URLs across all configured stores
     * Returns an object with store codes as keys and full product URLs as values
     *
     * @param int $productId
     * @param int $primaryStoreId
     * @return array|null Dictionary object with full URLs or null if no values found
     */
    public function getUrlDictionaryFieldValue($productId, $primaryStoreId)
    {
        return $this->fieldHelper->getUrlDictionaryFieldValue($productId, $primaryStoreId);
    }

    /**
     * Get variant price min/max dictionaries for parent products
     * Computes min and max prices per store across all child products
     *
     * @param array $parentChildIds Associative array of [parentId => [childId1, childId2, ...]]
     * @param int $primaryStoreId
     * @return array Associative array of [parentId => ['price' => dictionary, 'min' => dictionary, 'max' => dictionary]]
     */
    public function getVariantPriceDictionaries(array $parentChildIds, $primaryStoreId)
    {
        return $this->fieldHelper->getVariantPriceDictionaries($parentChildIds, $primaryStoreId);
    }

    /**
     * Get dictionary field value from cache (for use after preloadDictionaryValues)
     * Falls back to original getDictionaryFieldValue if cache not loaded
     *
     * @param int $productId
     * @param string $attributeCode
     * @param int $primaryStoreId
     * @return array|null
     */
    public function getDictionaryFieldValueCached($productId, $attributeCode, $primaryStoreId)
    {
        return $this->fieldHelper->getDictionaryFieldValueCached($productId, $attributeCode, $primaryStoreId);
    }

    /**
     * Get cached URL dictionary field value
     *
     * @param int $productId
     * @param int $primaryStoreId
     * @return array|null
     */
    public function getCachedUrlDictionaryFieldValue($productId, $primaryStoreId)
    {
        return $this->fieldHelper->getCachedUrlDictionaryFieldValue($productId, $primaryStoreId);
    }

    /**
     * Get the dictionary cache array (for backward compatibility)
     *
     * @return array
     */
    public function getDictionaryCache()
    {
        return $this->fieldHelper->getDictionaryCache();
    }

    /**
     * Check if dictionary cache is loaded (for backward compatibility)
     *
     * @return bool
     */
    public function isDictionaryCacheLoaded()
    {
        return $this->fieldHelper->isDictionaryCacheLoaded();
    }

    /**
     * Bulk preload dictionary field values for a batch of products (PERFORMANCE OPTIMIZATION)
     * 
     * @param array $productIds Array of product entity IDs to load dictionary values for
     * @param int $primaryStoreId Primary store ID for determining default values
     * @return void
     */
    public function preloadDictionaryValues(array $productIds, $primaryStoreId)
    {
        $this->fieldHelper->preloadDictionaryValues($productIds, $primaryStoreId);
    }

    /**
     * Clear the dictionary cache (call between batches if store changes)
     *
     * @return void
     */
    public function clearDictionaryCache()
    {
        $this->fieldHelper->clearDictionaryCache();
    }

    /**
     * Get the store helper instance (for direct access in new code)
     *
     * @return DictionaryStoreHelper
     */
    public function getStoreHelper()
    {
        return $this->storeHelper;
    }

    /**
     * Get the field helper instance (for direct access in new code)
     *
     * @return DictionaryFieldHelper
     */
    public function getFieldHelper()
    {
        return $this->fieldHelper;
    }
}
