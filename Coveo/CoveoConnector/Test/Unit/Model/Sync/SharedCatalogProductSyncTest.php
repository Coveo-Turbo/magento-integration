<?php
/**
 * Unit tests for SharedCatalogProductSync
 *
 * @category: Magento
 * @package: Coveo/CoveoConnector
 * @copyright: Copyright © 2025 Magento, Inc. All rights reserved.
 * @author: Perficient and Coveo
 */

namespace Coveo\CoveoConnector\Test\Unit\Model\Sync;

use Coveo\CoveoConnector\Api\Constants;
use Coveo\CoveoConnector\Helper\Attribute\AttributeCacheHelper;
use Coveo\CoveoConnector\Helper\Category\CategoryCacheHelper;
use Coveo\CoveoConnector\Helper\Config\ConfigHelper;
use Coveo\CoveoConnector\Helper\Email\EmailHelper;
use Coveo\CoveoConnector\Helper\Product\ParentChildProcessor;
use Coveo\CoveoConnector\Helper\Product\ProductCollectionHelper;
use Coveo\CoveoConnector\Helper\Product\SharedCatalogProcessor;
use Coveo\CoveoConnector\Helper\Stock\StockHelper;
use Coveo\CoveoConnector\Helper\Sync\CoveoSyncUploader;
use Coveo\CoveoConnector\Helper\Sync\StreamProcessor;
use Coveo\CoveoConnector\Helper\Sync\SyncTableHelper;
use Coveo\CoveoConnector\Logger\Logger as CoveoLogger;
use Coveo\CoveoConnector\Model\CoveoStreamApi;
use Coveo\CoveoConnector\Model\Sync\SharedCatalogProductSync;
use Coveo\CoveoConnector\Model\SyncProgress;
use Magento\Framework\TestFramework\Unit\Helper\ObjectManager;
use PHPUnit\Framework\TestCase;

/**
 * Unit tests for SharedCatalogProductSync
 *
 * Tests the optimized shared catalog sync implementation including:
 * - Batch processing
 * - Bulk SKU loading
 * - Category preloading
 * - Attribute caching
 * - Stock preloading
 * - Progress tracking with stop support
 */
class SharedCatalogProductSyncTest extends TestCase
{
    /**
     * @var SharedCatalogProductSync
     */
    protected $sharedCatalogProductSync;

    /**
     * @var ConfigHelper|\PHPUnit\Framework\MockObject\MockObject
     */
    protected $configHelperMock;

    /**
     * @var CoveoLogger|\PHPUnit\Framework\MockObject\MockObject
     */
    protected $loggerMock;

    /**
     * @var SyncProgress|\PHPUnit\Framework\MockObject\MockObject
     */
    protected $syncProgressMock;

    /**
     * @var EmailHelper|\PHPUnit\Framework\MockObject\MockObject
     */
    protected $emailHelperMock;

    /**
     * @var CoveoStreamApi|\PHPUnit\Framework\MockObject\MockObject
     */
    protected $coveoStreamApiMock;

    /**
     * @var SyncTableHelper|\PHPUnit\Framework\MockObject\MockObject
     */
    protected $syncTableHelperMock;

    /**
     * @var CoveoSyncUploader|\PHPUnit\Framework\MockObject\MockObject
     */
    protected $coveoSyncUploaderMock;

    /**
     * @var StreamProcessor|\PHPUnit\Framework\MockObject\MockObject
     */
    protected $streamProcessorMock;

    /**
     * @var SharedCatalogProcessor|\PHPUnit\Framework\MockObject\MockObject
     */
    protected $sharedCatalogProcessorMock;

    /**
     * @var ProductCollectionHelper|\PHPUnit\Framework\MockObject\MockObject
     */
    protected $productCollectionHelperMock;

    /**
     * @var ParentChildProcessor|\PHPUnit\Framework\MockObject\MockObject
     */
    protected $parentChildProcessorMock;

    /**
     * @var CategoryCacheHelper|\PHPUnit\Framework\MockObject\MockObject
     */
    protected $categoryCacheHelperMock;

    /**
     * @var AttributeCacheHelper|\PHPUnit\Framework\MockObject\MockObject
     */
    protected $attributeCacheHelperMock;

    /**
     * @var StockHelper|\PHPUnit\Framework\MockObject\MockObject
     */
    protected $stockHelperMock;

    protected function setUp(): void
    {
        $this->configHelperMock = $this->createMock(ConfigHelper::class);
        $this->loggerMock = $this->createMock(CoveoLogger::class);
        $this->syncProgressMock = $this->createMock(SyncProgress::class);
        $this->emailHelperMock = $this->createMock(EmailHelper::class);
        $this->coveoStreamApiMock = $this->createMock(CoveoStreamApi::class);
        $this->syncTableHelperMock = $this->createMock(SyncTableHelper::class);
        $this->coveoSyncUploaderMock = $this->createMock(CoveoSyncUploader::class);
        $this->streamProcessorMock = $this->createMock(StreamProcessor::class);
        $this->sharedCatalogProcessorMock = $this->createMock(SharedCatalogProcessor::class);
        $this->productCollectionHelperMock = $this->createMock(ProductCollectionHelper::class);
        $this->parentChildProcessorMock = $this->createMock(ParentChildProcessor::class);
        $this->categoryCacheHelperMock = $this->createMock(CategoryCacheHelper::class);
        $this->attributeCacheHelperMock = $this->createMock(AttributeCacheHelper::class);
        $this->stockHelperMock = $this->createMock(StockHelper::class);

        $objectManager = new ObjectManager($this);
        $this->sharedCatalogProductSync = $objectManager->getObject(
            SharedCatalogProductSync::class,
            [
                'configHelper' => $this->configHelperMock,
                'coveoLogger' => $this->loggerMock,
                'syncProgress' => $this->syncProgressMock,
                'emailHelper' => $this->emailHelperMock,
                'coveoStreamApi' => $this->coveoStreamApiMock,
                'syncTableHelper' => $this->syncTableHelperMock,
                'coveoSyncUploader' => $this->coveoSyncUploaderMock,
                'streamProcessor' => $this->streamProcessorMock,
                'sharedCatalogProcessor' => $this->sharedCatalogProcessorMock,
                'productCollectionHelper' => $this->productCollectionHelperMock,
                'parentChildProcessor' => $this->parentChildProcessorMock,
                'categoryCacheHelper' => $this->categoryCacheHelperMock,
                'attributeCacheHelper' => $this->attributeCacheHelperMock,
                'stockHelper' => $this->stockHelperMock
            ]
        );
    }

    // Availability Tests

    public function testIsAvailableReturnsTrueWhenSharedCatalogAvailable()
    {
        $this->sharedCatalogProcessorMock->expects($this->once())
            ->method('isSharedCatalogAvailable')
            ->willReturn(true);

        $result = $this->sharedCatalogProductSync->isAvailable();

        $this->assertTrue($result);
    }

    public function testIsAvailableReturnsFalseWhenSharedCatalogNotAvailable()
    {
        $this->sharedCatalogProcessorMock->expects($this->once())
            ->method('isSharedCatalogAvailable')
            ->willReturn(false);

        $result = $this->sharedCatalogProductSync->isAvailable();

        $this->assertFalse($result);
    }

    // Lock Acquisition Tests

    public function testStageSharedCatalogFullSyncDataReturnsFalseWhenLockNotAcquired()
    {
        $this->syncProgressMock->expects($this->once())
            ->method('acquireFullSyncLock')
            ->willReturn(false);

        $result = $this->sharedCatalogProductSync->stageSharedCatalogFullSyncData(1);

        $this->assertFalse($result);
    }

    public function testStageSharedCatalogFullSyncDataReleasesLockOnSuccess()
    {
        $this->syncProgressMock->expects($this->once())
            ->method('acquireFullSyncLock')
            ->willReturn(true);

        $this->syncProgressMock->expects($this->once())
            ->method('releaseFullSyncLock')
            ->willReturn(true);

        $this->configHelperMock->method('isActive')
            ->willReturn(true);

        $this->sharedCatalogProcessorMock->method('getSharedCatalog')
            ->willReturn([
                Constants::SHAREDCATALOGDATA => [],
                Constants::CREDENTIAL => []
            ]);

        $result = $this->sharedCatalogProductSync->stageSharedCatalogFullSyncData(1);

        $this->assertTrue($result);
    }

    // Module Enable Tests

    public function testStageSharedCatalogFullSyncDataReturnsTrueWhenModuleDisabled()
    {
        $this->syncProgressMock->expects($this->once())
            ->method('acquireFullSyncLock')
            ->willReturn(true);

        $this->configHelperMock->expects($this->once())
            ->method('isActive')
            ->willReturn(false);

        $result = $this->sharedCatalogProductSync->stageSharedCatalogFullSyncData(1);

        $this->assertTrue($result);
    }

    // Empty Product Data Tests

    public function testStageSharedCatalogFullSyncDataReturnsTrueWhenNoProducts()
    {
        $this->syncProgressMock->expects($this->once())
            ->method('acquireFullSyncLock')
            ->willReturn(true);

        $this->configHelperMock->method('isActive')
            ->willReturn(true);

        $this->sharedCatalogProcessorMock->method('getSharedCatalog')
            ->willReturn([
                Constants::SHAREDCATALOGDATA => [],
                Constants::CREDENTIAL => [
                    Constants::COVEO_API_KEY => 'test-key',
                    Constants::COVEO_SOURCE_ID => 'test-source',
                    Constants::NAME => 'Test Catalog'
                ]
            ]);

        $result = $this->sharedCatalogProductSync->stageSharedCatalogFullSyncData(1);

        $this->assertTrue($result);
    }

    // Credential Validation Tests

    public function testStageSharedCatalogFullSyncDataReturnsTrueWhenInvalidCredentials()
    {
        $this->syncProgressMock->expects($this->once())
            ->method('acquireFullSyncLock')
            ->willReturn(true);

        $this->configHelperMock->method('isActive')
            ->willReturn(true);

        $this->sharedCatalogProcessorMock->method('getSharedCatalog')
            ->willReturn([
                Constants::SHAREDCATALOGDATA => ['SKU1', 'SKU2'],
                Constants::CREDENTIAL => [
                    Constants::COVEO_API_KEY => '',
                    Constants::COVEO_SOURCE_ID => '',
                    Constants::NAME => 'Test Catalog'
                ]
            ]);

        $result = $this->sharedCatalogProductSync->stageSharedCatalogFullSyncData(1);

        $this->assertTrue($result);
    }

    // Delta Sync Tests

    public function testRunSharedCatalogDeltaSyncSkipsWhenFullSyncRunning()
    {
        $this->syncProgressMock->expects($this->once())
            ->method('isFullSyncRunning')
            ->willReturn(true);

        $result = $this->sharedCatalogProductSync->runSharedCatalogDeltaSync();

        $this->assertTrue($result);
    }

    public function testRunSharedCatalogDeltaSyncSkipsWhenLockNotAcquired()
    {
        $this->syncProgressMock->expects($this->once())
            ->method('isFullSyncRunning')
            ->willReturn(false);

        $this->syncProgressMock->expects($this->once())
            ->method('acquireDeltaSyncLock')
            ->willReturn(false);

        $result = $this->sharedCatalogProductSync->runSharedCatalogDeltaSync();

        $this->assertTrue($result);
    }

    public function testRunSharedCatalogDeltaSyncSkipsWhenModuleDisabled()
    {
        $this->syncProgressMock->expects($this->once())
            ->method('isFullSyncRunning')
            ->willReturn(false);

        $this->syncProgressMock->expects($this->once())
            ->method('acquireDeltaSyncLock')
            ->willReturn(true);

        $this->configHelperMock->expects($this->once())
            ->method('isActive')
            ->willReturn(false);

        $result = $this->sharedCatalogProductSync->runSharedCatalogDeltaSync();

        $this->assertTrue($result);
    }

    public function testRunSharedCatalogDeltaSyncSkipsForCommunityEdition()
    {
        $this->syncProgressMock->method('isFullSyncRunning')
            ->willReturn(false);

        $this->syncProgressMock->method('acquireDeltaSyncLock')
            ->willReturn(true);

        $this->configHelperMock->method('isActive')
            ->willReturn(true);

        $this->sharedCatalogProcessorMock->expects($this->once())
            ->method('isSharedCatalogAvailable')
            ->willReturn(false);

        $result = $this->sharedCatalogProductSync->runSharedCatalogDeltaSync();

        $this->assertTrue($result);
    }

    // Full Sync Tests

    public function testRunSharedCatalogFullSyncSkipsWhenModuleDisabled()
    {
        $this->configHelperMock->expects($this->once())
            ->method('isActive')
            ->willReturn(false);

        $result = $this->sharedCatalogProductSync->runSharedCatalogFullSync();

        $this->assertTrue($result);
    }

    public function testRunSharedCatalogFullSyncSkipsForCommunityEdition()
    {
        $this->configHelperMock->method('isActive')
            ->willReturn(true);

        $this->sharedCatalogProcessorMock->expects($this->once())
            ->method('isSharedCatalogAvailable')
            ->willReturn(false);

        $result = $this->sharedCatalogProductSync->runSharedCatalogFullSync();

        $this->assertTrue($result);
    }

    public function testRunSharedCatalogFullSyncReturnsTrueWhenNoSharedCatalogs()
    {
        $this->configHelperMock->method('isActive')
            ->willReturn(true);

        $this->sharedCatalogProcessorMock->method('isSharedCatalogAvailable')
            ->willReturn(true);

        $this->sharedCatalogProcessorMock->expects($this->once())
            ->method('getAllSharedCatalog')
            ->willReturn([]);

        $result = $this->sharedCatalogProductSync->runSharedCatalogFullSync();

        $this->assertTrue($result);
    }

    // Batch Processing Tests

    public function testBatchProcessingCalculatesCorrectPages()
    {
        $this->syncProgressMock->method('acquireFullSyncLock')
            ->willReturn(true);

        $this->syncProgressMock->method('shouldStop')
            ->willReturn(false);

        $this->configHelperMock->method('isActive')
            ->willReturn(true);

        $this->configHelperMock->method('getFullSyncSharedCatalogLevelBatch')
            ->willReturn(100);

        // 250 products should result in 3 batches with batch size 100
        $skuList = array_map(fn($i) => "SKU{$i}", range(1, 250));

        $this->sharedCatalogProcessorMock->method('getSharedCatalog')
            ->willReturn([
                Constants::SHAREDCATALOGDATA => $skuList,
                Constants::CREDENTIAL => [
                    Constants::COVEO_API_KEY => 'test-key',
                    Constants::COVEO_SOURCE_ID => 'test-source',
                    Constants::NAME => 'Test Catalog'
                ]
            ]);

        $this->configHelperMock->method('getCategoryApiUrl')
            ->willReturn('https://api.coveo.com');
        $this->configHelperMock->method('getOrganizationId')
            ->willReturn('test-org');

        // Stream should open successfully
        $streamResponse = json_encode([
            'streamId' => 'stream-123',
            'uploadUri' => 'https://upload.coveo.com/chunk1'
        ]);
        $this->coveoStreamApiMock->method('getOpenStream')
            ->willReturn($streamResponse);

        // Verify startSync is called with correct batch count (3 batches)
        $this->syncProgressMock->expects($this->once())
            ->method('startSync')
            ->with(3, 250, $this->anything(), $this->anything());

        // Return empty collection to simplify test
        $collectionMock = $this->createMock(\Magento\Catalog\Model\ResourceModel\Product\Collection::class);
        $collectionMock->method('getSize')->willReturn(0);
        $this->productCollectionHelperMock->method('getProductsBySkuArray')
            ->willReturn($collectionMock);

        $this->sharedCatalogProductSync->stageSharedCatalogFullSyncData(1);
    }

    // Stop Support Tests

    public function testSyncStopsWhenStopRequestReceived()
    {
        $this->syncProgressMock->method('acquireFullSyncLock')
            ->willReturn(true);

        // Return true on first shouldStop check to simulate stop request
        $this->syncProgressMock->expects($this->once())
            ->method('shouldStop')
            ->willReturn(true);

        $this->syncProgressMock->expects($this->once())
            ->method('stopSync');

        $this->configHelperMock->method('isActive')
            ->willReturn(true);

        $this->configHelperMock->method('getFullSyncSharedCatalogLevelBatch')
            ->willReturn(100);

        $this->sharedCatalogProcessorMock->method('getSharedCatalog')
            ->willReturn([
                Constants::SHAREDCATALOGDATA => ['SKU1', 'SKU2'],
                Constants::CREDENTIAL => [
                    Constants::COVEO_API_KEY => 'test-key',
                    Constants::COVEO_SOURCE_ID => 'test-source',
                    Constants::NAME => 'Test Catalog'
                ]
            ]);

        $this->configHelperMock->method('getCategoryApiUrl')
            ->willReturn('https://api.coveo.com');
        $this->configHelperMock->method('getOrganizationId')
            ->willReturn('test-org');

        $streamResponse = json_encode([
            'streamId' => 'stream-123',
            'uploadUri' => 'https://upload.coveo.com/chunk1'
        ]);
        $this->coveoStreamApiMock->method('getOpenStream')
            ->willReturn($streamResponse);

        $result = $this->sharedCatalogProductSync->stageSharedCatalogFullSyncData(1);

        $this->assertStringStartsWith('Sync stopped by user', $result);
    }

    // Cache Helper Tests

    public function testAttributeCachePreloadedOnSync()
    {
        $this->syncProgressMock->method('acquireFullSyncLock')
            ->willReturn(true);

        $this->syncProgressMock->method('shouldStop')
            ->willReturn(false);

        $this->configHelperMock->method('isActive')
            ->willReturn(true);

        $this->configHelperMock->method('getFullSyncSharedCatalogLevelBatch')
            ->willReturn(500);

        $this->sharedCatalogProcessorMock->method('getSharedCatalog')
            ->willReturn([
                Constants::SHAREDCATALOGDATA => ['SKU1'],
                Constants::CREDENTIAL => [
                    Constants::COVEO_API_KEY => 'test-key',
                    Constants::COVEO_SOURCE_ID => 'test-source',
                    Constants::NAME => 'Test Catalog'
                ]
            ]);

        $this->configHelperMock->method('getCategoryApiUrl')
            ->willReturn('https://api.coveo.com');
        $this->configHelperMock->method('getOrganizationId')
            ->willReturn('test-org');

        $streamResponse = json_encode([
            'streamId' => 'stream-123',
            'uploadUri' => 'https://upload.coveo.com/chunk1'
        ]);
        $this->coveoStreamApiMock->method('getOpenStream')
            ->willReturn($streamResponse);

        // Verify attribute cache is preloaded
        $this->attributeCacheHelperMock->expects($this->once())
            ->method('preloadAttributeOptions');

        // Return empty collection
        $collectionMock = $this->createMock(\Magento\Catalog\Model\ResourceModel\Product\Collection::class);
        $collectionMock->method('getSize')->willReturn(0);
        $this->productCollectionHelperMock->method('getProductsBySkuArray')
            ->willReturn($collectionMock);

        $this->sharedCatalogProductSync->stageSharedCatalogFullSyncData(1);
    }

    // Bulk Loading Tests

    public function testBulkSkuLoadingUsed()
    {
        $this->syncProgressMock->method('acquireFullSyncLock')
            ->willReturn(true);

        $this->syncProgressMock->method('shouldStop')
            ->willReturn(false);

        $this->configHelperMock->method('isActive')
            ->willReturn(true);

        $this->configHelperMock->method('getFullSyncSharedCatalogLevelBatch')
            ->willReturn(500);

        $skuList = ['SKU1', 'SKU2', 'SKU3'];

        $this->sharedCatalogProcessorMock->method('getSharedCatalog')
            ->willReturn([
                Constants::SHAREDCATALOGDATA => $skuList,
                Constants::CREDENTIAL => [
                    Constants::COVEO_API_KEY => 'test-key',
                    Constants::COVEO_SOURCE_ID => 'test-source',
                    Constants::NAME => 'Test Catalog'
                ]
            ]);

        $this->configHelperMock->method('getCategoryApiUrl')
            ->willReturn('https://api.coveo.com');
        $this->configHelperMock->method('getOrganizationId')
            ->willReturn('test-org');

        $streamResponse = json_encode([
            'streamId' => 'stream-123',
            'uploadUri' => 'https://upload.coveo.com/chunk1'
        ]);
        $this->coveoStreamApiMock->method('getOpenStream')
            ->willReturn($streamResponse);

        // Verify getProductsBySkuArray is called (bulk loading) NOT getProductsBySku (N+1)
        $collectionMock = $this->createMock(\Magento\Catalog\Model\ResourceModel\Product\Collection::class);
        $collectionMock->method('getSize')->willReturn(0);
        
        $this->productCollectionHelperMock->expects($this->once())
            ->method('getProductsBySkuArray')
            ->with($skuList)
            ->willReturn($collectionMock);

        $this->productCollectionHelperMock->expects($this->never())
            ->method('getProductsBySku');

        $this->sharedCatalogProductSync->stageSharedCatalogFullSyncData(1);
    }

    // Exception Handling Tests

    public function testStageSharedCatalogFullSyncDataHandlesException()
    {
        $this->syncProgressMock->method('acquireFullSyncLock')
            ->willReturn(true);

        $this->configHelperMock->method('isActive')
            ->willThrowException(new \Exception('Test exception'));

        $this->loggerMock->expects($this->atLeastOnce())
            ->method('error');

        $result = $this->sharedCatalogProductSync->stageSharedCatalogFullSyncData(1);

        $this->assertFalse($result);
    }

    public function testDeltaSyncReleasesLockOnException()
    {
        $this->syncProgressMock->method('isFullSyncRunning')
            ->willReturn(false);

        $this->syncProgressMock->method('acquireDeltaSyncLock')
            ->willReturn(true);

        $this->configHelperMock->method('isActive')
            ->willThrowException(new \Exception('Test exception'));

        $this->syncProgressMock->expects($this->once())
            ->method('releaseDeltaSyncLock');

        $result = $this->sharedCatalogProductSync->runSharedCatalogDeltaSync();

        $this->assertFalse($result);
    }
}
