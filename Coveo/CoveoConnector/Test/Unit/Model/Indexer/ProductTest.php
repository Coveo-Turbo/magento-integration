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

use Coveo\CoveoConnector\Helper\Data;
use Coveo\CoveoConnector\Logger\Logger as CoveoLogger;
use Coveo\CoveoConnector\Model\Indexer\Product;
use Coveo\CoveoConnector\Model\ProductSync;
use Coveo\CoveoConnector\Model\SyncProgress;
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
     * @var Data|\PHPUnit\Framework\MockObject\MockObject
     */
    protected $dataHelperMock;

    /**
     * @var CoveoLogger|\PHPUnit\Framework\MockObject\MockObject
     */
    protected $loggerMock;

    /**
     * @var DateTime|\PHPUnit\Framework\MockObject\MockObject
     */
    protected $dateTimeMock;

    /**
     * @var ProductSync|\PHPUnit\Framework\MockObject\MockObject
     */
    protected $productSyncMock;

    /**
     * @var SearchCriteriaBuilderFactory|\PHPUnit\Framework\MockObject\MockObject
     */
    protected $searchCriteriaBuilderFactoryMock;

    /**
     * @var SyncProgress|\PHPUnit\Framework\MockObject\MockObject
     */
    protected $syncProgressMock;

    protected function setUp(): void
    {
        $this->indexerRegistryMock = $this->createMock(IndexerRegistry::class);
        $this->productRepositoryMock = $this->createMock(ProductRepositoryInterface::class);
        $this->storeManagerMock = $this->createMock(StoreManagerInterface::class);
        $this->resourceConnectionMock = $this->createMock(ResourceConnection::class);
        $this->dataHelperMock = $this->createMock(Data::class);
        $this->loggerMock = $this->createMock(CoveoLogger::class);
        $this->dateTimeMock = $this->createMock(DateTime::class);
        $this->productSyncMock = $this->createMock(ProductSync::class);
        $this->searchCriteriaBuilderFactoryMock = $this->createMock(SearchCriteriaBuilderFactory::class);
        $this->syncProgressMock = $this->createMock(SyncProgress::class);

        $objectManager = new ObjectManager($this);
        $this->indexer = $objectManager->getObject(
            Product::class,
            [
                'indexerRegistry' => $this->indexerRegistryMock,
                'productRepository' => $this->productRepositoryMock,
                'storeManager' => $this->storeManagerMock,
                'resourceConnection' => $this->resourceConnectionMock,
                'dataHelper' => $this->dataHelperMock,
                'coveoLogger' => $this->loggerMock,
                'dateTime' => $this->dateTimeMock,
                'productSync' => $this->productSyncMock,
                'searchCriteriaBuilderFactory' => $this->searchCriteriaBuilderFactoryMock,
                'syncProgress' => $this->syncProgressMock
            ]
        );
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
        
        $this->dataHelperMock->method('getDeltaSyncStoreLevelBatch')->willReturn(100);
        $this->syncProgressMock->method('shouldStop')->willReturn(false);
        $this->dataHelperMock->method('getPrimaryStoreId')->willReturn(1);
        
        $storeMock = $this->createMock(StoreInterface::class);
        $storeMock->method('getCode')->willReturn('default');
        $this->storeManagerMock->method('getStore')->willReturn($storeMock);

        $searchResultsMock = $this->createMock(ProductSearchResultsInterface::class);
        $searchResultsMock->method('getItems')->willReturn([]);
        $this->productRepositoryMock->method('getList')->willReturn($searchResultsMock);

        $searchCriteriaBuilderMock = $this->createMock(SearchCriteriaBuilder::class);
        $searchCriteriaBuilderMock->method('addFilter')->willReturnSelf();
        $searchCriteriaMock = $this->createMock(SearchCriteriaInterface::class);
        $searchCriteriaBuilderMock->method('create')->willReturn($searchCriteriaMock);
        $this->searchCriteriaBuilderFactoryMock->method('create')->willReturn($searchCriteriaBuilderMock);

        $this->loggerMock->expects($this->exactly(2))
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
        
        $this->dataHelperMock->method('getDeltaSyncStoreLevelBatch')->willReturn(100);
        $this->dataHelperMock->method('getPrimaryStoreId')->willReturn(1);
        $this->dataHelperMock->method('getDebugMode')->willReturn(0);
        
        $storeMock = $this->createMock(StoreInterface::class);
        $storeMock->method('getCode')->willReturn('default');
        $this->storeManagerMock->method('getStore')->willReturn($storeMock);

        $searchResultsMock = $this->createMock(ProductSearchResultsInterface::class);
        $searchResultsMock->method('getItems')->willReturn([]);
        $this->productRepositoryMock->method('getList')->willReturn($searchResultsMock);

        $searchCriteriaBuilderMock = $this->createMock(SearchCriteriaBuilder::class);
        $searchCriteriaBuilderMock->method('addFilter')->willReturnSelf();
        $searchCriteriaMock = $this->createMock(SearchCriteriaInterface::class);
        $searchCriteriaBuilderMock->method('create')->willReturn($searchCriteriaMock);
        $this->searchCriteriaBuilderFactoryMock->method('create')->willReturn($searchCriteriaBuilderMock);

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
        
        $this->dataHelperMock->method('getDeltaSyncStoreLevelBatch')->willReturn(100);
        $this->dataHelperMock->method('getPrimaryStoreId')->willReturn(1);
        
        $storeMock = $this->createMock(StoreInterface::class);
        $storeMock->method('getCode')->willReturn('default');
        $this->storeManagerMock->method('getStore')->willReturn($storeMock);

        $searchResultsMock = $this->createMock(ProductSearchResultsInterface::class);
        $searchResultsMock->method('getItems')->willReturn([]);
        $this->productRepositoryMock->method('getList')->willReturn($searchResultsMock);

        $searchCriteriaBuilderMock = $this->createMock(SearchCriteriaBuilder::class);
        $searchCriteriaBuilderMock->method('addFilter')->willReturnSelf();
        $searchCriteriaMock = $this->createMock(SearchCriteriaInterface::class);
        $searchCriteriaBuilderMock->method('create')->willReturn($searchCriteriaMock);
        $this->searchCriteriaBuilderFactoryMock->method('create')->willReturn($searchCriteriaBuilderMock);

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
        
        $this->dataHelperMock->method('getDeltaSyncStoreLevelBatch')->willReturn(100);
        $this->dataHelperMock->method('getPrimaryStoreId')->willReturn(null);
        
        $this->loggerMock->expects($this->atLeastOnce())
            ->method('info');
        
        $this->loggerMock->expects($this->once())
            ->method('warning')
            ->with($this->stringContains('No primary store configured'));

        $this->syncProgressMock->method('shouldStop')->willReturn(false);

        $searchResultsMock = $this->createMock(ProductSearchResultsInterface::class);
        $searchResultsMock->method('getItems')->willReturn([]);
        $this->productRepositoryMock->method('getList')->willReturn($searchResultsMock);

        $searchCriteriaBuilderMock = $this->createMock(SearchCriteriaBuilder::class);
        $searchCriteriaBuilderMock->method('addFilter')->willReturnSelf();
        $searchCriteriaMock = $this->createMock(SearchCriteriaInterface::class);
        $searchCriteriaBuilderMock->method('create')->willReturn($searchCriteriaMock);
        $this->searchCriteriaBuilderFactoryMock->method('create')->willReturn($searchCriteriaBuilderMock);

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
        
        $this->dataHelperMock->method('getDeltaSyncStoreLevelBatch')->willReturn(100);
        $this->dataHelperMock->method('getPrimaryStoreId')->willReturn(1);
        
        $storeMock = $this->createMock(StoreInterface::class);
        $storeMock->method('getCode')->willReturn('default');
        $this->storeManagerMock->method('getStore')->willReturn($storeMock);

        $searchResultsMock = $this->createMock(ProductSearchResultsInterface::class);
        $searchResultsMock->method('getItems')->willReturn([]);
        $this->productRepositoryMock->method('getList')->willReturn($searchResultsMock);

        $searchCriteriaBuilderMock = $this->createMock(SearchCriteriaBuilder::class);
        $searchCriteriaBuilderMock->method('addFilter')->willReturnSelf();
        $searchCriteriaMock = $this->createMock(SearchCriteriaInterface::class);
        $searchCriteriaBuilderMock->method('create')->willReturn($searchCriteriaMock);
        $this->searchCriteriaBuilderFactoryMock->method('create')->willReturn($searchCriteriaBuilderMock);

        $this->syncProgressMock->method('shouldStop')->willReturn(false);

        $this->loggerMock->expects($this->exactly(2))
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
        
        $this->dataHelperMock->method('getDeltaSyncStoreLevelBatch')->willReturn(100);
        $this->dataHelperMock->method('getPrimaryStoreId')->willReturn(1);
        
        $storeMock = $this->createMock(StoreInterface::class);
        $storeMock->method('getCode')->willReturn('default');
        $this->storeManagerMock->method('getStore')->willReturn($storeMock);

        $searchResultsMock = $this->createMock(ProductSearchResultsInterface::class);
        $searchResultsMock->method('getItems')->willReturn([]);
        $this->productRepositoryMock->method('getList')->willReturn($searchResultsMock);

        $searchCriteriaBuilderMock = $this->createMock(SearchCriteriaBuilder::class);
        $searchCriteriaBuilderMock->method('addFilter')->willReturnSelf();
        $searchCriteriaMock = $this->createMock(SearchCriteriaInterface::class);
        $searchCriteriaBuilderMock->method('create')->willReturn($searchCriteriaMock);
        $this->searchCriteriaBuilderFactoryMock->method('create')->willReturn($searchCriteriaBuilderMock);

        $this->syncProgressMock->method('shouldStop')->willReturn(false);

        $this->loggerMock->expects($this->exactly(2))
            ->method('info')
            ->willReturnCallback(function ($message) {
                if (strpos($message, 'Processing') !== false) {
                    \PHPUnit\Framework\Assert::assertStringContainsString('1 product IDs', $message);
                }
            });

        $this->indexer->executeRow($id);
    }

    // Test queueing logic via execute()

    public function testExecuteQueuesDisabledProductsForDeletion()
    {
        $ids = [1];
        
        $this->dataHelperMock->method('getDeltaSyncStoreLevelBatch')->willReturn(100);
        $this->dataHelperMock->method('getPrimaryStoreId')->willReturn(1);
        $this->dataHelperMock->method('getDebugMode')->willReturn(1);
        
        $storeMock = $this->createMock(StoreInterface::class);
        $storeMock->method('getCode')->willReturn('default');
        $this->storeManagerMock->method('getStore')->willReturn($storeMock);

        // Create disabled product mock
        $productMock = $this->createMock(CatalogProduct::class);
        $productMock->method('getId')->willReturn(1);
        $productMock->method('getSku')->willReturn('DISABLED-SKU');
        $productMock->method('getStatus')->willReturn(\Magento\Catalog\Model\Product\Attribute\Source\Status::STATUS_DISABLED);

        $searchResultsMock = $this->createMock(ProductSearchResultsInterface::class);
        $searchResultsMock->method('getItems')->willReturn([$productMock]);
        $this->productRepositoryMock->method('getList')->willReturn($searchResultsMock);

        $searchCriteriaBuilderMock = $this->createMock(SearchCriteriaBuilder::class);
        $searchCriteriaBuilderMock->method('addFilter')->willReturnSelf();
        $searchCriteriaMock = $this->createMock(SearchCriteriaInterface::class);
        $searchCriteriaBuilderMock->method('create')->willReturn($searchCriteriaMock);
        $this->searchCriteriaBuilderFactoryMock->method('create')->willReturn($searchCriteriaBuilderMock);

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
        
        $this->dataHelperMock->method('getDeltaSyncStoreLevelBatch')->willReturn(100);
        $this->dataHelperMock->method('getPrimaryStoreId')->willReturn(999);
        
        $this->storeManagerMock->method('getStore')
            ->willThrowException(new \Exception('Store not found'));

        $this->syncProgressMock->method('shouldStop')->willReturn(false);

        $this->loggerMock->expects($this->atLeastOnce())
            ->method('info');
        
        $this->loggerMock->expects($this->once())
            ->method('error')
            ->with($this->stringContains('Could not get primary store'));

        $searchResultsMock = $this->createMock(ProductSearchResultsInterface::class);
        $searchResultsMock->method('getItems')->willReturn([]);
        $this->productRepositoryMock->method('getList')->willReturn($searchResultsMock);

        $searchCriteriaBuilderMock = $this->createMock(SearchCriteriaBuilder::class);
        $searchCriteriaBuilderMock->method('addFilter')->willReturnSelf();
        $searchCriteriaMock = $this->createMock(SearchCriteriaInterface::class);
        $searchCriteriaBuilderMock->method('create')->willReturn($searchCriteriaMock);
        $this->searchCriteriaBuilderFactoryMock->method('create')->willReturn($searchCriteriaBuilderMock);

        $this->indexer->execute($ids);
    }

    public function testExecuteHandlesProductLoadException()
    {
        $ids = [1, 2, 3];
        
        $this->dataHelperMock->method('getDeltaSyncStoreLevelBatch')->willReturn(100);
        $this->dataHelperMock->method('getPrimaryStoreId')->willReturn(1);
        
        $storeMock = $this->createMock(StoreInterface::class);
        $storeMock->method('getCode')->willReturn('default');
        $this->storeManagerMock->method('getStore')->willReturn($storeMock);

        $searchCriteriaBuilderMock = $this->createMock(SearchCriteriaBuilder::class);
        $searchCriteriaBuilderMock->method('addFilter')->willReturnSelf();
        $searchCriteriaMock = $this->createMock(SearchCriteriaInterface::class);
        $searchCriteriaBuilderMock->method('create')->willReturn($searchCriteriaMock);
        $this->searchCriteriaBuilderFactoryMock->method('create')->willReturn($searchCriteriaBuilderMock);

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
}
