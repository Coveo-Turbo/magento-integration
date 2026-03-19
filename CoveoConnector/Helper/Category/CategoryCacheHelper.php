<?php
/**
 * Coveo Connector Category Cache Helper.
 *
 * @category: Magento
 * @package: Coveo/CoveoConnector
 * @copyright: Copyright © 2022 Magento, Inc. All rights reserved.
 * See COPYING.txt for license details.
 * @author: Perficient and Coveo
 * @keywords: Module Coveo_CoveoConnector
 */

namespace Coveo\CoveoConnector\Helper\Category;

use Magento\Store\Model\StoreManagerInterface;
use Magento\Store\Model\App\Emulation;
use Magento\Catalog\Model\ResourceModel\Category\CollectionFactory as CategoryCollectionFactory;
use Magento\Framework\Url as UrlFactory;
use Coveo\CoveoConnector\Logger\Logger as CoveoLogger;
use Coveo\CoveoConnector\Helper\Category\CategoryFilterHelper;

/**
 * Class CategoryCacheHelper
 * Handles category caching operations for bulk product processing
 * @package Coveo\CoveoConnector\Helper\Category
 */
class CategoryCacheHelper
{
    /**
     * Entity ID constant for collection filtering
     */
    const ENTITY_ID = 'entity_id';

    /**
     * Maximum category depth to support (levels 1-10)
     * This defines how deep the category hierarchy can be indexed
     */
    const MAX_CATEGORY_DEPTH = 10;

    /**
     * Category level name constants for backward compatibility
     */
    const CAT_CATEGORY_LEVEL_1_NAME = 'cat_category_level_1_name';
    const CAT_CATEGORY_LEVEL_2_NAME = 'cat_category_level_2_name';
    const CAT_CATEGORY_LEVEL_3_NAME = 'cat_category_level_3_name';
    const CAT_CATEGORY_LEVEL_1_URL = 'cat_category_level_1_url';
    const CAT_CATEGORY_LEVEL_2_URL = 'cat_category_level_2_url';
    const CAT_CATEGORY_LEVEL_3_URL = 'cat_category_level_3_url';

    /**
     * @var StoreManagerInterface
     */
    protected $storeManager;

    /**
     * @var Emulation
     */
    protected $appEmulation;

    /**
     * @var CategoryCollectionFactory
     */
    protected $categoryCollectionFactory;

    /**
     * @var UrlFactory
     */
    protected $urlFactory;

    /**
     * @var CoveoLogger
     */
    protected $coveoLogger;

    /**
     * @var CategoryFilterHelper
     */
    protected $categoryFilterHelper;

    /**
     * Category cache for bulk operations
     * Format: [categoryId => ['name' => string, 'url' => string, 'parent_ids' => array, 'category' => Category, 'request_path' => string]]
     *
     * @var array
     */
    protected $categoryCache = [];

    /**
     * Whether categories have been pre-loaded
     *
     * @var bool
     */
    protected $categoryCacheLoaded = false;

    /**
     * Store ID for which categories are cached
     *
     * @var int|null
     */
    protected $categoryCacheStoreId = null;

    /**
     * @param StoreManagerInterface $storeManager
     * @param Emulation $appEmulation
     * @param CategoryCollectionFactory $categoryCollectionFactory
     * @param UrlFactory $urlFactory
     * @param CoveoLogger $coveoLogger
     * @param CategoryFilterHelper $categoryFilterHelper
     */
    public function __construct(
        StoreManagerInterface $storeManager,
        Emulation $appEmulation,
        CategoryCollectionFactory $categoryCollectionFactory,
        UrlFactory $urlFactory,
        CoveoLogger $coveoLogger,
        CategoryFilterHelper $categoryFilterHelper
    ) {
        $this->storeManager = $storeManager;
        $this->appEmulation = $appEmulation;
        $this->categoryCollectionFactory = $categoryCollectionFactory;
        $this->urlFactory = $urlFactory;
        $this->coveoLogger = $coveoLogger;
        $this->categoryFilterHelper = $categoryFilterHelper;
    }

    /**
     * Preload all categories for a batch of products
     * This performs a single query to load all categories that any product in the batch belongs to,
     * plus all their parent categories. This dramatically reduces query count during getCategoryName().
     *
     * Call this method before processing a batch of products with getCategoryName().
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
     * Check if category cache is loaded for a given store
     *
     * @param int|null $storeId
     * @return bool
     */
    public function isCategoryCacheLoaded($storeId = null)
    {
        if ($storeId === null) {
            return $this->categoryCacheLoaded;
        }
        // Use == for loose comparison to handle int/string type differences
        return $this->categoryCacheLoaded && $this->categoryCacheStoreId == $storeId;
    }

    /**
     * Get category cache for a given category ID
     *
     * @param int $categoryId
     * @return array|null
     */
    public function getCategoryFromCache($categoryId)
    {
        return $this->categoryCache[$categoryId] ?? null;
    }

    /**
     * Get category name using pre-loaded cache (PERFORMANCE OPTIMIZED PATH)
     * This method is called when categories have been bulk-loaded via preloadCategoriesForProducts()
     *
     * @param array $categoryIds
     * @param int $storeId
     * @return array
     */
    public function getCategoryNameFromCache($categoryIds, $storeId)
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
                if (!$this->categoryFilterHelper->shouldIncludeCategory($category)) {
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
                        if (!$this->categoryFilterHelper->shouldIncludeCategory($parentCategory)) {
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
     * Get category name for a product (full method that handles both cached and non-cached paths)
     * 
     * @param \Magento\Catalog\Model\Product $product
     * @param callable|null $sendEmailCallback Optional callback for error notifications
     * @return array
     */
    public function getCategoryName($product, $sendEmailCallback = null)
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
                        if (!$this->categoryFilterHelper->shouldIncludeCategory($category)) {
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
                                if (!$this->categoryFilterHelper->shouldIncludeCategory($categoryData)) {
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
            if ($sendEmailCallback !== null) {
                $sendEmailCallback($e->getMessage(), 'error', null);
            }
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
}
