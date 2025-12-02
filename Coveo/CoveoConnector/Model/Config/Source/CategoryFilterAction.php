<?php
/**
 * Config for Category Filter Action selection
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
 * Class CategoryFilterAction
 * Provides the action type: Include or Exclude
 * @package Coveo\CoveoConnector\Model\Config\Source
 */
class CategoryFilterAction implements OptionSourceInterface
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
                'value' => 'include',
                'label' => __('Include categories where')
            ],
            [
                'value' => 'exclude',
                'label' => __('Exclude categories where')
            ]
        ];
    }
}
