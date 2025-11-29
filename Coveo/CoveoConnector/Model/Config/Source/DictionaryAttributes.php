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

use Magento\Framework\Data\OptionSourceInterface;
use Magento\Catalog\Model\ResourceModel\Product\Attribute\CollectionFactory;
use Magento\Eav\Model\Entity\Attribute\AbstractAttribute;

/**
 * Class DictionaryAttributes
 * Provides attribute options suitable for Coveo dictionary fields
 * Dictionary fields are best for numeric attributes (prices) that vary by store
 * @package Coveo\CoveoConnector\Model\Config\Source
 */
class DictionaryAttributes implements OptionSourceInterface
{
    /**
     * @var CollectionFactory
     */
    protected $attributeFactory;

    /**
     * Attributes commonly used as dictionary fields (store-scoped numeric values)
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
        CollectionFactory $attributeFactory
    ) {
        $this->attributeFactory = $attributeFactory;
    }

    /**
     * Get attributes suitable for dictionary fields as option array
     *
     * @return array
     */
    public function toOptionArray()
    {
        $attributeOptions = [];
        
        // Add recommended price attributes first
        $attributeOptions[] = [
            'label' => '-- Recommended Price Attributes --',
            'value' => ''
        ];
        
        foreach ($this->recommendedAttributes as $attrCode) {
            $attributeOptions[] = [
                'label' => ucwords(str_replace('_', ' ', $attrCode)) . ' (' . $attrCode . ')',
                'value' => $attrCode
            ];
        }
        
        // Add separator
        $attributeOptions[] = [
            'label' => '-- Other Numeric Attributes --',
            'value' => ''
        ];
        
        // Get all product attributes that are numeric/decimal type
        $attributeCollection = $this->attributeFactory->create();
        $attributeCollection->addFieldToFilter('backend_type', ['in' => ['decimal', 'int']]);
        $attributeCollection->addFieldToFilter('is_global', ['neq' => 1]); // Store-scoped attributes only
        
        foreach ($attributeCollection as $attribute) {
            $attributeCode = $attribute->getAttributeCode();
            
            // Skip if already in recommended list
            if (in_array($attributeCode, $this->recommendedAttributes)) {
                continue;
            }
            
            // Skip system attributes that don't make sense as dictionary fields
            if (in_array($attributeCode, ['entity_id', 'attribute_set_id', 'type_id', 'created_at', 'updated_at'])) {
                continue;
            }
            
            $label = $attribute->getFrontendLabel() ?: ucwords(str_replace('_', ' ', $attributeCode));
            
            $attributeOptions[] = [
                'label' => $label . ' (' . $attributeCode . ')',
                'value' => $attributeCode
            ];
        }
        
        return $attributeOptions;
    }
}
