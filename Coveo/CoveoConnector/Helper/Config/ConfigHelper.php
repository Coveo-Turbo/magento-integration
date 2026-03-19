<?php
/**
 * Coveo Connector Configuration Helper.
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
use Magento\Framework\Encryption\EncryptorInterface;
use Magento\Store\Model\ScopeInterface;
use Magento\Store\Model\StoreManagerInterface;

/**
 * Class ConfigHelper
 * Handles Coveo connector configuration settings
 * @package Coveo\CoveoConnector\Helper\Config
 */
class ConfigHelper
{
    const XML_PATH_ENABLE = 'coveoconnector/general/enable';
    const XML_PATH_PLATFORM_URL = 'coveoconnector/general/platform_url';
    const XML_PATH_CATEGORY_API_KEY = 'coveoconnector/general/push_api_url';
    const XML_PATH_API_KEY = 'coveoconnector/general/api_key';
    const XML_PATH_ORGANIZATION_ID = 'coveoconnector/general/organization_id';
    const XML_PATH_SOURCE_ID = 'coveoconnector/general/source_id';
    const XML_PATH_PRODUCT_ATTRIBUTE_CODE = 'coveoconnector/field_configuration_tab/fields_to_map';
    const XML_PATH_EC_SKUS_ATTRIBUTE = 'coveoconnector/field_configuration_tab/ec_skus_attribute';
    const XML_PATH_PERMANENTID_ATTRIBUTE = 'coveoconnector/field_configuration_tab/permanentid_attribute';
    const XML_PATH_DEBUG_MODE = 'coveoconnector/debug_tab/debug_mode';
    const XML_PATH_DATA_INDEX = 'coveoconnector/data_index_tab/enable_product_data_index';
    const XML_PATH_FULL_SYNC_BATCH = 'coveoconnector/data_index_tab/full_sync_batch';
    const XML_PATH_DELTA_SYNC_BATCH = 'coveoconnector/data_index_tab/delta_sync_batch';
    const XML_PATH_ENABLE_EMAIL_DELTA = 'coveoconnector/debug_tab/enable_email_delta';
    const XML_PATH_EMAIL_TEMPLATE = 'coveoconnector/debug_tab/email_template';
    const XML_PATH_EMAIL_SENDER_NAME = 'coveoconnector/debug_tab/sender_name';
    const XML_PATH_EMAIL_SENDER_EMAIL = 'coveoconnector/debug_tab/sender_email';
    const XML_PATH_EMAIL_RECEIVER_EMAIL = 'coveoconnector/debug_tab/receiver_email';
    const XML_PATH_TEST_PRODUCT_LIMIT = 'coveoconnector/debug_tab/test_product_limit';
    const XML_PATH_PRIMARY_STORE_VIEW = 'coveoconnector/store_sync_tab/primary_store_view';
    const XML_PATH_USE_PRODUCT_VARIANTS = 'coveoconnector/general/use_product_variants';
    const XML_PATH_USE_ITEM_GROUP_ID = 'coveoconnector/general/use_item_group_id';
    const XML_PATH_EC_CATEGORY_TRIM_START = 'coveoconnector/category_filter_tab/ec_category_trim_start';
    const XML_PATH_EC_CATEGORY_TRIM_END = 'coveoconnector/category_filter_tab/ec_category_trim_end';

    /**
     * @var ScopeConfigInterface
     */
    protected $scopeConfig;

    /**
     * @var EncryptorInterface
     */
    protected $encryptor;

    /**
     * @var StoreManagerInterface
     */
    protected $storeManager;

    /**
     * @param ScopeConfigInterface $scopeConfig
     * @param EncryptorInterface $encryptor
     * @param StoreManagerInterface $storeManager
     */
    public function __construct(
        ScopeConfigInterface $scopeConfig,
        EncryptorInterface $encryptor,
        StoreManagerInterface $storeManager
    ) {
        $this->scopeConfig = $scopeConfig;
        $this->encryptor = $encryptor;
        $this->storeManager = $storeManager;
    }

    /**
     * Check if module is active.
     * @return bool
     **/
    public function isActive()
    {
        return $this->scopeConfig->getValue(
            self::XML_PATH_ENABLE,
            ScopeInterface::SCOPE_STORE
        );
    }

    /**
     * Get platform url.
     *
     * @param int|null $storeId
     * @return string
     */
    public function getPlatformUrl($storeId = null)
    {
        return $this->scopeConfig->getValue(
            self::XML_PATH_PLATFORM_URL,
            ScopeInterface::SCOPE_STORE,
            $storeId
        );
    }

    /**
     * Get Category api url.
     *
     * @param int|null $storeId
     * @return string
     */
    public function getCategoryApiUrl($storeId = null)
    {
        return $this->scopeConfig->getValue(
            self::XML_PATH_CATEGORY_API_KEY,
            ScopeInterface::SCOPE_STORE,
            $storeId
        );
    }

    /**
     * Get organization id.
     *
     * @param int|null $storeId
     * @return string
     */
    public function getOrganizationId($storeId = null)
    {
        return $this->scopeConfig->getValue(
            self::XML_PATH_ORGANIZATION_ID,
            ScopeInterface::SCOPE_STORE,
            $storeId
        );
    }

    /**
     * Get Source id.
     *
     * @param int|null $storeId
     * @return string
     */
    public function getSourceId()
    {
        return $this->scopeConfig->getValue(
            self::XML_PATH_SOURCE_ID
        );
    }

    /**
     * Get api key.
     *
     * @param int|null $storeId
     * @return string
     */
    public function getApiKey()
    {
        $apiKey = $this->scopeConfig->getValue(
            self::XML_PATH_API_KEY
        );
        return $this->encryptor->decrypt($apiKey);
    }

    /**
     * Get api key.
     *
     * @param int|null $storeId
     * @return string
     */
    public function getProductAttributes($storeId = null)
    {
        return $this->scopeConfig->getValue(
            self::XML_PATH_PRODUCT_ATTRIBUTE_CODE,
            ScopeInterface::SCOPE_STORE,
            $storeId
        );
    }

    /**
     * Source Magento attribute code for ec_skus payload field.
     *
     * @param int|null $storeId
     * @return string
     */
    public function getEcSkusAttribute($storeId = null): string
    {
        $value = (string)$this->scopeConfig->getValue(
            self::XML_PATH_EC_SKUS_ATTRIBUTE,
            ScopeInterface::SCOPE_STORE,
            $storeId
        );

        return trim($value) !== '' ? trim($value) : 'sku';
    }

    /**
     * Source Magento attribute code for permanentid payload field.
     *
     * @param int|null $storeId
     * @return string
     */
    public function getPermanentIdAttribute($storeId = null): string
    {
        $value = (string)$this->scopeConfig->getValue(
            self::XML_PATH_PERMANENTID_ATTRIBUTE,
            ScopeInterface::SCOPE_STORE,
            $storeId
        );

        return trim($value) !== '' ? trim($value) : 'sku';
    }

    /**
     * Data Index.
     *
     * @param int|null $storeId
     * @return bool
     */
    public function getDataIndex($storeId = null)
    {
        return $this->scopeConfig->getValue(
            self::XML_PATH_DATA_INDEX,
            ScopeInterface::SCOPE_STORE,
            $storeId
        );
    }

    /**
     * Full Sync Batch Size.
     *
     * @param int|null $storeId
     * @return int
     */
    public function getFullSyncBatch($storeId = null): int
    {
        $value = $this->scopeConfig->getValue(
            self::XML_PATH_FULL_SYNC_BATCH,
            ScopeInterface::SCOPE_STORE,
            $storeId
        );
        return ($value !== null && $value > 0) ? (int)$value : 500;
    }

    /**
     * Delta Sync Batch Size.
     *
     * @param int|null $storeId
     * @return int
     */
    public function getDeltaSyncBatch($storeId = null): int
    {
        $value = $this->scopeConfig->getValue(
            self::XML_PATH_DELTA_SYNC_BATCH,
            ScopeInterface::SCOPE_STORE,
            $storeId
        );
        return ($value !== null && $value > 0) ? (int)$value : 500;
    }

    /**
     * Enable email on delta sync
     *
     * @param int|null $storeId
     * @return bool
     */
    public function getEnableEmailDelta($storeId = null)
    {
        return $this->scopeConfig->getValue(
            self::XML_PATH_ENABLE_EMAIL_DELTA,
            ScopeInterface::SCOPE_STORE,
            $storeId
        );
    }

    /**
     * Email Template Id
     *
     * @param int|null $storeId
     * @return string
     */
    public function getEmailTemplateId($storeId = null)
    {
        return $this->scopeConfig->getValue(
            self::XML_PATH_EMAIL_TEMPLATE,
            ScopeInterface::SCOPE_STORE,
            $storeId
        );
    }

    /**
     * Email Sender Name
     *
     * @param int|null $storeId
     * @return string
     */
    public function getEmailSenderName($storeId = null)
    {
        return $this->scopeConfig->getValue(
            self::XML_PATH_EMAIL_SENDER_NAME,
            ScopeInterface::SCOPE_STORE,
            $storeId
        );
    }

    /**
     * Sender Email Address
     * @return string
     */
    public function getSenderEmailAddress($storeId = null)
    {
        return $this->scopeConfig->getValue(
            self::XML_PATH_EMAIL_SENDER_EMAIL,
            ScopeInterface::SCOPE_STORE,
            $storeId
        );
    }

    /**
     * Receiver Email Address
     *
     * @param int|null $storeId
     * @return string
     */
    public function getReceiverEmailAddress($storeId = null)
    {
        return $this->scopeConfig->getValue(
            self::XML_PATH_EMAIL_RECEIVER_EMAIL,
            ScopeInterface::SCOPE_STORE,
            $storeId
        );
    }

    /**
     * Set Debug mode for log
     * @return bool
     */
    public function getDebugMode()
    {
        return $this->scopeConfig->getValue(
            self::XML_PATH_DEBUG_MODE,
            ScopeInterface::SCOPE_STORE
        );
    }

    /**
     * Get test product limit for debugging
     * Returns 0 or null if no limit is set (sync all products)
     *
     * @return int|null
     */
    public function getTestProductLimit()
    {
        $limit = $this->scopeConfig->getValue(
            self::XML_PATH_TEST_PRODUCT_LIMIT,
            ScopeConfigInterface::SCOPE_TYPE_DEFAULT
        );
        
        return (!empty($limit) && is_numeric($limit) && (int)$limit > 0) ? (int)$limit : null;
    }

    /**
     * Get Primary Store View ID for sync
     * This is the store from which products will be synced
     *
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

    /**
     * Check if ec_item_group_id support should be applied.
     *
     * @return bool
     */
    public function getUseItemGroupId()
    {
        return (bool)$this->scopeConfig->getValue(
            self::XML_PATH_USE_ITEM_GROUP_ID,
            ScopeConfigInterface::SCOPE_TYPE_DEFAULT
        );
    }

    /**
     * Number of category nodes to trim from the start of each ec_category path.
     *
     * @return int
     */
    public function getEcCategoryTrimStart(): int
    {
        $value = $this->scopeConfig->getValue(
            self::XML_PATH_EC_CATEGORY_TRIM_START,
            ScopeConfigInterface::SCOPE_TYPE_DEFAULT
        );

        return (is_numeric($value) && (int)$value > 0) ? (int)$value : 0;
    }

    /**
     * Number of category nodes to trim from the end of each ec_category path.
     *
     * @return int
     */
    public function getEcCategoryTrimEnd(): int
    {
        $value = $this->scopeConfig->getValue(
            self::XML_PATH_EC_CATEGORY_TRIM_END,
            ScopeConfigInterface::SCOPE_TYPE_DEFAULT
        );

        return (is_numeric($value) && (int)$value > 0) ? (int)$value : 0;
    }
}
