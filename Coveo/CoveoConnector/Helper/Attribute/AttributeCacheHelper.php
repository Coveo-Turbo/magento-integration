<?php
/**
 * Coveo Connector Attribute Cache Helper.
 *
 * @category: Magento
 * @package: Coveo/CoveoConnector
 * @copyright: Copyright © 2022 Magento, Inc. All rights reserved.
 * See COPYING.txt for license details.
 * @author: Perficient and Coveo
 * @keywords: Module Coveo_CoveoConnector
 */

namespace Coveo\CoveoConnector\Helper\Attribute;

use Magento\Framework\App\Config\ScopeConfigInterface;
use Magento\Store\Model\StoreManagerInterface;
use Magento\Framework\App\ResourceConnection;
use Coveo\CoveoConnector\Logger\Logger as CoveoLogger;

/**
 * Class AttributeCacheHelper
 * Handles attribute option caching for Coveo connector
 * @package Coveo\CoveoConnector\Helper\Attribute
 */
class AttributeCacheHelper
{
    const VISIBILITY = 'visibility';
    const XML_PATH_PRODUCT_ATTRIBUTE_CODE = 'coveoconnector/field_configuration_tab/fields_to_map';

    /**
     * Attribute options cache for bulk loading optimization
     * Structure: [attributeCode => [optionId => optionLabel]]
     * @var array
     */
    protected $attributeOptionsCache = [];

    /**
     * Attribute metadata cache (frontend_input, usesSource)
     * Structure: [attributeCode => ['frontend_input' => string, 'uses_source' => bool, 'attribute' => object]]
     * @var array
     */
    protected $attributeMetadataCache = [];

    /**
     * Flag to indicate if attribute cache is populated
     * @var bool
     */
    protected $attributeCacheLoaded = false;

    /**
     * @var ScopeConfigInterface
     */
    protected $scopeConfig;

    /**
     * @var StoreManagerInterface
     */
    protected $storeManager;

    /**
     * @var ResourceConnection
     */
    protected $resourceConnection;

    /**
     * @var CoveoLogger
     */
    protected $coveoLogger;

    /**
     * @param ScopeConfigInterface $scopeConfig
     * @param StoreManagerInterface $storeManager
     * @param ResourceConnection $resourceConnection
     * @param CoveoLogger $coveoLogger
     */
    public function __construct(
        ScopeConfigInterface $scopeConfig,
        StoreManagerInterface $storeManager,
        ResourceConnection $resourceConnection,
        CoveoLogger $coveoLogger
    ) {
        $this->scopeConfig = $scopeConfig;
        $this->storeManager = $storeManager;
        $this->resourceConnection = $resourceConnection;
        $this->coveoLogger = $coveoLogger;
    }

    /**
     * Get product attributes from configuration
     *
     * @return string|null
     */
    protected function getProductAttributes()
    {
        return $this->scopeConfig->getValue(
            self::XML_PATH_PRODUCT_ATTRIBUTE_CODE,
            ScopeConfigInterface::SCOPE_TYPE_DEFAULT
        );
    }

    /**
     * Preload attribute options for a batch of products (PERFORMANCE OPTIMIZATION)
     * This eliminates N individual getAttributeText calls by loading all options in bulk
     *
     * @param int|null $storeId
     * @return void
     */
    public function preloadAttributeOptions($storeId = null)
    {
        if ($this->attributeCacheLoaded) {
            return;
        }
        
        try {
            $storeId = $storeId ?: $this->storeManager->getStore()->getId();
            $productAttributes = $this->getProductAttributes();
            
            if (empty($productAttributes)) {
                $this->attributeCacheLoaded = true;
                return;
            }
            
            $attributeCodes = explode(',', $productAttributes);
            // Add visibility which is always processed
            $attributeCodes[] = self::VISIBILITY;
            $attributeCodes = array_unique($attributeCodes);
            
            $connection = $this->resourceConnection->getConnection();
            
            // Load attribute metadata and identify select/multiselect attributes
            $selectAttributes = [];
            foreach ($attributeCodes as $attributeCode) {
                $attributeCode = trim($attributeCode);
                if (empty($attributeCode)) {
                    continue;
                }
                
                // Get attribute metadata from eav_attribute
                $select = $connection->select()
                    ->from(
                        ['ea' => $connection->getTableName('eav_attribute')],
                        ['attribute_id', 'attribute_code', 'frontend_input', 'source_model']
                    )
                    ->join(
                        ['et' => $connection->getTableName('eav_entity_type')],
                        'ea.entity_type_id = et.entity_type_id',
                        []
                    )
                    ->where('et.entity_type_code = ?', 'catalog_product')
                    ->where('ea.attribute_code = ?', $attributeCode);
                
                $attrData = $connection->fetchRow($select);
                
                if ($attrData) {
                    $usesSource = in_array($attrData['frontend_input'], ['select', 'multiselect'], true);
                    $this->attributeMetadataCache[$attributeCode] = [
                        'attribute_id' => $attrData['attribute_id'],
                        'frontend_input' => $attrData['frontend_input'],
                        'uses_source' => $usesSource,
                        'source_model' => $attrData['source_model']
                    ];
                    
                    // Determine if this attribute uses EAV option tables
                    // Include: no source_model OR Source\Table (both use eav_attribute_option tables)
                    $sourceModel = $attrData['source_model'] ?? '';
                    $usesEavOptionTables = empty($sourceModel) || 
                        strpos($sourceModel, 'Source\\Table') !== false ||
                        $sourceModel === 'Magento\Eav\Model\Entity\Attribute\Source\Table';
                    
                    if ($usesSource && $usesEavOptionTables) {
                        // Standard EAV options OR Source\Table (both use eav_attribute_option tables)
                        $selectAttributes[$attributeCode] = $attrData['attribute_id'];
                    } elseif ($usesSource && !empty($sourceModel)) {
                        // Cache well-known source model options statically
                        $sourceModelOptions = $this->getWellKnownSourceModelOptions($sourceModel);
                        if ($sourceModelOptions !== null) {
                            $this->attributeOptionsCache[$attributeCode] = $sourceModelOptions;
                        }
                        // Note: Attributes with uncached source_model will fall back to getAttributeText()
                    }
                }
            }
            
            // Bulk load option values for select/multiselect attributes
            if (!empty($selectAttributes)) {
                $attributeIds = array_values($selectAttributes);
                
                // Load option values with store-specific labels
                $select = $connection->select()
                    ->from(
                        ['eao' => $connection->getTableName('eav_attribute_option')],
                        ['attribute_id', 'option_id']
                    )
                    ->joinLeft(
                        ['eaov_store' => $connection->getTableName('eav_attribute_option_value')],
                        'eao.option_id = eaov_store.option_id AND eaov_store.store_id = ' . (int)$storeId,
                        []
                    )
                    ->joinLeft(
                        ['eaov_default' => $connection->getTableName('eav_attribute_option_value')],
                        'eao.option_id = eaov_default.option_id AND eaov_default.store_id = 0',
                        []
                    )
                    ->columns([
                        'value' => new \Zend_Db_Expr('COALESCE(eaov_store.value, eaov_default.value)')
                    ])
                    ->where('eao.attribute_id IN (?)', $attributeIds);
                
                $options = $connection->fetchAll($select);
                
                // Build attribute code to option_id => label mapping
                $attrIdToCode = array_flip($selectAttributes);
                foreach ($options as $option) {
                    $attrCode = $attrIdToCode[$option['attribute_id']] ?? null;
                    if ($attrCode && $option['value'] !== null) {
                        if (!isset($this->attributeOptionsCache[$attrCode])) {
                            $this->attributeOptionsCache[$attrCode] = [];
                        }
                        $this->attributeOptionsCache[$attrCode][$option['option_id']] = $option['value'];
                    }
                }
            }
            
            $this->attributeCacheLoaded = true;
            $this->coveoLogger->info(
                "Attribute cache loaded: " . count($this->attributeMetadataCache) . " attributes, " .
                count($this->attributeOptionsCache) . " with cached options"
            );
            
        } catch (\Exception $e) {
            $this->coveoLogger->error("Error preloading attribute options: " . $e->getMessage());
            $this->attributeCacheLoaded = false;
        }
    }

    /**
     * Get attribute option label from cache (or fall back to standard method)
     *
     * @param mixed $product
     * @param string $attributeCode
     * @param mixed $value
     * @return mixed
     */
    public function getAttributeTextCached($product, $attributeCode, $value)
    {
        if ($value === null || $value === '') {
            return $value;
        }
        
        // If value is already an object (e.g., Magento\Framework\Phrase), convert to string
        // This handles cases like quantity_and_stock_status which returns Phrase objects
        if (is_object($value)) {
            return (string)$value;
        }
        
        // Check if we have cached metadata for this attribute
        if (isset($this->attributeMetadataCache[$attributeCode])) {
            $metadata = $this->attributeMetadataCache[$attributeCode];
            
            // If it's not a select/multiselect, return raw value
            if (!$metadata['uses_source']) {
                return $value;
            }
            
            // Check if we have cached options (standard EAV options)
            if (isset($this->attributeOptionsCache[$attributeCode])) {
                // Handle multiselect (comma-separated values)
                if ($metadata['frontend_input'] === 'multiselect' && strpos($value, ',') !== false) {
                    $optionIds = explode(',', $value);
                    $labels = [];
                    foreach ($optionIds as $optionId) {
                        $optionId = trim($optionId);
                        if (isset($this->attributeOptionsCache[$attributeCode][$optionId])) {
                            $labels[] = $this->attributeOptionsCache[$attributeCode][$optionId];
                        }
                    }
                    return !empty($labels) ? implode(', ', $labels) : $value;
                }
                
                // Single select
                if (isset($this->attributeOptionsCache[$attributeCode][$value])) {
                    return $this->attributeOptionsCache[$attributeCode][$value];
                }
            }
            
            // Has custom source model - try standard method but handle errors
            if (!empty($metadata['source_model'])) {
                // For non-ID string payloads (e.g. 'dropshiponly'), prefer raw value.
                // Some custom source models can crash getAttributeText() for these values.
                if (is_string($value) && strpos($value, ',') === false && !ctype_digit($value)) {
                    return $value;
                }

                try {
                    if (method_exists($product, 'getAttributeText')) {
                        $text = $product->getAttributeText($attributeCode);
                        if ($text !== false && $text !== null) {
                            return $text;
                        }
                        return $value;
                    }
                } catch (\Throwable $e) {
                    $this->coveoLogger->debug(
                        sprintf('Skipping getAttributeText for %s due to error: %s', $attributeCode, $e->getMessage())
                    );
                    // Fall through to return raw value
                }
                return $value;
            }
        }
        
        // Fall back to standard Magento method (no metadata cached)
        try {
            if (method_exists($product, 'getAttributeText')) {
                $text = $product->getAttributeText($attributeCode);
                if ($text !== false && $text !== null) {
                    return $text;
                }
                return $value;
            }
        } catch (\Throwable $e) {
            $this->coveoLogger->debug(
                sprintf('Fallback getAttributeText failed for %s: %s', $attributeCode, $e->getMessage())
            );
            // Fall through to return raw value
        }
        return $value;
    }

    /**
     * Format attribute source value using cache when possible
     *
     * @param mixed $product
     * @param string $attributeCode
     * @param mixed $value
     * @return mixed
     */
    public function formatAttributeValueCached($product, $attributeCode, $value)
    {
        // Handle null or empty string
        if ($value === null || $value === '') {
            return null;
        }
        
        // Check if we have cached metadata for this attribute
        if (isset($this->attributeMetadataCache[$attributeCode])) {
            $metadata = $this->attributeMetadataCache[$attributeCode];
            
            // Handle boolean attributes - normalize to "0"/"1"
            // Check boolean first so PHP false gets normalized to "0" instead of returning null
            if ($metadata['frontend_input'] === 'boolean' || 
                (isset($metadata['source_model']) && stripos($metadata['source_model'], 'Boolean') !== false)) {
                return $this->normalizeBooleanValue($value);
            }
            
            // Handle boolean false (returned by getAttributeText when no value exists)
            // Only check after boolean attribute handling above
            if ($value === false) {
                return null;
            }
            
            // If it's not a select/multiselect, return raw value
            if (!$metadata['uses_source']) {
                return $value;
            }
            
            // Use cached option lookup
            return $this->getAttributeTextCached($product, $attributeCode, $value);
        }
        
        // Fall back to original method
        return $this->formatAttributeSourceValue($product, $attributeCode, $value);
    }

    /**
     * Format attribute source value (fallback when cache is not loaded)
     *
     * @param mixed $product
     * @param string $attributeCode
     * @param mixed $value
     * @return mixed
     */
    protected function formatAttributeSourceValue($product, $attributeCode, $value)
    {
        // Handle null or empty string
        if ($value === null || $value === '') {
            return null;
        }
        
        // Try to get the attribute resource - may not be available for wrapper objects
        try {
            $resource = $product->getResource();
            if (!$resource) {
                return $value;
            }
            $attribute = $resource->getAttribute($attributeCode);
        } catch (\Exception $e) {
            $this->coveoLogger->debug("Could not load attribute resource for {$attributeCode}: " . $e->getMessage());
            return $value;
        }
        
        $frontendInput = $attribute ? $attribute->getFrontendInput() : null;
        
        // Check if this is a boolean-like attribute:
        // 1. frontend_input = 'boolean'
        // 2. select/multiselect with Boolean source model (Yes/No dropdown) - normalized to "0"/"1" instead of text labels
        $isBooleanAttribute = ($frontendInput === 'boolean');
        if (!$isBooleanAttribute && $attribute && $attribute->usesSource()) {
            $sourceModel = $attribute->getSource();
            if ($sourceModel && stripos(get_class($sourceModel), 'Boolean') !== false) {
                $isBooleanAttribute = true;
            }
        }
        
        // Handle boolean attributes - convert to "0"/"1" string
        if ($isBooleanAttribute) {
            return $this->normalizeBooleanValue($value);
        }
        
        // Handle boolean false (returned by getAttributeText when no value exists)
        // Only check after boolean attribute handling above
        if ($value === false) {
            return null;
        }
        
        // For select/multiselect attributes, convert option IDs to their text labels
        if ($attribute && $attribute->usesSource() && in_array($frontendInput, ['select', 'multiselect'], true)) {
            try {
                $formatted = $attribute->getSource()->getOptionText($value);
                return $formatted !== null ? $formatted : $value;
            } catch (\Exception $e) {
                return $value;
            }
        }
        return $value;
    }

    /**
     * Clear the attribute cache
     *
     * @return void
     */
    public function clearAttributeCache()
    {
        $this->attributeOptionsCache = [];
        $this->attributeMetadataCache = [];
        $this->attributeCacheLoaded = false;
    }

    /**
     * Check if attribute cache is loaded
     *
     * @return bool
     */
    public function isAttributeCacheLoaded()
    {
        return $this->attributeCacheLoaded;
    }

    /**
     * Get attribute metadata from cache
     *
     * @param string $attributeCode
     * @return array|null
     */
    public function getAttributeMetadata($attributeCode)
    {
        return $this->attributeMetadataCache[$attributeCode] ?? null;
    }

    /**
     * Get static option mappings for well-known Magento source models
     * These are standard Magento options that don't change, so we can hardcode them
     *
     * @param string $sourceModel The source model class name
     * @return array|null Array of option_id => label, or null if not a known source model
     */
    protected function getWellKnownSourceModelOptions($sourceModel)
    {
        // Static mappings for common Magento source models
        // These option IDs are standard Magento values
        $knownSourceModels = [
            // Product Status
            'Magento\Catalog\Model\Product\Attribute\Source\Status' => [
                1 => 'Enabled',
                2 => 'Disabled'
            ],
            // Product Visibility
            'Magento\Catalog\Model\Product\Visibility' => [
                1 => 'Not Visible Individually',
                2 => 'Catalog',
                3 => 'Search',
                4 => 'Catalog, Search'
            ],
            // Tax Class - IDs are user-defined and vary between installations, so don't hardcode
            'Magento\Tax\Model\TaxClass\Source\Product' => null,
            // Boolean (Yes/No)
            'Magento\Eav\Model\Entity\Attribute\Source\Boolean' => [
                0 => 'No',
                1 => 'Yes'
            ],
            // Stock Status (for quantity_and_stock_status)
            'Magento\CatalogInventory\Model\Source\Stock' => [
                0 => 'Out of Stock',
                1 => 'In Stock'
            ],
            // Country of Manufacture
            'Magento\Catalog\Model\Product\Attribute\Source\Countryofmanufacture' => null, // Too many options, let it fall back
        ];
        
        return $knownSourceModels[$sourceModel] ?? null;
    }

    /**
     * Normalize boolean values to consistent format ("1" for true, null for false)
     *
     * @param mixed $value
     * @return string|null
     */
    protected function normalizeBooleanValue($value)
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
        
        // Default to null for any unrecognized or malformed value
        return null;
    }
}
