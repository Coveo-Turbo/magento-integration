<?php
/**
 * Phase 2 Edge Case Tests
 * 
 * Tests behavior with null values, empty arrays, special characters, and missing attributes.
 * Ensures methods handle unexpected inputs gracefully without breaking.
 */
namespace Coveo\CoveoConnector\Test\Integration\Characterization;

use Magento\TestFramework\Helper\Bootstrap;
use PHPUnit\Framework\TestCase;
use Coveo\CoveoConnector\Model\Sync\ProductSync;
use Coveo\CoveoConnector\Helper\Sync\SyncTableHelper;
use Coveo\CoveoConnector\Helper\Product\ProductLookupHelper;
use Coveo\CoveoConnector\Helper\Product\ParentChildProcessor;
use Coveo\CoveoConnector\Helper\Config\ConfigHelper;
use Coveo\CoveoConnector\Helper\Dictionary\DictionaryStoreHelper;
use Coveo\CoveoConnector\Helper\Category\CategoryFilterHelper;
use Magento\Framework\App\ResourceConnection;

class EdgeCaseCharacterizationTest extends TestCase
{
    /**
     * @var ProductSync
     */
    private $productSync;

    /**
     * @var SyncTableHelper
     */
    private $syncTableHelper;

    /**
     * @var ProductLookupHelper
     */
    private $productLookupHelper;

    /**
     * @var ParentChildProcessor
     */
    private $parentChildProcessor;

    /**
     * @var ConfigHelper
     */
    private $configHelper;

    /**
     * @var DictionaryStoreHelper
     */
    private $dictionaryStoreHelper;

    /**
     * @var CategoryFilterHelper
     */
    private $categoryFilterHelper;

    /**
     * @var ResourceConnection
     */
    private $resourceConnection;

    /**
     * @var \Magento\Framework\DB\Adapter\AdapterInterface
     */
    private $connection;

    protected function setUp(): void
    {
        $objectManager = Bootstrap::getObjectManager();
        $this->productSync = $objectManager->get(ProductSync::class);
        $this->syncTableHelper = $objectManager->get(SyncTableHelper::class);
        $this->productLookupHelper = $objectManager->get(ProductLookupHelper::class);
        $this->parentChildProcessor = $objectManager->get(ParentChildProcessor::class);
        $this->configHelper = $objectManager->get(ConfigHelper::class);
        $this->dictionaryStoreHelper = $objectManager->get(DictionaryStoreHelper::class);
        $this->categoryFilterHelper = $objectManager->get(CategoryFilterHelper::class);
        $this->resourceConnection = $objectManager->get(ResourceConnection::class);
        $this->connection = $this->resourceConnection->getConnection();
    }

    /**
     * Edge case: getProductSkusByIds with empty array
     */
    public function testGetProductSkusByIdsHandlesEmptyArray()
    {
        $result = $this->productLookupHelper->getProductSkusByIds([]);

        $this->assertIsArray(
            $result,
            'getProductSkusByIds should return array even for empty input'
        );
        $this->assertEmpty(
            $result,
            'Result should be empty for empty input array'
        );
    }

    /**
     * Edge case: getProductPricesByIds with empty array
     */
    public function testGetProductPricesByIdsHandlesEmptyArray()
    {
        $result = $this->productLookupHelper->getProductPricesByIds([]);

        $this->assertIsArray(
            $result,
            'getProductPricesByIds should return array even for empty input'
        );
        $this->assertEmpty(
            $result,
            'Result should be empty for empty input array'
        );
    }

    /**
     * Edge case: getProductsById with invalid ID
     */
    public function testGetProductsByIdHandlesInvalidId()
    {
        $invalidId = 999999999; // Non-existent product ID

        $result = $this->productLookupHelper->getProductsById($invalidId);

        // Characterize: method returns false or null for invalid ID
        $this->assertTrue(
            $result === false || $result === null,
            'getProductsById should return false or null for invalid ID'
        );
    }

    /**
     * Edge case: checkDataExist with null SKU
     */
    public function testCheckDataExistHandlesNullSku()
    {
        $result = $this->syncTableHelper->checkDataExist(
            'coveo_record_sync',
            null, // Null SKU
            null
        );

        // Characterize: method handles null gracefully by returning false
        $this->assertFalse(
            $result,
            'checkDataExist should return false with null SKU'
        );
    }

    /**
     * Edge case: checkDataExist with empty string SKU
     */
    public function testCheckDataExistHandlesEmptyStringSku()
    {
        $result = $this->syncTableHelper->checkDataExist(
            'coveo_record_sync',
            '', // Empty string SKU
            null
        );

        // Characterize: method handles empty string gracefully by returning false
        $this->assertFalse(
            $result,
            'checkDataExist should return false with empty SKU'
        );
    }

    /**
     * Edge case: getTableRecords with zero limit
     */
    public function testGetTableRecordsHandlesZeroLimit()
    {
        $result = $this->syncTableHelper->getTableRecords(
            'coveo_record_sync',
            null,
            null,
            0 // Zero limit
        );

        $this->assertIsArray(
            $result,
            'getTableRecords should return array even with zero limit'
        );
    }

    /**
     * Edge case: getTableRecords with null status filter
     */
    public function testGetTableRecordsHandlesNullStatusFilter()
    {
        $result = $this->syncTableHelper->getTableRecords(
            'coveo_record_sync',
            null, // Null status filter
            null,
            10
        );

        $this->assertIsArray(
            $result,
            'getTableRecords should return array with null status filter'
        );
    }

    /**
     * Edge case: getMergeParentChildData with empty arrays
     */
    public function testGetMergeParentChildDataHandlesEmptyArrays()
    {
        $result = $this->parentChildProcessor->getMergeParentChildData(
            [], // Empty parent array
            [], // Empty child array
            'coveo_record_sync',
            [],
            false
        );

        // Characterize: method can return array or null for empty inputs
        $this->assertTrue(
            is_array($result) || is_null($result),
            'getMergeParentChildData should return array or null for empty inputs'
        );
    }

    /**
     * Edge case: getCustomTableSku with valid table name
     */
    public function testGetCustomTableSkuHandlesValidTableName()
    {
        // Use valid table name to test successful case
        $result = $this->syncTableHelper->getCustomTableSku('coveo_record_sync');

        $this->assertIsArray(
            $result,
            'getCustomTableSku should return array for valid table'
        );
    }

    /**
     * Edge case: shouldIncludeCategory with null category.
     * Characterization test: verifies method returns a boolean when given null input.
     */
    public function testShouldIncludeCategoryHandlesNullCategory()
    {
        // Test with null input and characterize the return value
        $result = $this->categoryFilterHelper->shouldIncludeCategory(null);

        $this->assertIsBool(
            $result,
            'shouldIncludeCategory should return boolean for null input'
        );
    }

    /**
     * Edge case: getProductAttributes returns string or null if not configured
     */
    public function testGetProductAttributesHandlesNoConfiguration()
    {
        $result = $this->configHelper->getProductAttributes();

        $this->assertTrue(
            is_string($result) || is_null($result),
            'getProductAttributes should return string or null'
        );
    }

    /**
     * Edge case: getDictionaryFields handles missing configuration
     */
    public function testGetDictionaryFieldsHandlesMissingConfiguration()
    {
        $result = $this->dictionaryStoreHelper->getDictionaryFields();

        $this->assertIsArray(
            $result,
            'getDictionaryFields should always return an array'
        );
    }

    /**
     * Edge case: Batch size methods return positive integers with sensible defaults
     */
    public function testBatchSizeMethodsReturnPositiveIntegers()
    {
        $fullSyncBatch = $this->configHelper->getFullSyncBatch();
        $deltaSyncBatch = $this->configHelper->getDeltaSyncBatch();

        // Batch sizes should always be positive integers with defaults
        $this->assertIsInt($fullSyncBatch, 'Full sync batch should be int');
        $this->assertGreaterThan(0, $fullSyncBatch, 'Full sync batch should be positive');
        
        $this->assertIsInt($deltaSyncBatch, 'Delta sync batch should be int');
        $this->assertGreaterThan(0, $deltaSyncBatch, 'Delta sync batch should be positive');
    }

    /**
     * Edge case: getPrimaryStoreId returns valid store ID
     */
    public function testGetPrimaryStoreIdReturnsValidStoreId()
    {
        $storeId = $this->configHelper->getPrimaryStoreId();

        $this->assertIsNumeric(
            $storeId,
            'Primary store ID should be numeric'
        );
        $this->assertGreaterThanOrEqual(
            0,
            (int)$storeId,
            'Primary store ID should be non-negative'
        );
    }

    /**
     * Regression: manageProductCollection must not throw when a product ID from the
     * MView changelog is absent from the loaded $productDataArray (e.g. due to corrupt
     * parent-child data where a simple product is recorded as a configurable parent).
     *
     * The isset() guard runs before any parent-ID lookups, so no link-table seeding
     * is needed — the method returns early before consulting catalog_product_super_link.
     *
     * @see https://github.com/Coveo-Turbo/magento-integration/pull/2
     */
    public function testManageProductCollectionDoesNotCrashWhenProductMissingFromDataArray()
    {
        $parentProductId = 99999001;
        $childProductId  = 99999002;
        $childSku        = 'TEST-MISSING-CHILD';

        // PARENT_PRODUCT_ARRAY contains the parent but NOT the child — this is the
        // condition that triggered the original Undefined array key crash.
        $productCollectionArray = [
            \Coveo\CoveoConnector\Api\Constants::PARENT_PRODUCT_ARRAY => [
                $parentProductId => [
                    'entity_id'                                            => $parentProductId,
                    \Coveo\CoveoConnector\Api\Constants::EC_SKUS           => 'TEST-MISSING-PARENT',
                    \Coveo\CoveoConnector\Api\Constants::OBJECTTYPE        => \Coveo\CoveoConnector\Api\Constants::PRODUCT,
                    'some_field'                                           => 'some_value',
                ],
            ],
            \Coveo\CoveoConnector\Api\Constants::CHILD_PRODUCT_ARRAY  => [],
            \Coveo\CoveoConnector\Api\Constants::UNSET_CHILD_ARRAY    => [],
        ];

        try {
            $this->parentChildProcessor->manageProductCollection(
                $productCollectionArray,
                $childProductId,
                $childSku,
                \Coveo\CoveoConnector\Api\Constants::COVEO_RECORD_TABLE
            );
        } catch (\Throwable $e) {
            $this->fail(
                'manageProductCollection must not throw when product ID is absent from productDataArray, but got: '
                . get_class($e) . ': ' . $e->getMessage()
            );
        }

        $this->addToAssertionCount(1);
    }
}
