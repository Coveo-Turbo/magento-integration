<?php
/**
 * Unit tests for Indexer Product
 *
 * @category: Magento
 * @package: Coveo/CoveoConnector
 * @copyright: Copyright © 2025 Magento, Inc. All rights reserved.
 * @author: Perficient and Coveo
 */

namespace Coveo\CoveoConnector\Test\Unit\Model\Indexer;

use Coveo\CoveoConnector\Helper\Config\ConfigHelper;
use Coveo\CoveoConnector\Helper\Product\ProductCollectionHelper;
use Coveo\CoveoConnector\Helper\Dictionary\DictionaryFieldHelper;
use Coveo\CoveoConnector\Helper\Category\CategoryCacheHelper;
use Coveo\CoveoConnector\Helper\Stock\StockHelper;
use Coveo\CoveoConnector\Logger\Logger as CoveoLogger;
use Coveo\CoveoConnector\Model\Indexer\Product;
use Coveo\CoveoConnector\Model\SyncProgress;
use Coveo\CoveoConnector\Api\Constants;
use Magento\Catalog\Api\Data\ProductSearchResultsInterface;
use Magento\Catalog\Api\ProductRepositoryInterface;
use Magento\Catalog\Model\Product as CatalogProduct;
use Magento\Framework\Api\SearchCriteriaBuilder;
use Magento\Framework\Api\SearchCriteriaBuilderFactory;
use Magento\Framework\Api\SearchCriteriaInterface;
use Magento\Framework\App\ResourceConnection;
use Magento\Framework\DB\Adapter\AdapterInterface;
use Magento\Framework\DB\Select;
use Magento\Framework\Indexer\IndexerRegistry;
use Magento\Framework\Stdlib\DateTime\DateTime;
use Magento\Framework\TestFramework\Unit\Helper\ObjectManager;
use Magento\Store\Api\Data\StoreInterface;
use Magento\Store\Model\StoreManagerInterface;
use PHPUnit\Framework\TestCase;

class ProductTest extends TestCase
{
    /**
     * @var Product
     */
    protected $indexer;

    /**
     * @var IndexerRegistry|\PHPUnit\Framework\MockObject\MockObject
     */
    protected $indexerRegistryMock;

    /**
     * @var ProductRepositoryInterface|\PHPUnit\Framework\MockObject\MockObject
     */
    protected $productRepositoryMock;

    /**
     * @var StoreManagerInterface|\PHPUnit\Framework\MockObject\MockObject
     */
    protected $storeManagerMock;

    /**
     * @var ResourceConnection|\PHPUnit\Framework\MockObject\MockObject
     */
    protected $resourceConnectionMock;

    /**
     * @var ConfigHelper|\PHPUnit\Framework\MockObject\MockObject
     */
    protected $configHelperMock;

    /**
     * @var CoveoLogger|\PHPUnit\Framework\MockObject\MockObject
     */
    protected $loggerMock;

    /**
     * @var DateTime|\PHPUnit\Framework\MockObject\MockObject
     */
    protected $dateTimeMock;

    /**
     * @var SearchCriteriaBuilderFactory|\PHPUnit\Framework\MockObject\MockObject
     */
    protected $searchCriteriaBuilderFactoryMock;

    /**
     * @var SyncProgress|\PHPUnit\Framework\MockObject\MockObject
     */
    protected $syncProgressMock;

    /**
     * @var ProductCollectionHelper|\PHPUnit\Framework\MockObject\MockObject
     */
    protected $productCollectionHelperMock;

    protected function setUp(): void
    {
        $this->indexerRegistryMock = $this->createMock(IndexerRegistry::class);
        $this->productRepositoryMock = $this->createMock(ProductRepositoryInterface::class);
        $this->storeManagerMock = $this->createMock(StoreManagerInterface::class);
        $this->resourceConnectionMock = $this->createMock(ResourceConnection::class);
        $this->configHelperMock = $this->createMock(ConfigHelper::class);
        $this->loggerMock = $this->createMock(CoveoLogger::class);
        $this->dateTimeMock = $this->createMock(DateTime::class);
        $this->searchCriteriaBuilderFactoryMock = $this->createMock(SearchCriteriaBuilderFactory::class);
        $this->syncProgressMock = $this->createMock(SyncProgress::class);
        $this->productCollectionHelperMock = $this->createMock(ProductCollectionHelper::class);

        $objectManager = new ObjectManager($this);
        $this->indexer = $objectManager->getObject(
            Product::class,
            [
                'indexerRegistry' => $this->indexerRegistryMock,
                'productRepository' => $this->productRepositoryMock,
                'storeManager' => $this->storeManagerMock,
                'resourceConnection' => $this->resourceConnectionMock,
                'configHelper' => $this->configHelperMock,
                'coveoLogger' => $this->loggerMock,
                'dateTime' => $this->dateTimeMock,
                'searchCriteriaBuilderFactory' => $this->searchCriteriaBuilderFactoryMock,
                'syncProgress' => $this->syncProgressMock,
                'productCollectionHelper' => $this->productCollectionHelperMock,
                'dictionaryFieldHelper' => $this->createMock(DictionaryFieldHelper::class),
                'categoryCacheHelper' => $this->createMock(CategoryCacheHelper::class),
                'stockHelper' => $this->createMock(StockHelper::class)
            ]
        );
    }

    /**
     * Helper method to setup common mocks used in execute() tests
     *
     * @param int $primaryStoreId
     * @param int $batchSize
     * @param array $products
     * @return void
     */
    protected function setupExecuteMocks($primaryStoreId = 1, $batchSize = 100, $products = [])
    {
        $this->configHelperMock->method('getDeltaSyncBatch')->willReturn($batchSize);
        $this->configHelperMock->method('getPrimaryStoreId')->willReturn($primaryStoreId);
        
        if ($primaryStoreId !== null) {
            $storeMock = $this->createMock(StoreInterface::class);
            $storeMock->method('getCode')->willReturn('default');
            $this->storeManagerMock->method('getStore')->willReturn($storeMock);
        }

        $searchResultsMock = $this->createMock(ProductSearchResultsInterface::class);
        $searchResultsMock->method('getItems')->willReturn($products);
        $this->productRepositoryMock->method('getList')->willReturn($searchResultsMock);

        $searchCriteriaBuilderMock = $this->createMock(SearchCriteriaBuilder::class);
        $searchCriteriaBuilderMock->method('addFilter')->willReturnSelf();
        $searchCriteriaMock = $this->createMock(SearchCriteriaInterface::class);
        $searchCriteriaBuilderMock->method('create')->willReturn($searchCriteriaMock);
        $this->searchCriteriaBuilderFactoryMock->method('create')->willReturn($searchCriteriaBuilderMock);
    }

    // Test execute() method

    public function testExecuteReturnsEarlyForEmptyIds()
    {
        $this->loggerMock->expects($this->never())
            ->method('info');

        $this->indexer->execute([]);
    }

    public function testExecuteReturnsEarlyForNullIds()
    {
        $this->loggerMock->expects($this->never())
            ->method('info');

        $this->indexer->execute(null);
    }

    public function testExecuteFiltersDuplicateIds()
    {
        $ids = [1, 1, 2, 2, 3];
        
        $this->setupExecuteMocks();
        $this->syncProgressMock->method('shouldStop')->willReturn(false);

        $this->loggerMock->expects($this->atLeastOnce())
            ->method('info')
            ->willReturnCallback(function ($message) {
                // First call should mention 3 unique IDs (duplicates removed)
                if (strpos($message, 'Processing') !== false) {
                    \PHPUnit\Framework\Assert::assertStringContainsString('3 product IDs', $message);
                }
            });

        $this->indexer->execute($ids);
    }

    public function testExecuteProcessesIdsInBatches()
    {
        $ids = range(1, 250); // 250 IDs with batch size of 100 = 3 batches
        
        $this->setupExecuteMocks();
        $this->configHelperMock->method('getDebugMode')->willReturn(0);

        // Should call create 3 times (one per batch)
        $this->searchCriteriaBuilderFactoryMock->expects($this->exactly(3))
            ->method('create');

        $this->syncProgressMock->method('shouldStop')->willReturn(false);

        $this->loggerMock->expects($this->atLeastOnce())
            ->method('info');

        $this->indexer->execute($ids);
    }

    public function testExecuteStopsWhenStopRequested()
    {
        $ids = range(1, 250);
        
        $this->setupExecuteMocks();

        // Stop after first batch
        $this->syncProgressMock->expects($this->exactly(2))
            ->method('shouldStop')
            ->willReturnOnConsecutiveCalls(false, true);

        $this->loggerMock->expects($this->atLeastOnce())
            ->method('info')
            ->willReturnCallback(function ($message) {
                if (strpos($message, 'Stop requested') !== false) {
                    \PHPUnit\Framework\Assert::assertStringContainsString('halting', $message);
                }
            });

        $this->indexer->execute($ids);
    }

    public function testExecuteLogsWhenNoPrimaryStore()
    {
        $ids = [1, 2, 3];
        
        $this->setupExecuteMocks(null);
        
        $this->loggerMock->expects($this->atLeastOnce())
            ->method('info');
        
        $this->loggerMock->expects($this->once())
            ->method('warning')
            ->with($this->stringContains('No primary store configured'));

        $this->syncProgressMock->method('shouldStop')->willReturn(false);

        $this->indexer->execute($ids);
    }

    // Test executeFull() method

    public function testExecuteFullLogsMessage()
    {
        $this->loggerMock->expects($this->once())
            ->method('info')
            ->with($this->stringContains('Use \'bin/magento coveo:sync:full\''));

        $this->indexer->executeFull();
    }

    // Test executeList() method

    public function testExecuteListCallsExecute()
    {
        $ids = [1, 2, 3];
        
        $this->setupExecuteMocks();
        $this->syncProgressMock->method('shouldStop')->willReturn(false);

        $this->loggerMock->expects($this->atLeastOnce())
            ->method('info')
            ->willReturnCallback(function ($message) use ($ids) {
                if (strpos($message, 'Processing') !== false) {
                    \PHPUnit\Framework\Assert::assertStringContainsString(count($ids) . ' product IDs', $message);
                }
            });

        $this->indexer->executeList($ids);
    }

    // Test executeRow() method

    public function testExecuteRowCallsExecuteWithSingleId()
    {
        $id = 42;
        
        $this->setupExecuteMocks();
        $this->syncProgressMock->method('shouldStop')->willReturn(false);

        $this->loggerMock->expects($this->atLeastOnce())
            ->method('info')
            ->willReturnCallback(function ($message) {
                if (strpos($message, 'Processing') !== false) {
                    // Note: Source code uses "IDs" (plural) even for count of 1
                    \PHPUnit\Framework\Assert::assertStringContainsString('1 product IDs', $message);
                }
            });

        $this->indexer->executeRow($id);
    }

    // Test queueing logic via execute()

    public function testExecuteQueuesDisabledProductsForDeletion()
    {
        $ids = [1];
        
        // Create disabled product mock
        $productMock = $this->createMock(CatalogProduct::class);
        $productMock->method('getId')->willReturn(1);
        $productMock->method('getSku')->willReturn('DISABLED-SKU');
        $productMock->method('getStatus')->willReturn(\Magento\Catalog\Model\Product\Attribute\Source\Status::STATUS_DISABLED);

        $this->setupExecuteMocks(1, 100, [$productMock]);
        $this->configHelperMock->method('getDebugMode')->willReturn(1);

        // Mock database connection for deletion check
        $connectionMock = $this->createMock(AdapterInterface::class);
        $selectMock = $this->createMock(Select::class);
        $selectMock->method('from')->willReturnSelf();
        $selectMock->method('where')->willReturnSelf();
        $connectionMock->method('select')->willReturn($selectMock);
        $connectionMock->method('fetchOne')->willReturn(false); // No existing deletion record
        $connectionMock->method('insert')->willReturn(1);
        
        $this->resourceConnectionMock->method('getConnection')->willReturn($connectionMock);
        $this->resourceConnectionMock->method('getTableName')->willReturn('coveo_record_sync');
        
        $this->dateTimeMock->method('gmtDate')->willReturn('2025-12-30 12:00:00');
        $this->syncProgressMock->method('shouldStop')->willReturn(false);

        $this->loggerMock->expects($this->atLeastOnce())
            ->method('info');

        $this->indexer->execute($ids);
    }

    public function testExecuteHandlesStoreNotFoundException()
    {
        $ids = [1, 2, 3];
        
        $this->setupExecuteMocks(999);
        
        $this->storeManagerMock->method('getStore')
            ->willThrowException(new \Exception('Store not found'));

        $this->syncProgressMock->method('shouldStop')->willReturn(false);

        $this->loggerMock->expects($this->atLeastOnce())
            ->method('info');
        
        $this->loggerMock->expects($this->once())
            ->method('error')
            ->with($this->stringContains('Could not get primary store'));

        $this->indexer->execute($ids);
    }

    public function testExecuteHandlesProductLoadException()
    {
        $ids = [1, 2, 3];
        
        $this->setupExecuteMocks();

        $this->productRepositoryMock->method('getList')
            ->willThrowException(new \Exception('Database connection lost'));

        $this->syncProgressMock->method('shouldStop')->willReturn(false);

        $this->loggerMock->expects($this->atLeastOnce())
            ->method('info');
        
        $this->loggerMock->expects($this->once())
            ->method('error')
            ->with($this->stringContains('Error batch loading products'));

        $this->indexer->execute($ids);
    }

    public function testQueueProductDeletionUpdatesAllPendingRowsRegardlessParentScope(): void
    {
        $connectionMock = $this->createMock(AdapterInterface::class);

        $this->configHelperMock->method('getDebugMode')->willReturn(0);
        $this->configHelperMock->method('getUseItemGroupId')->willReturn(false);
        $this->dateTimeMock->method('gmtDate')->willReturn('2026-03-19 10:00:00');

        $connectionMock->expects($this->once())
            ->method('update')
            ->with(
                'coveo_record_sync',
                $this->arrayHasKey('action'),
                [
                    'product_sku = ?' => '123',
                    'sync_status = ?' => Constants::PENDING
                ]
            )
            ->willReturn(2);

        $connectionMock->expects($this->never())->method('insert');

        $method = new \ReflectionMethod(Product::class, 'queueProductDeletion');
        $method->setAccessible(true);
        $result = $method->invoke($this->indexer, 123, $connectionMock, 'coveo_record_sync', 'SKU-123');

        $this->assertSame(1, $result);
    }

    public function testQueueProductDeletionUpdatesStandalonePendingRowsWhenEnabled(): void
    {
        $connectionMock = $this->createMock(AdapterInterface::class);

        $this->configHelperMock->method('getDebugMode')->willReturn(0);
        $this->configHelperMock->method('getUseItemGroupId')->willReturn(true);
        $this->dateTimeMock->method('gmtDate')->willReturn('2026-03-19 10:00:00');

        $updateCalls = [];
        $connectionMock->expects($this->exactly(2))
            ->method('update')
            ->willReturnCallback(function ($table, $data, $where) use (&$updateCalls) {
                $updateCalls[] = [$table, $data, $where];
                return 1;
            });

        $connectionMock->expects($this->never())->method('insert');

        $method = new \ReflectionMethod(Product::class, 'queueProductDeletion');
        $method->setAccessible(true);
        $result = $method->invoke($this->indexer, 456, $connectionMock, 'coveo_record_sync', 'SKU-456');

        $this->assertCount(2, $updateCalls);
        $this->assertSame('coveo_record_sync', $updateCalls[0][0]);
        $this->assertArrayHasKey('action', $updateCalls[0][1]);
        $this->assertSame(
            [
                'product_sku = ?' => '456',
                'sync_status = ?' => Constants::PENDING
            ],
            $updateCalls[0][2]
        );

        $this->assertSame('coveo_record_sync', $updateCalls[1][0]);
        $this->assertArrayHasKey('action', $updateCalls[1][1]);
        $this->assertSame(
            [
                'product_sku = ?' => '456' . Constants::STANDALONE_DOCID_SUFFIX,
                'sync_status = ?' => Constants::PENDING
            ],
            $updateCalls[1][2]
        );

        $this->assertSame(2, $result);
    }
}
