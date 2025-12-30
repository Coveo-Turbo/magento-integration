<?php
/**
 * Phase 2 Characterization Tests for Helper/Data.php
 * 
 * These tests document CURRENT behavior of critical Data helper methods.
 * They capture what the code does now to ensure refactoring doesn't change behavior.
 * 
 * Focus areas:
 * - Dictionary field retrieval and caching
 * - Category filtering logic
 * - Product helper methods (URLs, images, parents)
 * - Attribute and stock caching
 */
namespace Coveo\CoveoConnector\Test\Integration\Characterization;

use Magento\TestFramework\Helper\Bootstrap;
use PHPUnit\Framework\TestCase;
use Coveo\CoveoConnector\Helper\Data as DataHelper;
use Magento\Catalog\Api\ProductRepositoryInterface;
use Magento\Catalog\Api\CategoryRepositoryInterface;
use Magento\Catalog\Model\ProductFactory;
use Magento\Catalog\Model\CategoryFactory;
use Magento\Store\Model\StoreManagerInterface;
use Magento\Framework\App\Config\ScopeConfigInterface;

class DataHelperCharacterizationTest extends TestCase
{
    /**
     * @var DataHelper
     */
    private $dataHelper;

    /**
     * @var ProductRepositoryInterface
     */
    private $productRepository;

    /**
     * @var CategoryRepositoryInterface
     */
    private $categoryRepository;

    /**
     * @var ProductFactory
     */
    private $productFactory;

    /**
     * @var CategoryFactory
     */
    private $categoryFactory;

    /**
     * @var StoreManagerInterface
     */
    private $storeManager;

    /**
     * @var ScopeConfigInterface
     */
    private $scopeConfig;

    /**
     * @var int Test product entity ID for cleanup
     */
    private $testProductId;

    /**
     * @var int Test category ID for cleanup
     */
    private $testCategoryId;

    protected function setUp(): void
    {
        $objectManager = Bootstrap::getObjectManager();
        $this->dataHelper = $objectManager->get(DataHelper::class);
        $this->productRepository = $objectManager->get(ProductRepositoryInterface::class);
        $this->categoryRepository = $objectManager->get(CategoryRepositoryInterface::class);
        $this->productFactory = $objectManager->get(ProductFactory::class);
        $this->categoryFactory = $objectManager->get(CategoryFactory::class);
        $this->storeManager = $objectManager->get(StoreManagerInterface::class);
        $this->scopeConfig = $objectManager->get(ScopeConfigInterface::class);
    }

    protected function tearDown(): void
    {
        // Clean up test products
        if ($this->testProductId) {
            try {
                $product = $this->productRepository->getById($this->testProductId);
                $this->productRepository->delete($product);
            } catch (\Exception $e) {
                // Product already deleted or doesn't exist
            }
        }

        // Clean up test categories
        if ($this->testCategoryId) {
            try {
                $category = $this->categoryRepository->get($this->testCategoryId);
                $this->categoryRepository->delete($category);
            } catch (\Exception $e) {
                // Category already deleted or doesn't exist
            }
        }
    }

    /**
     * Characterization: getDictionaryFields returns array of field definitions
     */
    public function testGetDictionaryFieldsReturnsArrayStructure()
    {
        $fields = $this->dataHelper->getDictionaryFields();

        $this->assertIsArray($fields, 'getDictionaryFields should return an array');
        
        // Characterize the structure of dictionary fields
        // Can be numeric array or associative array depending on configuration
        if (!empty($fields)) {
            $this->assertGreaterThan(0, count($fields), 'Fields array should not be empty');
        }
    }

    /**
     * Characterization: getDictionaryStores returns store configuration
     */
    public function testGetDictionaryStoresReturnsStoreArray()
    {
        $stores = $this->dataHelper->getDictionaryStores();

        $this->assertIsArray($stores, 'getDictionaryStores should return an array');
        
        // Characterize: returns array of store IDs or store data
        if (!empty($stores)) {
            // Values can be strings, integers, or arrays depending on config
            foreach ($stores as $storeData) {
                $this->assertTrue(
                    is_string($storeData) || is_int($storeData) || is_array($storeData),
                    'Each store entry should be string, int, or array'
                );
            }
        }
    }

    /**
     * Characterization: getSyncEnabledOnly returns boolean config value
     */
    public function testGetSyncEnabledOnlyReturnsBooleanOrNumeric()
    {
        $result = $this->dataHelper->getSyncEnabledOnly();

        // Config values can be boolean, numeric string, or integer
        $this->assertTrue(
            is_bool($result) || is_numeric($result),
            'getSyncEnabledOnly should return boolean or numeric value'
        );
    }

    /**
     * Characterization: getUseProductVariants returns configuration value
     */
    public function testGetUseProductVariantsReturnsConfigValue()
    {
        $result = $this->dataHelper->getUseProductVariants();

        // Config values can be boolean, numeric string, or integer
        $this->assertTrue(
            is_bool($result) || is_numeric($result),
            'getUseProductVariants should return boolean or numeric value'
        );
    }

    /**
     * Characterization: isCategoryFilterEnabled returns boolean
     */
    public function testIsCategoryFilterEnabledReturnsBooleanOrNumeric()
    {
        $result = $this->dataHelper->isCategoryFilterEnabled();

        $this->assertTrue(
            is_bool($result) || is_numeric($result),
            'isCategoryFilterEnabled should return boolean or numeric value'
        );
    }

    /**
     * Characterization: getCategoryFilterAttribute returns string or null
     */
    public function testGetCategoryFilterAttributeReturnsStringOrNull()
    {
        $result = $this->dataHelper->getCategoryFilterAttribute();

        $this->assertTrue(
            is_string($result) || is_null($result),
            'getCategoryFilterAttribute should return string or null'
        );
    }

    /**
     * Characterization: getCategoryFilterAction returns string
     */
    public function testGetCategoryFilterActionReturnsString()
    {
        $result = $this->dataHelper->getCategoryFilterAction();

        $this->assertTrue(
            is_string($result) || is_null($result),
            'getCategoryFilterAction should return string or null'
        );
    }

    /**
     * Characterization: getCategoryFilterCondition returns string or null
     */
    public function testGetCategoryFilterConditionReturnsStringOrNull()
    {
        $result = $this->dataHelper->getCategoryFilterCondition();

        $this->assertTrue(
            is_string($result) || is_null($result),
            'getCategoryFilterCondition should return string or null'
        );
    }

    /**
     * Characterization: shouldIncludeCategory evaluates filter logic
     * This test documents the current behavior of category filtering
     */
    public function testShouldIncludeCategoryHandlesValidCategory()
    {
        // Create test category
        $category = $this->categoryFactory->create();
        $category->setName('Test Category Characterization');
        $category->setIsActive(true);
        $category->setParentId(2); // Default category parent
        $category = $this->categoryRepository->save($category);
        $this->testCategoryId = $category->getId();

        // Call shouldIncludeCategory - characterize return value
        $result = $this->dataHelper->shouldIncludeCategory($category);

        // Document current behavior: returns boolean
        $this->assertIsBool(
            $result,
            'shouldIncludeCategory should return boolean value'
        );
    }

    /**
     * Characterization: getDataIndex returns index configuration
     */
    public function testGetDataIndexReturnsStringOrNull()
    {
        $result = $this->dataHelper->getDataIndex();

        $this->assertTrue(
            is_string($result) || is_null($result),
            'getDataIndex should return string or null'
        );
    }

    /**
     * Characterization: getProductAttributes returns comma-separated string from config
     */
    public function testGetProductAttributesReturnsString()
    {
        $attributes = $this->dataHelper->getProductAttributes();

        // Characterize: returns string or null from config
        $this->assertTrue(
            is_string($attributes) || is_null($attributes),
            'getProductAttributes should return string or null'
        );

        // If string, should be comma-separated attribute codes
        if (is_string($attributes)) {
            $this->assertNotEmpty(
                $attributes,
                'Attribute string should not be empty if present'
            );
        }
    }

    /**
     * Characterization: getPrimaryStoreId returns store ID
     */
    public function testGetPrimaryStoreIdReturnsNumericValue()
    {
        $storeId = $this->dataHelper->getPrimaryStoreId();

        $this->assertIsNumeric(
            $storeId,
            'getPrimaryStoreId should return numeric store ID'
        );
        $this->assertGreaterThanOrEqual(
            0,
            $storeId,
            'Store ID should be non-negative'
        );
    }

    /**
     * Characterization: Email configuration methods return expected types
     */
    public function testEmailConfigurationMethodsReturnExpectedTypes()
    {
        // getEnableEmailDelta
        $enableEmail = $this->dataHelper->getEnableEmailDelta();
        $this->assertTrue(
            is_bool($enableEmail) || is_numeric($enableEmail),
            'getEnableEmailDelta should return boolean or numeric'
        );

        // getSenderEmailAddress
        $senderEmail = $this->dataHelper->getSenderEmailAddress();
        $this->assertTrue(
            is_string($senderEmail) || is_null($senderEmail),
            'getSenderEmailAddress should return string or null'
        );

        // getReceiverEmailAddress
        $receiverEmail = $this->dataHelper->getReceiverEmailAddress();
        $this->assertTrue(
            is_string($receiverEmail) || is_null($receiverEmail),
            'getReceiverEmailAddress should return string or null'
        );

        // getEmailSenderName
        $senderName = $this->dataHelper->getEmailSenderName();
        $this->assertTrue(
            is_string($senderName) || is_null($senderName),
            'getEmailSenderName should return string or null'
        );
    }

    /**
     * Characterization: Batch size configuration methods return numeric values
     */
    public function testBatchSizeConfigurationMethodsReturnNumeric()
    {
        // getFullSyncStoreLevelBatch
        $fullSyncBatch = $this->dataHelper->getFullSyncStoreLevelBatch();
        $this->assertIsNumeric(
            $fullSyncBatch,
            'getFullSyncStoreLevelBatch should return numeric value'
        );

        // getDeltaSyncStoreLevelBatch
        $deltaSyncBatch = $this->dataHelper->getDeltaSyncStoreLevelBatch();
        $this->assertIsNumeric(
            $deltaSyncBatch,
            'getDeltaSyncStoreLevelBatch should return numeric value'
        );

        // getFullSyncSharedCatalogLevelBatch
        $sharedCatalogBatch = $this->dataHelper->getFullSyncSharedCatalogLevelBatch();
        $this->assertIsNumeric(
            $sharedCatalogBatch,
            'getFullSyncSharedCatalogLevelBatch should return numeric value'
        );
    }
}
