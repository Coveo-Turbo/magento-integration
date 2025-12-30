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
     * Get Dictionary Fields - attributes that should include values from all stores
     *
     * @return array
     */
    public function getDictionaryFields()
    {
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
     * @return array Array of store IDs, empty means all stores
     */
    public function getDictionaryStores()
    {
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

    /**
     * Check if category filtering is enabled
     *
     * @return bool
     */
    public function isCategoryFilterEnabled()
    {
        return (bool)$this->scopeConfig->getValue(
            self::XML_PATH_CATEGORY_FILTER_ENABLED,
            ScopeConfigInterface::SCOPE_TYPE_DEFAULT
        );
    }

    /**
     * Get the category attribute to filter by
     *
     * @return string|null
     */
    public function getCategoryFilterAttribute()
    {
        return $this->scopeConfig->getValue(
            self::XML_PATH_CATEGORY_FILTER_ATTRIBUTE,
            ScopeConfigInterface::SCOPE_TYPE_DEFAULT
        );
    }

    /**
     * Get the category filter action (include or exclude)
     *
     * @return string|null Returns 'include' or 'exclude'
     */
    public function getCategoryFilterAction()
    {
        return $this->scopeConfig->getValue(
            self::XML_PATH_CATEGORY_FILTER_ACTION,
            ScopeConfigInterface::SCOPE_TYPE_DEFAULT
        );
    }

    /**
     * Get the category filter condition value
     * Returns: '1' or '0' representing the attribute value to match
     *
     * @return string|null
     */
    public function getCategoryFilterCondition()
    {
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
     * @param \Magento\Catalog\Model\Category $category
     * @return bool True if category should be included, false if it should be excluded
     */
    public function shouldIncludeCategory($category)
    {
        // If filtering is disabled, include all categories (that pass is_active check elsewhere)
        if (!$this->isCategoryFilterEnabled()) {
            return true;
        }

        $filterAction = $this->getCategoryFilterAction();
        $filterAttribute = $this->getCategoryFilterAttribute();
        $filterCondition = $this->getCategoryFilterCondition();

        // If not fully configured, include all
        // Note: Using explicit null/empty string checks instead of empty() to avoid treating '0' as empty
        // $filterCondition can be '0' (No) or '1' (Yes), both are valid - only null/empty means not configured
        if ($filterAction === null || $filterAction === '' || 
            $filterAttribute === null || $filterAttribute === '' || 
            $filterCondition === null || $filterCondition === '') {
            return true;
        }

        // Get the attribute value from the category
        // Note: If attribute is not loaded, getData() returns null which is treated as false/0
        $attributeValue = $category->getData($filterAttribute);
        
        // Normalize to boolean-like comparison using strict type checking
        // Accepts: 1, '1', true as truthy values; all others (null, '', 0, '0', false) as falsy
        $isValueTrue = in_array($attributeValue, [1, '1', true], true);
        $isTargetTrue = ($filterCondition === '1');
        
        // Check if the category's attribute value matches the target condition
        $matchesCondition = ($isValueTrue === $isTargetTrue);

        // Apply the action
        if ($filterAction === 'include') {
            // Include only if value matches target
            return $matchesCondition;
        } elseif ($filterAction === 'exclude') {
            // Exclude if value matches target (so include if it doesn't match)
            return !$matchesCondition;
        }

        return true; // Default to include
    }

    /**
     * Check if an attribute is configured as a dictionary field
     * Dictionary fields are stored with cat_ prefix in config
     *
     * @param string $attributeCode The Magento attribute code (without cat_ prefix)
     * @return bool
     */
    public function isDictionaryField($attributeCode)
    {
        // Dictionary fields are stored with cat_ prefix, so we need to check for cat_attributecode
        return in_array(self::CAT . $attributeCode, $this->getDictionaryFields());
    }

    /**
     * Build dictionary field value for a product attribute across all configured stores
     * Returns an object with store codes as keys and attribute values as values
     *
     * @todo Consider adding product caching to reduce database queries when multiple
     *       dictionary fields are configured. Current approach loads product per store
     *       per attribute, which prioritizes correctness over performance.
     *
     * @param int $productId
     * @param string $attributeCode
     * @return array|null Dictionary object or null if no values found
     */
    public function getDictionaryFieldValue($productId, $attributeCode)
    {
        $dictionary = [];
        $dictionaryStoreIds = $this->getDictionaryStores();
        $primaryStoreId = $this->getPrimaryStoreId();
        $defaultValue = null;
        
        // Ensure primary store is processed first so we have fallback value
        $sortedStoreIds = array_unique(array_merge([$primaryStoreId], $dictionaryStoreIds));
        
        foreach ($sortedStoreIds as $storeId) {
            try {
                $store = $this->storeManager->getStore($storeId);
                $storeCode = $store->getCode();
                $websiteId = $store->getWebsiteId();
                
                $storeProduct = $this->productRepository->getById($productId, false, $storeId, false);
                
                // Only include if product is enabled in this store
                if ($storeProduct->getStatus() != Status::STATUS_ENABLED) {
                    continue;
                }
                
                // Only include if product is assigned to this store's website
                $productWebsiteIds = $storeProduct->getWebsiteIds();
                if (!in_array($websiteId, $productWebsiteIds)) {
                    $this->coveoLogger->debug(
                        "Dictionary field {$attributeCode}: Product {$productId} not assigned to website {$websiteId} (store {$storeCode})"
                    );
                    continue;
                }
                
                $value = $storeProduct->getData($attributeCode);
                $formattedValue = null;
                
                // Get attribute frontend input type for proper formatting
                $attribute = $storeProduct->getResource()->getAttribute($attributeCode);
                $frontendInput = $attribute ? $attribute->getFrontendInput() : null;
                
                // Check if this is a boolean-like attribute (frontend_input=boolean OR uses Boolean source model)
                // Boolean source models (Yes/No dropdowns) will be normalized to "0"/"1" instead of text labels
                $isBooleanAttribute = ($frontendInput === 'boolean');
                if (!$isBooleanAttribute && $attribute && $attribute->usesSource()) {
                    $sourceModel = $attribute->getSource();
                    if ($sourceModel && stripos(get_class($sourceModel), 'Boolean') !== false) {
                        $isBooleanAttribute = true;
                    }
                }
                
                // Handle different value types
                if ($value !== null && $value !== '') {
                    if ($isBooleanAttribute) {
                        // Boolean attributes: normalize to "0" or "1"
                        $formattedValue = $this->normalizeBooleanValue($value);
                    } elseif (is_numeric($value)) {
                        // Format numeric values with 2 decimal places
                        $formattedValue = (float)number_format((float)$value, 2, '.', '');
                    } else {
                        // Keep string values as-is
                        $formattedValue = $value;
                    }
                }
                
                if ($storeId === $primaryStoreId) {
                    // Primary store: capture fallback and always add both "" and store code
                    $defaultValue = $formattedValue;
                    $dictionary[''] = $formattedValue;
                    $dictionary[$storeCode] = $formattedValue;
                } else {
                    // Other stores: use explicit value or fallback to default
                    $dictionary[$storeCode] = $formattedValue ?? $defaultValue;
                }
                
            } catch (\Exception $e) {
                $this->coveoLogger->debug(
                    "Dictionary field {$attributeCode}: Product {$productId} not available in store {$storeId}: " . $e->getMessage()
                );
            }
        }
        
        // Return null if no values found or all values are null
        if (empty($dictionary)) {
            return null;
        }
        
        // Check if all values are null - if so, don't include the field
        $hasNonNullValue = false;
        foreach ($dictionary as $value) {
            if ($value !== null) {
                $hasNonNullValue = true;
                break;
            }
        }
        
        return $hasNonNullValue ? $dictionary : null;
    }

    /**
     * Build dictionary field value for product URLs across all configured stores
     * Returns an object with store codes as keys and full product URLs as values
     *
     * @param int $productId
     * @return array|null Dictionary object with full URLs or null if no values found
     */
    public function getUrlDictionaryFieldValue($productId)
    {
        $dictionary = [];
        $dictionaryStoreIds = $this->getDictionaryStores();
        $primaryStoreId = $this->getPrimaryStoreId();
        $defaultUrl = null;
        
        // Ensure primary store is processed first so we have fallback value
        $sortedStoreIds = array_unique(array_merge([$primaryStoreId], $dictionaryStoreIds));
        
        foreach ($sortedStoreIds as $storeId) {
            try {
                $store = $this->storeManager->getStore($storeId);
                $storeCode = $store->getCode();
                $websiteId = $store->getWebsiteId();
                
                $storeProduct = $this->productRepository->getById($productId, false, $storeId, false);
                
                // Only include if product is enabled in this store
                if ($storeProduct->getStatus() != Status::STATUS_ENABLED) {
                    continue;
                }
                
                // Only include if product is assigned to this store's website
                $productWebsiteIds = $storeProduct->getWebsiteIds();
                if (!in_array($websiteId, $productWebsiteIds)) {
                    continue;
                }
                
                // Get the url_key for this store
                $urlKey = $storeProduct->getData(self::URL_KEY);
                $fullUrl = null;
                
                if ($urlKey) {
                    // Build full URL: base_url + url_key + url_suffix
                    $baseUrl = rtrim($store->getBaseUrl(\Magento\Framework\UrlInterface::URL_TYPE_WEB), '/');
                    $urlSuffix = $this->scopeConfig->getValue(
                        'catalog/seo/product_url_suffix',
                        ScopeInterface::SCOPE_STORE,
                        $storeId
                    );
                    $fullUrl = $baseUrl . '/' . $urlKey . ($urlSuffix ?: '');
                }
                
                if ($storeId === $primaryStoreId) {
                    $defaultUrl = $fullUrl;
                    $dictionary[''] = $fullUrl;
                    $dictionary[$storeCode] = $fullUrl;
                } else {
                    $dictionary[$storeCode] = $fullUrl ?? $defaultUrl;
                }
                
            } catch (\Exception $e) {
                $this->coveoLogger->debug(
                    "URL Dictionary field: Product {$productId} not available in store {$storeId}: " . $e->getMessage()
                );
            }
        }
        
        if (empty($dictionary)) {
            return null;
        }
        
        // Check if all values are null
        $hasNonNullValue = false;
        foreach ($dictionary as $value) {
            if ($value !== null) {
                $hasNonNullValue = true;
                break;
            }
        }
        
        return $hasNonNullValue ? $dictionary : null;
    }

    /**
     * Get variant price min/max dictionaries for parent products
     * Computes min and max prices per store across all child products
     *
     * @todo Consider adding caching if dealing with large numbers of configurable products.
     *       Current bulk SQL approach is efficient for typical catalogs, but caching child
     *       prices could help if the same children appear under multiple parents or if
     *       multiple sync runs occur without cache clearing.
     *
     * @param array $parentChildIds Associative array of [parentId => [childId1, childId2, ...]]
     * @return array Associative array of [parentId => ['min' => dictionary, 'max' => dictionary]]
     */
    public function getVariantPriceDictionaries(array $parentChildIds)
    {
        $result = [];
        
        if (empty($parentChildIds)) {
            return $result;
        }
        
        $dictionaryStoreIds = $this->getDictionaryStores();
        $primaryStoreId = $this->getPrimaryStoreId();
        $sortedStoreIds = array_unique(array_merge([$primaryStoreId], $dictionaryStoreIds));
        
        // Collect all child IDs for bulk loading
        $allChildIds = [];
        foreach ($parentChildIds as $parentId => $childIds) {
            foreach ($childIds as $childId) {
                $allChildIds[$childId] = $childId;
            }
        }
        
        if (empty($allChildIds)) {
            return $result;
        }
        
        // Build store code map
        $storeCodeMap = [];
        $storeWebsiteMap = [];
        foreach ($sortedStoreIds as $storeId) {
            try {
                $store = $this->storeManager->getStore($storeId);
                $storeCodeMap[$storeId] = $store->getCode();
                $storeWebsiteMap[$storeId] = (int)$store->getWebsiteId();
            } catch (\Exception $e) {
                continue;
            }
        }
        
        try {
            $connection = $this->resourceConnection->getConnection();
            
            // Detect link field (row_id for Commerce Cloud, entity_id for Open Source)
            $productTable = $connection->getTableName('catalog_product_entity');
            $columns = $connection->describeTable($productTable);
            $linkField = isset($columns['row_id']) ? 'row_id' : 'entity_id';
            
            // Validate linkField to prevent SQL injection (defensive coding)
            if (!in_array($linkField, ['row_id', 'entity_id'], true)) {
                throw new \RuntimeException("Invalid link field detected: {$linkField}");
            }
            
            // Map entity_id to row_id if needed
            $entityToRowMap = [];
            $queryProductIds = array_values($allChildIds);
            if ($linkField === 'row_id') {
                $select = $connection->select()
                    ->from($productTable, ['entity_id', 'row_id'])
                    ->where('entity_id IN (?)', $queryProductIds);
                $results = $connection->fetchAll($select);
                foreach ($results as $row) {
                    $entityToRowMap[$row['entity_id']] = $row['row_id'];
                }
                $queryProductIds = array_values($entityToRowMap);
                if (empty($queryProductIds)) {
                    return $result;
                }
            }
            $rowToEntityMap = ($linkField === 'row_id') ? array_flip($entityToRowMap) : [];
            
            // Get price attribute ID
            $attributeTable = $connection->getTableName('eav_attribute');
            $entityTypeTable = $connection->getTableName('eav_entity_type');
            $attributeSelect = $connection->select()
                ->from(['a' => $attributeTable], ['attribute_id'])
                ->join(['et' => $entityTypeTable], 'a.entity_type_id = et.entity_type_id', [])
                ->where('et.entity_type_code = ?', 'catalog_product')
                ->where('a.attribute_code = ?', 'price');
            $priceAttributeId = $connection->fetchOne($attributeSelect);
            
            if (!$priceAttributeId) {
                return $result;
            }
            
            // Get status attribute ID
            $statusAttributeSelect = $connection->select()
                ->from(['a' => $attributeTable], ['attribute_id'])
                ->join(['et' => $entityTypeTable], 'a.entity_type_id = et.entity_type_id', [])
                ->where('et.entity_type_code = ?', 'catalog_product')
                ->where('a.attribute_code = ?', 'status');
            $statusAttributeId = $connection->fetchOne($statusAttributeSelect);
            
            // Load product-website assignments
            $productWebsiteTable = $connection->getTableName('catalog_product_website');
            $productWebsiteSelect = $connection->select()
                ->from($productWebsiteTable, ['product_id', 'website_id'])
                ->where('product_id IN (?)', array_values($allChildIds));
            $productWebsiteResults = $connection->fetchAll($productWebsiteSelect);
            
            $productWebsites = [];
            foreach ($productWebsiteResults as $row) {
                $productWebsites[$row['product_id']][] = (int)$row['website_id'];
            }
            
            // Load status values for all stores
            $productStatusByStore = [];
            if ($statusAttributeId) {
                $statusTable = $connection->getTableName('catalog_product_entity_int');
                $allStoreIds = array_merge([0], $sortedStoreIds);
                
                $statusSelect = $connection->select()
                    ->from($statusTable, [$linkField, 'store_id', 'value'])
                    ->where('attribute_id = ?', $statusAttributeId)
                    ->where("{$linkField} IN (?)", $queryProductIds)
                    ->where('store_id IN (?)', $allStoreIds);
                
                $statusResults = $connection->fetchAll($statusSelect);
                
                $rawStatus = [];
                foreach ($statusResults as $row) {
                    $linkId = $row[$linkField];
                    $productId = ($linkField === 'row_id') ? ($rowToEntityMap[$linkId] ?? null) : $linkId;
                    if ($productId !== null) {
                        $rawStatus[$productId][$row['store_id']] = (int)$row['value'];
                    }
                }
                
                foreach (array_values($allChildIds) as $productId) {
                    $adminStatus = $rawStatus[$productId][0] ?? null;
                    foreach ($sortedStoreIds as $storeId) {
                        $storeStatus = $rawStatus[$productId][$storeId] ?? null;
                        $productStatusByStore[$productId][$storeId] = $storeStatus !== null ? $storeStatus : $adminStatus;
                    }
                }
            }
            
            // Load prices per store: [childId][storeId] = price
            // Single query for all stores (admin + store-specific), then COALESCE in PHP
            $priceTable = $connection->getTableName('catalog_product_entity_decimal');
            $childPricesByStore = [];
            
            $allStoreIdsForPrice = array_merge([0], $sortedStoreIds); // Include admin (0) for fallback
            $priceSelect = $connection->select()
                ->from(
                    $priceTable,
                    [$linkField, 'store_id', 'value']
                )
                ->where('attribute_id = ?', $priceAttributeId)
                ->where("{$linkField} IN (?)", $queryProductIds)
                ->where('store_id IN (?)', $allStoreIdsForPrice);
            
            $priceResults = $connection->fetchAll($priceSelect);
            
            // Build raw price data: [productId][storeId] = value
            $rawPrices = [];
            foreach ($priceResults as $row) {
                $linkId = $row[$linkField];
                $productId = ($linkField === 'row_id') ? ($rowToEntityMap[$linkId] ?? null) : $linkId;
                if ($productId !== null) {
                    $rawPrices[$productId][$row['store_id']] = $row['value'];
                }
            }
            
            // Apply COALESCE logic in PHP and filter by status/website
            foreach (array_values($allChildIds) as $productId) {
                $adminPrice = $rawPrices[$productId][0] ?? null; // store_id=0 is admin
                foreach ($sortedStoreIds as $storeId) {
                    // Skip if product is not enabled in this store
                    $productStatus = $productStatusByStore[$productId][$storeId] ?? null;
                    if ($productStatus !== null && $productStatus !== \Magento\Catalog\Model\Product\Attribute\Source\Status::STATUS_ENABLED) {
                        continue;
                    }
                    
                    // Skip if product is not assigned to this store's website
                    $websiteId = $storeWebsiteMap[$storeId] ?? null;
                    if ($websiteId !== null) {
                        $assignedWebsites = $productWebsites[$productId] ?? [];
                        if (!in_array($websiteId, $assignedWebsites)) {
                            continue;
                        }
                    }
                    
                    // COALESCE: store-specific value ?? admin value
                    $storePrice = $rawPrices[$productId][$storeId] ?? null;
                    $price = $storePrice !== null ? $storePrice : $adminPrice;
                    
                    if ($price !== null && $price > 0) {
                        $childPricesByStore[$productId][$storeId] = (float)$price;
                    }
                }
            }
            
            // Compute min/max per store for each parent
            foreach ($parentChildIds as $parentId => $childIds) {
                $priceDictionary = [];  // For ec_price (always set to min)
                $minDictionary = [];    // For ec_variant_price_min (only when range exists)
                $maxDictionary = [];    // For ec_variant_price_max (only when range exists)
                $hasRange = false;      // Track if any store has a price range
                
                foreach ($sortedStoreIds as $storeId) {
                    $storeCode = $storeCodeMap[$storeId] ?? null;
                    if (!$storeCode) continue;
                    
                    $storePrices = [];
                    foreach ($childIds as $childId) {
                        if (isset($childPricesByStore[$childId][$storeId])) {
                            $storePrices[] = $childPricesByStore[$childId][$storeId];
                        }
                    }
                    
                    if (!empty($storePrices)) {
                        $minPrice = round(min($storePrices), 2);
                        $maxPrice = round(max($storePrices), 2);
                        
                        // Always set price dictionary (for ec_price)
                        if ($storeId === $primaryStoreId) {
                            $priceDictionary[''] = $minPrice;
                        }
                        $priceDictionary[$storeCode] = $minPrice;
                        
                        // Only set min/max dictionaries if there's a price range
                        // Use epsilon comparison for floating-point safety
                        if (abs($minPrice - $maxPrice) > 0.001) {
                            $hasRange = true;
                            if ($storeId === $primaryStoreId) {
                                $minDictionary[''] = $minPrice;
                                $maxDictionary[''] = $maxPrice;
                            }
                            $minDictionary[$storeCode] = $minPrice;
                            $maxDictionary[$storeCode] = $maxPrice;
                        }
                    }
                }
                
                // Only add if we have price values
                if (!empty($priceDictionary)) {
                    $result[$parentId] = [
                        'price' => $priceDictionary,
                        'min' => $hasRange ? $minDictionary : null,
                        'max' => $hasRange ? $maxDictionary : null
                    ];
                }
            }
            
        } catch (\Exception $e) {
            $this->coveoLogger->error("Error computing variant price dictionaries: " . $e->getMessage());
        }
        
        return $result;
    }

    /**
     * Bulk preload dictionary field values for a batch of products (PERFORMANCE OPTIMIZATION)
     * This replaces N×M×K individual productRepository calls with bulk SQL queries
     * where N=products, M=stores, K=dictionary fields
     * 
     * @param array $productIds Array of product entity IDs to load dictionary values for
     * @return void
     */
    public function preloadDictionaryValues(array $productIds)
    {
        $startTime = microtime(true);
        
        // Get dictionary fields (strip cat_ prefix for attribute lookup)
        $dictionaryFieldsWithPrefix = $this->getDictionaryFields();
        if (empty($dictionaryFieldsWithPrefix) || empty($productIds)) {
            $this->dictionaryCacheLoaded = true;
            return;
        }
        
        // Strip cat_ prefix to get actual attribute codes
        $dictionaryFields = [];
        foreach ($dictionaryFieldsWithPrefix as $field) {
            if (strpos($field, self::CAT) === 0) {
                $dictionaryFields[] = substr($field, strlen(self::CAT));
            } else {
                $dictionaryFields[] = $field;
            }
        }
        
        $dictionaryStoreIds = $this->getDictionaryStores();
        $primaryStoreId = $this->getPrimaryStoreId();
        $sortedStoreIds = array_unique(array_merge([$primaryStoreId], $dictionaryStoreIds));
        
        // Clear previous cache
        $this->dictionaryCache = [];
        
        // Build store code map
        $storeCodeMap = [];
        foreach ($sortedStoreIds as $storeId) {
            try {
                $store = $this->storeManager->getStore($storeId);
                $storeCodeMap[$storeId] = $store->getCode();
            } catch (\Exception $e) {
                continue;
            }
        }
        
        // Wrap database operations in try-catch for resilience
        // If bulk loading fails, the cached getter will fall back to the original per-product method
        try {
            $timings = [];
            $sectionStart = microtime(true);
            
            $connection = $this->resourceConnection->getConnection();
            
            // Detect link field (row_id for Commerce Cloud, entity_id for Open Source)
            $linkField = 'entity_id';
            try {
                $productTable = $connection->getTableName('catalog_product_entity');
                $columns = $connection->describeTable($productTable);
                if (isset($columns['row_id'])) {
                    $linkField = 'row_id';
                }
            } catch (\Exception $e) {
                $linkField = 'entity_id';
            }
            
            // If using row_id, map entity_id to row_id
            $entityToRowMap = [];
            $queryProductIds = $productIds;
            if ($linkField === 'row_id') {
                $productTable = $connection->getTableName('catalog_product_entity');
                $select = $connection->select()
                    ->from($productTable, ['entity_id', 'row_id'])
                    ->where('entity_id IN (?)', $productIds);
                $results = $connection->fetchAll($select);
                foreach ($results as $row) {
                    $entityToRowMap[$row['entity_id']] = $row['row_id'];
                }
                $queryProductIds = array_values($entityToRowMap);
                if (empty($queryProductIds)) {
                    $this->dictionaryCacheLoaded = true;
                    return;
                }
            }
            $timings['entity_row_map'] = round((microtime(true) - $sectionStart) * 1000);
            $sectionStart = microtime(true);
            
            // Get attribute metadata (including frontend_input and source_model for boolean detection)
            $attributeTable = $connection->getTableName('eav_attribute');
            $entityTypeTable = $connection->getTableName('eav_entity_type');
            
            $attributeSelect = $connection->select()
                ->from(['a' => $attributeTable], ['attribute_id', 'attribute_code', 'backend_type', 'frontend_input', 'source_model'])
                ->join(['et' => $entityTypeTable], 'a.entity_type_id = et.entity_type_id', [])
                ->where('et.entity_type_code = ?', 'catalog_product')
                ->where('a.attribute_code IN (?)', $dictionaryFields);
            
            $attributes = $connection->fetchAll($attributeSelect);
            
            if (empty($attributes)) {
                $this->dictionaryCacheLoaded = true;
                return;
            }
            
            // Group attributes by backend type
            $attributesByType = [];
            foreach ($attributes as $attr) {
                $backendType = $attr['backend_type'];
                if (!in_array($backendType, ['varchar', 'int', 'decimal', 'text', 'datetime'])) {
                    continue;
                }
                $attributesByType[$backendType][] = $attr;
            }
            
            // Early return if no attributes have supported backend types
            if (empty($attributesByType)) {
                $this->dictionaryCacheLoaded = true;
                return;
            }
            $timings['attribute_metadata'] = round((microtime(true) - $sectionStart) * 1000);
            $sectionStart = microtime(true);
            
            // Initialize cache structure
            foreach ($productIds as $productId) {
                $this->dictionaryCache[$productId] = [];
                foreach ($dictionaryFields as $field) {
                    $this->dictionaryCache[$productId][$field] = [];
                }
            }
            
            // Create reverse mapping for row_id to entity_id (needed for multiple sections)
            $rowToEntityMap = ($linkField === 'row_id') ? array_flip($entityToRowMap) : [];
            
            // Bulk load product-website assignments for filtering
            $productWebsiteTable = $connection->getTableName('catalog_product_website');
            $productWebsiteSelect = $connection->select()
                ->from($productWebsiteTable, ['product_id', 'website_id'])
                ->where('product_id IN (?)', $productIds);
            $productWebsiteResults = $connection->fetchAll($productWebsiteSelect);
            
            $productWebsites = [];
            foreach ($productWebsiteResults as $row) {
                $productWebsites[$row['product_id']][] = (int)$row['website_id'];
            }
            $timings['website_assignments'] = round((microtime(true) - $sectionStart) * 1000);
            $sectionStart = microtime(true);
            
            // Build store-to-website map
            $storeWebsiteMap = [];
            foreach ($sortedStoreIds as $storeId) {
                try {
                    $store = $this->storeManager->getStore($storeId);
                    $storeWebsiteMap[$storeId] = (int)$store->getWebsiteId();
                } catch (\Exception $e) {
                    continue;
                }
            }
            
            // Bulk load product status per store (status attribute_id is typically 97, but we'll look it up)
            $statusAttributeSelect = $connection->select()
                ->from(['a' => $connection->getTableName('eav_attribute')], ['attribute_id'])
                ->join(
                    ['et' => $connection->getTableName('eav_entity_type')],
                    'a.entity_type_id = et.entity_type_id',
                    []
                )
                ->where('et.entity_type_code = ?', 'catalog_product')
                ->where('a.attribute_code = ?', 'status');
            $statusAttributeId = $connection->fetchOne($statusAttributeSelect);
            
            // Load status values per product per store with single query (instead of N queries per store)
            // Query all status values (admin + store-specific) in one query, then COALESCE in PHP
            $productStatusByStore = [];
            if ($statusAttributeId) {
                $statusTable = $connection->getTableName('catalog_product_entity_int');
                $allStoreIds = array_merge([0], $sortedStoreIds); // Include admin (0) for fallback
                
                $statusSelect = $connection->select()
                    ->from(
                        $statusTable,
                        [$linkField, 'store_id', 'value']
                    )
                    ->where('attribute_id = ?', $statusAttributeId)
                    ->where("{$linkField} IN (?)", $queryProductIds)
                    ->where('store_id IN (?)', $allStoreIds);
                
                $statusResults = $connection->fetchAll($statusSelect);
                
                // Build raw status data: [productId][storeId] = value
                $rawStatus = [];
                foreach ($statusResults as $row) {
                    $linkId = $row[$linkField];
                    $productId = ($linkField === 'row_id') ? ($rowToEntityMap[$linkId] ?? null) : $linkId;
                    if ($productId !== null) {
                        $rawStatus[$productId][$row['store_id']] = (int)$row['value'];
                    }
                }
                
                // Apply COALESCE logic in PHP: store-specific value ?? admin value
                foreach ($productIds as $productId) {
                    $adminStatus = $rawStatus[$productId][0] ?? null; // store_id=0 is admin
                    foreach ($sortedStoreIds as $storeId) {
                        $storeStatus = $rawStatus[$productId][$storeId] ?? null;
                        $productStatusByStore[$productId][$storeId] = $storeStatus !== null ? $storeStatus : $adminStatus;
                    }
                }
            }
            $timings['status_loading'] = round((microtime(true) - $sectionStart) * 1000);
            $sectionStart = microtime(true);
            
            // Query each backend type table for each store
            $attributeQueryCount = 0;
            foreach ($sortedStoreIds as $storeId) {
                $storeCode = $storeCodeMap[$storeId] ?? null;
                if (!$storeCode) continue;
                
                $websiteId = $storeWebsiteMap[$storeId] ?? null;
                $isPrimaryStore = ($storeId === $primaryStoreId);
                
                foreach ($attributesByType as $backendType => $attrs) {
                    $valueTable = $connection->getTableName('catalog_product_entity_' . $backendType);
                    
                    $attributeIds = array_column($attrs, 'attribute_id');
                    $attributeCodeMap = array_column($attrs, 'attribute_code', 'attribute_id');
                    // Build frontend_input and source_model maps to detect boolean attributes
                    $attributeFrontendInputMap = array_column($attrs, 'frontend_input', 'attribute_id');
                    $attributeSourceModelMap = array_column($attrs, 'source_model', 'attribute_id');
                    
                    // Query with COALESCE for store-specific values falling back to admin (store_id=0)
                    $select = $connection->select()
                        ->from(
                            ['def' => $valueTable],
                            [
                                'link_id' => 'def.' . $linkField,
                                'attribute_id' => 'def.attribute_id',
                                'value' => new \Zend_Db_Expr('COALESCE(store.value, def.value)')
                            ]
                        )
                        ->joinLeft(
                            ['store' => $valueTable],
                            "def.{$linkField} = store.{$linkField} AND def.attribute_id = store.attribute_id AND store.store_id = " . (int)$storeId,
                            []
                        )
                        ->where('def.store_id = 0')
                        ->where("def.{$linkField} IN (?)", $queryProductIds)
                        ->where('def.attribute_id IN (?)', $attributeIds);
                    
                    $results = $connection->fetchAll($select);
                    $attributeQueryCount++;
                    
                    foreach ($results as $row) {
                        $linkId = $row['link_id'];
                        // Convert row_id back to entity_id if needed
                        $productId = ($linkField === 'row_id') ? ($rowToEntityMap[$linkId] ?? null) : $linkId;
                        if ($productId === null) continue;
                        
                        $attributeCode = $attributeCodeMap[$row['attribute_id']] ?? null;
                        $value = $row['value'];
                        
                        if (!$attributeCode || !isset($this->dictionaryCache[$productId][$attributeCode])) {
                            continue;
                        }
                        
                        // Skip if product is not enabled in this store (status != 1)
                        $productStatus = $productStatusByStore[$productId][$storeId] ?? null;
                        if ($productStatus !== null && $productStatus !== \Magento\Catalog\Model\Product\Attribute\Source\Status::STATUS_ENABLED) {
                            continue;
                        }
                        
                        // Skip if product is not assigned to this store's website
                        if ($websiteId !== null) {
                            $assignedWebsites = $productWebsites[$productId] ?? [];
                            if (!in_array($websiteId, $assignedWebsites)) {
                                continue;
                            }
                        }
                        
                        // Format value
                        $formattedValue = null;
                        if ($value !== null && $value !== '') {
                            // Check if this is a boolean attribute (frontend_input=boolean OR source_model contains Boolean)
                            $frontendInput = $attributeFrontendInputMap[$row['attribute_id']] ?? null;
                            $sourceModel = $attributeSourceModelMap[$row['attribute_id']] ?? null;
                            $isBooleanAttribute = ($frontendInput === 'boolean') || 
                                ($sourceModel && stripos($sourceModel, 'Boolean') !== false);
                            
                            if ($isBooleanAttribute) {
                                $formattedValue = $this->normalizeBooleanValue($value);
                            } elseif (is_numeric($value)) {
                                $formattedValue = (float)number_format((float)$value, 2, '.', '');
                            } else {
                                $formattedValue = $value;
                            }
                        }
                        
                        // Add to dictionary cache - SQL COALESCE already handled fallback to admin (store_id=0)
                        $this->dictionaryCache[$productId][$attributeCode][$storeCode] = $formattedValue;
                        
                        // For primary store, also add "" key for compatibility
                        if ($isPrimaryStore) {
                            $this->dictionaryCache[$productId][$attributeCode][''] = $formattedValue;
                        }
                    }
                }
            }
            $timings['attribute_values'] = round((microtime(true) - $sectionStart) * 1000);
            
            $this->dictionaryCacheLoaded = true;
            
            $elapsed = round((microtime(true) - $startTime) * 1000);
            $timingDetails = implode(', ', array_map(
                fn($k, $v) => "{$k}={$v}ms",
                array_keys($timings),
                array_values($timings)
            ));
            $this->coveoLogger->info(
                "[PERF] preloadDictionaryValues: Loaded " . count($dictionaryFields) . " fields for " . 
                count($productIds) . " products across " . count($sortedStoreIds) . " stores in {$elapsed}ms " .
                "({$attributeQueryCount} queries) - Breakdown: {$timingDetails}"
            );
            
        } catch (\Exception $e) {
            // Log error and ensure fallback to original method
            $this->coveoLogger->error(
                "Failed to preload dictionary values: " . $e->getMessage() . 
                " - falling back to per-product lookups"
            );
            $this->dictionaryCache = [];
            $this->dictionaryCacheLoaded = false;
            return;
        }
    }

    /**
     * Get dictionary field value from cache (for use after preloadDictionaryValues)
     * Falls back to original getDictionaryFieldValue if cache not loaded
     *
     * @param int $productId
     * @param string $attributeCode
     * @return array|null
     */
    public function getDictionaryFieldValueCached($productId, $attributeCode)
    {
        // If cache is loaded, use it
        if ($this->dictionaryCacheLoaded && isset($this->dictionaryCache[$productId][$attributeCode])) {
            $dictionary = $this->dictionaryCache[$productId][$attributeCode];
            
            // Return null if empty or all values are null
            if (empty($dictionary)) {
                return null;
            }
            
            $hasNonNullValue = false;
            foreach ($dictionary as $value) {
                if ($value !== null) {
                    $hasNonNullValue = true;
                    break;
                }
            }
            
            return $hasNonNullValue ? $dictionary : null;
        }
        
        // Fall back to original method if cache not loaded
        return $this->getDictionaryFieldValue($productId, $attributeCode);
    }

    /**
     * Clear the dictionary cache (call between batches if store changes)
     *
     * @return void
     */
    public function clearDictionaryCache()
    {
        $this->dictionaryCache = [];
        $this->dictionaryCacheLoaded = false;
    }

    /**
     * Build SEO-friendly product URL using url_key
     * Format: base_url + url_key + url_suffix (e.g., https://example.com/my-product.html)
     *
     * @param \Magento\Catalog\Model\Product $product
     * @return string
     */
    public function buildProductSeoUrl($product)
    {
        $storeId = $product->getStoreId() ?: $this->storeManager->getStore()->getId();
        $urlKey = $product->getData(self::URL_KEY);
        
        if (!$urlKey) {
            // Fallback to standard product URL if no url_key
            return $this->getProductUrl($product);
        }
        
        try {
            $store = $this->storeManager->getStore($storeId);
            $baseUrl = rtrim($store->getBaseUrl(\Magento\Framework\UrlInterface::URL_TYPE_WEB), '/');
            $urlSuffix = $this->scopeConfig->getValue(
                'catalog/seo/product_url_suffix',
                ScopeInterface::SCOPE_STORE,
                $storeId
            );
            
            return $baseUrl . '/' . $urlKey . ($urlSuffix ?: '');
        } catch (\Exception $e) {
            $this->coveoLogger->debug("Failed to build SEO URL for product: " . $e->getMessage());
            return $this->getProductUrl($product);
        }
    }

    /**
     * Get Product collection
     *
     * @param int|null $storeId
     * @return array
     */
    public function getProducts($storeId = null)
    {
        try {
            $collection = $this->productCollectionFactory->create();
            $collection->addAttributeToSelect('*');
            if ($storeId) {
                $collection->addStoreFilter($storeId);
            }
            
            // Filter by enabled status if configured
            if ($this->getSyncEnabledOnly()) {
                $collection->addAttributeToFilter(
                    'status',
                    \Magento\Catalog\Model\Product\Attribute\Source\Status::STATUS_ENABLED
                );
            }
            
            // Commerce Cloud uses staging tables with multiple rows per entity_id (different row_id values)
            // We filter for currently active versions where updated_in = 2147483647 (max 32-bit int)
            // This means the version is currently active with no scheduled expiration
            // This prevents "Item with the same ID already exists" errors from duplicate entity_ids
            // and ensures we only index the live/active version of each product
            // Only apply this filter if the updated_in column exists (Commerce Cloud only, not Open Source)
            $connection = $collection->getResource()->getConnection();
            $tableName = $collection->getResource()->getEntityTable();
            if ($connection->tableColumnExists($tableName, 'updated_in')) {
                $collection->getSelect()->where('e.updated_in = ?', 2147483647);
            }
            
            // Apply test product limit if configured in Debug settings AND debug mode is enabled
            // This is a safety measure to prevent accidental production use
            if ($this->getDebugMode()) {
                $testLimit = $this->getTestProductLimit();
                if ($testLimit) {
                    $this->coveoLogger->info("Test mode: Limiting sync to {$testLimit} products (Debug mode enabled)");
                    $idsSelect = clone $collection->getSelect();
                    $idsSelect->reset(\Zend_Db_Select::COLUMNS)->columns('e.entity_id')->limit($testLimit);
                    $productIds = $connection->fetchCol($idsSelect);
                    if (!empty($productIds)) {
                        $collection->addFieldToFilter('entity_id', ['in' => $productIds]);
                    }
                }
            }
            
            return $collection;
        } catch (\Exception $e) {
            $this->coveoLogger->error($e->getMessage());
            $this->getSendEmail($e->getMessage(),self::ERROR, null);
        }
    }

    /**
     * Get Product collection by sku
     * @param string $productSku
     * @param int|null $storeId
     * @return array
     */
    public function getProductsBySku($productSku, $storeId = null)
    {
        try {
            $collection = $this->productCollectionFactory->create();
            $collection->addAttributeToSelect('*');
            $collection->addFieldToFilter(self::SKU, $productSku);
            if ($storeId) {
                $collection->addStoreFilter($storeId);
            }
            return $collection;
        } catch (\Exception $e) {
            $this->coveoLogger->error($e->getMessage());
            $this->getSendEmail($e->getMessage(),self::ERROR, null);
        }
    }

    /**
     * get stock status
     *
     * @param int $productId
     * @return string "1" if in stock, "0" if out of stock
     */
    public function getStockStatus($productId)
    {
        try {
            $stockItem = $this->stockRegistry->getStockItem($productId);
            $isInStock = $stockItem ? $stockItem->getIsInStock() : false;
            return $isInStock ? '1' : '0';
        } catch (\Exception $e) {
            $this->coveoLogger->error($e->getMessage());
            $this->getSendEmail($e->getMessage(),self::ERROR, null);
            return '0';
        }
    }

    /**
     * Preload all categories for a batch of products (PERFORMANCE OPTIMIZATION)
     * This eliminates N+1 queries by loading all categories and their parents in bulk
     *
     * @param \Magento\Catalog\Model\ResourceModel\Product\Collection $productCollection
     * @param int|null $storeId
     * @return void
     */
    public function preloadCategoriesForProducts($productCollection, $storeId = null)
    {
        try {
            $storeId = $storeId ?: $this->storeManager->getStore()->getId();
            
            // Clear previous cache if store changed
            if ($this->categoryCacheStoreId !== $storeId) {
                $this->clearCategoryCache();
            }
            
            // Collect all category IDs from all products in the batch
            $allCategoryIds = [];
            foreach ($productCollection as $product) {
                $categoryIds = $product->getCategoryIds();
                if (!empty($categoryIds)) {
                    foreach ($categoryIds as $catId) {
                        $allCategoryIds[$catId] = $catId;
                    }
                }
            }
            
            if (empty($allCategoryIds)) {
                $this->categoryCacheLoaded = true;
                $this->categoryCacheStoreId = $storeId;
                return;
            }
            
            // Start store emulation once for the entire batch
            $initialEnvironment = $this->appEmulation->startEnvironmentEmulation(
                $storeId, 
                \Magento\Framework\App\Area::AREA_FRONTEND, 
                true
            );
            
            // Load all product categories in a single query
            $categoryCollection = $this->categoryCollectionFactory->create();
            $categoryCollection->addAttributeToSelect('*');
            $categoryCollection->addUrlRewriteToResult();
            $categoryCollection->setStoreId($storeId);
            $categoryCollection->addIsActiveFilter();
            $categoryCollection->addAttributeToFilter(self::ENTITY_ID, ['in' => array_values($allCategoryIds)]);
            
            // Collect all parent IDs we need to load
            $allParentIds = [];
            foreach ($categoryCollection as $category) {
                $parentIds = $category->getParentIds();
                if (!empty($parentIds)) {
                    foreach ($parentIds as $parentId) {
                        if ($parentId > 2 && !isset($allCategoryIds[$parentId])) {
                            $allParentIds[$parentId] = $parentId;
                        }
                    }
                }
                // Cache this category
                $this->categoryCache[$category->getId()] = [
                    'name' => $category->getName(),
                    'url' => $category->getUrl(),
                    'parent_ids' => $category->getParentIds(),
                    'category' => $category,
                    'request_path' => $category->getRequestPath()
                ];
            }
            
            // Load all parent categories that weren't in the product's direct categories
            if (!empty($allParentIds)) {
                $parentCollection = $this->categoryCollectionFactory->create();
                $parentCollection->addAttributeToSelect('*');
                $parentCollection->addUrlRewriteToResult();
                $parentCollection->setStoreId($storeId);
                $parentCollection->addIsActiveFilter();
                $parentCollection->addAttributeToFilter(self::ENTITY_ID, ['in' => array_values($allParentIds)]);
                
                foreach ($parentCollection as $parentCat) {
                    $this->categoryCache[$parentCat->getId()] = [
                        'name' => $parentCat->getName(),
                        'url' => $parentCat->getUrl(),
                        'parent_ids' => $parentCat->getParentIds(),
                        'category' => $parentCat,
                        'request_path' => $parentCat->getRequestPath()
                    ];
                }
            }
            
            $this->appEmulation->stopEnvironmentEmulation($initialEnvironment);
            
            $this->categoryCacheLoaded = true;
            $this->categoryCacheStoreId = $storeId;
            
            $this->coveoLogger->info(
                "Category cache loaded: " . count($this->categoryCache) . " categories for " . 
                count($allCategoryIds) . " product category assignments"
            );
            
        } catch (\Exception $e) {
            $this->coveoLogger->error("Error preloading categories: " . $e->getMessage());
            // If preload fails, getCategoryName will fall back to individual queries
            $this->categoryCacheLoaded = false;
        }
    }

    /**
     * Clear the category cache (call between batches if needed)
     *
     * @return void
     */
    public function clearCategoryCache()
    {
        $this->categoryCache = [];
        $this->categoryCacheLoaded = false;
        $this->categoryCacheStoreId = null;
    }

    /**
     * Preload attribute options for all configured product attributes
     * This caches attribute metadata and option values to avoid repeated lookups
     *
     * @param int|null $storeId
     * @return void
     */
    public function preloadAttributeOptions($storeId = null)
    {
        if ($this->attributeCacheLoaded) {
            return;
        }
        
        try {
            $storeId = $storeId ?: $this->storeManager->getStore()->getId();
            $productAttributes = $this->getProductAttributes();
            
            if (empty($productAttributes)) {
                $this->attributeCacheLoaded = true;
                return;
            }
            
            $attributeCodes = explode(',', $productAttributes);
            // Add visibility which is always processed
            $attributeCodes[] = self::VISIBILITY;
            $attributeCodes = array_unique($attributeCodes);
            
            $connection = $this->resourceConnection->getConnection();
            
            // Load attribute metadata and identify select/multiselect attributes
            $selectAttributes = [];
            foreach ($attributeCodes as $attributeCode) {
                $attributeCode = trim($attributeCode);
                if (empty($attributeCode)) {
                    continue;
                }
                
                // Get attribute metadata from eav_attribute
                $select = $connection->select()
                    ->from(
                        ['ea' => $connection->getTableName('eav_attribute')],
                        ['attribute_id', 'attribute_code', 'frontend_input', 'source_model']
                    )
                    ->join(
                        ['et' => $connection->getTableName('eav_entity_type')],
                        'ea.entity_type_id = et.entity_type_id',
                        []
                    )
                    ->where('et.entity_type_code = ?', 'catalog_product')
                    ->where('ea.attribute_code = ?', $attributeCode);
                
                $attrData = $connection->fetchRow($select);
                
                if ($attrData) {
                    $usesSource = in_array($attrData['frontend_input'], ['select', 'multiselect'], true);
                    $this->attributeMetadataCache[$attributeCode] = [
                        'attribute_id' => $attrData['attribute_id'],
                        'frontend_input' => $attrData['frontend_input'],
                        'uses_source' => $usesSource,
                        'source_model' => $attrData['source_model']
                    ];
                    
                    // Determine if this attribute uses EAV option tables
                    // Include: no source_model OR Source\Table (both use eav_attribute_option tables)
                    $sourceModel = $attrData['source_model'] ?? '';
                    $usesEavOptionTables = empty($sourceModel) || 
                        strpos($sourceModel, 'Source\\Table') !== false ||
                        $sourceModel === 'Magento\Eav\Model\Entity\Attribute\Source\Table';
                    
                    if ($usesSource && $usesEavOptionTables) {
                        // Standard EAV options OR Source\Table (both use eav_attribute_option tables)
                        $selectAttributes[$attributeCode] = $attrData['attribute_id'];
                    } elseif ($usesSource && !empty($sourceModel)) {
                        // Cache well-known source model options statically
                        $sourceModelOptions = $this->getWellKnownSourceModelOptions($sourceModel);
                        if ($sourceModelOptions !== null) {
                            $this->attributeOptionsCache[$attributeCode] = $sourceModelOptions;
                        }
                        // Note: Attributes with uncached source_model will fall back to getAttributeText()
                    }
                }
            }
            
            // Bulk load option values for select/multiselect attributes
            if (!empty($selectAttributes)) {
                $attributeIds = array_values($selectAttributes);
                
                // Load option values with store-specific labels
                $select = $connection->select()
                    ->from(
                        ['eao' => $connection->getTableName('eav_attribute_option')],
                        ['attribute_id', 'option_id']
                    )
                    ->joinLeft(
                        ['eaov_store' => $connection->getTableName('eav_attribute_option_value')],
                        'eao.option_id = eaov_store.option_id AND eaov_store.store_id = ' . (int)$storeId,
                        []
                    )
                    ->joinLeft(
                        ['eaov_default' => $connection->getTableName('eav_attribute_option_value')],
                        'eao.option_id = eaov_default.option_id AND eaov_default.store_id = 0',
                        []
                    )
                    ->columns([
                        'value' => new \Zend_Db_Expr('COALESCE(eaov_store.value, eaov_default.value)')
                    ])
                    ->where('eao.attribute_id IN (?)', $attributeIds);
                
                $options = $connection->fetchAll($select);
                
                // Build attribute code to option_id => label mapping
                $attrIdToCode = array_flip($selectAttributes);
                foreach ($options as $option) {
                    $attrCode = $attrIdToCode[$option['attribute_id']] ?? null;
                    if ($attrCode && $option['value'] !== null) {
                        if (!isset($this->attributeOptionsCache[$attrCode])) {
                            $this->attributeOptionsCache[$attrCode] = [];
                        }
                        $this->attributeOptionsCache[$attrCode][$option['option_id']] = $option['value'];
                    }
                }
            }
            
            $this->attributeCacheLoaded = true;
            $this->coveoLogger->info(
                "Attribute cache loaded: " . count($this->attributeMetadataCache) . " attributes, " .
                count($this->attributeOptionsCache) . " with cached options"
            );
            
        } catch (\Exception $e) {
            $this->coveoLogger->error("Error preloading attribute options: " . $e->getMessage());
            $this->attributeCacheLoaded = false;
        }
    }

    /**
     * Get attribute option label from cache (or fall back to standard method)
     *
     * @param mixed $product
     * @param string $attributeCode
     * @param mixed $value
     * @return mixed
     */
    public function getAttributeTextCached($product, $attributeCode, $value)
    {
        if ($value === null || $value === '') {
            return $value;
        }
        
        // If value is already an object (e.g., Magento\Framework\Phrase), convert to string
        // This handles cases like quantity_and_stock_status which returns Phrase objects
        if (is_object($value)) {
            return (string)$value;
        }
        
        // Check if we have cached metadata for this attribute
        if (isset($this->attributeMetadataCache[$attributeCode])) {
            $metadata = $this->attributeMetadataCache[$attributeCode];
            
            // If it's not a select/multiselect, return raw value
            if (!$metadata['uses_source']) {
                return $value;
            }
            
            // Check if we have cached options (standard EAV options)
            if (isset($this->attributeOptionsCache[$attributeCode])) {
                // Handle multiselect (comma-separated values)
                if ($metadata['frontend_input'] === 'multiselect' && strpos($value, ',') !== false) {
                    $optionIds = explode(',', $value);
                    $labels = [];
                    foreach ($optionIds as $optionId) {
                        $optionId = trim($optionId);
                        if (isset($this->attributeOptionsCache[$attributeCode][$optionId])) {
                            $labels[] = $this->attributeOptionsCache[$attributeCode][$optionId];
                        }
                    }
                    return !empty($labels) ? implode(', ', $labels) : $value;
                }
                
                // Single select
                if (isset($this->attributeOptionsCache[$attributeCode][$value])) {
                    return $this->attributeOptionsCache[$attributeCode][$value];
                }
            }
            
            // Has custom source model - try standard method but handle errors
            if (!empty($metadata['source_model'])) {
                try {
                    if (method_exists($product, 'getAttributeText')) {
                        $text = $product->getAttributeText($attributeCode);
                        if ($text !== false && $text !== null) {
                            return $text;
                        }
                        return $value;
                    }
                } catch (\Exception $e) {
                    // Fall through to return raw value
                }
                return $value;
            }
        }
        
        // Fall back to standard Magento method (no metadata cached)
        try {
            if (method_exists($product, 'getAttributeText')) {
                $text = $product->getAttributeText($attributeCode);
                if ($text !== false && $text !== null) {
                    return $text;
                }
                return $value;
            }
        } catch (\Exception $e) {
            // Fall through to return raw value
        }
        return $value;
    }

    /**
     * Format attribute source value using cache when possible
     *
     * @param mixed $product
     * @param string $attributeCode
     * @param mixed $value
     * @return mixed
     */
    public function formatAttributeValueCached($product, $attributeCode, $value)
    {
        // Handle null or empty string
        if ($value === null || $value === '') {
            return null;
        }
        
        // Check if we have cached metadata for this attribute
        if (isset($this->attributeMetadataCache[$attributeCode])) {
            $metadata = $this->attributeMetadataCache[$attributeCode];
            
            // Handle boolean attributes - normalize to "0"/"1"
            // Check boolean first so PHP false gets normalized to "0" instead of returning null
            if ($metadata['frontend_input'] === 'boolean' || 
                (isset($metadata['source_model']) && stripos($metadata['source_model'], 'Boolean') !== false)) {
                return $this->normalizeBooleanValue($value);
            }
            
            // Handle boolean false (returned by getAttributeText when no value exists)
            // Only check after boolean attribute handling above
            if ($value === false) {
                return null;
            }
            
            // If it's not a select/multiselect, return raw value
            if (!$metadata['uses_source']) {
                return $value;
            }
            
            // Use cached option lookup
            return $this->getAttributeTextCached($product, $attributeCode, $value);
        }
        
        // Fall back to original method
        return $this->formatAttributeSourceValue($product, $attributeCode, $value);
    }

    /**
     * Clear the attribute cache
     *
     * @return void
     */
    public function clearAttributeCache()
    {
        $this->attributeOptionsCache = [];
        $this->attributeMetadataCache = [];
        $this->attributeCacheLoaded = false;
    }

    /**
     * Get static option mappings for well-known Magento source models
     * These are standard Magento options that don't change, so we can hardcode them
     *
     * @param string $sourceModel The source model class name
     * @return array|null Array of option_id => label, or null if not a known source model
     */
    protected function getWellKnownSourceModelOptions($sourceModel)
    {
        // Static mappings for common Magento source models
        // These option IDs are standard Magento values
        $knownSourceModels = [
            // Product Status
            'Magento\Catalog\Model\Product\Attribute\Source\Status' => [
                1 => 'Enabled',
                2 => 'Disabled'
            ],
            // Product Visibility
            'Magento\Catalog\Model\Product\Visibility' => [
                1 => 'Not Visible Individually',
                2 => 'Catalog',
                3 => 'Search',
                4 => 'Catalog, Search'
            ],
            // Tax Class - IDs are user-defined and vary between installations, so don't hardcode
            'Magento\Tax\Model\TaxClass\Source\Product' => null,
            // Boolean (Yes/No)
            'Magento\Eav\Model\Entity\Attribute\Source\Boolean' => [
                0 => 'No',
                1 => 'Yes'
            ],
            // Stock Status (for quantity_and_stock_status)
            'Magento\CatalogInventory\Model\Source\Stock' => [
                0 => 'Out of Stock',
                1 => 'In Stock'
            ],
            // Country of Manufacture
            'Magento\Catalog\Model\Product\Attribute\Source\Countryofmanufacture' => null, // Too many options, let it fall back
        ];
        
        return $knownSourceModels[$sourceModel] ?? null;
    }

    /**
     * Preload stock status for a batch of products (PERFORMANCE OPTIMIZATION)
     * This eliminates N individual stockRegistry calls by loading all stock data in bulk
     *
     * @param array $productIds Array of product entity IDs
     * @return void
     */
    public function preloadStockStatus(array $productIds)
    {
        if (empty($productIds)) {
            $this->stockCacheLoaded = true;
            return;
        }
        
        try {
            // Clear previous cache
            $this->stockStatusCache = [];
            
            $connection = $this->resourceConnection->getConnection();
            
            // Query cataloginventory_stock_status table directly for better performance
            // This table stores the computed stock status (is_in_stock) per product/stock
            $stockStatusTable = $connection->getTableName('cataloginventory_stock_status');
            
            $select = $connection->select()
                ->from($stockStatusTable, ['product_id', 'stock_status'])
                ->where('product_id IN (?)', $productIds)
                ->where('stock_id = ?', 1); // Default stock
            
            $results = $connection->fetchAll($select);
            
            // Build cache: set stock status for products found in results
            // Store as strings "1"/"0" to match getStockStatus() return type
            foreach ($results as $row) {
                $this->stockStatusCache[$row['product_id']] = $row['stock_status'] ? '1' : '0';
            }
            
            // Only set default for products not found in results
            foreach ($productIds as $productId) {
                if (!isset($this->stockStatusCache[$productId])) {
                    $this->stockStatusCache[$productId] = '0';
                }
            }
            
            $this->stockCacheLoaded = true;
            
        } catch (\Exception $e) {
            $this->coveoLogger->error("Error preloading stock status: " . $e->getMessage());
            $this->stockCacheLoaded = false;
        }
    }

    /**
     * Get stock status using cache when available
     *
     * @param int $productId
     * @return string "1" if in stock, "0" if out of stock
     */
    public function getStockStatusCached($productId)
    {
        // Use cache if available
        if ($this->stockCacheLoaded && isset($this->stockStatusCache[$productId])) {
            return $this->stockStatusCache[$productId];
        }
        
        // Fall back to original method
        return $this->getStockStatus($productId);
    }

    /**
     * Clear the stock status cache
     *
     * @return void
     */
    public function clearStockCache()
    {
        $this->stockStatusCache = [];
        $this->stockCacheLoaded = false;
    }

    /**
     * Get category name
     *
     * @param array $product
     * @return array
     */
    public function getCategoryName($product)
    {
        try {
            $categoryIds = $product->getCategoryIds();
            
            // Initialize dynamic category level arrays for names and URLs
            // This supports arbitrary nesting depth up to MAX_CATEGORY_DEPTH
            $categoryLevelNames = []; // Array of arrays: level => [paths at this level]
            $categoryLevelUrls = [];  // Array of arrays: level => [url paths at this level]
            for ($i = 1; $i <= self::MAX_CATEGORY_DEPTH; $i++) {
                $categoryLevelNames[$i] = [];
                $categoryLevelUrls[$i] = [];
            }
            
            // Initialize result array - populated dynamically below
            $categoryLevel = [];
            if (count($categoryIds) > 0) {
                $storeId = $product->getStoreId() ?: $this->storeManager->getStore()->getId();
                
                // Check if we can use the pre-loaded cache (PERFORMANCE PATH)
                // Use == for loose comparison to handle int/string type differences
                if ($this->categoryCacheLoaded && $this->categoryCacheStoreId == $storeId) {
                    return $this->getCategoryNameFromCache($categoryIds, $storeId);
                }
                
                // FALLBACK: Original implementation for when cache is not available
                $collection = $this->categoryCollectionFactory->create();
                $collection->addAttributeToSelect('*');
                $collection->addUrlRewriteToResult();
                $collection->addIsActiveFilter();
                
                // Apply configurable category filter if enabled
                // Note: Additional filtering via shouldIncludeCategory() is applied per-category below
                // for more complex conditions that can't be done at collection level
                $categories = $collection->addAttributeToFilter(self::ENTITY_ID, $categoryIds);
                $categoryArray = array();
                $categoryUrlArray = array();
                if ($categories->count() > 0) {
                    $initialEnvironment = $this->appEmulation->startEnvironmentEmulation($storeId, \Magento\Framework\App\Area::AREA_FRONTEND, true);
                    
                    // Batch load all parent categories to avoid N+1 query performance issues
                    // First, collect all unique parent category IDs from all product categories
                    // Note: We collect ALL parent IDs here and apply shouldIncludeCategory() filter later
                    // when building paths. This is intentional because:
                    // 1. shouldIncludeCategory() requires loaded category data (attributes)
                    // 2. Batch loading all potential parents (even some that may be filtered) is more
                    //    efficient than N+1 individual queries for each parent
                    // 3. addIsActiveFilter() on the collection handles the is_active check at DB level
                    $allParentIds = [];
                    foreach ($categories as $category) {
                        $parentIds = $category->getParentIds();
                        if (!empty($parentIds)) {
                            foreach ($parentIds as $parentId) {
                                // Skip root categories
                                if ($parentId > 2) {
                                    $allParentIds[$parentId] = $parentId;
                                }
                            }
                        }
                    }
                    
                    // Load all parent categories in a single query
                    // Filter attributes (like am_exclude_from_filter) are checked per-category below
                    $parentCategoriesMap = [];
                    if (!empty($allParentIds)) {
                        $parentCollection = $this->categoryCollectionFactory->create();
                        $parentCollection->addAttributeToSelect('*');
                        $parentCollection->addUrlRewriteToResult();
                        $parentCollection->setStoreId($storeId);
                        $parentCollection->addIsActiveFilter();
                        $parentCollection->addAttributeToFilter(self::ENTITY_ID, ['in' => array_values($allParentIds)]);
                        
                        foreach ($parentCollection as $parentCat) {
                            $parentCategoriesMap[$parentCat->getId()] = $parentCat;
                        }
                    }
                    
                    foreach ($categories as $category) {
                        if ($category->getEntityId() == 0 || $category->getEntityId() == 1 || $category->getEntityId() == 2) continue;
                        
                        // Apply configurable category filter
                        if (!$this->shouldIncludeCategory($category)) {
                            continue;
                        }
                        
                        $parentCategories = $category->getParentIds();
                        $urlCreator = $this->urlFactory->create();
                        $url = $urlCreator->getDirectUrl($category->getRequestPath());
                        $categoryName = '';
                        $categoryUrl = '';
                        $skipCategory = false; // Flag to skip entire category if any ancestor is excluded
                        if (count($parentCategories) > 0) {
                            foreach ($parentCategories as $parentCatId) {
                                if ($parentCatId == 0 || $parentCatId == 1 || $parentCatId == 2) continue;
                                
                                // Use pre-loaded parent category from batch query
                                if (!isset($parentCategoriesMap[$parentCatId])) {
                                    // Parent category not found in batch load (may not exist)
                                    continue;
                                }
                                $categoryData = $parentCategoriesMap[$parentCatId];
                                
                                // If any ancestor is excluded by filter, skip this entire category
                                // This prevents incomplete category paths (e.g., "Grandparent|Child" when Parent is excluded)
                                if (!$this->shouldIncludeCategory($categoryData)) {
                                    $skipCategory = true;
                                    break;
                                }
                                if ($categoryName) {
                                    $categoryName = $categoryName . '|' . $categoryData->getName();
                                    $categoryUrl = $categoryUrl . '|' .  $categoryData->getUrl();
                                } else {
                                    $categoryName = $categoryData->getName();
                                    $categoryUrl = $categoryData->getUrl();
                                }
                            }
                        }
                        
                        // Skip this category if any of its ancestors were excluded
                        if ($skipCategory) {
                            continue;
                        }
                        
                        if ($categoryName) {
                            $categoryList = $categoryName . '|' . $category->getName();
                            $categoryUrlList = $categoryUrl . '|' . $category->getUrl();
                        } else {
                            $categoryList = $category->getName();
                            $categoryUrlList = $category->getUrl();
                        }
                        $categoryArray[] = $categoryList;
                        $categoryUrlArray[] = $categoryUrlList;
                    }
                    // Parse category paths recursively for any depth
                    foreach ($categoryArray as $key => $categoryName) {
                        $catName = explode("|", $categoryName);
                        $catUrl = explode("|", $categoryUrlArray[$key]);
                        $depth = count($catName);
                        
                        // Build cumulative paths for each level (1 through depth)
                        // E.g., for "A|B|C|D", we build:
                        //   Level 1: "A"
                        //   Level 2: "A|B"
                        //   Level 3: "A|B|C"
                        //   Level 4: "A|B|C|D"
                        for ($level = 1; $level <= min($depth, self::MAX_CATEGORY_DEPTH); $level++) {
                            $namePath = implode('|', array_slice($catName, 0, $level));
                            $urlPath = implode('|', array_slice($catUrl, 0, $level));
                            $categoryLevelNames[$level][] = $namePath;
                            $categoryLevelUrls[$level][] = $urlPath;
                        }
                    }
                    
                    // De-duplicate and assign to result array for all levels
                    for ($level = 1; $level <= self::MAX_CATEGORY_DEPTH; $level++) {
                        if (empty($categoryLevelNames[$level])) {
                            continue; // Skip empty levels
                        }
                        
                        // Use constants for levels 1-3 (backward compatibility), dynamic keys for 4+
                        if ($level <= 3) {
                            $nameKey = constant('self::CAT_CATEGORY_LEVEL_' . $level . '_NAME');
                            $urlKey = constant('self::CAT_CATEGORY_LEVEL_' . $level . '_URL');
                        } else {
                            $nameKey = 'cat_category_level_' . $level . '_name';
                            $urlKey = 'cat_category_level_' . $level . '_url';
                        }
                        
                        $categoryLevel[$nameKey] = array_values(array_unique($categoryLevelNames[$level]));
                        $categoryLevel[$urlKey] = array_values(array_unique($categoryLevelUrls[$level]));
                    }
                    if (isset($initialEnvironment)) {
                        $this->appEmulation->stopEnvironmentEmulation($initialEnvironment);
                    }
                }
            }
            return $categoryLevel;
        } catch (\Exception $e) {
            $this->coveoLogger->error($e->getMessage());
            $this->getSendEmail($e->getMessage(),self::ERROR, null);
            // Return empty array structure to prevent null offset errors
            // Includes backward-compatible keys for levels 1-3
            return [
                self::CAT_CATEGORY_LEVEL_1_NAME => [],
                self::CAT_CATEGORY_LEVEL_2_NAME => [],
                self::CAT_CATEGORY_LEVEL_3_NAME => [],
                self::CAT_CATEGORY_LEVEL_1_URL => [],
                self::CAT_CATEGORY_LEVEL_2_URL => [],
                self::CAT_CATEGORY_LEVEL_3_URL => []
            ];
        }
    }

    /**
     * Get category name using pre-loaded cache (PERFORMANCE OPTIMIZED PATH)
     * This method is called when categories have been bulk-loaded via preloadCategoriesForProducts()
     *
     * @param array $categoryIds
     * @param int $storeId
     * @return array
     */
    protected function getCategoryNameFromCache($categoryIds, $storeId)
    {
        try {
            // Initialize dynamic category level arrays for names and URLs
            $categoryLevelNames = [];
            $categoryLevelUrls = [];
            for ($i = 1; $i <= self::MAX_CATEGORY_DEPTH; $i++) {
                $categoryLevelNames[$i] = [];
                $categoryLevelUrls[$i] = [];
            }
            
            $categoryLevel = [];
            $categoryArray = [];
            $categoryUrlArray = [];
            
            foreach ($categoryIds as $categoryId) {
                // Skip if category not in cache (may have been filtered out as inactive)
                if (!isset($this->categoryCache[$categoryId])) {
                    continue;
                }
                
                $cachedCategory = $this->categoryCache[$categoryId];
                $category = $cachedCategory['category'];
                
                // Skip root categories
                if ($categoryId == 0 || $categoryId == 1 || $categoryId == 2) {
                    continue;
                }
                
                // Apply configurable category filter
                if (!$this->shouldIncludeCategory($category)) {
                    continue;
                }
                
                $parentIds = $cachedCategory['parent_ids'] ?? [];
                $categoryName = '';
                $categoryUrl = '';
                $skipCategory = false;
                
                // Build category path from cached parents
                if (!empty($parentIds)) {
                    foreach ($parentIds as $parentCatId) {
                        if ($parentCatId == 0 || $parentCatId == 1 || $parentCatId == 2) {
                            continue;
                        }
                        
                        // Use cached parent category
                        if (!isset($this->categoryCache[$parentCatId])) {
                            continue;
                        }
                        
                        $parentCached = $this->categoryCache[$parentCatId];
                        $parentCategory = $parentCached['category'];
                        
                        // If any ancestor is excluded by filter, skip this entire category
                        if (!$this->shouldIncludeCategory($parentCategory)) {
                            $skipCategory = true;
                            break;
                        }
                        
                        if ($categoryName) {
                            $categoryName = $categoryName . '|' . $parentCached['name'];
                            $categoryUrl = $categoryUrl . '|' . $parentCached['url'];
                        } else {
                            $categoryName = $parentCached['name'];
                            $categoryUrl = $parentCached['url'];
                        }
                    }
                }
                
                // Skip this category if any of its ancestors were excluded
                if ($skipCategory) {
                    continue;
                }
                
                if ($categoryName) {
                    $categoryList = $categoryName . '|' . $cachedCategory['name'];
                    $categoryUrlList = $categoryUrl . '|' . $cachedCategory['url'];
                } else {
                    $categoryList = $cachedCategory['name'];
                    $categoryUrlList = $cachedCategory['url'];
                }
                $categoryArray[] = $categoryList;
                $categoryUrlArray[] = $categoryUrlList;
            }
            
            // Parse category paths recursively for any depth
            foreach ($categoryArray as $key => $categoryName) {
                $catName = explode("|", $categoryName);
                $catUrl = explode("|", $categoryUrlArray[$key]);
                $depth = count($catName);
                
                // Build cumulative paths for each level
                for ($level = 1; $level <= min($depth, self::MAX_CATEGORY_DEPTH); $level++) {
                    $namePath = implode('|', array_slice($catName, 0, $level));
                    $urlPath = implode('|', array_slice($catUrl, 0, $level));
                    $categoryLevelNames[$level][] = $namePath;
                    $categoryLevelUrls[$level][] = $urlPath;
                }
            }
            
            // De-duplicate and assign to result array for all levels
            for ($level = 1; $level <= self::MAX_CATEGORY_DEPTH; $level++) {
                if (empty($categoryLevelNames[$level])) {
                    continue;
                }
                
                // Use consistent string format for all levels
                $nameKey = 'cat_category_level_' . $level . '_name';
                $urlKey = 'cat_category_level_' . $level . '_url';
                
                $categoryLevel[$nameKey] = array_values(array_unique($categoryLevelNames[$level]));
                $categoryLevel[$urlKey] = array_values(array_unique($categoryLevelUrls[$level]));
            }
            
            return $categoryLevel;
            
        } catch (\Exception $e) {
            $this->coveoLogger->error("Error in getCategoryNameFromCache: " . $e->getMessage());
            return [
                self::CAT_CATEGORY_LEVEL_1_NAME => [],
                self::CAT_CATEGORY_LEVEL_2_NAME => [],
                self::CAT_CATEGORY_LEVEL_3_NAME => [],
                self::CAT_CATEGORY_LEVEL_1_URL => [],
                self::CAT_CATEGORY_LEVEL_2_URL => [],
                self::CAT_CATEGORY_LEVEL_3_URL => []
            ];
        }
    }

    /**
     * Get Image URL
     *
     * @param array $product
     * @param string $imageType
     * @return string
     */
    public function getProductImageUrl($product, $imageType)
    {
        try {
            $storeId = $product->getStoreId() ?: $this->storeManager->getStore()->getId();
            $initialEnvironment = $this->appEmulation->startEnvironmentEmulation($storeId, \Magento\Framework\App\Area::AREA_FRONTEND, true);
            $image_url = $this->imageHelper->init($product, $imageType)->getUrl();
            if (isset($initialEnvironment)) {
                $this->appEmulation->stopEnvironmentEmulation($initialEnvironment);
            }
            return $image_url;
        } catch (\Exception $e) {
            $this->coveoLogger->error($e->getMessage());
            $this->getSendEmail($e->getMessage(),self::ERROR, null);
        }
    }

    /**
     * Get Product URL
     *
     * @param array $product
     * @return string
     */
    public function getProductUrl($product)
    {
        try {
            $routeParams = [ '_nosid' => true];
            $routeParams['id'] = $product->getId();
        } catch (\Exception $e) {
            $this->coveoLogger->error($e->getMessage());
            $this->getSendEmail($e->getMessage(),self::ERROR, null);
        }
        return $this->frontUrlModel->getUrl('catalog/product/view', $routeParams);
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
     * @param int $productId
     * @return array|null
     */
    public function getConfigurableParentIds($productId)
    {
        try {
            $productIDS = $this->configurable->getParentIdsByChild($productId);
            return $productIDS;
        } catch (\Exception $e) {
            $this->coveoLogger->error($e->getMessage());
            $this->getSendEmail($e->getMessage(),self::ERROR, null);
        }
    }

    /**
     * Get Bundle Parent Ids By Child
     *
     * @param int $productId
     * @return array|null
     */
    public function getBundleParentIds($productId)
    {
        try {
            $productIDS = $this->typeBundle->getParentIdsByChild($productId);
            return $productIDS;
        } catch (\Exception $e) {
            $this->coveoLogger->error($e->getMessage());
            $this->getSendEmail($e->getMessage(),self::ERROR, null);
        }
    }

    /**
     * Get Grouped Parent Ids By Child
     *
     * @param int $productId
     * @return array|null
     */
    public function getGroupedParentIds($productId)
    {
        try {
            $productIDS = $this->grouped->getParentIdsByChild($productId, Link::LINK_TYPE_GROUPED);
            return $productIDS;
        } catch (\Exception $e) {
            $this->coveoLogger->error($e->getMessage());
            $this->getSendEmail($e->getMessage(),self::ERROR, null);
        }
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
