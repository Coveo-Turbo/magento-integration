<?php
/**
 * Characterization Tests for Coveo Connector Helpers
 * 
 * These tests document CURRENT behavior of critical helper methods.
 * They capture what the code does now to ensure refactoring doesn't change behavior.
 * 
 * NOTE: Methods originally in Data helper have been refactored to specialized helpers:
 * - ConfigHelper: Core configuration methods
 * - DictionaryStoreHelper: Dictionary store/field configuration
 * - DictionaryFieldHelper: Dictionary field value methods
 * - CategoryFilterHelper: Category filtering logic
 * - StoreHelper: Store-related configuration
 * - ProductDataBuilder: Product transformation to Coveo documents
 * - EmailHelper: Email notifications
 */
namespace Coveo\CoveoConnector\Test\Integration\Characterization;

use Magento\TestFramework\Helper\Bootstrap;
use PHPUnit\Framework\TestCase;
use Coveo\CoveoConnector\Helper\Config\ConfigHelper;
use Coveo\CoveoConnector\Helper\Dictionary\DictionaryStoreHelper;
use Coveo\CoveoConnector\Helper\Category\CategoryFilterHelper;
use Coveo\CoveoConnector\Helper\Config\StoreHelper;
use Magento\Catalog\Api\ProductRepositoryInterface;
use Magento\Catalog\Api\CategoryRepositoryInterface;
use Magento\Catalog\Model\ProductFactory;
use Magento\Catalog\Model\CategoryFactory;
use Magento\Store\Model\StoreManagerInterface;
use Magento\Framework\App\Config\ScopeConfigInterface;

class DataHelperCharacterizationTest extends TestCase
{
    /** @var ConfigHelper */
    private $configHelper;

    /** @var DictionaryStoreHelper */
    private $dictionaryStoreHelper;

    /** @var CategoryFilterHelper */
    private $categoryFilterHelper;

    /** @var StoreHelper */
    private $storeHelper;

    /** @var ProductRepositoryInterface */
    private $productRepository;

    /** @var CategoryRepositoryInterface */
    private $categoryRepository;

    /** @var ProductFactory */
    private $productFactory;

    /** @var CategoryFactory */
    private $categoryFactory;

    /** @var StoreManagerInterface */
    private $storeManager;

    /** @var ScopeConfigInterface */
    private $scopeConfig;

    /** @var int Test category ID for cleanup */
    private $testCategoryId;

    protected function setUp(): void
    {
        $objectManager = Bootstrap::getObjectManager();
        $this->configHelper = $objectManager->get(ConfigHelper::class);
        $this->dictionaryStoreHelper = $objectManager->get(DictionaryStoreHelper::class);
        $this->categoryFilterHelper = $objectManager->get(CategoryFilterHelper::class);
        $this->storeHelper = $objectManager->get(StoreHelper::class);
        $this->productRepository = $objectManager->get(ProductRepositoryInterface::class);
        $this->categoryRepository = $objectManager->get(CategoryRepositoryInterface::class);
        $this->productFactory = $objectManager->get(ProductFactory::class);
        $this->categoryFactory = $objectManager->get(CategoryFactory::class);
        $this->storeManager = $objectManager->get(StoreManagerInterface::class);
        $this->scopeConfig = $objectManager->get(ScopeConfigInterface::class);
    }

    protected function tearDown(): void
    {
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
     * Method in: DictionaryStoreHelper
     */
    public function testGetDictionaryFieldsReturnsArrayStructure()
    {
        $fields = $this->dictionaryStoreHelper->getDictionaryFields();

        $this->assertIsArray($fields, 'getDictionaryFields should return an array');
        
        if (!empty($fields)) {
            $this->assertGreaterThan(0, count($fields), 'Fields array should not be empty');
        }
    }

    /**
     * Characterization: getDictionaryStores returns store configuration
     * Method in: DictionaryStoreHelper
     */
    public function testGetDictionaryStoresReturnsStoreArray()
    {
        $stores = $this->dictionaryStoreHelper->getDictionaryStores();

        $this->assertIsArray($stores, 'getDictionaryStores should return an array');
        
        if (!empty($stores)) {
            foreach ($stores as $storeId) {
                $this->assertTrue(
                    is_string($storeId) || is_int($storeId),
                    'Each store entry should be a store ID (string or int)'
                );
            }
        }
    }

    /**
     * Characterization: getSyncEnabledOnly returns boolean config value
     * Method in: StoreHelper
     */
    public function testGetSyncEnabledOnlyReturnsBooleanOrNumeric()
    {
        $result = $this->storeHelper->getSyncEnabledOnly();

        $this->assertTrue(
            is_bool($result) || is_numeric($result),
            'getSyncEnabledOnly should return boolean or numeric value'
        );
    }

    /**
     * Characterization: getUseProductVariants returns configuration value
     * Method in: ConfigHelper
     */
    public function testGetUseProductVariantsReturnsConfigValue()
    {
        $result = $this->configHelper->getUseProductVariants();

        $this->assertTrue(
            is_bool($result) || is_numeric($result),
            'getUseProductVariants should return boolean or numeric value'
        );
    }

    /**
     * Characterization: isCategoryFilterEnabled returns boolean
     * Method in: CategoryFilterHelper
     */
    public function testIsCategoryFilterEnabledReturnsBooleanOrNumeric()
    {
        $result = $this->categoryFilterHelper->isCategoryFilterEnabled();

        $this->assertTrue(
            is_bool($result) || is_numeric($result),
            'isCategoryFilterEnabled should return boolean or numeric value'
        );
    }

    /**
     * Characterization: getCategoryFilterAttribute returns string or null
     * Method in: CategoryFilterHelper
     */
    public function testGetCategoryFilterAttributeReturnsStringOrNull()
    {
        $result = $this->categoryFilterHelper->getCategoryFilterAttribute();

        $this->assertTrue(
            is_string($result) || is_null($result),
            'getCategoryFilterAttribute should return string or null'
        );
    }

    /**
     * Characterization: getCategoryFilterAction returns string or null
     * Method in: CategoryFilterHelper
     */
    public function testGetCategoryFilterActionReturnsStringOrNull()
    {
        $result = $this->categoryFilterHelper->getCategoryFilterAction();

        $this->assertTrue(
            is_string($result) || is_null($result),
            'getCategoryFilterAction should return string or null'
        );
    }

    /**
     * Characterization: getCategoryFilterCondition returns string or null
     * Method in: CategoryFilterHelper
     */
    public function testGetCategoryFilterConditionReturnsStringOrNull()
    {
        $result = $this->categoryFilterHelper->getCategoryFilterCondition();

        $this->assertTrue(
            is_string($result) || is_null($result),
            'getCategoryFilterCondition should return string or null'
        );
    }

    /**
     * Characterization: shouldIncludeCategory evaluates filter logic
     * Method in: CategoryFilterHelper
     */
    public function testShouldIncludeCategoryHandlesValidCategory()
    {
        $category = $this->categoryFactory->create();
        $category->setName('Test Category Characterization');
        $category->setIsActive(true);
        $category->setParentId(2);
        $category = $this->categoryRepository->save($category);
        $this->testCategoryId = $category->getId();

        $result = $this->categoryFilterHelper->shouldIncludeCategory($category);

        $this->assertIsBool($result, 'shouldIncludeCategory should return boolean value');
    }

    /**
     * Characterization: getDataIndex returns index configuration
     * Method in: ConfigHelper
     */
    public function testGetDataIndexReturnsStringOrNull()
    {
        $result = $this->configHelper->getDataIndex();

        $this->assertTrue(
            is_string($result) || is_null($result),
            'getDataIndex should return string or null'
        );
    }

    /**
     * Characterization: getProductAttributes returns comma-separated string from config
     * Method in: ConfigHelper
     */
    public function testGetProductAttributesReturnsString()
    {
        $attributes = $this->configHelper->getProductAttributes();

        $this->assertTrue(
            is_string($attributes) || is_null($attributes),
            'getProductAttributes should return string or null'
        );

        if (is_string($attributes)) {
            $this->assertNotEmpty($attributes, 'Attribute string should not be empty if present');
        }
    }

    /**
     * Characterization: getPrimaryStoreId returns store ID
     * Method in: ConfigHelper
     */
    public function testGetPrimaryStoreIdReturnsNumericValue()
    {
        $storeId = $this->configHelper->getPrimaryStoreId();

        $this->assertIsNumeric($storeId, 'getPrimaryStoreId should return numeric store ID');
        $this->assertGreaterThanOrEqual(0, $storeId, 'Store ID should be non-negative');
    }

    /**
     * Characterization: Email configuration methods return expected types
     * Methods in: ConfigHelper
     */
    public function testEmailConfigurationMethodsReturnExpectedTypes()
    {
        $enableEmail = $this->configHelper->getEnableEmailDelta();
        $this->assertTrue(
            is_bool($enableEmail) || is_numeric($enableEmail),
            'getEnableEmailDelta should return boolean or numeric'
        );

        $senderEmail = $this->configHelper->getSenderEmailAddress();
        $this->assertTrue(
            is_string($senderEmail) || is_null($senderEmail),
            'getSenderEmailAddress should return string or null'
        );

        $receiverEmail = $this->configHelper->getReceiverEmailAddress();
        $this->assertTrue(
            is_string($receiverEmail) || is_null($receiverEmail),
            'getReceiverEmailAddress should return string or null'
        );

        $senderName = $this->configHelper->getEmailSenderName();
        $this->assertTrue(
            is_string($senderName) || is_null($senderName),
            'getEmailSenderName should return string or null'
        );
    }

    /**
     * Characterization: Batch size configuration methods return numeric values
     * Methods in: ConfigHelper
     */
    public function testBatchSizeConfigurationMethodsReturnNumeric()
    {
        $fullSyncBatch = $this->configHelper->getFullSyncStoreLevelBatch();
        $this->assertIsNumeric($fullSyncBatch, 'getFullSyncStoreLevelBatch should return numeric value');

        $deltaSyncBatch = $this->configHelper->getDeltaSyncStoreLevelBatch();
        $this->assertIsNumeric($deltaSyncBatch, 'getDeltaSyncStoreLevelBatch should return numeric value');

        $sharedCatalogBatch = $this->configHelper->getFullSyncSharedCatalogLevelBatch();
        $this->assertIsNumeric($sharedCatalogBatch, 'getFullSyncSharedCatalogLevelBatch should return numeric value');
    }

    /**
     * Characterization: isActive returns module activation state
     * Method in: ConfigHelper
     */
    public function testIsActiveReturnsBooleanOrNumeric()
    {
        $result = $this->configHelper->isActive();

        $this->assertTrue(
            is_bool($result) || is_numeric($result),
            'isActive should return boolean or numeric value'
        );
    }
}
