<?php
/**
 * Product Data Builder - Transforms Magento products into Coveo documents.
 *
 * @category: Magento
 * @package: Coveo/CoveoConnector
 * @copyright: Copyright © 2022 Magento, Inc. All rights reserved.
 * @author: Perficient and Coveo
 */

namespace Coveo\CoveoConnector\Helper\Product;

use Magento\Store\Model\StoreManagerInterface;
use Magento\Framework\Pricing\Helper\Data as PriceHelper;
use Coveo\CoveoConnector\Logger\Logger as CoveoLogger;
use Coveo\CoveoConnector\Helper\Config\ConfigHelper;
use Coveo\CoveoConnector\Helper\Email\EmailHelper;
use Coveo\CoveoConnector\Helper\Category\CategoryCacheHelper;
use Coveo\CoveoConnector\Helper\Stock\StockHelper;
use Coveo\CoveoConnector\Helper\Attribute\AttributeCacheHelper;
use Coveo\CoveoConnector\Helper\Dictionary\DictionaryStoreHelper;
use Coveo\CoveoConnector\Helper\Dictionary\DictionaryFieldHelper;
use Coveo\CoveoConnector\Api\Constants;

/**
 * Builds Coveo document arrays from Magento product objects.
 * Single responsibility: product-to-document transformation.
 */
class ProductDataBuilder implements Constants
{
    /** @var StoreManagerInterface */
    private $storeManager;

    /** @var PriceHelper */
    private $priceHelper;

    /** @var CoveoLogger */
    private $coveoLogger;

    /** @var ConfigHelper */
    private $configHelper;

    /** @var EmailHelper */
    private $emailHelper;

    /** @var CategoryCacheHelper */
    private $categoryCacheHelper;

    /** @var ProductUrlHelper */
    private $productUrlHelper;

    /** @var StockHelper */
    private $stockHelper;

    /** @var AttributeCacheHelper */
    private $attributeCacheHelper;

    /** @var DictionaryStoreHelper */
    private $dictionaryStoreHelper;

    /** @var DictionaryFieldHelper */
    private $dictionaryFieldHelper;

    public function __construct(
        StoreManagerInterface $storeManager,
        PriceHelper $priceHelper,
        CoveoLogger $coveoLogger,
        ConfigHelper $configHelper,
        EmailHelper $emailHelper,
        CategoryCacheHelper $categoryCacheHelper,
        ProductUrlHelper $productUrlHelper,
        StockHelper $stockHelper,
        AttributeCacheHelper $attributeCacheHelper,
        DictionaryStoreHelper $dictionaryStoreHelper,
        DictionaryFieldHelper $dictionaryFieldHelper
    ) {
        $this->storeManager = $storeManager;
        $this->priceHelper = $priceHelper;
        $this->coveoLogger = $coveoLogger;
        $this->configHelper = $configHelper;
        $this->emailHelper = $emailHelper;
        $this->categoryCacheHelper = $categoryCacheHelper;
        $this->productUrlHelper = $productUrlHelper;
        $this->stockHelper = $stockHelper;
        $this->attributeCacheHelper = $attributeCacheHelper;
        $this->dictionaryStoreHelper = $dictionaryStoreHelper;
        $this->dictionaryFieldHelper = $dictionaryFieldHelper;
    }

    /**
     * Build Coveo document array from a Magento product.
     *
     * @param \Magento\Catalog\Model\Product $product
     * @return array
     */
    public function build($product)
    {
        try {
            $productUrl = $this->productUrlHelper->getProductUrl($product, [$this, 'sendErrorEmail']);
            $categoryLevelArray = $this->categoryCacheHelper->getCategoryName($product, [$this, 'sendErrorEmail']);
            
            // Build category level strings for all available levels
            $allCategoryLevels = $this->buildCategoryLevels($categoryLevelArray);
            
            // Build base product data
            $productDataArray = $this->buildBaseProductData($product);
            
            // Process configured attributes
            $productAttributes = $this->configHelper->getProductAttributes();
            if ($productAttributes) {
                $productAttributesArray = explode(',', $productAttributes);
                foreach ($productAttributesArray as $productAttribute) {
                    $this->processAttribute($product, $productAttribute, $productDataArray, $categoryLevelArray, $allCategoryLevels);
                }
            }
            
            return $productDataArray;
        } catch (\Exception $e) {
            $this->coveoLogger->error($e->getMessage());
            $this->sendErrorEmail($e->getMessage(), self::ERROR, null);
            return [];
        }
    }

    /**
     * Build category level strings from category array.
     *
     * @param array $categoryLevelArray
     * @return array
     */
    private function buildCategoryLevels(array $categoryLevelArray): array
    {
        $allCategoryLevels = [];
        for ($level = 1; $level <= self::MAX_CATEGORY_DEPTH; $level++) {
            $key = ($level <= 3) 
                ? constant('self::CAT_CATEGORY_LEVEL_' . $level . '_NAME')
                : 'cat_category_level_' . $level . '_name';
            if (isset($categoryLevelArray[$key]) && !empty($categoryLevelArray[$key])) {
                $allCategoryLevels[$level] = implode(";", $categoryLevelArray[$key]);
            }
        }
        return $allCategoryLevels;
    }

    /**
     * Build base product data that's always included.
     *
     * @param \Magento\Catalog\Model\Product $product
     * @return array
     */
    private function buildBaseProductData($product): array
    {
        $ecSkusValue = $this->getConfiguredAttributeValue(
            $product,
            $this->configHelper->getEcSkusAttribute(),
            'sku'
        );
        $permanentIdValue = $this->getConfiguredAttributeValue(
            $product,
            $this->configHelper->getPermanentIdAttribute(),
            'sku'
        );

        $productData = [
            self::DOCUMENTID => 'product://' . $product->getId(),
            self::PERMANENTID => ltrim((string)$permanentIdValue, '.'),
            self::EC_SKUS => (string)$ecSkusValue,
            self::EC_PARENT_ID => $product->getEntityId(),
            self::EC_ENTITY_ID => $product->getEntityId(),
            self::EC_IN_STOCK => $this->stockHelper->getStockStatusCached($product->getEntityId()),
            self::STORE_ID => $product->getStoreId(),
            self::OBJECTTYPE => self::PRODUCT,
            self::TYPE_ID => $product->getTypeId(),
        ];

        if ($this->configHelper->getUseItemGroupId()) {
            $productData[self::EC_ITEM_GROUP_ID] = $product->getEntityId();
        }

        return $productData;
    }

    /**
     * Process a single attribute and add to product data array.
     *
     * @param \Magento\Catalog\Model\Product $product
     * @param string $productAttribute
     * @param array &$productDataArray
     * @param array $categoryLevelArray
     * @param array $allCategoryLevels
     */
    private function processAttribute($product, $productAttribute, array &$productDataArray, array $categoryLevelArray, array $allCategoryLevels): void
    {
        switch ($productAttribute) {
            case self::NAME:
                $productDataArray[self::EC_NAME] = $product->getName();
                break;
                
            case self::SKU:
                // ec_skus is populated from configurable source mapping in base payload data.
                break;
                
            case self::DESCRIPTION:
                $productDataArray[self::EC_DESCRIPTION] = $product->getDescription();
                break;
                
            case self::SHORT_DESCRIPTION:
                $productDataArray[self::EC_SHORTDESC] = $product->getShortDescription();
                break;
                
            case self::PRICE:
                $this->processPriceAttribute($product, $productDataArray);
                break;
                
            case self::CATEGORY_IDS:
                $this->processCategoryAttribute($productDataArray, $categoryLevelArray, $allCategoryLevels);
                break;
                
            case self::IMAGE:
                $productDataArray[self::EC_IMAGES] = $this->productUrlHelper->getProductImageUrl($product, self::PRODUCT_BASE_IMAGE, [$this, 'sendErrorEmail']);
                break;
                
            case self::THUMBNAIL:
                $productDataArray[self::EC_THUMBNAILS] = $this->productUrlHelper->getProductImageUrl($product, self::PRODUCT_THUMBNAIL_IMAGE, [$this, 'sendErrorEmail']);
                break;
                
            default:
                $this->processCustomAttribute($product, $productAttribute, $productDataArray);
                break;
        }
    }

    /**
     * Process price attribute with dictionary support.
     */
    private function processPriceAttribute($product, array &$productDataArray): void
    {
        $storeId = $this->storeManager->getStore()->getId();
        
        if ($this->dictionaryStoreHelper->isDictionaryField(self::PRICE)) {
            $dictionaryValue = $this->dictionaryFieldHelper->getDictionaryFieldValueCached($product->getEntityId(), self::PRICE, $storeId);
            if ($dictionaryValue !== null) {
                $productDataArray[self::EC_PRICE] = $dictionaryValue;
                return;
            }
        }
        
        // Single value fallback
        $productDataArray[self::EC_PRICE] = $product->getPrice() 
            ? $this->priceHelper->currency(number_format($product->getPrice(), 2), false, false) 
            : 0;
    }

    /**
     * Process category IDs attribute.
     */
    private function processCategoryAttribute(array &$productDataArray, array $categoryLevelArray, array $allCategoryLevels): void
    {
        // Build ec_category with configurable path trimming applied.
        $trimStart = $this->configHelper->getEcCategoryTrimStart();
        $trimEnd = $this->configHelper->getEcCategoryTrimEnd();

        $slicedLevels = [];
        foreach ($allCategoryLevels as $levelValue) {
            $paths = array_filter(explode(';', (string)$levelValue), function ($path) {
                return trim($path) !== '';
            });

            $slicedPaths = [];
            foreach ($paths as $path) {
                $trimmedPath = $this->sliceCategoryPath((string)$path, $trimStart, $trimEnd);
                if ($trimmedPath !== '') {
                    $slicedPaths[] = $trimmedPath;
                }
            }

            if (!empty($slicedPaths)) {
                $slicedLevels[] = implode(';', $slicedPaths);
            }
        }

        $ecCategoryParts = array_filter($slicedLevels, function ($v) {
            return !empty($v);
        });
        $productDataArray[self::EC_CATEGORY] = implode('; ', $ecCategoryParts);
        
        // Levels 1-3 use constant keys for backward compatibility
        $productDataArray[self::CAT_CATEGORY_LEVEL_1_NAME] = json_encode($categoryLevelArray[self::CAT_CATEGORY_LEVEL_1_NAME] ?? [], JSON_UNESCAPED_SLASHES);
        $productDataArray[self::CAT_CATEGORY_LEVEL_2_NAME] = json_encode($categoryLevelArray[self::CAT_CATEGORY_LEVEL_2_NAME] ?? [], JSON_UNESCAPED_SLASHES);
        $productDataArray[self::CAT_CATEGORY_LEVEL_3_NAME] = json_encode($categoryLevelArray[self::CAT_CATEGORY_LEVEL_3_NAME] ?? [], JSON_UNESCAPED_SLASHES);
        $productDataArray[self::CAT_CATEGORY_LEVEL_1_URL] = json_encode($categoryLevelArray[self::CAT_CATEGORY_LEVEL_1_URL] ?? [], JSON_UNESCAPED_SLASHES);
        $productDataArray[self::CAT_CATEGORY_LEVEL_2_URL] = json_encode($categoryLevelArray[self::CAT_CATEGORY_LEVEL_2_URL] ?? [], JSON_UNESCAPED_SLASHES);
        $productDataArray[self::CAT_CATEGORY_LEVEL_3_URL] = json_encode($categoryLevelArray[self::CAT_CATEGORY_LEVEL_3_URL] ?? [], JSON_UNESCAPED_SLASHES);
        
        // Dynamic fields for levels 4+
        for ($level = 4; $level <= self::MAX_CATEGORY_DEPTH; $level++) {
            $nameKey = 'cat_category_level_' . $level . '_name';
            $urlKey = 'cat_category_level_' . $level . '_url';
            if (isset($categoryLevelArray[$nameKey]) && !empty($categoryLevelArray[$nameKey])) {
                $productDataArray[$nameKey] = json_encode($categoryLevelArray[$nameKey], JSON_UNESCAPED_SLASHES);
                $productDataArray[$urlKey] = json_encode($categoryLevelArray[$urlKey] ?? [], JSON_UNESCAPED_SLASHES);
            }
        }
    }

    /**
     * Slice a category path by removing a configurable number of nodes from start and end.
     */
    private function sliceCategoryPath(string $path, int $trimStart, int $trimEnd): string
    {
        $segments = array_values(array_filter(array_map('trim', explode('|', $path)), function ($segment) {
            return $segment !== '';
        }));

        if (empty($segments)) {
            return '';
        }

        $start = max(0, $trimStart);
        $end = count($segments) - max(0, $trimEnd);

        if ($start >= $end) {
            return '';
        }

        return implode('|', array_slice($segments, $start, $end - $start));
    }

    /**
     * Process custom/dynamic attributes.
     */
    private function processCustomAttribute($product, string $productAttribute, array &$productDataArray): void
    {
        $storeId = $this->storeManager->getStore()->getId();
        $catKey = self::CAT . $productAttribute;
        
        // Handle special prefixed attributes
        if ($catKey === self::CAT . self::SMALL_IMAGE) {
            $productDataArray[$catKey] = $this->productUrlHelper->getProductImageUrl($product, self::PRODUCT_SMALL_IMAGE, [$this, 'sendErrorEmail']);
            return;
        }
        
        if ($catKey === self::CAT . self::URL_KEY) {
            $this->processUrlKeyAttribute($product, $productDataArray, $storeId);
            return;
        }
        
        if ($catKey === self::CAT . self::VISIBILITY) {
            $visText = $this->attributeCacheHelper->getAttributeTextCached($product, self::VISIBILITY, $product->getData(self::VISIBILITY));
            if ($visText !== null && $visText !== '') {
                $productDataArray[$catKey] = str_replace(', ', '; ', (string)$visText);
            }
            return;
        }
        
        if ($catKey === self::CAT . self::STATUS) {
            $productDataArray[$catKey] = $product->getStatus();
            return;
        }
        
        if ($catKey === self::CAT . self::MANUFACTURE) {
            $customAttr = $product->getCustomAttribute(self::MANUFACTURE);
            if ($customAttr !== null) {
                $productDataArray[$catKey] = $customAttr->getValue();
            }
            return;
        }
        
        if ($catKey === self::CAT . self::META_TITLE) {
            $productDataArray[$catKey] = $product->getMetaTitle();
            return;
        }
        
        if ($catKey === self::CAT . self::META_KEYWORD) {
            $productDataArray[$catKey] = $product->getMetaKeyword();
            return;
        }
        
        if ($catKey === self::CAT . self::META_DESCRIPTION) {
            $productDataArray[$catKey] = $product->getMetaDescription();
            return;
        }
        
        // Generic attribute handling with dictionary support
        $this->processGenericAttribute($product, $productAttribute, $productDataArray, $storeId);
    }

    /**
     * Resolve configured source attribute value with fallback.
     *
     * @param \Magento\Catalog\Model\Product $product
     * @param string $configuredAttribute
     * @param string $fallbackAttribute
     * @return string
     */
    private function getConfiguredAttributeValue($product, string $configuredAttribute, string $fallbackAttribute): string
    {
        $configuredAttribute = trim($configuredAttribute);
        $fallbackAttribute = trim($fallbackAttribute);

        $value = $this->extractProductAttributeValue($product, $configuredAttribute);
        if ($value === '') {
            $value = $this->extractProductAttributeValue($product, $fallbackAttribute);
        }

        return $value;
    }

    /**
     * Extract scalar value for a Magento product attribute code.
     *
     * @param \Magento\Catalog\Model\Product $product
     * @param string $attributeCode
     * @return string
     */
    private function extractProductAttributeValue($product, string $attributeCode): string
    {
        if ($attributeCode === '') {
            return '';
        }

        if ($attributeCode === 'entity_id') {
            return (string)$product->getEntityId();
        }

        $value = $product->getData($attributeCode);
        if ($value === null && method_exists($product, 'getCustomAttribute')) {
            $customAttribute = $product->getCustomAttribute($attributeCode);
            if ($customAttribute) {
                $value = $customAttribute->getValue();
            }
        }

        if (is_scalar($value)) {
            return (string)$value;
        }

        return '';
    }

    /**
     * Process url_key attribute with dictionary support.
     */
    private function processUrlKeyAttribute($product, array &$productDataArray, int $storeId): void
    {
        $catKey = self::CAT . self::URL_KEY;
        
        if ($this->dictionaryStoreHelper->isDictionaryField(self::URL_KEY)) {
            $dictionaryValue = $this->dictionaryFieldHelper->getUrlDictionaryFieldValue($product->getEntityId(), $storeId);
            if ($dictionaryValue !== null) {
                $productDataArray[$catKey] = $dictionaryValue;
                return;
            }
        }
        
        $productDataArray[$catKey] = $this->productUrlHelper->buildProductSeoUrl($product);
    }

    /**
     * Process generic attributes with dictionary and cache support.
     */
    private function processGenericAttribute($product, string $productAttribute, array &$productDataArray, int $storeId): void
    {
        $catKey = self::CAT . $productAttribute;
        
        if ($this->dictionaryStoreHelper->isDictionaryField($productAttribute)) {
            $dictionaryValue = $this->dictionaryFieldHelper->getDictionaryFieldValueCached($product->getEntityId(), $productAttribute, $storeId);
            if ($dictionaryValue !== null) {
                $productDataArray[$catKey] = $dictionaryValue;
                return;
            }
        }
        
        // Single value with cached formatting
        $attributeValue = $product->getData($productAttribute);
        $formattedValue = $this->attributeCacheHelper->formatAttributeValueCached($product, $productAttribute, $attributeValue);
        
        if ($formattedValue !== null && $formattedValue !== '') {
            $productDataArray[$catKey] = $formattedValue;
        }
    }

    /**
     * Prepare for a new batch of products.
     *
     * This is a lifecycle hook called before build() is invoked for each product
     * in a batch. Override via DI plugin (afterPrepareBatch) to pre-load
     * custom data in bulk for the batch.
     *
     * @param array $productIds Product entity IDs in this batch
     * @param int $storeId Store ID for the current sync
     * @return void
     */
    public function prepareBatch(array $productIds, int $storeId): void
    {
        // No-op in base class — extensibility hook for DI plugins
    }

    /**
     * Clear batch-specific caches after processing.
     *
     * This is a lifecycle hook called after all products in a batch have been
     * processed. Override via DI plugin (afterClearBatch) to clean up any
     * custom caches populated in prepareBatch().
     *
     * @return void
     */
    public function clearBatch(): void
    {
        // No-op in base class — extensibility hook for DI plugins
    }

    /**
     * Send error email (callback for helpers).
     *
     * @param string $message
     * @param string $status
     * @param mixed $store
     */
    public function sendErrorEmail($message, $status, $store): void
    {
        $this->emailHelper->sendEmail($message, $status, $store);
    }
}
