<?php
/**
 * Store Views Source Model for Configuration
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
use Magento\Store\Model\StoreManagerInterface;

/**
 * Class StoreViews
 * Provides store view options for admin configuration
 * @package Coveo\CoveoConnector\Model\Config\Source
 */
class StoreViews implements OptionSourceInterface
{
    /**
     * @var StoreManagerInterface
     */
    protected $storeManager;

    /**
     * Constructor
     *
     * @param StoreManagerInterface $storeManager
     */
    public function __construct(
        StoreManagerInterface $storeManager
    ) {
        $this->storeManager = $storeManager;
    }

    /**
     * Get store views as option array
     *
     * @return array
     */
    public function toOptionArray()
    {
        $options = [];
        
        foreach ($this->storeManager->getWebsites() as $website) {
            foreach ($website->getGroups() as $group) {
                foreach ($group->getStores() as $store) {
                    $options[] = [
                        'label' => $website->getName() . ' / ' . $group->getName() . ' / ' . $store->getName(),
                        'value' => $store->getId()
                    ];
                }
            }
        }
        
        return $options;
    }
}
