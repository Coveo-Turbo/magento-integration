<?php
/**
 * Config for Product Attribute
 *
 * @category: Magento
 * @package: Coveo/CoveoConnector
 * @copyright: Copyright © 2022 Magento, Inc. All rights reserved.
 * See COPYING.txt for license details.
 * @license: Magento Enterprise Edition (MEE) license
 * @author: Perficient and Coveo
 * @keywords: Module Coveo_CoveoConnector
 */

namespace Coveo\CoveoConnector\Model\Config\Source;

use Magento\Framework\App\Config\ScopeConfigInterface;
use Magento\Framework\Data\OptionSourceInterface;
use Magento\Catalog\Model\ResourceModel\Product\Attribute\CollectionFactory;

/**
 * Class ProductAttributes
 * @package Coveo\CoveoConnector\Model\Config\Source
 */
class ProductAttributes implements OptionSourceInterface
{
    /**
     * @var CollectionFactory
     */
    protected $_attributeFactory;

    /**
     * @var ScopeConfigInterface
     */
    protected $scopeConfig;

    /**
     * Commonly used attributes for Coveo sync - shown first for convenience
     * @var array
     */
    protected $recommendedAttributes = [
        'name',
        'sku',
        'description',
        'short_description',
        'price',
        'special_price',
        'image',
        'thumbnail',
        'small_image',
        'category_ids',
        'url_key',
        'status',
        'visibility',
        'meta_title',
        'meta_description',
        'manufacturer',
        'brand',
        'color',
        'size'
    ];

    /**
     * Constructor
     *
     * @param CollectionFactory $attributeFactory
     */
    public function __construct(
        CollectionFactory $attributeFactory,
        ScopeConfigInterface $scopeConfig
    )
    {
        $this->_attributeFactory = $attributeFactory;
        $this->scopeConfig = $scopeConfig;
    }

    /**
     * Get Option as array - grouped with recommended attributes first
     *
     * @return array
     */
    public function toOptionArray()
    {
        $attribute_data = [];
        $attributeInfo = $this->_attributeFactory->create();
        foreach ($attributeInfo as $items) {
            $attribute_data[$items->getAttributeCode()] = $items->getData();
        }

        $attributeOptions = [];
        
        // Add section header for recommended attributes
        $attributeOptions[] = [
            'label' => '── Recommended Attributes ──',
            'value' => ''
        ];
        
        // Add recommended attributes first (only if they exist)
        foreach ($this->recommendedAttributes as $attrCode) {
            if (isset($attribute_data[$attrCode])) {
                $attribute = $attribute_data[$attrCode];
                $attributeOptions[] = $this->formatAttributeOption($attribute);
            }
        }
        
        // Add section header for other attributes
        $attributeOptions[] = [
            'label' => '── Other Attributes ──',
            'value' => ''
        ];
        
        // Add remaining attributes alphabetically
        $otherAttributes = [];
        foreach ($attribute_data as $attributeCode => $attribute) {
            // Skip if already in recommended list
            if (in_array($attributeCode, $this->recommendedAttributes)) {
                continue;
            }
            $otherAttributes[] = $this->formatAttributeOption($attribute);
        }
        
        // Sort other attributes by label
        usort($otherAttributes, function($a, $b) {
            return strcmp($a['label'], $b['label']);
        });
        
        $attributeOptions = array_merge($attributeOptions, $otherAttributes);
        
        return $attributeOptions;
    }
    
    /**
     * Format a single attribute as an option array item
     *
     * @param array $attribute
     * @return array
     */
    protected function formatAttributeOption($attribute)
    {
        $attributeCode = $attribute['attribute_code'];
        $coveoFieldName = $this->getCoveoFieldName($attributeCode);
        
        // Use frontend_label if available, otherwise use attribute_code
        $label = !empty($attribute['frontend_label']) 
            ? $attribute['frontend_label'] 
            : ucwords(str_replace('_', ' ', $attributeCode));
        
        // Format: "Attribute Label (coveo_field_name)"
        if ($coveoFieldName) {
            $label .= ' (' . $coveoFieldName . ')';
        }
        
        return [
            'label' => $label,
            'value' => $attributeCode
        ];
    }
    
    /**
     * Get Coveo field name for Magento attribute
     *
     * @param string $attributeCode
     * @return string
     */
    protected function getCoveoFieldName($attributeCode)
    {
        // Map standard Magento attributes to Coveo e-commerce fields
        $standardFieldMap = [
            'name' => 'ec_name',
            'sku' => 'ec_skus',
            'description' => 'ec_description',
            'short_description' => 'ec_shortdesc',
            'price' => 'ec_price',
            'category_ids' => 'ec_category',
            'image' => 'ec_images',
            'thumbnail' => 'ec_thumbnails',
        ];
        
        // Check if it's a standard e-commerce field
        if (isset($standardFieldMap[$attributeCode])) {
            return $standardFieldMap[$attributeCode];
        }
        
        // All other attributes get the field prefix from the General settings (ec_ by default)
        $prefix = strtolower(trim((string)$this->scopeConfig->getValue(
            'coveoconnector/general/field_prefix',
            ScopeConfigInterface::SCOPE_TYPE_DEFAULT
        )));
        if (!preg_match('/^[a-z][a-z0-9_]*_$/', $prefix)) {
            $prefix = 'ec_';
        }
        return $prefix . $attributeCode;
    }
}
