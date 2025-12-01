<?php
/**
 * Config for Category Filter Value selection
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

/**
 * Class CategoryFilterValue
 * Provides filter value options for attribute comparison
 * @package Coveo\CoveoConnector\Model\Config\Source
 */
class CategoryFilterValue implements OptionSourceInterface
{
    /**
     * Get Option as array
     *
     * @return array
     */
    public function toOptionArray()
    {
        return [
            [
                'value' => '1',
                'label' => __('attribute = Yes (enabled/true)')
            ],
            [
                'value' => '0',
                'label' => __('attribute = No (disabled/false)')
            ]
        ];
    }
}
