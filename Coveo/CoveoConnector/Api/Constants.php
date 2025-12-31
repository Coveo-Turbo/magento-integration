<?php
/**
 * Coveo Connector Constants Interface
 *
 * @category: Magento
 * @package: Coveo/CoveoConnector
 * @copyright: Copyright © 2022 Magento, Inc. All rights reserved.
 * See COPYING.txt for license details.
 * @author: Perficient and Coveo
 * @keywords: Module Coveo_CoveoConnector
 */

namespace Coveo\CoveoConnector\Api;

/**
 * Interface Constants
 * Centralized constants for Coveo connector
 * @package Coveo\CoveoConnector\Api
 */
interface Constants
{
    // Configuration paths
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
    
    // Database field names
    const ENTITY_ID = 'entity_id';
    const PRODUCT_SKU = 'product_sku';
    const RECORD_ID = 'record_id';
    const STORE_ID = 'store_id';
    const TYPE_ID = 'type_id';
    const PARENT_ID = 'parent_id';
    const PRODUCT_ID = 'product_id';
    const WEBSITE_ID = 'website_id';
    const CUSTOMER_GROUP_ID = 'customer_group_id';
    
    // Coveo field names (EC_ prefix = Coveo Commerce fields)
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
    
    // Object types
    const OBJECTTYPE = 'objecttype';
    const PRODUCT = 'Product';
    const VARIANT = 'Variant';
    
    // Magento product attributes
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
    const URL_KEY = 'url_key';
    
    // Product types
    const CONFIGURABLE = 'configurable';
    const BUNDLE = 'bundle';
    
    // Sync status values
    const PENDING = 'Pending';
    const COMPLETED = 'Completed';
    const SYNC_STATUS = 'sync_status';
    const TIMESTAMP = 'timestamp';
    const JSON_STRING = 'json_string';
    
    // Coveo operations
    const ADDORUPDATE = 'AddOrUpdate';
    const DELETE = 'delete';
    const DELETE_OPERATOR = 'delete';
    const ACTION = 'action';
    const OPERATOR = 'operator';
    const FIELD = 'field';
    const VALUE = 'value';
    const FIELD_VALUE_REPLACE = 'fieldValueReplace';
    const PARTIAL_UPDATE = 'partialUpdate';
    
    // Database table names
    const COVEO_RECORD_TABLE = 'coveo_record_sync';
    const COVEO_RECORD_SHARED_CATALOG_TABLE = 'coveo_record_sync_sharedcatalog_';
    const SHARED_CATALOG_TABLE = 'shared_catalog';
    const SHARED_CATALOG_PRODUCT_ITEM_TABLE = 'shared_catalog_product_item';
    const CATALOG_PRODUCT_ENTITY = 'catalog_product_entity';
    const CATALOG_PRODUCT_WEBSITE = 'catalog_product_website';
    const STORE_WEBSITE = 'store_website';
    
    // Array keys
    const UNSET_CHILD_ARRAY = 'unsetChildArray';
    const PARENT_PRODUCT_ARRAY = 'parentProductArray';
    const CHILD_PRODUCT_ARRAY = 'childProductArray';
    const SHAREDCATALOGDATA = 'sharedCatalogProductData';
    const CREDENTIAL = 'credential';
    const COVEO_API_KEY = 'coveo_api_key';
    const COVEO_SOURCE_ID = 'coveo_source_id';
    const IS_CHANGED = 'is_changed';
    
    // Category fields (cat_ prefix)
    const CAT = 'cat_';
    const CAT_CATEGORY_LEVEL_1_NAME = 'cat_category_level_1_name';
    const CAT_CATEGORY_LEVEL_2_NAME = 'cat_category_level_2_name';
    const CAT_CATEGORY_LEVEL_3_NAME = 'cat_category_level_3_name';
    const CAT_CATEGORY_LEVEL_1_URL = 'cat_category_level_1_url';
    const CAT_CATEGORY_LEVEL_2_URL = 'cat_category_level_2_url';
    const CAT_CATEGORY_LEVEL_3_URL = 'cat_category_level_3_url';
    const CAT_SC_CUSTOM_PRICE = 'cat_sc_custom_price';
    
    /**
     * Maximum category nesting depth to prevent infinite loops.
     * 10 levels is generous for most Magento catalogs (typically 3-5 levels).
     * This constant is used for pre-allocating arrays and limiting recursion.
     */
    const MAX_CATEGORY_DEPTH = 10;
    
    // Status/message types
    const ERROR = 'error';
    const SUCCESS = 'success';
    const STORE = 'store';
    const MESSAGE = 'message';
    const EMAIL = 'email';
    
    // Technical limits
    const MAX_JSON_PAYLOAD_SIZE_IN_MB = 250;
}
