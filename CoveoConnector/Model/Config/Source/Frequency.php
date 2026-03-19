<?php
/**
 * Coveo Connector Cron Frequency config
 *
 * @category: Magento
 * @package: Coveo/CoveoConnector
 * @copyright: Copyright © 2022 Magento, Inc. All rights reserved.
 * See COPYING.txt for license details.
 * @author: Perficient and Coveo
 * @keywords: Module Coveo_CoveoConnector
 */

namespace Coveo\CoveoConnector\Model\Config\Source;

class Frequency extends \Magento\Cron\Model\Config\Source\Frequency
{
    /**
     * @return array
     */
    public function toOptionArray()
    {
        $options = parent::toOptionArray();
        
        // Add empty "Never" option at the beginning to allow disabling cron
        array_unshift($options, [
            'label' => __('Never (Disabled)'),
            'value' => ''
        ]);
        
        return $options;
    }
}
