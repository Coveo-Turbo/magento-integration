<?php
/**
 * Coveo Connector Store Configuration Helper.
 *
 * @category: Magento
 * @package: Coveo/CoveoConnector
 * @copyright: Copyright © 2022 Magento, Inc. All rights reserved.
 * See COPYING.txt for license details.
 * @author: Perficient and Coveo
 * @keywords: Module Coveo_CoveoConnector
 */

namespace Coveo\CoveoConnector\Helper\Config;

use Magento\Framework\App\Config\ScopeConfigInterface;
use Magento\Store\Model\StoreManagerInterface;

/**
 * Class StoreHelper
 * Handles store-specific configuration for Coveo connector
 * @package Coveo\CoveoConnector\Helper\Config
 */
class StoreHelper
{
    const XML_PATH_PRIMARY_STORE_VIEW = 'coveoconnector/general/primary_store_view';
    const XML_PATH_SYNC_ENABLED_ONLY = 'coveoconnector/data_index_tab/sync_enabled_only';
    const XML_PATH_USE_PRODUCT_VARIANTS = 'coveoconnector/data_index_tab/use_product_variants';

    /**
     * @var ScopeConfigInterface
     */
    protected $scopeConfig;

    /**
     * @var StoreManagerInterface
     */
    protected $storeManager;

    /**
     * @param ScopeConfigInterface $scopeConfig
     * @param StoreManagerInterface $storeManager
     */
    public function __construct(
        ScopeConfigInterface $scopeConfig,
        StoreManagerInterface $storeManager
    ) {
        $this->scopeConfig = $scopeConfig;
        $this->storeManager = $storeManager;
    }

    /**
     * Get Primary Store Id
     * @return int|null
     */
    public function getPrimaryStoreId()
    {
        $storeId = $this->scopeConfig->getValue(
            self::XML_PATH_PRIMARY_STORE_VIEW,
            ScopeConfigInterface::SCOPE_TYPE_DEFAULT
        );
        
        // If not configured, return first non-admin store
        if (empty($storeId)) {
            foreach ($this->storeManager->getStores() as $store) {
                return $store->getId();
            }
        }
        
        return $storeId ? (int)$storeId : null;
    }

    /**
     * Check if only enabled products should be synced
     *
     * @return bool
     */
    public function getSyncEnabledOnly()
    {
        return (bool)$this->scopeConfig->getValue(
            self::XML_PATH_SYNC_ENABLED_ONLY,
            ScopeConfigInterface::SCOPE_TYPE_DEFAULT
        );
    }

    /**
     * Check if product variants should be used
     * When false, variants (child products) are treated as individual products
     * When true, variants are grouped under their parent product
     *
     * @return bool
     */
    public function getUseProductVariants()
    {
        return (bool)$this->scopeConfig->getValue(
            self::XML_PATH_USE_PRODUCT_VARIANTS,
            ScopeConfigInterface::SCOPE_TYPE_DEFAULT
        );
    }
}
