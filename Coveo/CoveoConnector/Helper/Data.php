<?php
/**
 * Coveo Connector Helper.
 *
 * @category: Magento
 * @package: Coveo/CoveoConnector
 * @copyright: Copyright © 2022 Magento, Inc. All rights reserved.
 * See COPYING.txt for license details.
 * @author: Perficient and Coveo
 * @keywords: Module Coveo_CoveoConnector
 */

namespace Coveo\CoveoConnector\Helper;

use Magento\Framework\App\Helper\AbstractHelper;
use Magento\Framework\App\Helper\Context;
use Magento\Framework\Stdlib\DateTime\DateTime;
use Magento\Framework\App\Config\ScopeConfigInterface;
use Magento\Framework\Encryption\EncryptorInterface;
use Magento\Catalog\Model\ResourceModel\Product\CollectionFactory;
use Magento\Catalog\Model\ResourceModel\Category\CollectionFactory as CategoryCollectionFactory;
use Magento\Catalog\Model\CategoryRepository;
use Magento\CatalogInventory\Api\StockRegistryInterface;
use Magento\Store\Model\StoreManagerInterface;
use Magento\Store\Model\ScopeInterface;
use Magento\Store\Model\App\Emulation;
use Magento\Catalog\Helper\Image;
use Magento\Framework\App\ResourceConnection;
use Magento\Framework\UrlInterface;
use Magento\Framework\UrlFactory;
use Magento\ConfigurableProduct\Model\ResourceModel\Product\Type\Configurable;
use Magento\Bundle\Model\Product\Type as TypeBundle;
use Magento\GroupedProduct\Model\Product\Type\Grouped;
use Magento\GroupedProduct\Model\ResourceModel\Product\Link;
use Magento\Framework\Pricing\Helper\Data as PriceHelper;
use Magento\Framework\Mail\Template\TransportBuilder;
use Magento\Framework\Translate\Inline\StateInterface;
use Magento\Catalog\Api\ProductRepositoryInterface;
use Magento\Catalog\Model\Product\Attribute\Source\Status;
use Coveo\CoveoConnector\Logger\Logger as CoveoLogger;
use Coveo\CoveoConnector\Helper\Config\ConfigHelper;
use Coveo\CoveoConnector\Helper\Config\StoreHelper;
use Coveo\CoveoConnector\Helper\Category\CategoryFilterHelper;
use Coveo\CoveoConnector\Helper\Category\CategoryCacheHelper;
use Coveo\CoveoConnector\Helper\Dictionary\DictionaryHelper;
use Coveo\CoveoConnector\Helper\Stock\StockHelper;
use Coveo\CoveoConnector\Helper\Attribute\AttributeCacheHelper;
use Coveo\CoveoConnector\Helper\Product\ParentProductHelper;
use Coveo\CoveoConnector\Helper\Product\ProductUrlHelper;
use Coveo\CoveoConnector\Helper\Product\ProductCollectionHelper;

/**
 * class Data
 * @package Coveo\CoveoConnector\Helper
 */
class Data extends AbstractHelper
{
    const XML_PATH_ENABLE = 'coveoconnector/general/enable';
    const XML_PATH_PLATFORM_URL = 'coveoconnector/general/platform_url';
    const XML_PATH_CATEGORY_API_KEY = 'coveoconnector/general/push_api_url';
    const XML_PATH_API_KEY = 'coveoconnector/general/api_key';
    const XML_PATH_ORGANIZATION_ID = 'coveoconnector/general/organization_id';
    const XML_PATH_SOURCE_ID = 'coveoconnector/general/source_id';
    const XML_PATH_PRODUCT_ATTRIBUTE_CODE = 'coveoconnector/field_configuration_tab/fields_to_map';
    const XML_PATH_DEBUG_MODE = 'coveoconnector/debug_tab/debug_mode';
    const XML_PATH_DATA_INDEX = 'coveoconnector/data_index_tab/enable_product_data_index';
    const XML_PATH_FULL_SYNC_STORE_LEVEL_BATCH = 'coveoconnector/data_index_tab/full_sync_store_level_batch';
    const XML_PATH_FULL_SYNC_SHAREDCATALOG_LEVEL_BATCH = 'coveoconnector/data_index_tab/full_sync_sharedcatalog_level_batch';
    const XML_PATH_DELTA_SYNC_STORE_LEVEL_BATCH = 'coveoconnector/data_index_tab/delta_sync_store_level_batch';
    const XML_PATH_ENABLE_EMAIL_DELTA = 'coveoconnector/debug_tab/enable_email_delta';
    const XML_PATH_EMAIL_TEMPLATE = 'coveoconnector/debug_tab/email_template';
    const XML_PATH_EMAIL_SENDER_NAME = 'coveoconnector/debug_tab/sender_name';
    const XML_PATH_EMAIL_SENDER_EMAIL = 'coveoconnector/debug_tab/sender_email';
    const XML_PATH_EMAIL_RECEIVER_EMAIL = 'coveoconnector/debug_tab/receiver_email';
    const XML_PATH_DICTIONARY_FIELDS = 'coveoconnector/field_configuration_tab/dictionary_fields';
    const XML_PATH_PRIMARY_STORE_VIEW = 'coveoconnector/store_sync_tab/primary_store_view';
    const XML_PATH_DICTIONARY_STORES = 'coveoconnector/store_sync_tab/dictionary_stores';
    const XML_PATH_SYNC_ENABLED_ONLY = 'coveoconnector/general/sync_enabled_only';
    const XML_PATH_USE_PRODUCT_VARIANTS = 'coveoconnector/general/use_product_variants';
    const XML_PATH_CATEGORY_FILTER_ENABLED = 'coveoconnector/category_filter_tab/category_filter_enabled';
    const XML_PATH_CATEGORY_FILTER_ACTION = 'coveoconnector/category_filter_tab/category_filter_action';
    const XML_PATH_CATEGORY_FILTER_ATTRIBUTE = 'coveoconnector/category_filter_tab/category_filter_attribute';
    const XML_PATH_CATEGORY_FILTER_CONDITION = 'coveoconnector/category_filter_tab/category_filter_condition';
    const XML_PATH_TEST_PRODUCT_LIMIT = 'coveoconnector/debug_tab/test_product_limit';
    const ENTITY_ID = 'entity_id';
    const PRODUCT_SKU = 'product_sku';
    const RECORD_ID = 'record_id';
    const DOCUMENTID = 'documentId';
    const PERMANENTID = 'permanentid';
    const EC_IN_STOCK = 'ec_in_stock';
    const EC_NAME = 'ec_name';
    const EC_SKUS = 'ec_skus';
    const EC_DESCRIPTION = 'ec_description';
    const EC_SHORTDESC = 'ec_shortdesc';
    const EC_PRICE = 'ec_price';
    const EC_CATEGORY = 'ec_category';
    const EC_IMAGES = 'ec_images';
    const EC_THUMBNAILS = 'ec_thumbnails';
    const EC_PARENT_ID = 'ec_parent_id';
    const EC_VARIANT_ID = 'ec_variant_id';
    const EC_VARIANT_SKUS = 'ec_variant_skus';
    const EC_VARIANT_PRICE_MIN = 'ec_variant_price_min';
    const EC_VARIANT_PRICE_MAX = 'ec_variant_price_max';
    const STORE_ID = 'store_id';
    const OBJECTTYPE = 'objecttype';
    const TYPE_ID = 'type_id';
    const PRODUCT = 'Product';
    const VARIANT = 'Variant';
    const VISIBILITY = 'visibility';
    const NAME = 'name';
    const SKU = 'sku';
    const DESCRIPTION = 'description';
    const SHORT_DESCRIPTION = 'short_description';
    const PRICE = 'price';
    const CATEGORY_IDS = 'category_ids';
    const IMAGE = 'image';
    const PRODUCT_BASE_IMAGE = 'product_base_image';
    const THUMBNAIL = 'thumbnail';
    const PRODUCT_THUMBNAIL_IMAGE = 'product_thumbnail_image';
    const SMALL_IMAGE = 'small_image';
    const PRODUCT_SMALL_IMAGE = 'product_small_image';
    const STATUS = 'status';
    const MANUFACTURE = 'manufacture';
    const META_TITLE = 'meta_title';
    const META_KEYWORD = 'meta_keyword';
    const META_DESCRIPTION = 'meta_description';
    const CONFIGURABLE = 'configurable';
    const BUNDLE = 'bundle';
    const PENDING = 'Pending';
    const SYNC_STATUS = 'sync_status';
    const TIMESTAMP = 'timestamp';
    const JSON_STRING = 'json_string';
    const ADDORUPDATE = 'AddOrUpdate';
    const DELETE = 'delete';
    const DELETE_OPERATOR = 'delete';
    const URL_KEY = 'url_key';
    const COVEO_RECORD_TABLE = 'coveo_record_sync';
    const COVEO_RECORD_SHARED_CATALOG_TABLE = 'coveo_record_sync_sharedcatalog_';
    const SHARED_CATALOG_TABLE = 'shared_catalog';
    const SHARED_CATALOG_PRODUCT_ITEM_TABLE = 'shared_catalog_product_item';
    const CUSTOMER_GROUP_ID = 'customer_group_id';
    const UNSET_CHILD_ARRAY = 'unsetChildArray';
    const PARENT_PRODUCT_ARRAY = 'parentProductArray';
    const CHILD_PRODUCT_ARRAY = 'childProductArray';
    const COVEO_API_KEY = 'coveo_api_key';
    const COVEO_SOURCE_ID = 'coveo_source_id';
    const SHAREDCATALOGDATA = 'sharedCatalogProductData';
    const CREDENTIAL = 'credential';
    const PARENT_ID = 'parent_id';
    const ACTION = 'action';
    const COMPLETED = 'Completed';
    const CAT = 'cat_';
    const CAT_CATEGORY_LEVEL_1_NAME = 'cat_category_level_1_name';
    const CAT_CATEGORY_LEVEL_2_NAME = 'cat_category_level_2_name';
    const CAT_CATEGORY_LEVEL_3_NAME = 'cat_category_level_3_name';
    const CAT_CATEGORY_LEVEL_1_URL = 'cat_category_level_1_url';
    const CAT_CATEGORY_LEVEL_2_URL = 'cat_category_level_2_url';
    const CAT_CATEGORY_LEVEL_3_URL = 'cat_category_level_3_url';
    /**
     * Maximum category nesting depth to prevent infinite loops.
     * 10 levels is generous for most Magento catalogs (typically 3-5 levels).
     * This constant is used for pre-allocating arrays and limiting recursion.
     */
    const MAX_CATEGORY_DEPTH = 10;
    const OPERATOR = 'operator';
    const FIELD = 'field';
    const VALUE = 'value';
    const FIELD_VALUE_REPLACE = 'fieldValueReplace';
    const PARTIAL_UPDATE = 'partialUpdate';
    const CAT_SC_CUSTOM_PRICE = 'cat_sc_custom_price';
    const IS_CHANGED = 'is_changed';
    const CATALOG_PRODUCT_ENTITY = 'catalog_product_entity';
    const CATALOG_PRODUCT_WEBSITE = 'catalog_product_website';
    const STORE_WEBSITE = 'store_website';
    const PRODUCT_ID = 'product_id';
    const WEBSITE_ID = 'website_id';
    const ERROR = 'error';
    const SUCCESS = 'success';
    const STORE = 'store';
    const MESSAGE = 'message';
    const EMAIL = 'email';
    const MAX_JSON_PAYLOAD_SIZE_IN_MB = 250;

    /**
     * Category cache for bulk loading optimization
     * Structure: [categoryId => ['name' => string, 'url' => string, 'parent_ids' => array, 'category' => object]]
     * @var array
     */
    protected $categoryCache = [];

    /**
     * Flag to indicate if category cache is populated for current batch
     * @var bool
     */
    protected $categoryCacheLoaded = false;

    /**
     * Store ID for which category cache was loaded
     * @var int|null
     */
    protected $categoryCacheStoreId = null;

    /**
     * Attribute options cache for bulk loading optimization
     * Structure: [attributeCode => [optionId => optionLabel]]
     * @var array
     */
    protected $attributeOptionsCache = [];

    /**
     * Attribute metadata cache (frontend_input, usesSource)
     * Structure: [attributeCode => ['frontend_input' => string, 'uses_source' => bool, 'attribute' => object]]
     * @var array
     */
    protected $attributeMetadataCache = [];

    /**
     * Flag to indicate if attribute cache is populated
     * @var bool
     */
    protected $attributeCacheLoaded = false;

    /**
     * Stock status cache for bulk loading optimization
     * Structure: [productId => bool (is_in_stock)]
     * @var array
     */
    protected $stockStatusCache = [];

    /**
     * Flag to indicate if stock cache is populated for current batch
     * @var bool
     */
    protected $stockCacheLoaded = false;

    /**
     * @var DateTime
     */
    protected $dateTime;

    /**
     * @var ScopeConfigInterface
     */
    protected $scopeConfig;

    /**
     * @var EncryptorInterface
     */
    protected $encryptor;

    /**
     * @var CollectionFactory
     */
    protected $productCollectionFactory;

    /**
     * @var CategoryCollectionFactory
     */
    protected $categoryCollectionFactory;

    /**
     * @var CategoryRepository
     */
    protected $categoryRepository;

    /**
     * @var StockRegistryInterface|null
     */
    protected $stockRegistry;

    /**
     * @var StoreManagerInterface
     */
    protected $storeManager;

    /**
     * @var Emulation
     */
    protected $appEmulation;

    /**
     * @var Image
     */
    protected $imageHelper;

    /**
     * @var ResourceConnection
     */
    private $resourceConnection;

    /**
     * @var UrlInterface
     */
    protected $frontUrlModel;

    /**
     * @var UrlFactory
     */
    protected $urlFactory;

    /**
     * @var Configurable
     */
    protected $configurable;

    /**
     * @var TypeBundle
     */
    protected $typeBundle;

    /**
     * @var Grouped
     */
    protected $grouped;

    /**
     * @var PriceHelper
     */
    protected $priceHelper;

    /**
     * @var TransportBuilder
     */
    protected $transportBuilder;

    /**
     * @var StateInterface
     */
    protected $inlineTranslation;

    /**
     * @var CoveoLogger
     */
    protected $coveoLogger;

    /**
     * @var ProductRepositoryInterface
     */
    protected $productRepository;

    /**
     * Dictionary field values cache for bulk loading optimization
     * Structure: [productId => [attributeCode => [storeCode => value, '' => defaultValue]]]
     * @var array
     */
    protected $dictionaryCache = [];

    /**
     * Flag to indicate if dictionary cache is populated for current batch
     * @var bool
     */
    protected $dictionaryCacheLoaded = false;

    // ============================================================================
    // EXTRACTED HELPER DEPENDENCIES
    // These helpers contain extracted functionality from this class.
    // Methods in this class delegate to these helpers for actual implementation.
    // ============================================================================

    /**
     * @var ConfigHelper
     */
    protected $configHelper;

    /**
     * @var StoreHelper
     */
    protected $storeHelper;

    /**
     * @var CategoryFilterHelper
     */
    protected $categoryFilterHelper;

    /**
     * @var CategoryCacheHelper
     */
    protected $categoryCacheHelper;

    /**
     * @var DictionaryHelper
     */
    protected $dictionaryHelper;

    /**
     * @var StockHelper
     */
    protected $stockHelper;

    /**
     * @var AttributeCacheHelper
     */
    protected $attributeCacheHelper;

    /**
     * @var ParentProductHelper
     */
    protected $parentProductHelper;

    /**
     * @var ProductUrlHelper
     */
    protected $productUrlHelper;

    /**
     * @var ProductCollectionHelper
     */
    protected $productCollectionHelper;

    /**
     * @param Context $context
     * @param DateTime $dateTime
     * @param ScopeConfigInterface $scopeConfig
     * @param EncryptorInterface $encryptor
     * @param CollectionFactory $productCollectionFactory
     * @param CategoryCollectionFactory $categoryCollectionFactory
     * @param CategoryRepository $categoryRepository
     * @param StockRegistryInterface $stockRegistry
     * @param StoreManagerInterface $storeManager
     * @param Emulation $appEmulation
     * @param Image $imageHelper
     * @param ResourceConnection $resourceConnection
     * @param UrlInterface $frontUrlModel
     * @param UrlFactory $urlFactory
     * @param Configurable $configurable
     * @param TypeBundle $typeBundle
     * @param Grouped $grouped
     * @param PriceHelper $priceHelper
     * @param TransportBuilder $transportBuilder
     * @param StateInterface $inlineTranslation
     * @param CoveoLogger $coveoLogger
     * @param ProductRepositoryInterface $productRepository
     * @param ConfigHelper|null $configHelper
     * @param StoreHelper|null $storeHelper
     * @param CategoryFilterHelper|null $categoryFilterHelper
     * @param CategoryCacheHelper|null $categoryCacheHelper
     * @param DictionaryHelper|null $dictionaryHelper
     * @param StockHelper|null $stockHelper
     * @param AttributeCacheHelper|null $attributeCacheHelper
     * @param ParentProductHelper|null $parentProductHelper
     * @param ProductUrlHelper|null $productUrlHelper
     * @param ProductCollectionHelper|null $productCollectionHelper
     */
    public function __construct(
        Context $context,
        DateTime $dateTime,
        ScopeConfigInterface $scopeConfig,
        EncryptorInterface $encryptor,
        CollectionFactory $productCollectionFactory,
        CategoryCollectionFactory $categoryCollectionFactory,
        CategoryRepository $categoryRepository,
        StockRegistryInterface $stockRegistry,
        StoreManagerInterface $storeManager,
        Emulation $appEmulation,
        Image $imageHelper,
        ResourceConnection $resourceConnection,
        UrlInterface $frontUrlModel,
        UrlFactory $urlFactory,
        Configurable $configurable,
        TypeBundle $typeBundle,
        Grouped $grouped,
        PriceHelper $priceHelper,
        TransportBuilder $transportBuilder,
        StateInterface $inlineTranslation,
        CoveoLogger $coveoLogger,
        ProductRepositoryInterface $productRepository,
        ConfigHelper $configHelper = null,
        StoreHelper $storeHelper = null,
        CategoryFilterHelper $categoryFilterHelper = null,
        CategoryCacheHelper $categoryCacheHelper = null,
        DictionaryHelper $dictionaryHelper = null,
        StockHelper $stockHelper = null,
        AttributeCacheHelper $attributeCacheHelper = null,
        ParentProductHelper $parentProductHelper = null,
        ProductUrlHelper $productUrlHelper = null,
        ProductCollectionHelper $productCollectionHelper = null
    )
    {
        parent::__construct($context);
        $this->dateTime = $dateTime;
        $this->scopeConfig = $scopeConfig;
        $this->encryptor = $encryptor;
        $this->productCollectionFactory = $productCollectionFactory;
        $this->categoryCollectionFactory = $categoryCollectionFactory;
        $this->categoryRepository = $categoryRepository;
        $this->stockRegistry = $stockRegistry;
        $this->storeManager = $storeManager;
        $this->appEmulation = $appEmulation;
        $this->imageHelper = $imageHelper;
        $this->resourceConnection = $resourceConnection;
        $this->frontUrlModel = $frontUrlModel;
        $this->urlFactory = $urlFactory;
        $this->configurable = $configurable;
        $this->typeBundle = $typeBundle;
        $this->grouped = $grouped;
        $this->priceHelper = $priceHelper;
        $this->transportBuilder = $transportBuilder;
        $this->inlineTranslation = $inlineTranslation;
        $this->coveoLogger = $coveoLogger;
        $this->productRepository = $productRepository;
        
        // Assign extracted helpers (optional dependencies for backward compatibility)
        $this->configHelper = $configHelper;
        $this->storeHelper = $storeHelper;
        $this->categoryFilterHelper = $categoryFilterHelper;
        $this->categoryCacheHelper = $categoryCacheHelper;
        $this->dictionaryHelper = $dictionaryHelper;
        $this->stockHelper = $stockHelper;
        $this->attributeCacheHelper = $attributeCacheHelper;
        $this->parentProductHelper = $parentProductHelper;
        $this->productUrlHelper = $productUrlHelper;
        $this->productCollectionHelper = $productCollectionHelper;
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
    public function getPlatformUrl($storeId = null){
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
    public function getOrganizationId($storeId = null){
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
    public function getSourceId(){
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
    public function getApiKey(){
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
    public function getProductAttributes($storeId = null){
        return $this->scopeConfig->getValue(
            self::XML_PATH_PRODUCT_ATTRIBUTE_CODE,
            ScopeInterface::SCOPE_STORE,
            $storeId
        );
    }

    /**
     * Data Index.
     *
     * @param int|null $storeId
     * @return bool
     */
    public function getDataIndex($storeId = null){
        return $this->scopeConfig->getValue(
            self::XML_PATH_DATA_INDEX,
            ScopeInterface::SCOPE_STORE,
            $storeId
        );
    }

    /**
     * Full Sync Store Level Batch.
     *
     * @param int|null $storeId
     * @return int
     */
    public function getFullSyncStoreLevelBatch($storeId = null){
        return $this->scopeConfig->getValue(
            self::XML_PATH_FULL_SYNC_STORE_LEVEL_BATCH,
            ScopeInterface::SCOPE_STORE,
            $storeId
        );
    }

    /**
     * Full Sync Shared Catalog Level Batch.
     *
     * @param int|null $storeId
     * @return int
     */
    public function getFullSyncSharedCatalogLevelBatch($storeId = null){
        return $this->scopeConfig->getValue(
            self::XML_PATH_FULL_SYNC_SHAREDCATALOG_LEVEL_BATCH,
            ScopeInterface::SCOPE_STORE,
            $storeId
        );
    }

    /**
     * Delta Sync Store Level Batch.
     *
     * @param int|null $storeId
     * @return int
     */
    public function getDeltaSyncStoreLevelBatch($storeId = null){
        return $this->scopeConfig->getValue(
            self::XML_PATH_DELTA_SYNC_STORE_LEVEL_BATCH,
            ScopeInterface::SCOPE_STORE,
            $storeId
        );
    }

    /**
     * Enable email on delta sync
     *
     * @param int|null $storeId
     * @return bool
     */
    public function getEnableEmailDelta($storeId = null){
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
    public function getEmailTemplateId($storeId = null){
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
    public function getEmailSenderName($storeId = null){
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
    public function getSenderEmailAddress($storeId = null){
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
    public function getReceiverEmailAddress($storeId = null){
        return $this->scopeConfig->getValue(
            self::XML_PATH_EMAIL_RECEIVER_EMAIL,
            ScopeInterface::SCOPE_STORE,
            $storeId
        );
    }


    /**
     * Set Debug mode for log
     *
     * @deprecated Use ProductCollectionHelper::getDebugMode() instead
     * @return bool
     */
    public function getDebugMode()
    {
        if ($this->productCollectionHelper) {
            return $this->productCollectionHelper->getDebugMode();
        }
        return $this->scopeConfig->getValue(
            self::XML_PATH_DEBUG_MODE,
            ScopeInterface::SCOPE_STORE
        );
    }

    /**
     * Get test product limit for debugging
     * Returns 0 or null if no limit is set (sync all products)
     *
     * @deprecated Use ProductCollectionHelper::getTestProductLimit() instead
     * @return int|null
     */
    public function getTestProductLimit()
    {
        if ($this->productCollectionHelper) {
            return $this->productCollectionHelper->getTestProductLimit();
        }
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
     * Get Dictionary Fields - attributes that should include values from all stores
     *
     * @deprecated Use DictionaryHelper::getDictionaryFields() instead
     * @return array
     */
    public function getDictionaryFields()
    {
        if ($this->dictionaryHelper) {
            return $this->dictionaryHelper->getDictionaryFields();
        }
        $fields = $this->scopeConfig->getValue(
            self::XML_PATH_DICTIONARY_FIELDS,
            ScopeConfigInterface::SCOPE_TYPE_DEFAULT
        );
        
        if (empty($fields)) {
            return [];
        }
        
        return array_map('trim', explode(',', $fields));
    }

    /**
     * Get Store Views to include in dictionary field values
     *
     * @deprecated Use DictionaryHelper::getDictionaryStores() instead
     * @return array Array of store IDs, empty means all stores
     */
    public function getDictionaryStores()
    {
        if ($this->dictionaryHelper) {
            return $this->dictionaryHelper->getDictionaryStores();
        }
        $stores = $this->scopeConfig->getValue(
            self::XML_PATH_DICTIONARY_STORES,
            ScopeConfigInterface::SCOPE_TYPE_DEFAULT
        );
        
        if (empty($stores)) {
            // Return all store IDs if not configured
            $allStoreIds = [];
            foreach ($this->storeManager->getStores() as $store) {
                $allStoreIds[] = $store->getId();
            }
            return $allStoreIds;
        }
        
        return array_filter(array_map('trim', explode(',', $stores)));
    }

    /**
     * Check if only enabled products should be synced
     *
     * @deprecated Use ProductCollectionHelper::getSyncEnabledOnly() instead
     * @return bool
     */
    public function getSyncEnabledOnly()
    {
        if ($this->productCollectionHelper) {
            return $this->productCollectionHelper->getSyncEnabledOnly();
        }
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

    /**
     * Check if category filtering is enabled
     *
     * @deprecated Use CategoryFilterHelper::isCategoryFilterEnabled() instead
     * @return bool
     */
    public function isCategoryFilterEnabled()
    {
        if ($this->categoryFilterHelper) {
            return $this->categoryFilterHelper->isCategoryFilterEnabled();
        }
        return (bool)$this->scopeConfig->getValue(
            self::XML_PATH_CATEGORY_FILTER_ENABLED,
            ScopeConfigInterface::SCOPE_TYPE_DEFAULT
        );
    }

    /**
     * Get the category attribute to filter by
     *
     * @deprecated Use CategoryFilterHelper::getCategoryFilterAttribute() instead
     * @return string|null
     */
    public function getCategoryFilterAttribute()
    {
        if ($this->categoryFilterHelper) {
            return $this->categoryFilterHelper->getCategoryFilterAttribute();
        }
        return $this->scopeConfig->getValue(
            self::XML_PATH_CATEGORY_FILTER_ATTRIBUTE,
            ScopeConfigInterface::SCOPE_TYPE_DEFAULT
        );
    }

    /**
     * Get the category filter action (include or exclude)
     *
     * @deprecated Use CategoryFilterHelper::getCategoryFilterAction() instead
     * @return string|null Returns 'include' or 'exclude'
     */
    public function getCategoryFilterAction()
    {
        if ($this->categoryFilterHelper) {
            return $this->categoryFilterHelper->getCategoryFilterAction();
        }
        return $this->scopeConfig->getValue(
            self::XML_PATH_CATEGORY_FILTER_ACTION,
            ScopeConfigInterface::SCOPE_TYPE_DEFAULT
        );
    }

    /**
     * Get the category filter condition value
     * Returns: '1' or '0' representing the attribute value to match
     *
     * @deprecated Use CategoryFilterHelper::getCategoryFilterCondition() instead
     * @return string|null
     */
    public function getCategoryFilterCondition()
    {
        if ($this->categoryFilterHelper) {
            return $this->categoryFilterHelper->getCategoryFilterCondition();
        }
        return $this->scopeConfig->getValue(
            self::XML_PATH_CATEGORY_FILTER_CONDITION,
            ScopeConfigInterface::SCOPE_TYPE_DEFAULT
        );
    }

    /**
     * Check if a category should be included based on the configured filter rules
     *
     * Note: This method assumes the category has the filter attribute loaded.
     * Categories from collections with addAttributeToSelect('*') will have all attributes.
     * Categories loaded via CategoryRepository::get() also load all attributes for the store context.
     * If the filter attribute is not loaded (returns null), the category will be treated as
     * not matching the condition (attribute value = false/0).
     *
     * @deprecated Use CategoryFilterHelper::shouldIncludeCategory() instead
     * @param \Magento\Catalog\Model\Category $category
     * @return bool True if category should be included, false if it should be excluded
     */
    public function shouldIncludeCategory($category)
    {
        if ($this->categoryFilterHelper) {
            return $this->categoryFilterHelper->shouldIncludeCategory($category);
        }
        return true; // Default: include all categories
    }

    /**
     * Check if an attribute is configured as a dictionary field
     * Dictionary fields are stored with cat_ prefix in config
     *
     * @deprecated Use DictionaryHelper::isDictionaryField() instead
     * @param string $attributeCode The Magento attribute code (without cat_ prefix)
     * @return bool
     */
    public function isDictionaryField($attributeCode)
    {
        if ($this->dictionaryHelper) {
            return $this->dictionaryHelper->isDictionaryField($attributeCode);
        }
        return in_array(self::CAT . $attributeCode, $this->getDictionaryFields());
    }

    /**
     * Build dictionary field value for a product attribute across all configured stores
     * Returns an object with store codes as keys and attribute values as values
     *
     * @deprecated Use DictionaryHelper::getDictionaryFieldValue() instead
     * @param int $productId
     * @param string $attributeCode
     * @return array|null Dictionary object or null if no values found
     */
    public function getDictionaryFieldValue($productId, $attributeCode)
    {
        if ($this->dictionaryHelper) {
            return $this->dictionaryHelper->getDictionaryFieldValue($productId, $attributeCode, $this->getPrimaryStoreId());
        }
        // No minimal fallback - return null (dictionary fields won't be populated)
        return null;
    }

    /**
     * Build dictionary field value for product URLs across all configured stores
     * Returns an object with store codes as keys and full product URLs as values
     *
     * @deprecated Use DictionaryHelper::getUrlDictionaryFieldValue() instead
     * @param int $productId
     * @return array|null Dictionary object with full URLs or null if no values found
     */
    public function getUrlDictionaryFieldValue($productId)
    {
        if ($this->dictionaryHelper) {
            return $this->dictionaryHelper->getUrlDictionaryFieldValue($productId, $this->getPrimaryStoreId());
        }
        // No minimal fallback - return null
        return null;
    }

    /**
     * Get variant price min/max dictionaries for parent products
     * Computes min and max prices per store across all child products
     *
     * @deprecated Use DictionaryHelper::getVariantPriceDictionaries() instead
     * @param array $parentChildIds Associative array of [parentId => [childId1, childId2, ...]]
     * @return array Associative array of [parentId => ['min' => dictionary, 'max' => dictionary]]
     */
    public function getVariantPriceDictionaries(array $parentChildIds)
    {
        if ($this->dictionaryHelper) {
            return $this->dictionaryHelper->getVariantPriceDictionaries($parentChildIds, $this->getPrimaryStoreId());
        }
        return [];
    }

    /**
     * Bulk preload dictionary field values for a batch of products (PERFORMANCE OPTIMIZATION)
     * This replaces N×M×K individual productRepository calls with bulk SQL queries
     * where N=products, M=stores, K=dictionary fields
     *
     * @deprecated Use DictionaryHelper::preloadDictionaryValues() instead
     * @param array $productIds Array of product entity IDs to load dictionary values for
     * @return void
     */
    public function preloadDictionaryValues(array $productIds)
    {
        if ($this->dictionaryHelper) {
            $this->dictionaryHelper->preloadDictionaryValues($productIds, $this->getPrimaryStoreId());
            // Sync local cache state from helper for backward compatibility
            $this->dictionaryCache = $this->dictionaryHelper->getDictionaryCache();
            $this->dictionaryCacheLoaded = $this->dictionaryHelper->isDictionaryCacheLoaded();
            return;
        }
        // Minimal fallback - mark cache as loaded (empty)
        $this->dictionaryCacheLoaded = true;
    }

    /**
     * Get dictionary field value from cache (for use after preloadDictionaryValues)
     * Falls back to original getDictionaryFieldValue if cache not loaded
     *
     * @deprecated Use DictionaryHelper::getDictionaryFieldValueCached() instead
     * @param int $productId
     * @param string $attributeCode
     * @return array|null
     */
    public function getDictionaryFieldValueCached($productId, $attributeCode)
    {
        if ($this->dictionaryHelper) {
            return $this->dictionaryHelper->getDictionaryFieldValueCached($productId, $attributeCode, $this->getPrimaryStoreId());
        }
        return $this->getDictionaryFieldValue($productId, $attributeCode);
    }

    /**
     * Clear the dictionary cache (call between batches if store changes)
     *
     * @deprecated Use DictionaryHelper::clearDictionaryCache() instead
     * @return void
     */
    public function clearDictionaryCache()
    {
        if ($this->dictionaryHelper) {
            $this->dictionaryHelper->clearDictionaryCache();
        }
        $this->dictionaryCache = [];
        $this->dictionaryCacheLoaded = false;
    }

    /**
     * Build SEO-friendly product URL using url_key
     * Format: base_url + url_key + url_suffix (e.g., https://example.com/my-product.html)
     *
     * @deprecated Use ProductUrlHelper::buildProductSeoUrl() instead
     * @param \Magento\Catalog\Model\Product $product
     * @return string
     */
    public function buildProductSeoUrl($product)
    {
        if ($this->productUrlHelper) {
            return $this->productUrlHelper->buildProductSeoUrl($product);
        }
        // Fallback
        $urlKey = $product->getData(self::URL_KEY);
        if (!$urlKey) {
            return $this->getProductUrl($product);
        }
        $storeId = $product->getStoreId() ?: $this->storeManager->getStore()->getId();
        $store = $this->storeManager->getStore($storeId);
        $baseUrl = rtrim($store->getBaseUrl(\Magento\Framework\UrlInterface::URL_TYPE_WEB), '/');
        $urlSuffix = $this->scopeConfig->getValue('catalog/seo/product_url_suffix', ScopeInterface::SCOPE_STORE, $storeId);
        return $baseUrl . '/' . $urlKey . ($urlSuffix ?: '');
    }

    /**
     * Get Product collection
     *
     * @deprecated Use ProductCollectionHelper::getProducts() instead
     * @param int|null $storeId
     * @return \Magento\Catalog\Model\ResourceModel\Product\Collection|null
     */
    public function getProducts($storeId = null)
    {
        if ($this->productCollectionHelper) {
            return $this->productCollectionHelper->getProducts($storeId, [$this, 'getSendEmail']);
        }
        // Fallback - create basic collection
        $collection = $this->productCollectionFactory->create();
        $collection->addAttributeToSelect('*');
        if ($storeId) {
            $collection->addStoreFilter($storeId);
        }
        return $collection;
    }

    /**
     * Get Product collection by sku
     *
     * @deprecated Use ProductCollectionHelper::getProductsBySku() instead
     * @param string $productSku
     * @param int|null $storeId
     * @return \Magento\Catalog\Model\ResourceModel\Product\Collection|null
     */
    public function getProductsBySku($productSku, $storeId = null)
    {
        if ($this->productCollectionHelper) {
            return $this->productCollectionHelper->getProductsBySku($productSku, $storeId, [$this, 'getSendEmail']);
        }
        // Fallback
        $collection = $this->productCollectionFactory->create();
        $collection->addAttributeToSelect('*');
        $collection->addFieldToFilter(self::SKU, $productSku);
        if ($storeId) {
            $collection->addStoreFilter($storeId);
        }
        return $collection;
    }

    /**
     * get stock status
     *
     * @deprecated Use StockHelper::getStockStatus() instead
     * @param int $productId
     * @return string "1" if in stock, "0" if out of stock
     */
    public function getStockStatus($productId)
    {
        if ($this->stockHelper) {
            return $this->stockHelper->getStockStatus($productId);
        }
        // Fallback
        $stockItem = $this->stockRegistry->getStockItem($productId);
        return ($stockItem && $stockItem->getIsInStock()) ? '1' : '0';
    }

    /**
     * Preload all categories for a batch of products (PERFORMANCE OPTIMIZATION)
     * This eliminates N+1 queries by loading all categories and their parents in bulk
     *
     * @deprecated Use CategoryCacheHelper::preloadCategoriesForProducts() instead
     * @param \Magento\Catalog\Model\ResourceModel\Product\Collection $productCollection
     * @param int|null $storeId
     * @return void
     */
    public function preloadCategoriesForProducts($productCollection, $storeId = null)
    {
        if ($this->categoryCacheHelper) {
            $this->categoryCacheHelper->preloadCategoriesForProducts($productCollection, $storeId);
            return;
        }
        // No fallback - categoryCacheLoaded stays false, getCategoryName will use direct queries
        $this->categoryCacheLoaded = false;
    }

    /**
     * Clear the category cache (call between batches if needed)
     *
     * @deprecated Use CategoryCacheHelper::clearCategoryCache() instead
     * @return void
     */
    public function clearCategoryCache()
    {
        if ($this->categoryCacheHelper) {
            $this->categoryCacheHelper->clearCategoryCache();
        }
        $this->categoryCache = [];
        $this->categoryCacheLoaded = false;
        $this->categoryCacheStoreId = null;
    }

    /**
     * Preload attribute options for all configured product attributes
     * This caches attribute metadata and option values to avoid repeated lookups
     *
     * @deprecated Use AttributeCacheHelper::preloadAttributeOptions() instead
     * @param int|null $storeId
     * @return void
     */
    public function preloadAttributeOptions($storeId = null)
    {
        if ($this->attributeCacheHelper) {
            $this->attributeCacheHelper->preloadAttributeOptions($storeId);
            return;
        }
        // No fallback - attributeCacheLoaded stays false
        $this->attributeCacheLoaded = false;
    }

    /**
     * Get attribute option label from cache (or fall back to standard method)
     *
     * @deprecated Use AttributeCacheHelper::getAttributeTextCached() instead
     * @param mixed $product
     * @param string $attributeCode
     * @param mixed $value
     * @return mixed
     */
    public function getAttributeTextCached($product, $attributeCode, $value)
    {
        if ($this->attributeCacheHelper) {
            return $this->attributeCacheHelper->getAttributeTextCached($product, $attributeCode, $value);
        }
        // Minimal fallback - return raw value
        return $value;
    }

    /**
     * Format attribute source value using cache when possible
     *
     * @deprecated Use AttributeCacheHelper::formatAttributeValueCached() instead
     * @param mixed $product
     * @param string $attributeCode
     * @param mixed $value
     * @return mixed
     */
    public function formatAttributeValueCached($product, $attributeCode, $value)
    {
        if ($this->attributeCacheHelper) {
            return $this->attributeCacheHelper->formatAttributeValueCached($product, $attributeCode, $value);
        }
        // Minimal fallback
        return $this->formatAttributeSourceValue($product, $attributeCode, $value);
    }

    /**
     * Clear the attribute cache
     *
     * @deprecated Use AttributeCacheHelper::clearAttributeCache() instead
     * @return void
     */
    public function clearAttributeCache()
    {
        if ($this->attributeCacheHelper) {
            $this->attributeCacheHelper->clearAttributeCache();
        }
        $this->attributeOptionsCache = [];
        $this->attributeMetadataCache = [];
        $this->attributeCacheLoaded = false;
    }

    /**
     * Get static option mappings for well-known Magento source models
     * These are standard Magento options that don't change, so we can hardcode them
     *
     * @deprecated Use AttributeCacheHelper::getWellKnownSourceModelOptions() instead (protected method - for internal use)
     * @param string $sourceModel The source model class name
     * @return array|null Array of option_id => label, or null if not a known source model
     */
    protected function getWellKnownSourceModelOptions($sourceModel)
    {
        // Static well-known mappings as fallback
        $knownSourceModels = [
            'Magento\Catalog\Model\Product\Attribute\Source\Status' => [1 => 'Enabled', 2 => 'Disabled'],
            'Magento\Catalog\Model\Product\Visibility' => [1 => 'Not Visible Individually', 2 => 'Catalog', 3 => 'Search', 4 => 'Catalog, Search'],
            'Magento\Eav\Model\Entity\Attribute\Source\Boolean' => [0 => 'No', 1 => 'Yes'],
            'Magento\CatalogInventory\Model\Source\Stock' => [0 => 'Out of Stock', 1 => 'In Stock'],
        ];
        return $knownSourceModels[$sourceModel] ?? null;
    }

    /**
     * Preload stock status for a batch of products (PERFORMANCE OPTIMIZATION)
     *
     * @deprecated Use StockHelper::preloadStockStatus() instead
     * @param array $productIds Array of product entity IDs
     * @return void
     */
    public function preloadStockStatus(array $productIds)
    {
        if ($this->stockHelper) {
            $this->stockHelper->preloadStockStatus($productIds);
            return;
        }
        // No fallback needed - stockCacheLoaded stays false, getStockStatusCached uses getStockStatus
        $this->stockCacheLoaded = false;
    }

    /**
     * Get stock status using cache when available
     *
     * @deprecated Use StockHelper::getStockStatusCached() instead
     * @param int $productId
     * @return string "1" if in stock, "0" if out of stock
     */
    public function getStockStatusCached($productId)
    {
        if ($this->stockHelper) {
            return $this->stockHelper->getStockStatusCached($productId);
        }
        return $this->getStockStatus($productId);
    }

    /**
     * Clear the stock status cache
     *
     * @deprecated Use StockHelper::clearStockCache() instead
     * @return void
     */
    public function clearStockCache()
    {
        if ($this->stockHelper) {
            $this->stockHelper->clearStockCache();
        }
        $this->stockStatusCache = [];
        $this->stockCacheLoaded = false;
    }

    /**
     * Get category name
     *
     * @deprecated Use CategoryCacheHelper::getCategoryName() instead
     * @param array $product
     * @return array
     */
    public function getCategoryName($product)
    {
        if ($this->categoryCacheHelper) {
            return $this->categoryCacheHelper->getCategoryName($product, [$this, 'getSendEmail']);
        }
        // Minimal fallback - return empty structure
        return [
            self::CAT_CATEGORY_LEVEL_1_NAME => [],
            self::CAT_CATEGORY_LEVEL_2_NAME => [],
            self::CAT_CATEGORY_LEVEL_3_NAME => [],
            self::CAT_CATEGORY_LEVEL_1_URL => [],
            self::CAT_CATEGORY_LEVEL_2_URL => [],
            self::CAT_CATEGORY_LEVEL_3_URL => []
        ];
    }

    /**
     * Get category name using pre-loaded cache (PERFORMANCE OPTIMIZED PATH)
     * This method is called when categories have been bulk-loaded via preloadCategoriesForProducts()
     *
     * @deprecated Use CategoryCacheHelper::getCategoryNameFromCache() instead
     * @param array $categoryIds
     * @param int $storeId
     * @return array
     */
    protected function getCategoryNameFromCache($categoryIds, $storeId)
    {
        if ($this->categoryCacheHelper) {
            return $this->categoryCacheHelper->getCategoryNameFromCache($categoryIds, $storeId);
        }
        // Minimal fallback - return empty structure
        return [
            self::CAT_CATEGORY_LEVEL_1_NAME => [],
            self::CAT_CATEGORY_LEVEL_2_NAME => [],
            self::CAT_CATEGORY_LEVEL_3_NAME => [],
            self::CAT_CATEGORY_LEVEL_1_URL => [],
            self::CAT_CATEGORY_LEVEL_2_URL => [],
            self::CAT_CATEGORY_LEVEL_3_URL => []
        ];
    }

    /**
     * Get Image URL
     *
     * @deprecated Use ProductUrlHelper::getProductImageUrl() instead
     * @param array $product
     * @param string $imageType
     * @return string
     */
    public function getProductImageUrl($product, $imageType)
    {
        if ($this->productUrlHelper) {
            return $this->productUrlHelper->getProductImageUrl($product, $imageType, [$this, 'getSendEmail']);
        }
        // Fallback
        $storeId = $product->getStoreId() ?: $this->storeManager->getStore()->getId();
        $initialEnvironment = $this->appEmulation->startEnvironmentEmulation($storeId, \Magento\Framework\App\Area::AREA_FRONTEND, true);
        $url = $this->imageHelper->init($product, $imageType)->getUrl();
        $this->appEmulation->stopEnvironmentEmulation($initialEnvironment);
        return $url;
    }

    /**
     * Get Product URL
     *
     * @deprecated Use ProductUrlHelper::getProductUrl() instead
     * @param array $product
     * @return string
     */
    public function getProductUrl($product)
    {
        if ($this->productUrlHelper) {
            return $this->productUrlHelper->getProductUrl($product, [$this, 'getSendEmail']);
        }
        return $this->frontUrlModel->getUrl('catalog/product/view', ['_nosid' => true, 'id' => $product->getId()]);
    }

    /**
     * Get Product Data
     *
     * @return array
     */
    public function getParentProducts($product)
    {
        try {
            $productUrl = $this->getProductUrl($product);
            $categoryLevelArray = $this->getCategoryName($product);
            
            // Build category level strings for all available levels (dynamic)
            // Collect all category level strings for ec_category field
            $allCategoryLevels = [];
            for ($level = 1; $level <= self::MAX_CATEGORY_DEPTH; $level++) {
                $key = ($level <= 3) 
                    ? constant('self::CAT_CATEGORY_LEVEL_' . $level . '_NAME')
                    : 'cat_category_level_' . $level . '_name';
                if (isset($categoryLevelArray[$key]) && !empty($categoryLevelArray[$key])) {
                    $allCategoryLevels[$level] = implode(";", $categoryLevelArray[$key]);
                }
                // Note: using implicit continue to handle potential gaps in category levels
            }
            
            // Backward compatibility: ensure level 1-3 variables exist
            $categoryLevel1 = $allCategoryLevels[1] ?? '';
            $categoryLevel2 = $allCategoryLevels[2] ?? '';
            $categoryLevel3 = $allCategoryLevels[3] ?? '';
            $productDataArray[self::DOCUMENTID] = 'product://' . $product->getId();
            $productDataArray[self::PERMANENTID] = ltrim($product->getSku(), '.');
            $productDataArray[self::EC_PARENT_ID] = $product->getEntityId();
            $productDataArray[self::EC_IN_STOCK] = $this->getStockStatusCached($product->getEntityId());
            $productDataArray[self::STORE_ID] = $product->getStoreId();
            $productDataArray[self::OBJECTTYPE] = self::PRODUCT;
            $productDataArray[self::TYPE_ID] = $product->getTypeId();

            if ($this->getProductAttributes()) {
                $productAttributesArray = explode(',', $this->getProductAttributes());
                foreach ($productAttributesArray as $productAttribute) {
                    if ($productAttribute == self::NAME) {
                        $productDataArray[self::EC_NAME] = $product->getName();
                    } elseif ($productAttribute == self::SKU) {
                        $productDataArray[self::EC_SKUS] = $product->getSku();
                    } elseif ($productAttribute == self::DESCRIPTION) {
                        $productDataArray[self::EC_DESCRIPTION] = $product->getDescription();
                    } elseif ($productAttribute == self::SHORT_DESCRIPTION) {
                        $productDataArray[self::EC_SHORTDESC] = $product->getShortDescription();
                    } elseif ($productAttribute == self::PRICE) {
                        // Check if price should be a dictionary field (multi-store values)
                        $isDict = $this->isDictionaryField(self::PRICE);
                        if ($isDict) {
                            // PERFORMANCE: Use cached dictionary value (bulk-loaded)
                            $dictionaryValue = $this->getDictionaryFieldValueCached($product->getEntityId(), self::PRICE);
                            if ($dictionaryValue !== null) {
                                // Use ec_price as dictionary field with "" key for default store
                                $productDataArray[self::EC_PRICE] = $dictionaryValue;
                            } else {
                                // Fallback to single value if dictionary is empty
                                if ($product->getPrice()) {
                                    $productPrice = $this->priceHelper->currency(number_format($product->getPrice(),2),false,false);
                                } else {
                                    $productPrice = 0;
                                }
                                $productDataArray[self::EC_PRICE] = $productPrice;
                            }
                        } else {
                            // Not a dictionary field - use single value
                            if ($product->getPrice()) {
                                $productPrice = $this->priceHelper->currency(number_format($product->getPrice(),2),false,false);
                            } else {
                                $productPrice = 0;
                            }
                            $productDataArray[self::EC_PRICE] = $productPrice;
                        }
                    } elseif ($productAttribute == self::CATEGORY_IDS) {
                        // Build ec_category with all available levels (semicolon-separated)
                        $ecCategoryParts = array_filter($allCategoryLevels, function($v) { return !empty($v); });
                        $productDataArray[self::EC_CATEGORY] = implode('; ', $ecCategoryParts);
                        
                        // Output category level name/url fields for all available levels
                        // Levels 1-3 use constant keys for backward compatibility
                        $productDataArray[self::CAT_CATEGORY_LEVEL_1_NAME] = json_encode($categoryLevelArray[self::CAT_CATEGORY_LEVEL_1_NAME] ?? [], JSON_UNESCAPED_SLASHES);
                        $productDataArray[self::CAT_CATEGORY_LEVEL_2_NAME] = json_encode($categoryLevelArray[self::CAT_CATEGORY_LEVEL_2_NAME] ?? [], JSON_UNESCAPED_SLASHES);
                        $productDataArray[self::CAT_CATEGORY_LEVEL_3_NAME] = json_encode($categoryLevelArray[self::CAT_CATEGORY_LEVEL_3_NAME] ?? [], JSON_UNESCAPED_SLASHES);
                        $productDataArray[self::CAT_CATEGORY_LEVEL_1_URL] = json_encode($categoryLevelArray[self::CAT_CATEGORY_LEVEL_1_URL] ?? [], JSON_UNESCAPED_SLASHES);
                        $productDataArray[self::CAT_CATEGORY_LEVEL_2_URL] = json_encode($categoryLevelArray[self::CAT_CATEGORY_LEVEL_2_URL] ?? [], JSON_UNESCAPED_SLASHES);
                        $productDataArray[self::CAT_CATEGORY_LEVEL_3_URL] = json_encode($categoryLevelArray[self::CAT_CATEGORY_LEVEL_3_URL] ?? [], JSON_UNESCAPED_SLASHES);
                        
                        // Output dynamic fields for levels 4 and beyond
                        for ($level = 4; $level <= self::MAX_CATEGORY_DEPTH; $level++) {
                            $nameKey = 'cat_category_level_' . $level . '_name';
                            $urlKey = 'cat_category_level_' . $level . '_url';
                            if (isset($categoryLevelArray[$nameKey]) && !empty($categoryLevelArray[$nameKey])) {
                                $productDataArray[$nameKey] = json_encode($categoryLevelArray[$nameKey], JSON_UNESCAPED_SLASHES);
                                $productDataArray[$urlKey] = json_encode($categoryLevelArray[$urlKey] ?? [], JSON_UNESCAPED_SLASHES);
                            }
                            // Note: using implicit continue to handle potential gaps in category levels
                        }
                    } elseif ($productAttribute == self::IMAGE) {
                        $productDataArray[self::EC_IMAGES] = $this->getProductImageUrl($product, self::PRODUCT_BASE_IMAGE);
                    } elseif ($productAttribute == self::THUMBNAIL) {
                        $productDataArray[self::EC_THUMBNAILS] = $this->getProductImageUrl($product, self::PRODUCT_THUMBNAIL_IMAGE);
                    } elseif (self::CAT.$productAttribute == self::CAT.self::SMALL_IMAGE) {
                        $productDataArray[self::CAT.self::SMALL_IMAGE] = $this->getProductImageUrl($product, self::PRODUCT_SMALL_IMAGE);
                    } elseif (self::CAT.$productAttribute == self::CAT.self::URL_KEY) {
                        // Check if url_key should be a dictionary field (multi-store values)
                        $isDict = $this->isDictionaryField(self::URL_KEY);
                        if ($isDict) {
                            // Build full URLs per store (base_url + url_key + suffix)
                            $dictionaryValue = $this->getUrlDictionaryFieldValue($product->getEntityId());
                            if ($dictionaryValue !== null) {
                                $productDataArray[self::CAT.$productAttribute] = $dictionaryValue;
                            } else {
                                // Fallback to current store's SEO URL
                                $productDataArray[self::CAT.$productAttribute] = $this->buildProductSeoUrl($product);
                            }
                        } else {
                            // Not a dictionary field - build SEO-friendly URL with slug
                            $productDataArray[self::CAT.$productAttribute] = $this->buildProductSeoUrl($product);
                        }
                    } elseif (self::CAT.$productAttribute == self::CAT.self::VISIBILITY) {
                        $visText = $this->getAttributeTextCached($product, self::VISIBILITY, $product->getData(self::VISIBILITY));
                        if (null !== $visText && $visText !== '') {
                            // Replace comma with semicolon for Coveo multi-value field format
                            $visibilityText = (string)$visText;
                            $productDataArray[self::CAT.$productAttribute] = str_replace(', ', '; ', $visibilityText);
                        }
                    } elseif (self::CAT.$productAttribute == self::CAT.self::STATUS) {
                        $productDataArray[self::CAT.$productAttribute] = $product->getStatus();
                    } elseif (self::CAT.$productAttribute == self::CAT.self::MANUFACTURE) {
                        if (null !== $product->getCustomAttribute(self::MANUFACTURE)) {
                            $productDataArray[self::CAT.$productAttribute] = $product->getCustomAttribute(self::MANUFACTURE)->getValue();
                        }
                    } elseif (self::CAT.$productAttribute == self::CAT.self::META_TITLE) {
                        $productDataArray[self::CAT.$productAttribute] = $product->getMetaTitle();
                    } elseif (self::CAT.$productAttribute == self::CAT.self::META_KEYWORD) {
                        $productDataArray[self::CAT.$productAttribute] = $product->getMetaKeyword();
                    } elseif (self::CAT.$productAttribute == self::CAT.self::META_DESCRIPTION) {
                        $productDataArray[self::CAT.$productAttribute] = $product->getMetaDescription();
                    } else {
                        // Check if this attribute should be a dictionary field (multi-store values)
                        $isDict = $this->isDictionaryField($productAttribute);
                        if ($isDict) {
                            // PERFORMANCE: Use cached dictionary value (bulk-loaded)
                            $dictionaryValue = $this->getDictionaryFieldValueCached($product->getEntityId(), $productAttribute);
                            if ($dictionaryValue !== null) {
                                // Use original field name (cat_attributecode) as dictionary field with "" key for default
                                $productDataArray[self::CAT.$productAttribute] = $dictionaryValue;
                            } else {
                                // Fallback to single value if dictionary is empty
                                $attributeValue = $product->getData($productAttribute);
                                $formattedValue = $this->formatAttributeValueCached($product, $productAttribute, $attributeValue);
                                // Only add if value is not null/empty - boolean fields return null for falsy values
                                if ($formattedValue !== null && $formattedValue !== '') {
                                    $productDataArray[self::CAT.$productAttribute] = $formattedValue;
                                }
                            }
                        } else {
                            // Not a dictionary field - use single value
                            // Get the attribute value - getData() returns value from already-loaded collection
                            // PERFORMANCE: Removed slow getAttributeText() fallback - formatAttributeValueCached()
                            // already handles select/multiselect text conversion efficiently via cached options
                            $attributeValue = $product->getData($productAttribute);
                            
                            // Use cached attribute formatting (handles select/multiselect efficiently)
                            // Only add to array if value is not null/empty - boolean fields return null for falsy values,
                            // so legitimate '0' values from non-boolean fields (e.g., price=0) are preserved
                            $formattedValue = $this->formatAttributeValueCached($product, $productAttribute, $attributeValue);
                            if ($formattedValue !== null && $formattedValue !== '') {
                                $productDataArray[self::CAT.$productAttribute] = $formattedValue;
                            }
                        }
                    }
                }
            }
            
            return $productDataArray;
        } catch (\Exception $e) {
            $this->coveoLogger->error($e->getMessage());
            $this->getSendEmail($e->getMessage(),self::ERROR, null);
        }
    }

    /**
     * Normalize a value to boolean "1" string representation or null
     * Handles various input types: bool, string representations, integers
     * 
     * Recognized truthy values: true, 1, "1", "yes", "true", any non-zero number -> returns "1"
     * Recognized falsy values: false, 0, "0", "no", "false" -> returns null (to be filtered out)
     * No-value indicators: null, "", whitespace-only strings -> returns null
     * 
     * This ensures only "truthy" boolean values are sent to Coveo - falsy values are omitted
     * from the payload entirely, reducing index size and avoiding meaningless data.
     *
     * @param mixed $value The value to normalize
     * @return string|null "1" for truthy values, null for falsy/empty/unrecognized values
     */
    private function normalizeBooleanValue($value)
    {
        // Handle null explicitly - preserve "no value" semantics
        if ($value === null) {
            return null;
        }
        
        // Handle empty string explicitly - treat as "no value" (null), matching caller behavior
        if ($value === '' || (is_string($value) && trim($value) === '')) {
            return null;
        }
        
        // Handle PHP boolean type
        if (is_bool($value)) {
            return $value ? '1' : null;
        }
        
        // Handle numeric values - non-zero is truthy, zero is falsy
        if (is_numeric($value)) {
            return ((float)$value != 0) ? '1' : null;
        }
        
        // Handle string representations (case-insensitive)
        if (is_string($value)) {
            $strValue = strtolower(trim($value));
            
            // Truthy values
            if (in_array($strValue, ['1', 'yes', 'true'], true)) {
                return '1';
            }
            
            // Falsy values - return null to be filtered out
            if (in_array($strValue, ['0', 'no', 'false'], true)) {
                return null;
            }
        }
        
        // Log warning for unrecognized values to help identify data quality issues
        // This can happen if a boolean field contains unexpected data like "maybe", "enabled", etc.
        $this->coveoLogger->debug(
            "normalizeBooleanValue: Unrecognized value type/format, defaulting to null",
            ['value' => $value, 'type' => gettype($value)]
        );
        
        // Default to null for any unrecognized or malformed value
        return null;
    }

    /**
     * Convert stored attribute values that use a source model into their text labels.
     *
     * @param \Magento\Catalog\Model\Product $product
     * @param string $attributeCode
     * @param mixed $value
     * @return mixed
     */
    private function formatAttributeSourceValue($product, $attributeCode, $value)
    {
        // Handle null or empty string
        if ($value === null || $value === '') {
            return null;
        }
        
        // Try to get the attribute resource - may not be available for wrapper objects
        try {
            $resource = $product->getResource();
            if (!$resource) {
                return $value;
            }
            $attribute = $resource->getAttribute($attributeCode);
        } catch (\Exception $e) {
            $this->coveoLogger->debug("Could not load attribute resource for {$attributeCode}: " . $e->getMessage());
            return $value;
        }
        
        $frontendInput = $attribute ? $attribute->getFrontendInput() : null;
        
        // Check if this is a boolean-like attribute:
        // 1. frontend_input = 'boolean'
        // 2. select/multiselect with Boolean source model (Yes/No dropdown) - normalized to "0"/"1" instead of text labels
        $isBooleanAttribute = ($frontendInput === 'boolean');
        if (!$isBooleanAttribute && $attribute && $attribute->usesSource()) {
            $sourceModel = $attribute->getSource();
            if ($sourceModel && stripos(get_class($sourceModel), 'Boolean') !== false) {
                $isBooleanAttribute = true;
            }
        }
        
        // Handle boolean attributes - convert to "0"/"1" string
        if ($isBooleanAttribute) {
            return $this->normalizeBooleanValue($value);
        }
        
        // Handle boolean false (returned by getAttributeText when no value exists)
        // Only check after boolean attribute handling above
        if ($value === false) {
            return null;
        }
        
        // For select/multiselect attributes, convert option IDs to their text labels
        if ($attribute && $attribute->usesSource() && in_array($frontendInput, ['select', 'multiselect'], true)) {
            try {
                $formatted = $attribute->getSource()->getOptionText($value);
                return $formatted !== null ? $formatted : $value;
            } catch (\Exception $e) {
                return $value;
            }
        }
        return $value;
    }


    /**
     * Get Configurable Parent Id By Child
     *
     * @deprecated Use ParentProductHelper::getConfigurableParentIds() instead
     * @param int $productId
     * @return array|null
     */
    public function getConfigurableParentIds($productId)
    {
        return $this->parentProductHelper
            ? $this->parentProductHelper->getConfigurableParentIds($productId, [$this, 'getSendEmail'])
            : $this->configurable->getParentIdsByChild($productId);
    }

    /**
     * Get Bundle Parent Ids By Child
     *
     * @deprecated Use ParentProductHelper::getBundleParentIds() instead
     * @param int $productId
     * @return array|null
     */
    public function getBundleParentIds($productId)
    {
        return $this->parentProductHelper
            ? $this->parentProductHelper->getBundleParentIds($productId, [$this, 'getSendEmail'])
            : $this->typeBundle->getParentIdsByChild($productId);
    }

    /**
     * Get Grouped Parent Ids By Child
     *
     * @deprecated Use ParentProductHelper::getGroupedParentIds() instead
     * @param int $productId
     * @return array|null
     */
    public function getGroupedParentIds($productId)
    {
        return $this->parentProductHelper
            ? $this->parentProductHelper->getGroupedParentIds($productId, [$this, 'getSendEmail'])
            : $this->grouped->getParentIdsByChild($productId, Link::LINK_TYPE_GROUPED);
    }

    /**
     * Send email
     *
     * @param string $message
     * @param string $status
     * @param array $store
     * @return void
     */
    public function getSendEmail($message, $status, $store)
    {
        try {
            if (!$store) {
                $store = $this->storeManager->getStore();
            }
            if ($status == 'success') {
                $success = $status;
                $error = '';
            } else {
                $success = '';
                $error = $status;
            }
            $templateOptions = array('area' => \Magento\Framework\App\Area::AREA_FRONTEND, 'store' => $store->getId());
            $templateVars = array(
                self::STORE => $store,
                self::MESSAGE => $message,
                self::SUCCESS => $success,
                self::ERROR => $error,
            );
            $senderEmail = $this->getSenderEmailAddress();
            $senderName = $this->getEmailSenderName();
            $templateId = $this->getEmailTemplateId();
            $receiverEmails = $this->getReceiverEmailAddress();
            $from = array(self::EMAIL => $senderEmail, self::NAME => $senderName);
            if (!empty($senderName) && !empty($receiverEmails) && !empty($templateId)) {
                $this->inlineTranslation->suspend();
                $to = explode(",", $receiverEmails);
                $storeScope = ScopeInterface::SCOPE_STORE;
                $transport = $this->transportBuilder->setTemplateIdentifier($templateId, $storeScope)->setTemplateOptions($templateOptions)
                    ->setTemplateVars($templateVars)
                    ->setFrom($from)
                    ->addTo($to)
                    ->getTransport();
                $transport->sendMessage();
                $this->inlineTranslation->resume();
            }
        } catch (\Exception $e) {
            $this->coveoLogger->error($e->getMessage());
        }
    }
}
