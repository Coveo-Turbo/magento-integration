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
use Magento\Catalog\Model\Product\Attribute\Source\Status;
use Magento\Store\Model\ScopeInterface;
use Magento\Framework\UrlInterface;
use Magento\Framework\App\ResourceConnection;
use Coveo\CoveoConnector\Logger\Logger as CoveoLogger;

/**
 * Class DictionaryHelper
 * Handles dictionary field operations for multi-store product attributes
 * @package Coveo\CoveoConnector\Helper\Dictionary
 */
class DictionaryHelper
{
    const XML_PATH_DICTIONARY_FIELDS = 'coveoconnector/field_configuration_tab/dictionary_fields';
    const XML_PATH_DICTIONARY_STORES = 'coveoconnector/store_sync_tab/dictionary_stores';
    const URL_KEY = 'url_key';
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
     * @var ProductRepositoryInterface
     */
    protected $productRepository;

    /**
     * @var ResourceConnection
     */
    protected $resourceConnection;

    /**
     * @var CoveoLogger
     */
    protected $coveoLogger;

    /**
     * Dictionary field values cache for bulk loading optimization
     * Structure: [productId => [attributeCode => [storeCode => value, '' => defaultValue]]]
     * @var array
     */
    protected $dictionaryCache = [];

    /**
     * Flag to indicate if dictionary cache is populated for current batch
     * @var bool
     */
    protected $dictionaryCacheLoaded = false;

    /**
     * @param ScopeConfigInterface $scopeConfig
     * @param StoreManagerInterface $storeManager
     * @param ProductRepositoryInterface $productRepository
     * @param ResourceConnection $resourceConnection
     * @param CoveoLogger $coveoLogger
     */
    public function __construct(
        ScopeConfigInterface $scopeConfig,
        StoreManagerInterface $storeManager,
        ProductRepositoryInterface $productRepository,
        ResourceConnection $resourceConnection,
        CoveoLogger $coveoLogger
    ) {
        $this->scopeConfig = $scopeConfig;
        $this->storeManager = $storeManager;
        $this->productRepository = $productRepository;
        $this->resourceConnection = $resourceConnection;
        $this->coveoLogger = $coveoLogger;
    }

    /**
     * Get Dictionary Fields - attributes that should include values from all stores
     *
     * @return array
     */
    public function getDictionaryFields()
    {
        $fields = $this->scopeConfig->getValue(
            self::XML_PATH_DICTIONARY_FIELDS,
            ScopeConfigInterface::SCOPE_TYPE_DEFAULT
        );
        
        if (empty($fields)) {
            return [];
        }
        
        return array_map('trim', explode(',', $fields));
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
        // Dictionary fields are stored with cat_ prefix, so we need to check for cat_attributecode
        return in_array(self::CAT . $attributeCode, $this->getDictionaryFields());
    }

    /**
     * Build dictionary field value for a product attribute across all configured stores
     * Returns an object with store codes as keys and attribute values as values
     *
     * @todo Consider adding product caching to reduce database queries when multiple
     *       dictionary fields are configured. Current approach loads product per store
     *       per attribute, which prioritizes correctness over performance.
     *
     * @param int $productId
     * @param string $attributeCode
     * @param int $primaryStoreId
     * @return array|null Dictionary object or null if no values found
     */
    public function getDictionaryFieldValue($productId, $attributeCode, $primaryStoreId)
    {
        $dictionary = [];
        $dictionaryStoreIds = $this->getDictionaryStores($primaryStoreId);
        $defaultValue = null;
        
        // Ensure primary store is processed first so we have fallback value
        $sortedStoreIds = array_unique(array_merge([$primaryStoreId], $dictionaryStoreIds));
        
        foreach ($sortedStoreIds as $storeId) {
            try {
                $store = $this->storeManager->getStore($storeId);
                $storeCode = $store->getCode();
                $websiteId = $store->getWebsiteId();
                
                $storeProduct = $this->productRepository->getById($productId, false, $storeId, false);
                
                // Only include if product is enabled in this store
                if ($storeProduct->getStatus() != Status::STATUS_ENABLED) {
                    continue;
                }
                
                // Only include if product is assigned to this store's website
                $productWebsiteIds = $storeProduct->getWebsiteIds();
                if (!in_array($websiteId, $productWebsiteIds)) {
                    $this->coveoLogger->debug(
                        "Dictionary field {$attributeCode}: Product {$productId} not assigned to website {$websiteId} (store {$storeCode})"
                    );
                    continue;
                }
                
                $value = $storeProduct->getData($attributeCode);
                $formattedValue = null;
                
                // Get attribute frontend input type for proper formatting
                $attribute = $storeProduct->getResource()->getAttribute($attributeCode);
                $frontendInput = $attribute ? $attribute->getFrontendInput() : null;
                
                // Check if this is a boolean-like attribute (frontend_input=boolean OR uses Boolean source model)
                // Boolean source models (Yes/No dropdowns) will be normalized to "0"/"1" instead of text labels
                $isBooleanAttribute = ($frontendInput === 'boolean');
                if (!$isBooleanAttribute && $attribute && $attribute->usesSource()) {
                    $sourceModel = $attribute->getSource();
                    if ($sourceModel && stripos(get_class($sourceModel), 'Boolean') !== false) {
                        $isBooleanAttribute = true;
                    }
                }
                
                // Handle different value types
                if ($value !== null && $value !== '') {
                    if ($isBooleanAttribute) {
                        // Boolean attributes: normalize to "0" or "1"
                        $formattedValue = $this->normalizeBooleanValue($value);
                    } elseif (is_numeric($value)) {
                        // Format numeric values with 2 decimal places
                        $formattedValue = (float)number_format((float)$value, 2, '.', '');
                    } else {
                        // Keep string values as-is
                        $formattedValue = $value;
                    }
                }
                
                if ($storeId === $primaryStoreId) {
                    // Primary store: capture fallback and always add both "" and store code
                    $defaultValue = $formattedValue;
                    $dictionary[''] = $formattedValue;
                    $dictionary[$storeCode] = $formattedValue;
                } else {
                    // Other stores: use explicit value or fallback to default
                    $dictionary[$storeCode] = $formattedValue ?? $defaultValue;
                }
                
            } catch (\Exception $e) {
                $this->coveoLogger->debug(
                    "Dictionary field {$attributeCode}: Product {$productId} not available in store {$storeId}: " . $e->getMessage()
                );
            }
        }
        
        // Return null if no values found or all values are null
        if (empty($dictionary)) {
            return null;
        }
        
        // Check if all values are null - if so, don't include the field
        $hasNonNullValue = false;
        foreach ($dictionary as $value) {
            if ($value !== null) {
                $hasNonNullValue = true;
                break;
            }
        }
        
        return $hasNonNullValue ? $dictionary : null;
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
        $dictionary = [];
        $dictionaryStoreIds = $this->getDictionaryStores($primaryStoreId);
        $defaultUrl = null;
        
        // Ensure primary store is processed first so we have fallback value
        $sortedStoreIds = array_unique(array_merge([$primaryStoreId], $dictionaryStoreIds));
        
        foreach ($sortedStoreIds as $storeId) {
            try {
                $store = $this->storeManager->getStore($storeId);
                $storeCode = $store->getCode();
                $websiteId = $store->getWebsiteId();
                
                $storeProduct = $this->productRepository->getById($productId, false, $storeId, false);
                
                // Only include if product is enabled in this store
                if ($storeProduct->getStatus() != Status::STATUS_ENABLED) {
                    continue;
                }
                
                // Only include if product is assigned to this store's website
                $productWebsiteIds = $storeProduct->getWebsiteIds();
                if (!in_array($websiteId, $productWebsiteIds)) {
                    continue;
                }
                
                // Get the url_key for this store
                $urlKey = $storeProduct->getData(self::URL_KEY);
                $fullUrl = null;
                
                if ($urlKey) {
                    // Build full URL: base_url + url_key + url_suffix
                    $baseUrl = rtrim($store->getBaseUrl(\Magento\Framework\UrlInterface::URL_TYPE_WEB), '/');
                    $urlSuffix = $this->scopeConfig->getValue(
                        'catalog/seo/product_url_suffix',
                        ScopeInterface::SCOPE_STORE,
                        $storeId
                    );
                    $fullUrl = $baseUrl . '/' . $urlKey . ($urlSuffix ?: '');
                }
                
                if ($storeId === $primaryStoreId) {
                    $defaultUrl = $fullUrl;
                    $dictionary[''] = $fullUrl;
                    $dictionary[$storeCode] = $fullUrl;
                } else {
                    $dictionary[$storeCode] = $fullUrl ?? $defaultUrl;
                }
                
            } catch (\Exception $e) {
                $this->coveoLogger->debug(
                    "URL Dictionary field: Product {$productId} not available in store {$storeId}: " . $e->getMessage()
                );
            }
        }
        
        if (empty($dictionary)) {
            return null;
        }
        
        // Check if all values are null
        $hasNonNullValue = false;
        foreach ($dictionary as $value) {
            if ($value !== null) {
                $hasNonNullValue = true;
                break;
            }
        }
        
        return $hasNonNullValue ? $dictionary : null;
    }

    /**
     * Get variant price min/max dictionaries for parent products
     * Computes min and max prices per store across all child products
     *
     * @todo Consider adding caching if dealing with large numbers of configurable products.
     *       Current bulk SQL approach is efficient for typical catalogs, but caching child
     *       prices could help if the same children appear under multiple parents or if
     *       multiple sync runs occur without cache clearing.
     *
     * @param array $parentChildIds Associative array of [parentId => [childId1, childId2, ...]]
     * @param int $primaryStoreId
     * @return array Associative array of [parentId => ['min' => dictionary, 'max' => dictionary]]
     */
    public function getVariantPriceDictionaries(array $parentChildIds, $primaryStoreId)
    {
        $result = [];
        
        if (empty($parentChildIds)) {
            return $result;
        }
        
        $dictionaryStoreIds = $this->getDictionaryStores($primaryStoreId);
        $sortedStoreIds = array_unique(array_merge([$primaryStoreId], $dictionaryStoreIds));
        
        // Collect all child IDs for bulk loading
        $allChildIds = [];
        foreach ($parentChildIds as $parentId => $childIds) {
            foreach ($childIds as $childId) {
                $allChildIds[$childId] = $childId;
            }
        }
        
        if (empty($allChildIds)) {
            return $result;
        }
        
        // Build store code map
        $storeCodeMap = [];
        $storeWebsiteMap = [];
        foreach ($sortedStoreIds as $storeId) {
            try {
                $store = $this->storeManager->getStore($storeId);
                $storeCodeMap[$storeId] = $store->getCode();
                $storeWebsiteMap[$storeId] = (int)$store->getWebsiteId();
            } catch (\Exception $e) {
                continue;
            }
        }
        
        try {
            $connection = $this->resourceConnection->getConnection();
            
            // Detect link field (row_id for Commerce Cloud, entity_id for Open Source)
            $productTable = $connection->getTableName('catalog_product_entity');
            $columns = $connection->describeTable($productTable);
            $linkField = isset($columns['row_id']) ? 'row_id' : 'entity_id';
            
            // Validate linkField to prevent SQL injection (defensive coding)
            if (!in_array($linkField, ['row_id', 'entity_id'], true)) {
                throw new \RuntimeException("Invalid link field detected: {$linkField}");
            }
            
            // Map entity_id to row_id if needed
            $entityToRowMap = [];
            $queryProductIds = array_values($allChildIds);
            if ($linkField === 'row_id') {
                $select = $connection->select()
                    ->from($productTable, ['entity_id', 'row_id'])
                    ->where('entity_id IN (?)', $queryProductIds);
                $results = $connection->fetchAll($select);
                foreach ($results as $row) {
                    $entityToRowMap[$row['entity_id']] = $row['row_id'];
                }
                $queryProductIds = array_values($entityToRowMap);
                if (empty($queryProductIds)) {
                    return $result;
                }
            }
            $rowToEntityMap = ($linkField === 'row_id') ? array_flip($entityToRowMap) : [];
            
            // Get price attribute ID
            $attributeTable = $connection->getTableName('eav_attribute');
            $entityTypeTable = $connection->getTableName('eav_entity_type');
            $attributeSelect = $connection->select()
                ->from(['a' => $attributeTable], ['attribute_id'])
                ->join(['et' => $entityTypeTable], 'a.entity_type_id = et.entity_type_id', [])
                ->where('et.entity_type_code = ?', 'catalog_product')
                ->where('a.attribute_code = ?', 'price');
            $priceAttributeId = $connection->fetchOne($attributeSelect);
            
            if (!$priceAttributeId) {
                return $result;
            }
            
            // Get status attribute ID
            $statusAttributeSelect = $connection->select()
                ->from(['a' => $attributeTable], ['attribute_id'])
                ->join(['et' => $entityTypeTable], 'a.entity_type_id = et.entity_type_id', [])
                ->where('et.entity_type_code = ?', 'catalog_product')
                ->where('a.attribute_code = ?', 'status');
            $statusAttributeId = $connection->fetchOne($statusAttributeSelect);
            
            // Load product-website assignments
            $productWebsiteTable = $connection->getTableName('catalog_product_website');
            $productWebsiteSelect = $connection->select()
                ->from($productWebsiteTable, ['product_id', 'website_id'])
                ->where('product_id IN (?)', array_values($allChildIds));
            $productWebsiteResults = $connection->fetchAll($productWebsiteSelect);
            
            $productWebsites = [];
            foreach ($productWebsiteResults as $row) {
                $productWebsites[$row['product_id']][] = (int)$row['website_id'];
            }
            
            // Load status values for all stores
            $productStatusByStore = [];
            if ($statusAttributeId) {
                $statusTable = $connection->getTableName('catalog_product_entity_int');
                $allStoreIds = array_merge([0], $sortedStoreIds);
                
                $statusSelect = $connection->select()
                    ->from($statusTable, [$linkField, 'store_id', 'value'])
                    ->where('attribute_id = ?', $statusAttributeId)
                    ->where("{$linkField} IN (?)", $queryProductIds)
                    ->where('store_id IN (?)', $allStoreIds);
                
                $statusResults = $connection->fetchAll($statusSelect);
                
                $rawStatus = [];
                foreach ($statusResults as $row) {
                    $linkId = $row[$linkField];
                    $productId = ($linkField === 'row_id') ? ($rowToEntityMap[$linkId] ?? null) : $linkId;
                    if ($productId !== null) {
                        $rawStatus[$productId][$row['store_id']] = (int)$row['value'];
                    }
                }
                
                foreach (array_values($allChildIds) as $productId) {
                    $adminStatus = $rawStatus[$productId][0] ?? null;
                    foreach ($sortedStoreIds as $storeId) {
                        $storeStatus = $rawStatus[$productId][$storeId] ?? null;
                        $productStatusByStore[$productId][$storeId] = $storeStatus !== null ? $storeStatus : $adminStatus;
                    }
                }
            }
            
            // Load prices per store: [childId][storeId] = price
            // Single query for all stores (admin + store-specific), then COALESCE in PHP
            $priceTable = $connection->getTableName('catalog_product_entity_decimal');
            $childPricesByStore = [];
            
            $allStoreIdsForPrice = array_merge([0], $sortedStoreIds); // Include admin (0) for fallback
            $priceSelect = $connection->select()
                ->from(
                    $priceTable,
                    [$linkField, 'store_id', 'value']
                )
                ->where('attribute_id = ?', $priceAttributeId)
                ->where("{$linkField} IN (?)", $queryProductIds)
                ->where('store_id IN (?)', $allStoreIdsForPrice);
            
            $priceResults = $connection->fetchAll($priceSelect);
            
            // Build raw price data: [productId][storeId] = value
            $rawPrices = [];
            foreach ($priceResults as $row) {
                $linkId = $row[$linkField];
                $productId = ($linkField === 'row_id') ? ($rowToEntityMap[$linkId] ?? null) : $linkId;
                if ($productId !== null) {
                    $rawPrices[$productId][$row['store_id']] = $row['value'];
                }
            }
            
            // Apply COALESCE logic in PHP and filter by status/website
            foreach (array_values($allChildIds) as $productId) {
                $adminPrice = $rawPrices[$productId][0] ?? null; // store_id=0 is admin
                foreach ($sortedStoreIds as $storeId) {
                    // Skip if product is not enabled in this store
                    $productStatus = $productStatusByStore[$productId][$storeId] ?? null;
                    if ($productStatus !== null && $productStatus !== \Magento\Catalog\Model\Product\Attribute\Source\Status::STATUS_ENABLED) {
                        continue;
                    }
                    
                    // Skip if product is not assigned to this store's website
                    $websiteId = $storeWebsiteMap[$storeId] ?? null;
                    if ($websiteId !== null) {
                        $assignedWebsites = $productWebsites[$productId] ?? [];
                        if (!in_array($websiteId, $assignedWebsites)) {
                            continue;
                        }
                    }
                    
                    // COALESCE: store-specific value ?? admin value
                    $storePrice = $rawPrices[$productId][$storeId] ?? null;
                    $price = $storePrice !== null ? $storePrice : $adminPrice;
                    
                    if ($price !== null && $price > 0) {
                        $childPricesByStore[$productId][$storeId] = (float)$price;
                    }
                }
            }
            
            // Compute min/max per store for each parent
            foreach ($parentChildIds as $parentId => $childIds) {
                $priceDictionary = [];  // For ec_price (always set to min)
                $minDictionary = [];    // For ec_variant_price_min (only when range exists)
                $maxDictionary = [];    // For ec_variant_price_max (only when range exists)
                $hasRange = false;      // Track if any store has a price range
                
                foreach ($sortedStoreIds as $storeId) {
                    $storeCode = $storeCodeMap[$storeId] ?? null;
                    if (!$storeCode) continue;
                    
                    $storePrices = [];
                    foreach ($childIds as $childId) {
                        if (isset($childPricesByStore[$childId][$storeId])) {
                            $storePrices[] = $childPricesByStore[$childId][$storeId];
                        }
                    }
                    
                    if (!empty($storePrices)) {
                        $minPrice = round(min($storePrices), 2);
                        $maxPrice = round(max($storePrices), 2);
                        
                        // Always set price dictionary (for ec_price)
                        if ($storeId === $primaryStoreId) {
                            $priceDictionary[''] = $minPrice;
                        }
                        $priceDictionary[$storeCode] = $minPrice;
                        
                        // Only set min/max dictionaries if there's a price range
                        // Use epsilon comparison for floating-point safety
                        if (abs($minPrice - $maxPrice) > 0.001) {
                            $hasRange = true;
                            if ($storeId === $primaryStoreId) {
                                $minDictionary[''] = $minPrice;
                                $maxDictionary[''] = $maxPrice;
                            }
                            $minDictionary[$storeCode] = $minPrice;
                            $maxDictionary[$storeCode] = $maxPrice;
                        }
                    }
                }
                
                // Only add if we have price values
                if (!empty($priceDictionary)) {
                    $result[$parentId] = [
                        'price' => $priceDictionary,
                        'min' => $hasRange ? $minDictionary : null,
                        'max' => $hasRange ? $maxDictionary : null
                    ];
                }
            }
            
        } catch (\Exception $e) {
            $this->coveoLogger->error("Error computing variant price dictionaries: " . $e->getMessage());
        }
        
        return $result;
    }

    /**
     * Normalize boolean values to consistent format ("1" for true, null for false)
     * This is a private helper method used by dictionary field value building
     *
     * @param mixed $value
     * @return string|null
     */
    private function normalizeBooleanValue($value)
    {
        // Handle null explicitly - preserve "no value" semantics
        if ($value === null) {
            return null;
        }
        
        // Handle empty string explicitly - treat as "no value" (null), matching caller behavior
        if ($value === '' || (is_string($value) && trim($value) === '')) {
            return null;
        }
        
        // Handle PHP boolean type
        if (is_bool($value)) {
            return $value ? '1' : null;
        }
        
        // Handle numeric values - non-zero is truthy, zero is falsy
        if (is_numeric($value)) {
            return ((float)$value != 0) ? '1' : null;
        }
        
        // Handle string representations (case-insensitive)
        if (is_string($value)) {
            $strValue = strtolower(trim($value));
            
            // Truthy values
            if (in_array($strValue, ['1', 'yes', 'true'], true)) {
                return '1';
            }
            
            // Falsy values - return null to be filtered out
            if (in_array($strValue, ['0', 'no', 'false'], true)) {
                return null;
            }
        }
        
        // Log warning for unrecognized values to help identify data quality issues
        // This can happen if a boolean field contains unexpected data like "maybe", "enabled", etc.
        $this->coveoLogger->debug(
            "normalizeBooleanValue: Unrecognized value type/format, defaulting to null",
            ['value' => $value, 'type' => gettype($value)]
        );
        
        // Default to null for any unrecognized or malformed value
        return null;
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
        // If cache is loaded, use it
        if ($this->dictionaryCacheLoaded && isset($this->dictionaryCache[$productId][$attributeCode])) {
            $dictionary = $this->dictionaryCache[$productId][$attributeCode];
            
            // Return null if empty or all values are null
            if (empty($dictionary)) {
                return null;
            }
            
            $hasNonNullValue = false;
            foreach ($dictionary as $value) {
                if ($value !== null) {
                    $hasNonNullValue = true;
                    break;
                }
            }
            
            return $hasNonNullValue ? $dictionary : null;
        }
        
        // Fall back to original method if cache not loaded
        return $this->getDictionaryFieldValue($productId, $attributeCode, $primaryStoreId);
    }

    /**
     * Get cached URL dictionary field value (not yet implemented as separate preload)
     * Currently just calls getUrlDictionaryFieldValue directly
     *
     * @param int $productId
     * @param int $primaryStoreId
     * @return array|null
     */
    public function getCachedUrlDictionaryFieldValue($productId, $primaryStoreId)
    {
        return $this->getUrlDictionaryFieldValue($productId, $primaryStoreId);
    }

    /**
     * Get the dictionary cache array (for backward compatibility with Data.php)
     *
     * @return array
     */
    public function getDictionaryCache()
    {
        return $this->dictionaryCache;
    }

    /**
     * Check if dictionary cache is loaded (for backward compatibility with Data.php)
     *
     * @return bool
     */
    public function isDictionaryCacheLoaded()
    {
        return $this->dictionaryCacheLoaded;
    }

    /**
     * Bulk preload dictionary field values for a batch of products (PERFORMANCE OPTIMIZATION)
     * This replaces N×M×K individual productRepository calls with bulk SQL queries
     * where N=products, M=stores, K=dictionary fields
     * 
     * @param array $productIds Array of product entity IDs to load dictionary values for
     * @param int $primaryStoreId Primary store ID for determining default values
     * @return void
     */
    public function preloadDictionaryValues(array $productIds, $primaryStoreId)
    {
        $startTime = microtime(true);
        
        // Get dictionary fields (strip cat_ prefix for attribute lookup)
        $dictionaryFieldsWithPrefix = $this->getDictionaryFields();
        if (empty($dictionaryFieldsWithPrefix) || empty($productIds)) {
            $this->dictionaryCacheLoaded = true;
            return;
        }
        
        // Strip cat_ prefix to get actual attribute codes
        $dictionaryFields = [];
        foreach ($dictionaryFieldsWithPrefix as $field) {
            if (strpos($field, self::CAT) === 0) {
                $dictionaryFields[] = substr($field, strlen(self::CAT));
            } else {
                $dictionaryFields[] = $field;
            }
        }
        
        $dictionaryStoreIds = $this->getDictionaryStores($primaryStoreId);
        $sortedStoreIds = array_unique(array_merge([$primaryStoreId], $dictionaryStoreIds));
        
        // Clear previous cache
        $this->dictionaryCache = [];
        
        // Build store code map
        $storeCodeMap = [];
        foreach ($sortedStoreIds as $storeId) {
            try {
                $store = $this->storeManager->getStore($storeId);
                $storeCodeMap[$storeId] = $store->getCode();
            } catch (\Exception $e) {
                continue;
            }
        }
        
        // Wrap database operations in try-catch for resilience
        // If bulk loading fails, the cached getter will fall back to the original per-product method
        try {
            $timings = [];
            $sectionStart = microtime(true);
            
            $connection = $this->resourceConnection->getConnection();
            
            // Detect link field (row_id for Commerce Cloud, entity_id for Open Source)
            $linkField = 'entity_id';
            try {
                $productTable = $connection->getTableName('catalog_product_entity');
                $columns = $connection->describeTable($productTable);
                if (isset($columns['row_id'])) {
                    $linkField = 'row_id';
                }
            } catch (\Exception $e) {
                $linkField = 'entity_id';
            }
            
            // If using row_id, map entity_id to row_id
            $entityToRowMap = [];
            $queryProductIds = $productIds;
            if ($linkField === 'row_id') {
                $productTable = $connection->getTableName('catalog_product_entity');
                $select = $connection->select()
                    ->from($productTable, ['entity_id', 'row_id'])
                    ->where('entity_id IN (?)', $productIds);
                $results = $connection->fetchAll($select);
                foreach ($results as $row) {
                    $entityToRowMap[$row['entity_id']] = $row['row_id'];
                }
                $queryProductIds = array_values($entityToRowMap);
                if (empty($queryProductIds)) {
                    $this->dictionaryCacheLoaded = true;
                    return;
                }
            }
            $timings['entity_row_map'] = round((microtime(true) - $sectionStart) * 1000);
            $sectionStart = microtime(true);
            
            // Get attribute metadata (including frontend_input and source_model for boolean detection)
            $attributeTable = $connection->getTableName('eav_attribute');
            $entityTypeTable = $connection->getTableName('eav_entity_type');
            
            $attributeSelect = $connection->select()
                ->from(['a' => $attributeTable], ['attribute_id', 'attribute_code', 'backend_type', 'frontend_input', 'source_model'])
                ->join(['et' => $entityTypeTable], 'a.entity_type_id = et.entity_type_id', [])
                ->where('et.entity_type_code = ?', 'catalog_product')
                ->where('a.attribute_code IN (?)', $dictionaryFields);
            
            $attributes = $connection->fetchAll($attributeSelect);
            
            if (empty($attributes)) {
                $this->dictionaryCacheLoaded = true;
                return;
            }
            
            // Group attributes by backend type
            $attributesByType = [];
            foreach ($attributes as $attr) {
                $backendType = $attr['backend_type'];
                if (!in_array($backendType, ['varchar', 'int', 'decimal', 'text', 'datetime'])) {
                    continue;
                }
                $attributesByType[$backendType][] = $attr;
            }
            
            // Early return if no attributes have supported backend types
            if (empty($attributesByType)) {
                $this->dictionaryCacheLoaded = true;
                return;
            }
            $timings['attribute_metadata'] = round((microtime(true) - $sectionStart) * 1000);
            $sectionStart = microtime(true);
            
            // Initialize cache structure
            foreach ($productIds as $productId) {
                $this->dictionaryCache[$productId] = [];
                foreach ($dictionaryFields as $field) {
                    $this->dictionaryCache[$productId][$field] = [];
                }
            }
            
            // Create reverse mapping for row_id to entity_id (needed for multiple sections)
            $rowToEntityMap = ($linkField === 'row_id') ? array_flip($entityToRowMap) : [];
            
            // Bulk load product-website assignments for filtering
            $productWebsiteTable = $connection->getTableName('catalog_product_website');
            $productWebsiteSelect = $connection->select()
                ->from($productWebsiteTable, ['product_id', 'website_id'])
                ->where('product_id IN (?)', $productIds);
            $productWebsiteResults = $connection->fetchAll($productWebsiteSelect);
            
            $productWebsites = [];
            foreach ($productWebsiteResults as $row) {
                $productWebsites[$row['product_id']][] = (int)$row['website_id'];
            }
            $timings['website_assignments'] = round((microtime(true) - $sectionStart) * 1000);
            $sectionStart = microtime(true);
            
            // Build store-to-website map
            $storeWebsiteMap = [];
            foreach ($sortedStoreIds as $storeId) {
                try {
                    $store = $this->storeManager->getStore($storeId);
                    $storeWebsiteMap[$storeId] = (int)$store->getWebsiteId();
                } catch (\Exception $e) {
                    continue;
                }
            }
            
            // Bulk load product status per store (status attribute_id is typically 97, but we'll look it up)
            $statusAttributeSelect = $connection->select()
                ->from(['a' => $connection->getTableName('eav_attribute')], ['attribute_id'])
                ->join(
                    ['et' => $connection->getTableName('eav_entity_type')],
                    'a.entity_type_id = et.entity_type_id',
                    []
                )
                ->where('et.entity_type_code = ?', 'catalog_product')
                ->where('a.attribute_code = ?', 'status');
            $statusAttributeId = $connection->fetchOne($statusAttributeSelect);
            
            // Load status values per product per store with single query (instead of N queries per store)
            // Query all status values (admin + store-specific) in one query, then COALESCE in PHP
            $productStatusByStore = [];
            if ($statusAttributeId) {
                $statusTable = $connection->getTableName('catalog_product_entity_int');
                $allStoreIds = array_merge([0], $sortedStoreIds); // Include admin (0) for fallback
                
                $statusSelect = $connection->select()
                    ->from(
                        $statusTable,
                        [$linkField, 'store_id', 'value']
                    )
                    ->where('attribute_id = ?', $statusAttributeId)
                    ->where("{$linkField} IN (?)", $queryProductIds)
                    ->where('store_id IN (?)', $allStoreIds);
                
                $statusResults = $connection->fetchAll($statusSelect);
                
                // Build raw status data: [productId][storeId] = value
                $rawStatus = [];
                foreach ($statusResults as $row) {
                    $linkId = $row[$linkField];
                    $productId = ($linkField === 'row_id') ? ($rowToEntityMap[$linkId] ?? null) : $linkId;
                    if ($productId !== null) {
                        $rawStatus[$productId][$row['store_id']] = (int)$row['value'];
                    }
                }
                
                // Apply COALESCE logic in PHP: store-specific value ?? admin value
                foreach ($productIds as $productId) {
                    $adminStatus = $rawStatus[$productId][0] ?? null; // store_id=0 is admin
                    foreach ($sortedStoreIds as $storeId) {
                        $storeStatus = $rawStatus[$productId][$storeId] ?? null;
                        $productStatusByStore[$productId][$storeId] = $storeStatus !== null ? $storeStatus : $adminStatus;
                    }
                }
            }
            $timings['status_loading'] = round((microtime(true) - $sectionStart) * 1000);
            $sectionStart = microtime(true);
            
            // Query each backend type table for each store
            $attributeQueryCount = 0;
            foreach ($sortedStoreIds as $storeId) {
                $storeCode = $storeCodeMap[$storeId] ?? null;
                if (!$storeCode) continue;
                
                $websiteId = $storeWebsiteMap[$storeId] ?? null;
                $isPrimaryStore = ($storeId === $primaryStoreId);
                
                foreach ($attributesByType as $backendType => $attrs) {
                    $valueTable = $connection->getTableName('catalog_product_entity_' . $backendType);
                    
                    $attributeIds = array_column($attrs, 'attribute_id');
                    $attributeCodeMap = array_column($attrs, 'attribute_code', 'attribute_id');
                    // Build frontend_input and source_model maps to detect boolean attributes
                    $attributeFrontendInputMap = array_column($attrs, 'frontend_input', 'attribute_id');
                    $attributeSourceModelMap = array_column($attrs, 'source_model', 'attribute_id');
                    
                    // Query with COALESCE for store-specific values falling back to admin (store_id=0)
                    $select = $connection->select()
                        ->from(
                            ['def' => $valueTable],
                            [
                                'link_id' => 'def.' . $linkField,
                                'attribute_id' => 'def.attribute_id',
                                'value' => new \Zend_Db_Expr('COALESCE(store.value, def.value)')
                            ]
                        )
                        ->joinLeft(
                            ['store' => $valueTable],
                            "def.{$linkField} = store.{$linkField} AND def.attribute_id = store.attribute_id AND store.store_id = " . (int)$storeId,
                            []
                        )
                        ->where('def.store_id = 0')
                        ->where("def.{$linkField} IN (?)", $queryProductIds)
                        ->where('def.attribute_id IN (?)', $attributeIds);
                    
                    $results = $connection->fetchAll($select);
                    $attributeQueryCount++;
                    
                    foreach ($results as $row) {
                        $linkId = $row['link_id'];
                        // Convert row_id back to entity_id if needed
                        $productId = ($linkField === 'row_id') ? ($rowToEntityMap[$linkId] ?? null) : $linkId;
                        if ($productId === null) continue;
                        
                        $attributeCode = $attributeCodeMap[$row['attribute_id']] ?? null;
                        $value = $row['value'];
                        
                        if (!$attributeCode || !isset($this->dictionaryCache[$productId][$attributeCode])) {
                            continue;
                        }
                        
                        // Skip if product is not enabled in this store (status != 1)
                        $productStatus = $productStatusByStore[$productId][$storeId] ?? null;
                        if ($productStatus !== null && $productStatus !== \Magento\Catalog\Model\Product\Attribute\Source\Status::STATUS_ENABLED) {
                            continue;
                        }
                        
                        // Skip if product is not assigned to this store's website
                        if ($websiteId !== null) {
                            $assignedWebsites = $productWebsites[$productId] ?? [];
                            if (!in_array($websiteId, $assignedWebsites)) {
                                continue;
                            }
                        }
                        
                        // Format value
                        $formattedValue = null;
                        if ($value !== null && $value !== '') {
                            // Check if this is a boolean attribute (frontend_input=boolean OR source_model contains Boolean)
                            $frontendInput = $attributeFrontendInputMap[$row['attribute_id']] ?? null;
                            $sourceModel = $attributeSourceModelMap[$row['attribute_id']] ?? null;
                            $isBooleanAttribute = ($frontendInput === 'boolean') || 
                                ($sourceModel && stripos($sourceModel, 'Boolean') !== false);
                            
                            if ($isBooleanAttribute) {
                                $formattedValue = $this->normalizeBooleanValue($value);
                            } elseif (is_numeric($value)) {
                                $formattedValue = (float)number_format((float)$value, 2, '.', '');
                            } else {
                                $formattedValue = $value;
                            }
                        }
                        
                        // Add to dictionary cache - SQL COALESCE already handled fallback to admin (store_id=0)
                        $this->dictionaryCache[$productId][$attributeCode][$storeCode] = $formattedValue;
                        
                        // For primary store, also add "" key for compatibility
                        if ($isPrimaryStore) {
                            $this->dictionaryCache[$productId][$attributeCode][''] = $formattedValue;
                        }
                    }
                }
            }
            $timings['attribute_values'] = round((microtime(true) - $sectionStart) * 1000);
            
            $this->dictionaryCacheLoaded = true;
            
            $elapsed = round((microtime(true) - $startTime) * 1000);
            $timingDetails = implode(', ', array_map(
                fn($k, $v) => "{$k}={$v}ms",
                array_keys($timings),
                array_values($timings)
            ));
            $this->coveoLogger->info(
                "[PERF] preloadDictionaryValues: Loaded " . count($dictionaryFields) . " fields for " . 
                count($productIds) . " products across " . count($sortedStoreIds) . " stores in {$elapsed}ms " .
                "({$attributeQueryCount} queries) - Breakdown: {$timingDetails}"
            );
            
        } catch (\Exception $e) {
            // Log error and ensure fallback to original method
            $this->coveoLogger->error(
                "Failed to preload dictionary values: " . $e->getMessage() . 
                " - falling back to per-product lookups"
            );
            $this->dictionaryCache = [];
            $this->dictionaryCacheLoaded = false;
            return;
        }
    }

    /**
     * Clear the dictionary cache (call between batches if store changes)
     *
     * @return void
     */
    public function clearDictionaryCache()
    {
        $this->dictionaryCache = [];
        $this->dictionaryCacheLoaded = false;
    }
}
