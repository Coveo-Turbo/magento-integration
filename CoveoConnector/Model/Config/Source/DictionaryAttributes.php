<?php
/**
 * Dictionary Attributes Source Model for Configuration
 *
 * @category: Magento
 * @package: Coveo/CoveoConnector
 * @copyright: Copyright © 2022 Magento, Inc. All rights reserved.
 * See COPYING.txt for license details.
 * @author: Perficient and Coveo
 * @keywords: Module Coveo_CoveoConnector
 */

namespace Coveo\CoveoConnector\Model\Config\Source;

use Magento\Framework\App\Config\ScopeConfigInterface;
use Magento\Framework\Data\OptionSourceInterface;
use Magento\Catalog\Model\ResourceModel\Product\Attribute\CollectionFactory;
use Magento\Eav\Model\Entity\Attribute\AbstractAttribute;

/**
 * Class DictionaryAttributes
 * Provides attribute options suitable for Coveo dictionary fields
 * Dictionary fields can be used for any attributes that vary by store
 * @package Coveo\CoveoConnector\Model\Config\Source
 */
class DictionaryAttributes implements OptionSourceInterface
{
    /**
     * @var CollectionFactory
     */
    protected $attributeFactory;

    /**
     * @var ScopeConfigInterface
     */
    protected $scopeConfig;

    /**
     * Attributes commonly used as dictionary fields (store-scoped values)
     * @var array
     */
    protected $recommendedAttributes = [
        'price',
        'special_price',
        'cost',
        'msrp',
        'tier_price',
        'minimal_price',
        'final_price'
    ];

    /**
     * Constructor
     *
     * @param CollectionFactory $attributeFactory
     */
    public function __construct(
        CollectionFactory $attributeFactory,
        ScopeConfigInterface $scopeConfig
    ) {
        $this->attributeFactory = $attributeFactory;
        $this->scopeConfig = $scopeConfig;
    }

    /**
     * Field prefix from the General settings (for example ec_).
     *
     * @return string
     */
    protected function getFieldPrefix()
    {
        $value = strtolower(trim((string)$this->scopeConfig->getValue(
            'coveoconnector/general/field_prefix',
            ScopeConfigInterface::SCOPE_TYPE_DEFAULT
        )));
        return preg_match('/^[a-z][a-z0-9_]*_$/', $value) ? $value : 'ec_';
    }

    /**
     * Get attributes suitable for dictionary fields as option array
     *
     * @return array
     */
    public function toOptionArray()
    {
        $attributeOptions = [];
        
        // Load all product attributes to validate against
        $attributeCollection = $this->attributeFactory->create();
        $existingAttributes = [];
        foreach ($attributeCollection as $attribute) {
            $existingAttributes[$attribute->getAttributeCode()] = $attribute;
        }
        
        // Add recommended price attributes first (only if they exist)
        $attributeOptions[] = [
            'label' => '-- Recommended Price Attributes (Website Scope) --',
            'value' => ''
        ];
        
        foreach ($this->recommendedAttributes as $attrCode) {
            // Only add if attribute actually exists in the system
            if (isset($existingAttributes[$attrCode])) {
                $attribute = $existingAttributes[$attrCode];
                $label = $attribute->getFrontendLabel() ?: ucwords(str_replace('_', ' ', $attrCode));
                $attributeOptions[] = [
                    'label' => $label . ' (' . $this->getFieldPrefix() . $attrCode . ')',
                    'value' => $this->getFieldPrefix() . $attrCode
                ];
            }
        }
        
        // Separate store-scoped and website-scoped attributes
        $storeScoped = [];
        $websiteScoped = [];
        
        // Get all product attributes that are not global
        foreach ($existingAttributes as $attributeCode => $attribute) {
            $isGlobal = $attribute->getIsGlobal();
            
            // Only include attributes that are store-scoped or website-scoped (not global)
            if ($isGlobal == 1) {
                continue;
            }
            
            // Skip if already in recommended list
            if (in_array($attributeCode, $this->recommendedAttributes)) {
                continue;
            }
            
            // Skip system attributes that don't make sense as dictionary fields
            if (in_array($attributeCode, ['entity_id', 'attribute_set_id', 'type_id', 'created_at', 'updated_at'])) {
                continue;
            }
            
            $label = $attribute->getFrontendLabel() ?: ucwords(str_replace('_', ' ', $attributeCode));
            
            $option = [
                'label' => $label . ' (' . $this->getFieldPrefix() . $attributeCode . ')',
                'value' => $this->getFieldPrefix() . $attributeCode
            ];
            
            if ($isGlobal == 0) {
                $storeScoped[] = $option;
            } else {
                $websiteScoped[] = $option;
            }
        }
        
        // Add store-scoped attributes section
        if (!empty($storeScoped)) {
            $attributeOptions[] = [
                'label' => '-- Store View Scoped (varies per store) --',
                'value' => ''
            ];
            $attributeOptions = array_merge($attributeOptions, $storeScoped);
        }
        
        // Add website-scoped attributes section
        if (!empty($websiteScoped)) {
            $attributeOptions[] = [
                'label' => '-- Website Scoped (varies per website) --',
                'value' => ''
            ];
            $attributeOptions = array_merge($attributeOptions, $websiteScoped);
        }
        
        return $attributeOptions;
    }
}
