<?php
/**
 * Coveo Connector Parent/Child Product Processing Helper
 *
 * Handles parent-child product relationship building, merging, and sync table management.
 *
 * @category: Magento
 * @package: Coveo/CoveoConnector
 * @copyright: Copyright © 2025 Magento, Inc. All rights reserved.
 * See COPYING.txt for license details.
 * @author: Perficient and Coveo
 * @keywords: Module Coveo_CoveoConnector
 */

namespace Coveo\CoveoConnector\Helper\Product;

use Magento\Framework\Stdlib\DateTime\DateTime;
use Magento\Bundle\Api\ProductLinkManagementInterface;
use Magento\Framework\App\ResourceConnection;
use Coveo\CoveoConnector\Helper\Email\EmailHelper;
use Coveo\CoveoConnector\Helper\Config\ConfigHelper;
use Coveo\CoveoConnector\Helper\Product\ProductDataBuilder;
use Coveo\CoveoConnector\Helper\Product\ProductLookupHelper;
use Coveo\CoveoConnector\Helper\Product\ProductCollectionHelper;
use Coveo\CoveoConnector\Helper\Product\ParentProductHelper;
use Coveo\CoveoConnector\Helper\Dictionary\DictionaryStoreHelper;
use Coveo\CoveoConnector\Helper\Dictionary\DictionaryFieldHelper;
use Coveo\CoveoConnector\Helper\Sync\SyncTableHelper;
use Coveo\CoveoConnector\Api\Constants;
use Coveo\CoveoConnector\Logger\Logger as CoveoLogger;

/**
 * Class ParentChildProcessor
 *
 * Processes parent-child product relationships for Coveo synchronization.
 * Extracted from ProductSync.php to improve separation of concerns.
 *
 * @package Coveo\CoveoConnector\Helper\Product
 */
class ParentChildProcessor
{
    /**
     * @var ProductLinkManagementInterface
     */
    protected $productLinkManagement;

    /**
     * @var ResourceConnection
     */
    protected $resourceConnection;

    /**
     * @var EmailHelper
     */
    protected $emailHelper;

    /**
     * @var ConfigHelper
     */
    protected $configHelper;

    /**
     * @var ProductDataBuilder
     */
    protected $productDataBuilder;

    /**
     * @var ProductLookupHelper
     */
    protected $productLookupHelper;

    /**
     * @var ProductCollectionHelper
     */
    protected $productCollectionHelper;

    /**
     * @var ParentProductHelper
     */
    protected $parentProductHelper;

    /**
     * @var DictionaryStoreHelper
     */
    protected $dictionaryStoreHelper;

    /**
     * @var DictionaryFieldHelper
     */
    protected $dictionaryFieldHelper;

    /**
     * @var SyncTableHelper
     */
    protected $syncTableHelper;

    /**
     * @var DateTime
     */
    protected $dateTime;

    /**
     * @var CoveoLogger
     */
    protected $coveoLogger;

    /**
     * @param ProductLinkManagementInterface $productLinkManagement
     * @param ResourceConnection $resourceConnection
     * @param EmailHelper $emailHelper
     * @param ConfigHelper $configHelper
     * @param ProductDataBuilder $productDataBuilder
     * @param ProductLookupHelper $productLookupHelper
     * @param ProductCollectionHelper $productCollectionHelper
     * @param ParentProductHelper $parentProductHelper
     * @param DictionaryStoreHelper $dictionaryStoreHelper
     * @param DictionaryFieldHelper $dictionaryFieldHelper
     * @param SyncTableHelper $syncTableHelper
     * @param DateTime $dateTime
     * @param CoveoLogger $coveoLogger
     */
    public function __construct(
        ProductLinkManagementInterface $productLinkManagement,
        ResourceConnection $resourceConnection,
        EmailHelper $emailHelper,
        ConfigHelper $configHelper,
        ProductDataBuilder $productDataBuilder,
        ProductLookupHelper $productLookupHelper,
        ProductCollectionHelper $productCollectionHelper,
        ParentProductHelper $parentProductHelper,
        DictionaryStoreHelper $dictionaryStoreHelper,
        DictionaryFieldHelper $dictionaryFieldHelper,
        SyncTableHelper $syncTableHelper,
        DateTime $dateTime,
        CoveoLogger $coveoLogger
    ) {
        $this->productLinkManagement = $productLinkManagement;
        $this->resourceConnection = $resourceConnection;
        $this->emailHelper = $emailHelper;
        $this->configHelper = $configHelper;
        $this->productDataBuilder = $productDataBuilder;
        $this->productLookupHelper = $productLookupHelper;
        $this->productCollectionHelper = $productCollectionHelper;
        $this->parentProductHelper = $parentProductHelper;
        $this->dictionaryStoreHelper = $dictionaryStoreHelper;
        $this->dictionaryFieldHelper = $dictionaryFieldHelper;
        $this->syncTableHelper = $syncTableHelper;
        $this->dateTime = $dateTime;
        $this->coveoLogger = $coveoLogger;
    }

    /**
     * Create array of parent child product
     *
     * @param array $productCollection
     * @param int|null $storeId Store ID for dictionary fields (defaults to primary store)
     * @return array
     */
    public function getParentChildData($productCollection, $storeId = null)
    {
        // Default to primary store if not specified
        if ($storeId === null) {
            $storeId = $this->configHelper->getPrimaryStoreId();
        }
        $parentProductArray = array();
        $childProductArray = array();
        $standaloneProductArray = array();
        $unsetChildArray = array();
        $failedProductCount = 0;
        // Track child SKUs per parent for ec_variant_skus field
        $parentChildSkus = array();
        // Track child IDs per parent for ec_variant_price_min/max fields (and dictionary support)
        $parentChildIds = array();
        // Track child prices per parent for simple (non-dictionary) price range calculation
        $parentChildPrices = array();
        // Track bundle children IDs that need SKU lookup (for fallback case)
        $bundleChildIdsToLookup = array();
        // Track bundle children IDs that need price lookup (for fallback case)
        $bundleChildIdsForPriceLookup = array();
        // Check if price is a dictionary field (determines how we process variant prices)
        $isPriceDictionary = $this->dictionaryStoreHelper->isDictionaryField(Constants::PRICE);
        $useItemGroupId = $this->configHelper->getUseItemGroupId();
        
        // Granular timing for getParentChildData
        $timing = [
            'getParentProducts' => 0,
            'getAssociatedProducts' => 0,
            'getUsedProducts' => 0,
            'bundleGetChildren' => 0,
            'bundleGetChildrenIds' => 0,
            'loopOverhead' => 0
        ];
        $counts = [
            'products' => 0,
            'grouped' => 0,
            'configurable' => 0,
            'bundleApi' => 0,
            'bundleFallback' => 0
        ];
        $loopStart = microtime(true);
        
        foreach ($productCollection as $product) {
            try {
                $counts['products']++;
                
                // Time getParentProducts
                $t1 = microtime(true);
                $parentProductArray[$product->getEntityId()] = $this->productDataBuilder->build($product);
                $timing['getParentProducts'] += (microtime(true) - $t1);
                
                // Time getAssociatedProducts (always called for grouped check)
                $t2 = microtime(true);
                $groupChildren = $product->getTypeInstance(true)->getAssociatedProducts($product);
                $timing['getAssociatedProducts'] += (microtime(true) - $t2);
                
                $parentProductArray[$product->getEntityId()][Constants::EC_PARENT_ID] = $product->getEntityId();
                if (count($groupChildren) > 0) {
                    $counts['grouped']++;
                    foreach ($groupChildren as $child) {
                        $childId = (int)$child->getId();
                        $childPayload = $this->getOrBuildChildPayload($parentProductArray, $childId, $child);
                        if ($childPayload === null) {
                            continue;
                        }

                        $childPayload[Constants::OBJECTTYPE] = Constants::VARIANT;
                        $childPayload[Constants::EC_PARENT_ID] = $product->getEntityId();
                        $parentProductArray[$childId] = $childPayload;
                        $childProductArray[$childId . '_' . $product->getEntityId()] = $childPayload;
                        $unsetChildArray[$childId] = $childId;
                        // Collect child SKU for this parent
                        $parentChildSkus[$product->getEntityId()][] = $child->getSku();
                        // Track child ID for price range calculation (dictionary or simple)
                        $parentChildIds[$product->getEntityId()][] = $childId;
                        // For non-dictionary mode, also collect price directly
                        if (!$isPriceDictionary) {
                            $childPrice = $child->getFinalPrice();
                            if ($childPrice !== null && $childPrice > 0) {
                                $parentChildPrices[$product->getEntityId()][] = (float)$childPrice;
                            }
                        }
                    }
                }
                if ($product->getTypeId() == Constants::CONFIGURABLE) {
                    $counts['configurable']++;
                    // Time getUsedProducts
                    $t3 = microtime(true);
                    $configurableChildren = $product->getTypeInstance()->getUsedProducts($product);
                    $timing['getUsedProducts'] += (microtime(true) - $t3);
                    
                    if (count($configurableChildren) > 0) {
                        foreach ($configurableChildren as $child) {
                            $childId = (int)$child->getId();
                            $parentId = (int)$product->getEntityId();
                            $isVisibleIndividually = ((int)$child->getVisibility() > 1);

                            // Child may not be present in the current batch payload map.
                            // Build it on demand to avoid skipping/failed processing.
                            if (!isset($parentProductArray[$childId])) {
                                $parentProductArray[$childId] = $this->productDataBuilder->build($child);
                            }

                            $groupedCopy = $parentProductArray[$childId];
                            $groupedCopy[Constants::EC_PARENT_ID] = $parentId;

                            if ($useItemGroupId && $isVisibleIndividually) {
                                // Visible children with configurable parent are indexed twice:
                                // 1) grouped copy tied to parent item group, 2) standalone copy with suffixed documentId.
                                $groupedCopy[Constants::OBJECTTYPE] = Constants::PRODUCT;
                                $groupedCopy[Constants::EC_ITEM_GROUP_ID] = $parentId;

                                $standaloneCopy = $parentProductArray[$childId];
                                $standaloneCopy[Constants::OBJECTTYPE] = Constants::PRODUCT;
                                $standaloneCopy[Constants::EC_PARENT_ID] = $childId;
                                $standaloneCopy[Constants::EC_ITEM_GROUP_ID] = $childId;
                                $standaloneCopy[Constants::DOCUMENTID] = 'product://' . $childId . Constants::STANDALONE_DOCID_SUFFIX;

                                $standaloneProductArray[$childId . Constants::STANDALONE_DOCID_SUFFIX] = $standaloneCopy;
                                $unsetChildArray[$childId] = $childId;

                                if ($this->configHelper->getDebugMode() == 1) {
                                    $this->coveoLogger->info(
                                        sprintf(
                                            '[ItemGroup][FullSync] Visible simple dual-index prepared: child_id=%d child_sku=%s parent_id=%d grouped_doc=%s grouped_item_group=%d standalone_doc=%s standalone_item_group=%d',
                                            $childId,
                                            (string)$child->getSku(),
                                            $parentId,
                                            (string)($groupedCopy[Constants::DOCUMENTID] ?? ''),
                                            (int)$parentId,
                                            (string)$standaloneCopy[Constants::DOCUMENTID],
                                            (int)$childId
                                        )
                                    );
                                }
                            } else {
                                $groupedCopy[Constants::OBJECTTYPE] = Constants::VARIANT;
                                if ($useItemGroupId) {
                                    $groupedCopy[Constants::EC_ITEM_GROUP_ID] = $parentId;
                                }
                                $unsetChildArray[$childId] = $childId;
                            }

                            $childProductArray[$childId . '_' . $parentId] = $groupedCopy;
                            // Collect child SKU for this parent
                            $parentChildSkus[$parentId][] = $child->getSku();
                            // Track child ID for price range calculation (dictionary or simple)
                            $parentChildIds[$parentId][] = $childId;
                            // For non-dictionary mode, also collect price directly
                            if (!$isPriceDictionary) {
                                $childPrice = $child->getFinalPrice();
                                if ($childPrice !== null && $childPrice > 0) {
                                    $parentChildPrices[$parentId][] = (float)$childPrice;
                                }
                            }
                        }
                    }
                }
                if ($product->getTypeId() == Constants::BUNDLE) {
                    // Time bundle getChildren API
                    $t4 = microtime(true);
                    $bundleChildren = $this->productLinkManagement->getChildren($product->getSku());
                    $timing['bundleGetChildren'] += (microtime(true) - $t4);

                    if (count($bundleChildren) > 0) {
                        $counts['bundleApi']++;
                        foreach ($bundleChildren as $child) {
                            $childId = (int)$child->getEntityId();
                            $childPayload = $this->getOrBuildChildPayload($parentProductArray, $childId);
                            if ($childPayload === null) {
                                continue;
                            }

                            $childPayload[Constants::OBJECTTYPE] = Constants::VARIANT;
                            $childPayload[Constants::EC_PARENT_ID] = $product->getEntityId();
                            $parentProductArray[$childId] = $childPayload;
                            $childProductArray[$childId . '_' . $product->getEntityId()] = $childPayload;
                            $unsetChildArray[$childId] = $childId;
                            // Collect child SKU for this parent
                            $parentChildSkus[$product->getEntityId()][] = $child->getSku();
                            // Track child ID for price range calculation (dictionary or simple)
                            $parentChildIds[$product->getEntityId()][] = $childId;
                            // Track this child ID for batch price lookup (API doesn't return price)
                            $bundleChildIdsForPriceLookup[$childId] = $product->getEntityId();
                        }
                    } else {
                        $counts['bundleFallback']++;
                        // Time bundle fallback getChildrenIds
                        $t5 = microtime(true);
                        $typeInstance = $product->getTypeInstance();
                        $requiredChildrenIds = $typeInstance->getChildrenIds($product->getEntityId(), false);
                        $timing['bundleGetChildrenIds'] += (microtime(true) - $t5);
                        
                        foreach ($requiredChildrenIds as $childrenKey => $childrenValue) {
                            foreach ($childrenValue as $key => $value) {
                                $childId = (int)$value;
                                $childPayload = $this->getOrBuildChildPayload($parentProductArray, $childId);
                                if ($childPayload === null) {
                                    continue;
                                }

                                $childPayload[Constants::OBJECTTYPE] = Constants::VARIANT;
                                $childPayload[Constants::EC_PARENT_ID] = $product->getEntityId();
                                $parentProductArray[$childId] = $childPayload;
                                $childProductArray[$childId . '_' . $product->getEntityId()] = $childPayload;
                                $unsetChildArray[$childId] = $childId;
                                // Track this child ID for batch SKU lookup later
                                $bundleChildIdsToLookup[$childId] = $product->getEntityId();
                                // Track child ID for price range calculation (dictionary or simple)
                                $parentChildIds[$product->getEntityId()][] = $childId;
                                // Track this child ID for batch price lookup later
                                $bundleChildIdsForPriceLookup[$childId] = $product->getEntityId();
                            }
                        }
                    }
                }
            } catch (\Exception $e) {
                $failedProductCount++;
                $this->coveoLogger->error("Error processing product ID {$product->getEntityId()} (SKU: {$product->getSku()}): " . $e->getMessage());
                // Continue processing other products in the batch
                continue;
            }
        }
        
        $loopTotal = microtime(true) - $loopStart;
        $measuredOperations = [
            'getParentProducts',
            'getAssociatedProducts',
            'getUsedProducts',
            'bundleGetChildren',
            'bundleGetChildrenIds'
        ];
        $measuredTime = array_sum(array_intersect_key($timing, array_flip($measuredOperations)));
        $timing['loopOverhead'] = $loopTotal - $measuredTime;
        
        // Time post-loop processing
        $postLoopStart = microtime(true);
        
        // Batch lookup SKUs for bundle children loaded by ID (single query)
        if (!empty($bundleChildIdsToLookup)) {
            $childIds = array_keys($bundleChildIdsToLookup);
            $childSkuMap = $this->productLookupHelper->getProductSkusByIds($childIds);
            foreach ($bundleChildIdsToLookup as $childId => $parentId) {
                if (isset($childSkuMap[$childId])) {
                    $parentChildSkus[$parentId][] = $childSkuMap[$childId];
                }
            }
        }
        
        // Batch lookup prices for bundle children loaded by ID (for non-dictionary mode)
        // Note: This uses base price attribute, not getFinalPrice(), for performance reasons.
        // Unlike grouped/configurable children where we have product objects, bundle fallback
        // only has IDs. Using productRepository->getById() would add N queries.
        // Limitation: Bundle child prices won't reflect special prices, tier prices, or catalog rules.
        // @todo Consider loading bundle children via collection with final price calculation if needed.
        if (!$isPriceDictionary && !empty($bundleChildIdsForPriceLookup)) {
            $childIds = array_keys($bundleChildIdsForPriceLookup);
            $childPriceMap = $this->productLookupHelper->getProductPricesByIds($childIds);
            foreach ($bundleChildIdsForPriceLookup as $childId => $parentId) {
                if (isset($childPriceMap[$childId]) && $childPriceMap[$childId] > 0) {
                    $parentChildPrices[$parentId][] = (float)$childPriceMap[$childId];
                }
            }
        }
        
        // Add child SKUs to parent products as comma-separated string
        foreach ($parentChildSkus as $parentId => $childSkus) {
            if (isset($parentProductArray[$parentId]) && !empty($childSkus)) {
                $parentProductArray[$parentId][Constants::EC_VARIANT_SKUS] = implode(',', array_unique($childSkus));
            }
        }
        
        // Add variant price min/max to parent products
        if ($isPriceDictionary && !empty($parentChildIds)) {
            // Dictionary mode: compute min/max per store, returns dictionary objects with store codes as keys
            $variantPriceDictionaries = $this->dictionaryFieldHelper->getVariantPriceDictionaries($parentChildIds, $storeId);
            foreach ($variantPriceDictionaries as $parentId => $priceData) {
                if (isset($parentProductArray[$parentId])) {
                    // Set ec_price to lowest variant price as dictionary: {"": 19.99, "default": 19.99, "french": 21.99}
                    if (!empty($priceData['price'])) {
                        $parentProductArray[$parentId][Constants::EC_PRICE] = $priceData['price'];
                    }
                    // Only set min/max dictionaries if there's a price range across variants
                    if (!empty($priceData['min'])) {
                        $parentProductArray[$parentId][Constants::EC_VARIANT_PRICE_MIN] = $priceData['min'];
                    }
                    if (!empty($priceData['max'])) {
                        $parentProductArray[$parentId][Constants::EC_VARIANT_PRICE_MAX] = $priceData['max'];
                    }
                }
            }
        } else {
            // Simple mode: single numeric values for prices
            foreach ($parentChildPrices as $parentId => $prices) {
                if (isset($parentProductArray[$parentId]) && !empty($prices)) {
                    $minPrice = min($prices);
                    $maxPrice = max($prices);
                    // Set ec_price to the lowest variant price (single numeric value)
                    $parentProductArray[$parentId][Constants::EC_PRICE] = round($minPrice, 2);
                    // Only set the min/max fields if there's a price range (different min/max)
                    // Use epsilon comparison for floating-point safety
                    if (abs($minPrice - $maxPrice) > 0.001) {
                        $parentProductArray[$parentId][Constants::EC_VARIANT_PRICE_MIN] = round($minPrice, 2);
                        $parentProductArray[$parentId][Constants::EC_VARIANT_PRICE_MAX] = round($maxPrice, 2);
                    }
                }
            }
        }
        
        $postLoopTime = microtime(true) - $postLoopStart;
        
        // Log granular timing breakdown
        $this->coveoLogger->info(sprintf(
            "[getParentChildData TIMING] products=%d | getParentProducts=%.0fms | getAssociatedProducts=%.0fms | getUsedProducts=%.0fms (cfg=%d) | bundleGetChildren=%.0fms (api=%d) | bundleGetChildrenIds=%.0fms (fallback=%d) | loopOverhead=%.0fms | postLoop=%.0fms | grouped=%d",
            $counts['products'],
            $timing['getParentProducts'] * 1000,
            $timing['getAssociatedProducts'] * 1000,
            $timing['getUsedProducts'] * 1000,
            $counts['configurable'],
            $timing['bundleGetChildren'] * 1000,
            $counts['bundleApi'],
            $timing['bundleGetChildrenIds'] * 1000,
            $counts['bundleFallback'],
            $timing['loopOverhead'] * 1000,
            $postLoopTime * 1000,
            $counts['grouped']
        ));
        
        $productCollectionArray[Constants::PARENT_PRODUCT_ARRAY] = $parentProductArray;
        $productCollectionArray[Constants::CHILD_PRODUCT_ARRAY] = $childProductArray;
        $productCollectionArray['standaloneProductArray'] = $standaloneProductArray;
        $productCollectionArray[Constants::UNSET_CHILD_ARRAY] = $unsetChildArray;
        $productCollectionArray['failed_product_count'] = $failedProductCount;
        return $productCollectionArray;
    }

    /**
     * Merge array of parent child product and sync to database table
     *
     * @param array $parentProductArray
     * @param array $childProductArray
     * @param string $tableName
     * @param array $standaloneProductArray
     * @param string|bool|null $deltaSync
     * @param string|null $sharedCatalogPrice
     * @return array|null Merged parent/child product data; returns null on error.
     */
    public function getMergeParentChildData($parentProductArray, $childProductArray, $tableName, $standaloneProductArray = [], $deltaSync = null, $sharedCatalogPrice = null)
    {
        try {
            // Check if variants should be used - when false, treat all products as independent products
            $useProductVariants = $this->configHelper->getUseProductVariants();
            $useItemGroupId = $this->configHelper->getUseItemGroupId();
            
            if ($deltaSync) {
                $parentChildArray = $parentProductArray;

            } else {
                $parentChildArray = array_merge($parentProductArray, $childProductArray, $standaloneProductArray);
            }
            $productDataArray = array();
            $availableChildDataArray = array();
            $connection = $this->resourceConnection->getConnection();
            $resolvedTableName = $connection->getTableName($tableName);
            if ($deltaSync) {
                if (array_key_exists(Constants::CHILD_PRODUCT_ARRAY, $childProductArray)) {
                    foreach ($childProductArray[Constants::CHILD_PRODUCT_ARRAY] as $key => $existingChildData) {
                        $keyArray = explode('_', $key);
                        if (count($keyArray) < 2) {
                            continue;
                        }

                        $syncProductKey = (string)$keyArray[0];
                        $syncParentId = (int)$keyArray[1];
                        $productData = $this->productLookupHelper->getProductsById($keyArray[0]);
                        $availableChildDataArray[(string)$keyArray[0]] = $keyArray[1];
                        $parentProductData = $this->productLookupHelper->getProductsById($keyArray[1]);

                        if (!$productData || !$parentProductData) {
                            $this->coveoLogger->warning(
                                sprintf(
                                    'Delta sync skipped missing child/parent product lookup (child_id=%s, parent_id=%s). Disabling sync-table row for safety.',
                                    $syncProductKey,
                                    (string)$syncParentId
                                )
                            );
                            $this->syncTableHelper->setDisableProduct($tableName, $syncProductKey, $syncParentId);
                            continue;
                        }

                        $isGroupedProductMode = (
                            $useItemGroupId
                            && isset($existingChildData[Constants::OBJECTTYPE])
                            && $existingChildData[Constants::OBJECTTYPE] == Constants::PRODUCT
                        );
                        $productType = $parentProductData->getTypeId();
                        if ($productType == Constants::GROUPED || $productType == Constants::BUNDLE) {
                            $parentChildTableRecord = $this->syncTableHelper->checkDataExist($tableName, $syncProductKey, $keyArray[1]);
                        }
                        $tableRecord = $this->syncTableHelper->checkDataExist($tableName, $syncProductKey, Constants::PARENT_ID_IS_NULL);
                        if (!empty($tableRecord)) {
                            $productDataDecodeArray = (array)json_decode($tableRecord[Constants::JSON_STRING]);
                            $productDataDecodeArray[Constants::EC_PARENT_ID] = $keyArray[1];
                            if ($isGroupedProductMode) {
                                $productDataDecodeArray[Constants::OBJECTTYPE] = Constants::PRODUCT;
                                $productDataDecodeArray[Constants::EC_ITEM_GROUP_ID] = $keyArray[1];
                                unset($productDataDecodeArray[Constants::EC_VARIANT_ID]);
                            } else {
                                $variantEntityId = !empty($productDataDecodeArray[Constants::EC_ENTITY_ID])
                                    ? (string)$productDataDecodeArray[Constants::EC_ENTITY_ID]
                                    : (string)$keyArray[0];
                                $variantId = $variantEntityId . '_' . $keyArray[1];
                                $productDataDecodeArray[Constants::OBJECTTYPE] = Constants::VARIANT;
                                $productDataDecodeArray[Constants::EC_VARIANT_ID] = $variantId;
                            }
                            if ($sharedCatalogPrice) {
                                $productDataDecodeArray[Constants::CAT_SC_CUSTOM_PRICE] = $sharedCatalogPrice;
                            }
                            // Remove cat_ container before saving to sync table
                            unset($productDataDecodeArray[Constants::CAT]);
                            $data = [
                                Constants::PRODUCT_SKU => $syncProductKey,
                                Constants::SYNC_STATUS => Constants::PENDING,
                                Constants::TIMESTAMP => $this->dateTime->gmtDate(),
                                Constants::ACTION => 'U',
                                Constants::JSON_STRING => json_encode($productDataDecodeArray),
                            ];
                            if ($isGroupedProductMode || $productDataDecodeArray[Constants::OBJECTTYPE] == Constants::VARIANT) {
                                $data[Constants::PARENT_ID] = $keyArray[1];
                            }
                            if ($productType == Constants::GROUPED || $productType == Constants::BUNDLE) {
                                if (empty($parentChildTableRecord)) {
                                    $checkChildTableRecord = $this->syncTableHelper->checkDataExist($tableName, $syncProductKey, $keyArray[1]);
                                    if (empty($checkChildTableRecord)) {
                                        $connection->insert($resolvedTableName, $data);
                                    }
                                }
                            } else {
                                if ($tableRecord[Constants::PARENT_ID] == null) {
                                    $connection->update($resolvedTableName, $data, [Constants::RECORD_ID . ' = ?' => $tableRecord[Constants::RECORD_ID]]);
                                } else {
                                    $checkTableRecord = $this->syncTableHelper->checkDataExist($tableName, $syncProductKey, $keyArray[1]);
                                    if (empty($checkTableRecord)) {
                                        $connection->insert($resolvedTableName, $data);
                                    } else {
                                        $connection->update($resolvedTableName, $data, [Constants::RECORD_ID . ' = ?' => $checkTableRecord[Constants::RECORD_ID]]);
                                    }
                                }
                            }

                        } else {
                            $childProductData = $this->productDataBuilder->build($productData);
                            $childProductData[Constants::EC_PARENT_ID] = $keyArray[1];
                            if ($isGroupedProductMode) {
                                $childProductData[Constants::OBJECTTYPE] = Constants::PRODUCT;
                                $childProductData[Constants::EC_ITEM_GROUP_ID] = $keyArray[1];
                                unset($childProductData[Constants::EC_VARIANT_ID]);
                            } else {
                                $variantEntityId = !empty($childProductData[Constants::EC_ENTITY_ID])
                                    ? (string)$childProductData[Constants::EC_ENTITY_ID]
                                    : (string)$keyArray[0];
                                $variantId = $variantEntityId . '_' . $keyArray[1];
                                $childProductData[Constants::OBJECTTYPE] = Constants::VARIANT;
                                $childProductData[Constants::EC_VARIANT_ID] = $variantId;
                            }
                            if ($sharedCatalogPrice) {
                                $childProductData[Constants::CAT_SC_CUSTOM_PRICE] = $sharedCatalogPrice;
                            }
                            // Remove cat_ container before saving to sync table
                            unset($childProductData[Constants::CAT]);
                            $data = [
                                Constants::PRODUCT_SKU => $syncProductKey,
                                Constants::SYNC_STATUS => Constants::PENDING,
                                Constants::TIMESTAMP => $this->dateTime->gmtDate(),
                                Constants::ACTION => 'U',
                                Constants::JSON_STRING => json_encode($childProductData),
                            ];
                            if ($isGroupedProductMode || $childProductData[Constants::OBJECTTYPE] == Constants::VARIANT) {
                                $data[Constants::PARENT_ID] = $keyArray[1];
                            }
                            $connection->insert($resolvedTableName, $data);
                        }
                    }
                }
            }
            foreach ($parentChildArray as $key => $productData) {
                if (count($productData) <= 2) continue;
                
                // If useProductVariants is false, force all products to be treated as Product (not Variant)
                if (!$useProductVariants) {
                    $productData[Constants::OBJECTTYPE] = Constants::PRODUCT;
                }
                
                if ($productData[Constants::OBJECTTYPE] == Constants::VARIANT) {
                    $variantId = $this->buildVariantId(
                        $productData,
                        (int)$productData[Constants::EC_PARENT_ID],
                        is_numeric((string)$key) ? (string)$key : null
                    );
                    if ($variantId !== null) {
                        $productData[Constants::EC_VARIANT_ID] = $variantId;
                    }
                }
                if ($sharedCatalogPrice) {
                    $productData[Constants::CAT_SC_CUSTOM_PRICE] = $sharedCatalogPrice;
                }
                $productDataArray[] = $productData;
                
                // Only insert/update records in sync table during delta sync
                // Full sync sends data directly via Stream API, so no need to cache in DB
                if ($deltaSync) {
                    try {
                        $syncParentId = null;
                        // Remove cat_ container before saving to sync table
                        unset($productData[Constants::CAT]);
                        // `product_sku` now stores the internal sync identity (entity_id-based key).
                        // The historical column name is retained for backward compatibility.
                        $syncProductKey = $this->getSyncTableProductKey($productData, (string)$key);
                        $data = [
                            Constants::PRODUCT_SKU => $syncProductKey,
                            Constants::SYNC_STATUS => Constants::PENDING,
                            Constants::TIMESTAMP => $this->dateTime->gmtDate(),
                            Constants::ACTION => 'U',
                            Constants::JSON_STRING => json_encode($productData),
                        ];
                        if ($productData[Constants::OBJECTTYPE] == Constants::VARIANT) {
                            $syncParentId = (int)$productData[Constants::EC_PARENT_ID];
                        } elseif ($useItemGroupId && $this->hasParentScopedItemGroup($productData)) {
                            $syncParentId = (int)$productData[Constants::EC_ITEM_GROUP_ID];
                        }

                        if ($syncParentId !== null) {
                            $data[Constants::PARENT_ID] = $syncParentId;
                        }
                        $checkParentScope = $syncParentId !== null ? $syncParentId : Constants::PARENT_ID_IS_NULL;
                        $tableRecord = $this->syncTableHelper->checkDataExist($tableName, $data[Constants::PRODUCT_SKU], $checkParentScope);
                        if (!empty($tableRecord)) {
                            $connection->update($resolvedTableName, $data, [Constants::RECORD_ID . ' = ?' => $tableRecord[Constants::RECORD_ID]]);
                        } else {
                            $connection->insert($resolvedTableName, $data);
                        }
                        if (!empty($availableChildDataArray) && !empty($productData[Constants::EC_PARENT_ID])) {
                            $this->unsetChildFromParent($tableName, $productData[Constants::EC_PARENT_ID], $availableChildDataArray);
                        }
                    } catch (\Exception $e) {
                        $this->coveoLogger->error($e->getMessage());
                        $this->emailHelper->sendEmail($e->getMessage(), Constants::ERROR, null);
                    }
                }
            }
            return $productDataArray;
        } catch (\Exception $e) {
            $this->coveoLogger->error($e->getMessage());
            $this->emailHelper->sendEmail($e->getMessage(), Constants::ERROR, null);
            return null;
        }
    }

    /**
     * Manage Product Data Collection
     *
     * @param array $productCollectionArray
     * @param int $productId
     * @param string $sku
     * @param string $tableName
     * @param string|null $sharedCatalogPrice
     * @return void
     */
    public function manageProductCollection($productCollectionArray, $productId, $sku, $tableName, $sharedCatalogPrice = null)
    {
        try {
            $parentProductArray = array();
            $childProductArray = array();
            $unsetChildArray = array();
            foreach ($productCollectionArray as $key => $productdata) {
                if ($key == Constants::PARENT_PRODUCT_ARRAY) {
                    foreach ($productdata as $key => $product) {
                        if (count($product) > 2) {
                            $parentProductArray[Constants::PARENT_PRODUCT_ARRAY][$key] = $product;
                        }
                    }
                }
                if ($key == Constants::CHILD_PRODUCT_ARRAY) {
                    foreach ($productdata as $key => $product) {
                        $childProductArray[Constants::CHILD_PRODUCT_ARRAY][$key] = $product;
                    }
                }
                if ($key == Constants::UNSET_CHILD_ARRAY) {
                    foreach ($productdata as $key => $product) {
                        $unsetChildArray[Constants::UNSET_CHILD_ARRAY][$key] = $product;
                    }
                }
            }
            if (array_key_exists(Constants::CHILD_PRODUCT_ARRAY, $childProductArray)) {
                if (count($childProductArray[Constants::CHILD_PRODUCT_ARRAY]) > 0) {
                    foreach ($childProductArray[Constants::CHILD_PRODUCT_ARRAY] as $key => $productCollection) {
                        $keyArray = explode('_', $key);
                        if (array_key_exists($keyArray[0], $parentProductArray[Constants::PARENT_PRODUCT_ARRAY])) {
                            $childProductArray[Constants::CHILD_PRODUCT_ARRAY][$key] = array_merge(
                                $parentProductArray[Constants::PARENT_PRODUCT_ARRAY][$keyArray[0]],
                                $productCollection
                            );

                            if (!isset($childProductArray[Constants::CHILD_PRODUCT_ARRAY][$key][Constants::OBJECTTYPE])) {
                                $childProductArray[Constants::CHILD_PRODUCT_ARRAY][$key][Constants::OBJECTTYPE] = Constants::VARIANT;
                            }

                            $childProductArray[Constants::CHILD_PRODUCT_ARRAY][$key][Constants::EC_PARENT_ID] = $keyArray[1];

                            if ($childProductArray[Constants::CHILD_PRODUCT_ARRAY][$key][Constants::OBJECTTYPE] == Constants::VARIANT) {
                                $variantId = $this->buildVariantId(
                                    $childProductArray[Constants::CHILD_PRODUCT_ARRAY][$key],
                                    (int)$keyArray[1],
                                    $keyArray[0]
                                );
                                if ($variantId !== null) {
                                    $childProductArray[Constants::CHILD_PRODUCT_ARRAY][$key][Constants::EC_VARIANT_ID] = $variantId;
                                }
                            } else {
                                unset($childProductArray[Constants::CHILD_PRODUCT_ARRAY][$key][Constants::EC_VARIANT_ID]);
                            }
                        }
                    }
                }
            }
            if (array_key_exists(Constants::UNSET_CHILD_ARRAY, $unsetChildArray)) {
                foreach ($unsetChildArray[Constants::UNSET_CHILD_ARRAY] as $child) {
                    unset($parentProductArray[Constants::PARENT_PRODUCT_ARRAY][$child]);
                }
            }
            if (!isset($parentProductArray[Constants::PARENT_PRODUCT_ARRAY])) {
                throw new \RuntimeException('Expected key "PARENT_PRODUCT_ARRAY" missing from parentProductArray.');
            }
            $productDataArray = $parentProductArray[Constants::PARENT_PRODUCT_ARRAY];
            $unsetArray = array();

            if (!isset($productDataArray[$productId])) {
                $this->coveoLogger->warning(
                    "Product ID {$productId} not found in product data array during delta sync parent lookup"
                    . " (table: {$tableName}) — skipping all variant creation (configurable/bundle/grouped)."
                );
                return;
            }

            $useItemGroupId = $this->configHelper->getUseItemGroupId();
            $hasConfigurableParent = false;
            $isVisibleIndividually = false;
            if ($useItemGroupId) {
                $baseProduct = $this->productLookupHelper->getProductsById($productId);
                if ($baseProduct) {
                    $isVisibleIndividually = ((int)$baseProduct->getVisibility() > 1);
                }
            }

            foreach ($this->parentProductHelper->getConfigurableParentIds($productId) ?? [] as $parentId) {
                $hasConfigurableParent = true;
                $productDataArray[$sku . '_' . $parentId] = $productDataArray[$productId];
                $productDataArray[$sku . '_' . $parentId][Constants::EC_PARENT_ID] = $parentId;

                if ($useItemGroupId && $isVisibleIndividually) {
                    $productDataArray[$sku . '_' . $parentId][Constants::OBJECTTYPE] = Constants::PRODUCT;
                    $productDataArray[$sku . '_' . $parentId][Constants::EC_ITEM_GROUP_ID] = $parentId;
                    unset($productDataArray[$sku . '_' . $parentId][Constants::EC_VARIANT_ID]);

                    $standaloneKey = $sku . Constants::STANDALONE_DOCID_SUFFIX;
                    $productDataArray[$standaloneKey] = $productDataArray[$productId];
                    $productDataArray[$standaloneKey][Constants::OBJECTTYPE] = Constants::PRODUCT;
                    $productDataArray[$standaloneKey][Constants::EC_PARENT_ID] = $productId;
                    $productDataArray[$standaloneKey][Constants::EC_ITEM_GROUP_ID] = $productId;
                    $productDataArray[$standaloneKey][Constants::DOCUMENTID] = 'product://' . $productId . Constants::STANDALONE_DOCID_SUFFIX;
                    unset($productDataArray[$standaloneKey][Constants::EC_VARIANT_ID]);

                    // Avoid queuing two updates for the same grouped documentId (product://{id}).
                    $unsetArray[$productId] = $productId;

                    if ($this->configHelper->getDebugMode() == 1) {
                        $this->coveoLogger->info(
                            sprintf(
                                '[ItemGroup][DeltaSync] Visible simple dual-index prepared: child_id=%d child_sku=%s parent_id=%d grouped_doc=%s grouped_item_group=%d standalone_doc=%s standalone_item_group=%d',
                                (int)$productId,
                                (string)$sku,
                                (int)$parentId,
                                (string)($productDataArray[$sku . '_' . $parentId][Constants::DOCUMENTID] ?? ''),
                                (int)$parentId,
                                (string)$productDataArray[$standaloneKey][Constants::DOCUMENTID],
                                (int)$productId
                            )
                        );
                    }
                } else {
                    $unsetArray[$productId] = $productId;
                    $productDataArray[$sku . '_' . $parentId][Constants::OBJECTTYPE] = Constants::VARIANT;
                    if ($useItemGroupId) {
                        $productDataArray[$sku . '_' . $parentId][Constants::EC_ITEM_GROUP_ID] = $parentId;
                    }
                    $variantId = $this->buildVariantId($productDataArray[$sku . '_' . $parentId], (int)$parentId, (string)$productId);
                    if ($variantId !== null) {
                        $productDataArray[$sku . '_' . $parentId][Constants::EC_VARIANT_ID] = $variantId;
                    }
                }
            }

            if ($useItemGroupId && $hasConfigurableParent && !$isVisibleIndividually) {
                $tableRecord = $this->syncTableHelper->checkDataExist($tableName, (string)$productId, Constants::PARENT_ID_IS_NULL);
                if (!empty($tableRecord)) {
                    $recordData = (array)json_decode($tableRecord[Constants::JSON_STRING]);
                    $docId = (string)($recordData[Constants::DOCUMENTID] ?? '');
                    if (substr($docId, -strlen(Constants::STANDALONE_DOCID_SUFFIX)) === Constants::STANDALONE_DOCID_SUFFIX) {
                        $this->syncTableHelper->setDisableProduct($tableName, (string)$productId, Constants::PARENT_ID_IS_NULL);
                    }
                }
            }

            foreach ($this->parentProductHelper->getBundleParentIds($productId) ?? [] as $parentId) {
                $unsetArray[$productId] = $productId;
                $productDataArray[$sku . '_' . $parentId] = $productDataArray[$productId];
                $productDataArray[$sku . '_' . $parentId][Constants::OBJECTTYPE] = Constants::VARIANT;
                $productDataArray[$sku . '_' . $parentId][Constants::EC_PARENT_ID] = $parentId;
                $variantId = $this->buildVariantId($productDataArray[$sku . '_' . $parentId], (int)$parentId, (string)$productId);
                if ($variantId !== null) {
                    $productDataArray[$sku . '_' . $parentId][Constants::EC_VARIANT_ID] = $variantId;
                }
            }

            foreach ($this->parentProductHelper->getGroupedParentIds($productId) ?? [] as $parentId) {
                $unsetArray[$productId] = $productId;
                $productDataArray[$sku . '_' . $parentId] = $productDataArray[$productId];
                $productDataArray[$sku . '_' . $parentId][Constants::OBJECTTYPE] = Constants::VARIANT;
                $productDataArray[$sku . '_' . $parentId][Constants::EC_PARENT_ID] = $parentId;
                $variantId = $this->buildVariantId($productDataArray[$sku . '_' . $parentId], (int)$parentId, (string)$productId);
                if ($variantId !== null) {
                    $productDataArray[$sku . '_' . $parentId][Constants::EC_VARIANT_ID] = $variantId;
                }
            }
            if (!empty($unsetArray)) {
                foreach ($unsetArray as $child) {
                    unset($productDataArray[$child]);
                }
            }
            $this->getMergeParentChildData($productDataArray, $childProductArray, $tableName, [], 'DeltaSync', $sharedCatalogPrice);
        } catch (\Exception $e) {
            $this->coveoLogger->error($e->getMessage());
            $this->emailHelper->sendEmail($e->getMessage(), Constants::ERROR, null);
            throw $e;
        }
    }

    /**
     * Determine whether a Product record should be scoped by parent_id in sync table.
     *
     * @param array $productData
     * @return bool
     */
    private function hasParentScopedItemGroup(array $productData): bool
    {
        if (!isset($productData[Constants::EC_ITEM_GROUP_ID], $productData[Constants::DOCUMENTID])) {
            return false;
        }

        if (!preg_match('/^product:\/\/(\d+)/', (string)$productData[Constants::DOCUMENTID], $matches)) {
            return false;
        }

        $documentProductId = (int)$matches[1];
        return ((int)$productData[Constants::EC_ITEM_GROUP_ID] !== $documentProductId);
    }

    /**
     * Build variant ID from child entity identifier and parent ID.
     *
     * @param array $productData
     * @param int $parentId
     * @param string|null $fallbackChildId
     * @return string|null
     */
    private function buildVariantId(array $productData, int $parentId, ?string $fallbackChildId = null): ?string
    {
        $childIdentifier = null;
        if (!empty($productData[Constants::EC_ENTITY_ID])) {
            $childIdentifier = (string)$productData[Constants::EC_ENTITY_ID];
        } elseif (!empty($productData[Constants::DOCUMENTID])
            && preg_match('/^product:\/\/(\d+)/', (string)$productData[Constants::DOCUMENTID], $matches)) {
            $childIdentifier = (string)$matches[1];
        } elseif ($fallbackChildId !== null && $fallbackChildId !== '' && ctype_digit($fallbackChildId)) {
            $childIdentifier = $fallbackChildId;
        }

        if ($childIdentifier === null) {
            return null;
        }

        return $childIdentifier . '_' . $parentId;
    }

    /**
     * Return a complete child payload from cache or by building/loading the product.
     *
     * @param array $parentProductArray
     * @param int $childId
     * @param object|null $childProduct
     * @return array|null
     */
    private function getOrBuildChildPayload(array &$parentProductArray, int $childId, $childProduct = null): ?array
    {
        if (isset($parentProductArray[$childId]) && count($parentProductArray[$childId]) > 2) {
            return $parentProductArray[$childId];
        }

        $product = $childProduct;
        if ($product === null) {
            $product = $this->productLookupHelper->getProductsById($childId);
        }

        if (!$product) {
            return null;
        }

        $payload = $this->productDataBuilder->build($product);
        $parentProductArray[$childId] = $payload;

        return $payload;
    }

    /**
     * Resolve stable sync-table product key from payload data.
     *
     * Uses entity_id-based identity (with optional standalone suffix) while
     * keeping legacy `product_sku` column naming for compatibility.
     *
     * @param array $productData
     * @param string|null $fallbackKey
     * @return string
     */
    private function getSyncTableProductKey(array $productData, ?string $fallbackKey = null): string
    {
        $baseKey = '';
        if (!empty($productData[Constants::EC_ENTITY_ID])) {
            $baseKey = (string)$productData[Constants::EC_ENTITY_ID];
        } elseif (!empty($productData[Constants::DOCUMENTID])
            && preg_match('/^product:\/\/(\d+)/', (string)$productData[Constants::DOCUMENTID], $matches)) {
            $baseKey = (string)$matches[1];
        } elseif (!empty($productData[Constants::EC_SKUS])) {
            $baseKey = (string)$productData[Constants::EC_SKUS];
        } elseif ($fallbackKey !== null && $fallbackKey !== '') {
            $baseKey = $fallbackKey;
        }

        $docId = (string)($productData[Constants::DOCUMENTID] ?? '');
        $isStandalone = substr($docId, -strlen(Constants::STANDALONE_DOCID_SUFFIX)) === Constants::STANDALONE_DOCID_SUFFIX;
        if ($isStandalone && substr($baseKey, -strlen(Constants::STANDALONE_DOCID_SUFFIX)) !== Constants::STANDALONE_DOCID_SUFFIX) {
            $baseKey .= Constants::STANDALONE_DOCID_SUFFIX;
        }

        return $baseKey;
    }

    /**
     * Unset Child from parent Product
     *
     * @param string $tableName
     * @param int $parentId
     * @param array $childProductArray
     * @return void
     */
    public function unsetChildFromParent($tableName, $parentId, $childProductArray)
    {
        try {
            $connection = $this->resourceConnection->getConnection();
            $resolvedTableName = $connection->getTableName($tableName);
            $select = $connection->select()
                ->from($resolvedTableName, [Constants::PRODUCT_SKU, Constants::PARENT_ID, Constants::JSON_STRING, Constants::RECORD_ID, Constants::ACTION]);
            if ($parentId) {
                $select->where(Constants::PARENT_ID . ' = ?', $parentId);
            }
            $tableRecordArray = $connection->fetchAll($select);
            if (!empty($tableRecordArray)) {
                foreach ($tableRecordArray as $tableRecord) {
                    $productsToEvaluate = [];
                    if (preg_match('/^(\d+)(?:' . preg_quote(Constants::STANDALONE_DOCID_SUFFIX, '/') . ')?$/', (string)$tableRecord[Constants::PRODUCT_SKU], $matches)) {
                        $product = $this->productLookupHelper->getProductsById((int)$matches[1]);
                        if ($product) {
                            $productsToEvaluate[] = $product;
                        }
                    } else {
                        $productCollection = $this->productCollectionHelper->getProductsBySku($tableRecord[Constants::PRODUCT_SKU]);
                        foreach ($productCollection as $product) {
                            $productsToEvaluate[] = $product;
                        }
                    }

                    foreach ($productsToEvaluate as $product) {
                        $productDataDecodeArray = (array)json_decode($tableRecord[Constants::JSON_STRING]);
                        if (array_key_exists(Constants::CAT . Constants::STATUS, $productDataDecodeArray)) {
                            if ($product->getStatus() == 1) {
                                $productDataDecodeArray[Constants::CAT . Constants::STATUS] = 1;
                                $connection->update($connection->getTableName($tableName), [Constants::SYNC_STATUS => Constants::PENDING, Constants::ACTION => 'U', Constants::TIMESTAMP => $this->dateTime->gmtDate(), Constants::JSON_STRING => json_encode($productDataDecodeArray)], [Constants::RECORD_ID . ' = ?' => $tableRecord[Constants::RECORD_ID]]);
                            }
                            if ($product->getStatus() != 1 && $tableRecord[Constants::ACTION] == 'U') {
                                $this->syncTableHelper->setDisableProduct($tableName, $tableRecord[Constants::PRODUCT_SKU], $parentId);
                            }
                        }
                    }
                    if (!array_key_exists($tableRecord[Constants::PRODUCT_SKU], $childProductArray)) {
                        $this->syncTableHelper->setDisableProduct($tableName, $tableRecord[Constants::PRODUCT_SKU], $parentId);
                    }
                }
            }
        } catch (\Exception $e) {
            $this->coveoLogger->error($e->getMessage());
            $this->emailHelper->sendEmail($e->getMessage(), Constants::ERROR, null);
        }
    }
}
