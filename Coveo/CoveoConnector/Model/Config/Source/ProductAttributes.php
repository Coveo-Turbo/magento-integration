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
     * Constructor
     *
     * @param CollectionFactory $attributeFactory
     */
    public function __construct(
        CollectionFactory $attributeFactory
    )
    {
        $this->_attributeFactory = $attributeFactory;
    }

    /**
     * Get Option as array
     *
     * @return array
     */
    public function toOptionArray()
    {
        $attribute_data = [];
        $attributeInfo = $this->_attributeFactory->create();
        foreach ($attributeInfo as $items) {
            $attribute_data[] = $items->getData();
        }

        $attributeOptions = [];
        $i = 0;
        foreach ($attribute_data as $attribute) {
            $attributeCode = $attribute['attribute_code'];
            $coveoFieldName = $this->getCoveoFieldName($attributeCode);
            
            // Use frontend_label if available, otherwise use attribute_code
            $label = !empty($attribute['frontend_label']) ? $attribute['frontend_label'] : ucwords(str_replace('_', ' ', $attributeCode));
            
            // Format: "Attribute Label (coveo_field_name)"
            if ($coveoFieldName) {
                $label .= ' (' . $coveoFieldName . ')';
            }
            
            $attributeOptions[$i]['label'] = $label;
            $attributeOptions[$i]['value'] = $attributeCode;
            $i++;
        }
        return $attributeOptions;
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
        
        // All other attributes get the cat_ prefix
        return 'cat_' . $attributeCode;
    }
}
