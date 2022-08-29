<?php
/**
 * Config for Product Attribute
 *
 * @category: Magento
 * @package: Coveo/CoveoConnector
 * @copyright: Copyright © 2022 Magento, Inc. All rights reserved.
 * See COPYING.txt for license details.
 * @license: Magento Enterprise Edition (MEE) license
 * @author: Perficient Developer <prajapati.anantkumar@perficient.com>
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
            $attributeOptions[$i]['label'] = $attribute['frontend_label'];
            $attributeOptions[$i]['value'] = $attribute['attribute_code'];
            $i++;
        }
        return $attributeOptions;
    }
}
