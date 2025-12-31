<?php
/**
 * Unit tests for Model\ProductSync
 * Tests sync logic without database dependencies
 */
namespace Coveo\CoveoConnector\Test\Unit\Model;

use PHPUnit\Framework\TestCase;
use Coveo\CoveoConnector\Model\ProductSync;
use Coveo\CoveoConnector\Model\SyncProgress;
use Coveo\CoveoConnector\Api\Constants;
use Coveo\CoveoConnector\Helper\Email\EmailHelper;
use Coveo\CoveoConnector\Helper\Product\ProductDataBuilder;
use Coveo\CoveoConnector\Helper\Config\ConfigHelper;
use Coveo\CoveoConnector\Helper\Product\ProductCollectionHelper;
use Coveo\CoveoConnector\Helper\Product\ParentProductHelper;
use Coveo\CoveoConnector\Helper\Dictionary\DictionaryStoreHelper;
use Coveo\CoveoConnector\Helper\Dictionary\DictionaryFieldHelper;
use Coveo\CoveoConnector\Helper\Category\CategoryCacheHelper;
use Coveo\CoveoConnector\Helper\Stock\StockHelper;
use Coveo\CoveoConnector\Helper\Attribute\AttributeCacheHelper;
use Coveo\CoveoConnector\Helper\Sync\SyncTableHelper;
use Coveo\CoveoConnector\Helper\Product\ProductLookupHelper;
use Coveo\CoveoConnector\Helper\Product\ParentChildProcessor;
use Coveo\CoveoConnector\Helper\Product\SharedCatalogProcessor;
use Coveo\CoveoConnector\Helper\Sync\CoveoSyncUploader;
use Coveo\CoveoConnector\Logger\Logger as CoveoLogger;
use Coveo\CoveoConnector\Model\CoveoStreamApi;
use Magento\Framework\TestFramework\Unit\Helper\ObjectManager;
use Magento\Catalog\Model\ProductRepository;
use Magento\Framework\App\ResourceConnection;
use Magento\Framework\Stdlib\DateTime\DateTime;
use Magento\Bundle\Api\ProductLinkManagementInterface;
use Magento\Store\Api\StoreRepositoryInterface;

class ProductSyncTest extends TestCase
{
    /**
     * @var ProductSync
     */
    private $productSync;

    /**
     * @var EmailHelper|\PHPUnit\Framework\MockObject\MockObject
     */
    private $emailHelperMock;

    /**
     * @var ProductDataBuilder|\PHPUnit\Framework\MockObject\MockObject
     */
    private $productDataBuilderMock;

    /**
     * @var ConfigHelper|\PHPUnit\Framework\MockObject\MockObject
     */
    private $configHelperMock;

    /**
     * @var CoveoLogger|\PHPUnit\Framework\MockObject\MockObject
     */
    private $loggerMock;

    /**
     * @var ProductRepository|\PHPUnit\Framework\MockObject\MockObject
     */
    private $productRepositoryMock;

    /**
     * @var ResourceConnection|\PHPUnit\Framework\MockObject\MockObject
     */
    private $resourceConnectionMock;

    /**
     * @var CoveoStreamApi|\PHPUnit\Framework\MockObject\MockObject
     */
    private $streamApiMock;

    /**
     * @var SyncProgress|\PHPUnit\Framework\MockObject\MockObject
     */
    private $syncProgressMock;

    /**
     * @var ProductCollectionHelper|\PHPUnit\Framework\MockObject\MockObject
     */
    private $productCollectionHelperMock;

    /**
     * @var SyncTableHelper|\PHPUnit\Framework\MockObject\MockObject
     */
    private $syncTableHelperMock;

    /**
     * @var ProductLookupHelper|\PHPUnit\Framework\MockObject\MockObject
     */
    private $productLookupHelperMock;

    /**
     * @var ParentChildProcessor|\PHPUnit\Framework\MockObject\MockObject
     */
    private $parentChildProcessorMock;

    /**
     * @var SharedCatalogProcessor|\PHPUnit\Framework\MockObject\MockObject
     */
    private $sharedCatalogProcessorMock;

    /**
     * @var CoveoSyncUploader|\PHPUnit\Framework\MockObject\MockObject
     */
    private $coveoSyncUploaderMock;

    protected function setUp(): void
    {
        $this->emailHelperMock = $this->createMock(EmailHelper::class);
        $this->productDataBuilderMock = $this->createMock(ProductDataBuilder::class);
        $this->configHelperMock = $this->createMock(ConfigHelper::class);
        $this->loggerMock = $this->createMock(CoveoLogger::class);
        $this->productRepositoryMock = $this->createMock(ProductRepository::class);
        $this->resourceConnectionMock = $this->createMock(ResourceConnection::class);
        $this->streamApiMock = $this->createMock(CoveoStreamApi::class);
        $this->syncProgressMock = $this->createMock(SyncProgress::class);
        $this->productCollectionHelperMock = $this->createMock(ProductCollectionHelper::class);
        $this->syncTableHelperMock = $this->createMock(SyncTableHelper::class);
        $this->productLookupHelperMock = $this->createMock(ProductLookupHelper::class);
        $this->parentChildProcessorMock = $this->createMock(ParentChildProcessor::class);
        $this->sharedCatalogProcessorMock = $this->createMock(SharedCatalogProcessor::class);
        $this->coveoSyncUploaderMock = $this->createMock(CoveoSyncUploader::class);

        $objectManager = new ObjectManager($this);

        $this->productSync = $objectManager->getObject(
            ProductSync::class,
            [
                'emailHelper' => $this->emailHelperMock,
                'productDataBuilder' => $this->productDataBuilderMock,
                'configHelper' => $this->configHelperMock,
                'coveoLogger' => $this->loggerMock,
                'productRepository' => $this->productRepositoryMock,
                'resourceConnection' => $this->resourceConnectionMock,
                'coveoStreamApi' => $this->streamApiMock,
                'productLinkManagement' => $this->createMock(ProductLinkManagementInterface::class),
                'storeRepository' => $this->createMock(StoreRepositoryInterface::class),
                'dateTime' => $this->createMock(DateTime::class),
                'syncProgress' => $this->syncProgressMock,
                'productCollectionHelper' => $this->productCollectionHelperMock,
                'parentProductHelper' => $this->createMock(ParentProductHelper::class),
                'dictionaryStoreHelper' => $this->createMock(DictionaryStoreHelper::class),
                'dictionaryFieldHelper' => $this->createMock(DictionaryFieldHelper::class),
                'categoryCacheHelper' => $this->createMock(CategoryCacheHelper::class),
                'stockHelper' => $this->createMock(StockHelper::class),
                'attributeCacheHelper' => $this->createMock(AttributeCacheHelper::class),
                'syncTableHelper' => $this->syncTableHelperMock,
                'productLookupHelper' => $this->productLookupHelperMock,
                'parentChildProcessor' => $this->parentChildProcessorMock,
                'sharedCatalogProcessor' => $this->sharedCatalogProcessorMock,
                'coveoSyncUploader' => $this->coveoSyncUploaderMock
            ]
        );
    }

    /**
     * Test runDeltaSync for updates
     */
    public function testRunDeltaSyncUpdates()
    {
        $this->configHelperMock->method('getApiKey')->willReturn('key');
        $this->configHelperMock->method('getSourceId')->willReturn('src');
        $this->configHelperMock->method('getCategoryApiUrl')->willReturn('url');
        $this->configHelperMock->method('getOrganizationId')->willReturn('org');
        
        $this->sharedCatalogProcessorMock->method('isSharedCatalogAvailable')->willReturn(false);

        $this->coveoSyncUploaderMock
            ->expects($this->once())
            ->method('deltaSyncToFileContainer')
            ->with('url', 'key', 'org', 'src', Constants::COVEO_RECORD_TABLE, $this->syncProgressMock)
            ->willReturn(true);

        $this->productSync->runDeltaSync('U');
    }

    /**
     * Test runDeltaSync for deletes
     */
    public function testRunDeltaSyncDeletes()
    {
        $this->configHelperMock->method('getApiKey')->willReturn('key');
        $this->configHelperMock->method('getSourceId')->willReturn('src');
        $this->configHelperMock->method('getCategoryApiUrl')->willReturn('url');
        $this->configHelperMock->method('getOrganizationId')->willReturn('org');
        
        $this->sharedCatalogProcessorMock->method('isSharedCatalogAvailable')->willReturn(false);

        $this->coveoSyncUploaderMock
            ->expects($this->once())
            ->method('deleteProductsViaFileContainer')
            ->with('url', 'key', 'org', 'src', Constants::COVEO_RECORD_TABLE)
            ->willReturn(true);

        $this->productSync->runDeltaSync('D');
    }

    /**
     * Test runStoreLevelDeltaSync
     */
    public function testRunStoreLevelDeltaSync()
    {
        $this->syncProgressMock->method('isFullSyncRunning')->willReturn(false);
        $this->syncProgressMock->method('acquireDeltaSyncLock')->willReturn(true);
        $this->configHelperMock->method('isActive')->willReturn(true);
        $this->configHelperMock->method('getApiKey')->willReturn('key');
        $this->configHelperMock->method('getSourceId')->willReturn('src');
        $this->configHelperMock->method('getCategoryApiUrl')->willReturn('url');
        $this->configHelperMock->method('getOrganizationId')->willReturn('org');

        $this->coveoSyncUploaderMock
            ->expects($this->once())
            ->method('deltaSyncToFileContainer')
            ->willReturn(true);
        
        $this->coveoSyncUploaderMock
            ->expects($this->once())
            ->method('deleteProductsViaFileContainer')
            ->willReturn(true);

        $result = $this->productSync->runStoreLevelDeltaSync();
        $this->assertTrue($result);
    }

    /**
     * Test runSharedCatalogDeltaSync
     */
    public function testRunSharedCatalogDeltaSync()
    {
        $this->syncProgressMock->method('isFullSyncRunning')->willReturn(false);
        $this->syncProgressMock->method('acquireDeltaSyncLock')->willReturn(true);
        $this->configHelperMock->method('isActive')->willReturn(true);
        $this->sharedCatalogProcessorMock->method('isSharedCatalogAvailable')->willReturn(true);
        
        $sharedCatalogData = [
            [
                Constants::ENTITY_ID => 1,
                Constants::COVEO_API_KEY => 'key1',
                Constants::COVEO_SOURCE_ID => 'src1',
                Constants::NAME => 'Catalog 1'
            ]
        ];
        $this->sharedCatalogProcessorMock->method('getAllSharedCatalog')->willReturn($sharedCatalogData);
        $this->configHelperMock->method('getCategoryApiUrl')->willReturn('url');
        $this->configHelperMock->method('getOrganizationId')->willReturn('org');

        $this->coveoSyncUploaderMock
            ->expects($this->once())
            ->method('deltaSyncToFileContainer')
            ->with('url', 'key1', 'org', 'src1', Constants::COVEO_RECORD_SHARED_CATALOG_TABLE . '1', $this->syncProgressMock)
            ->willReturn(true);
        
        $this->coveoSyncUploaderMock
            ->expects($this->once())
            ->method('deleteProductsViaFileContainer')
            ->with('url', 'key1', 'org', 'src1', Constants::COVEO_RECORD_SHARED_CATALOG_TABLE . '1')
            ->willReturn(true);

        $result = $this->productSync->runSharedCatalogDeltaSync();
        $this->assertTrue($result);
    }
}
