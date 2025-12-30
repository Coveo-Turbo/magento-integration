<?php
/**
 * Unit tests for SyncProgress
 *
 * @category: Magento
 * @package: Coveo/CoveoConnector
 * @copyright: Copyright © 2022 Magento, Inc. All rights reserved.
 * @author: Perficient and Coveo
 */

namespace Coveo\CoveoConnector\Test\Unit\Model;

use Coveo\CoveoConnector\Model\SyncProgress;
use Magento\Framework\App\CacheInterface;
use Magento\Framework\Lock\LockManagerInterface;
use Magento\Framework\Serialize\Serializer\Json;
use Magento\Framework\TestFramework\Unit\Helper\ObjectManager;
use PHPUnit\Framework\TestCase;

class SyncProgressTest extends TestCase
{
    /**
     * @var SyncProgress
     */
    protected $syncProgress;

    /**
     * @var CacheInterface|\PHPUnit\Framework\MockObject\MockObject
     */
    protected $cacheMock;

    /**
     * @var Json|\PHPUnit\Framework\MockObject\MockObject
     */
    protected $jsonMock;

    /**
     * @var LockManagerInterface|\PHPUnit\Framework\MockObject\MockObject
     */
    protected $lockManagerMock;

    protected function setUp(): void
    {
        $this->cacheMock = $this->createMock(CacheInterface::class);
        $this->jsonMock = $this->createMock(Json::class);
        $this->lockManagerMock = $this->createMock(LockManagerInterface::class);

        $objectManager = new ObjectManager($this);
        $this->syncProgress = $objectManager->getObject(
            SyncProgress::class,
            [
                'cache' => $this->cacheMock,
                'json' => $this->jsonMock,
                'lockManager' => $this->lockManagerMock
            ]
        );
    }

    // Lock Management Tests

    public function testAcquireFullSyncLockReturnsTrue()
    {
        $this->lockManagerMock->expects($this->once())
            ->method('lock')
            ->with(SyncProgress::LOCK_NAME, SyncProgress::LOCK_TIMEOUT_FULL_SYNC)
            ->willReturn(true);

        $result = $this->syncProgress->acquireFullSyncLock();

        $this->assertTrue($result);
    }

    public function testAcquireFullSyncLockReturnsFalseOnTimeout()
    {
        $this->lockManagerMock->expects($this->once())
            ->method('lock')
            ->with(SyncProgress::LOCK_NAME, SyncProgress::LOCK_TIMEOUT_FULL_SYNC)
            ->willReturn(false);

        $result = $this->syncProgress->acquireFullSyncLock();

        $this->assertFalse($result);
    }

    public function testReleaseFullSyncLockReturnsTrue()
    {
        $this->lockManagerMock->expects($this->once())
            ->method('unlock')
            ->with(SyncProgress::LOCK_NAME)
            ->willReturn(true);

        $result = $this->syncProgress->releaseFullSyncLock();

        $this->assertTrue($result);
    }

    public function testAcquireDeltaSyncLockReturnsTrue()
    {
        $this->lockManagerMock->expects($this->once())
            ->method('lock')
            ->with(SyncProgress::LOCK_NAME, SyncProgress::LOCK_TIMEOUT)
            ->willReturn(true);

        $result = $this->syncProgress->acquireDeltaSyncLock();

        $this->assertTrue($result);
    }

    public function testAcquireDeltaSyncLockReturnsFalseWhenLocked()
    {
        $this->lockManagerMock->expects($this->once())
            ->method('lock')
            ->with(SyncProgress::LOCK_NAME, SyncProgress::LOCK_TIMEOUT)
            ->willReturn(false);

        $result = $this->syncProgress->acquireDeltaSyncLock();

        $this->assertFalse($result);
    }

    public function testReleaseDeltaSyncLockReturnsTrue()
    {
        $this->lockManagerMock->expects($this->once())
            ->method('unlock')
            ->with(SyncProgress::LOCK_NAME)
            ->willReturn(true);

        $result = $this->syncProgress->releaseDeltaSyncLock();

        $this->assertTrue($result);
    }

    public function testIsSyncLockedReturnsTrue()
    {
        $this->lockManagerMock->expects($this->once())
            ->method('isLocked')
            ->with(SyncProgress::LOCK_NAME)
            ->willReturn(true);

        $result = $this->syncProgress->isSyncLocked();

        $this->assertTrue($result);
    }

    public function testIsSyncLockedReturnsFalse()
    {
        $this->lockManagerMock->expects($this->once())
            ->method('isLocked')
            ->with(SyncProgress::LOCK_NAME)
            ->willReturn(false);

        $result = $this->syncProgress->isSyncLocked();

        $this->assertFalse($result);
    }

    public function testIsFullSyncLockedCallsIsSyncLocked()
    {
        $this->lockManagerMock->expects($this->once())
            ->method('isLocked')
            ->with(SyncProgress::LOCK_NAME)
            ->willReturn(true);

        $result = $this->syncProgress->isFullSyncLocked();

        $this->assertTrue($result);
    }

    public function testIsAnySyncLockedCallsIsSyncLocked()
    {
        $this->lockManagerMock->expects($this->once())
            ->method('isLocked')
            ->with(SyncProgress::LOCK_NAME)
            ->willReturn(false);

        $result = $this->syncProgress->isAnySyncLocked();

        $this->assertFalse($result);
    }

    // Progress Management Tests

    public function testGetProgressReturnsDataWhenCacheExists()
    {
        $cachedData = '{"status":"running","total_batches":10}';
        $expectedData = ['status' => 'running', 'total_batches' => 10];

        $this->cacheMock->expects($this->once())
            ->method('load')
            ->with(SyncProgress::CACHE_KEY)
            ->willReturn($cachedData);

        $this->jsonMock->expects($this->once())
            ->method('unserialize')
            ->with($cachedData)
            ->willReturn($expectedData);

        $result = $this->syncProgress->getProgress();

        $this->assertEquals($expectedData, $result);
    }

    public function testGetProgressReturnsNullWhenNoCache()
    {
        $this->cacheMock->expects($this->once())
            ->method('load')
            ->with(SyncProgress::CACHE_KEY)
            ->willReturn(false);

        $this->jsonMock->expects($this->never())
            ->method('unserialize');

        $result = $this->syncProgress->getProgress();

        $this->assertNull($result);
    }

    public function testUpdateProgressSavesToCache()
    {
        $data = ['status' => 'running', 'total_batches' => 5];
        $serializedData = '{"status":"running","total_batches":5}';

        $this->jsonMock->expects($this->once())
            ->method('serialize')
            ->with($data)
            ->willReturn($serializedData);

        $this->cacheMock->expects($this->once())
            ->method('save')
            ->with(
                $serializedData,
                SyncProgress::CACHE_KEY,
                [\Magento\Framework\App\Cache\Type\Config::CACHE_TAG],
                SyncProgress::CACHE_LIFETIME
            );

        $this->syncProgress->updateProgress($data);
    }

    public function testClearProgressRemovesCache()
    {
        $this->cacheMock->expects($this->once())
            ->method('remove')
            ->with(SyncProgress::CACHE_KEY);

        $this->syncProgress->clearProgress();
    }

    // Sync Lifecycle Tests

    public function testStartSyncCreatesProgressWithFullSyncType()
    {
        $serializedData = '{"status":"running"}';

        $this->jsonMock->method('serialize')
            ->willReturn($serializedData);

        $this->cacheMock->expects($this->once())
            ->method('save')
            ->willReturnCallback(function ($data) {
                $this->assertStringContainsString('running', $data);
                return null;
            });

        $this->syncProgress->startSync(10, 100, 'default', 'Default Store', SyncProgress::SYNC_TYPE_FULL);
    }

    public function testStartSyncCreatesProgressWithDeltaSyncType()
    {
        $serializedData = '{"status":"running","sync_type":"delta"}';

        $this->jsonMock->method('serialize')
            ->willReturn($serializedData);

        $this->cacheMock->expects($this->once())
            ->method('save');

        $this->syncProgress->startSync(5, 50, 'store1', 'Store 1', SyncProgress::SYNC_TYPE_DELTA);
    }

    public function testIsSyncRunningReturnsTrueWhenLockHeld()
    {
        $this->lockManagerMock->expects($this->once())
            ->method('isLocked')
            ->with(SyncProgress::LOCK_NAME)
            ->willReturn(true);

        $result = $this->syncProgress->isSyncRunning();

        $this->assertTrue($result);
    }

    public function testIsSyncRunningReturnsFalseWhenNoProgress()
    {
        $this->lockManagerMock->method('isLocked')->willReturn(false);
        $this->cacheMock->method('load')->willReturn(false);

        $result = $this->syncProgress->isSyncRunning();

        $this->assertFalse($result);
    }

    public function testIsSyncRunningReturnsTrueWhenProgressRunning()
    {
        $cachedData = '{"status":"running","last_update":' . time() . '}';
        $progressData = ['status' => 'running', 'last_update' => time()];

        $this->lockManagerMock->method('isLocked')->willReturn(false);
        $this->cacheMock->method('load')->willReturn($cachedData);
        $this->jsonMock->method('unserialize')->willReturn($progressData);

        $result = $this->syncProgress->isSyncRunning();

        $this->assertTrue($result);
    }

    public function testIsSyncRunningReturnsFalseWhenProgressStale()
    {
        $staleTimestamp = time() - SyncProgress::STALE_TIMEOUT - 100;
        $cachedData = '{"status":"running","last_update":' . $staleTimestamp . '}';
        $progressData = ['status' => 'running', 'last_update' => $staleTimestamp];

        $this->lockManagerMock->method('isLocked')->willReturn(false);
        $this->cacheMock->method('load')->willReturn($cachedData);
        $this->jsonMock->method('unserialize')->willReturn($progressData);

        $result = $this->syncProgress->isSyncRunning();

        $this->assertFalse($result);
    }

    public function testDetectAndHandleStaleSyncReturnsFalseWhenLockHeld()
    {
        $this->lockManagerMock->expects($this->once())
            ->method('isLocked')
            ->with(SyncProgress::LOCK_NAME)
            ->willReturn(true);

        $result = $this->syncProgress->detectAndHandleStaleSync();

        $this->assertFalse($result);
    }

    public function testDetectAndHandleStaleSyncReturnsTrueForStaleSync()
    {
        $staleTimestamp = time() - SyncProgress::STALE_TIMEOUT - 100;
        $cachedData = '{"status":"running","last_update":' . $staleTimestamp . '}';
        $progressData = ['status' => 'running', 'last_update' => $staleTimestamp];
        $serializedUpdate = '{"status":"failed"}';

        $this->lockManagerMock->method('isLocked')->willReturn(false);
        
        // First call for detectAndHandleStaleSync
        $this->cacheMock->expects($this->exactly(2))
            ->method('load')
            ->with(SyncProgress::CACHE_KEY)
            ->willReturn($cachedData);
        
        $this->jsonMock->expects($this->exactly(2))
            ->method('unserialize')
            ->with($cachedData)
            ->willReturn($progressData);

        $this->jsonMock->expects($this->once())
            ->method('serialize')
            ->willReturn($serializedUpdate);

        $this->cacheMock->expects($this->once())
            ->method('save');

        $result = $this->syncProgress->detectAndHandleStaleSync();

        $this->assertTrue($result);
    }

    public function testGetRunningSyncTypeReturnsFullForRunningSync()
    {
        $cachedData = '{"status":"running","sync_type":"full"}';
        $progressData = ['status' => 'running', 'sync_type' => SyncProgress::SYNC_TYPE_FULL];

        $this->cacheMock->method('load')->willReturn($cachedData);
        $this->jsonMock->method('unserialize')->willReturn($progressData);

        $result = $this->syncProgress->getRunningSyncType();

        $this->assertEquals(SyncProgress::SYNC_TYPE_FULL, $result);
    }

    public function testGetRunningSyncTypeReturnsDeltaForRunningDeltaSync()
    {
        $cachedData = '{"status":"running","sync_type":"delta"}';
        $progressData = ['status' => 'running', 'sync_type' => SyncProgress::SYNC_TYPE_DELTA];

        $this->cacheMock->method('load')->willReturn($cachedData);
        $this->jsonMock->method('unserialize')->willReturn($progressData);

        $result = $this->syncProgress->getRunningSyncType();

        $this->assertEquals(SyncProgress::SYNC_TYPE_DELTA, $result);
    }

    public function testGetRunningSyncTypeReturnsNullWhenNoProgress()
    {
        $this->lockManagerMock->method('isLocked')->willReturn(false);
        $this->cacheMock->method('load')->willReturn(false);

        $result = $this->syncProgress->getRunningSyncType();

        $this->assertNull($result);
    }

    public function testGetRunningSyncTypeReturnsFullWhenLockHeldButNoCache()
    {
        $this->lockManagerMock->method('isLocked')->willReturn(true);
        $this->cacheMock->method('load')->willReturn(false);

        $result = $this->syncProgress->getRunningSyncType();

        $this->assertEquals(SyncProgress::SYNC_TYPE_FULL, $result);
    }

    public function testIsFullSyncRunningReturnsTrueWhenFullSyncRunning()
    {
        $cachedData = '{"status":"running","sync_type":"full","last_update":' . time() . '}';
        $progressData = ['status' => 'running', 'sync_type' => SyncProgress::SYNC_TYPE_FULL, 'last_update' => time()];

        $this->lockManagerMock->method('isLocked')->willReturn(true);
        $this->cacheMock->method('load')->willReturn($cachedData);
        $this->jsonMock->method('unserialize')->willReturn($progressData);

        $result = $this->syncProgress->isFullSyncRunning();

        $this->assertTrue($result);
    }

    public function testIsFullSyncRunningReturnsFalseWhenDeltaSyncRunning()
    {
        $cachedData = '{"status":"running","sync_type":"delta","last_update":' . time() . '}';
        $progressData = ['status' => 'running', 'sync_type' => SyncProgress::SYNC_TYPE_DELTA, 'last_update' => time()];

        $this->lockManagerMock->method('isLocked')->willReturn(true);
        $this->cacheMock->method('load')->willReturn($cachedData);
        $this->jsonMock->method('unserialize')->willReturn($progressData);

        $result = $this->syncProgress->isFullSyncRunning();

        $this->assertFalse($result);
    }

    public function testIsFullSyncRunningReturnsFalseWhenNoLock()
    {
        $this->lockManagerMock->method('isLocked')->willReturn(false);

        $result = $this->syncProgress->isFullSyncRunning();

        $this->assertFalse($result);
    }

    public function testIsFullSyncRunningReturnsTrueWhenLockHeldButNoCache()
    {
        $this->lockManagerMock->method('isLocked')->willReturn(true);
        $this->cacheMock->method('load')->willReturn(false);

        $result = $this->syncProgress->isFullSyncRunning();

        $this->assertTrue($result);
    }

    // Batch Update Tests

    public function testUpdateBatchIncrementsCompletedBatches()
    {
        $progressData = [
            'status' => 'running',
            'current_batch' => 0,
            'completed_batches' => 0,
            'failed_products' => 0,
            'last_update' => time() - 100
        ];
        $cachedData = json_encode($progressData);

        $this->cacheMock->method('load')->willReturn($cachedData);
        $this->jsonMock->expects($this->once())
            ->method('unserialize')
            ->willReturn($progressData);

        $this->jsonMock->expects($this->once())
            ->method('serialize')
            ->willReturnCallback(function ($data) {
                $this->assertEquals(1, $data['current_batch']);
                $this->assertEquals(1, $data['completed_batches']);
                $this->assertGreaterThan(0, $data['last_update']);
                return json_encode($data);
            });

        $this->cacheMock->expects($this->once())->method('save');

        $this->syncProgress->updateBatch(1, true);
    }

    public function testUpdateBatchIncrementsFailedBatches()
    {
        $progressData = [
            'status' => 'running',
            'current_batch' => 0,
            'completed_batches' => 0,
            'failed_batches' => 0,
            'failed_products' => 0,
            'batch_size' => 10,
            'total_products' => 100,
            'last_update' => time() - 100
        ];
        $cachedData = json_encode($progressData);

        $this->cacheMock->method('load')->willReturn($cachedData);
        $this->jsonMock->expects($this->once())
            ->method('unserialize')
            ->willReturn($progressData);

        $this->jsonMock->expects($this->once())
            ->method('serialize')
            ->willReturnCallback(function ($data) {
                $this->assertEquals(2, $data['current_batch']);
                $this->assertEquals(1, $data['failed_batches']);
                $this->assertEquals(10, $data['failed_products']); // batch_size products failed
                return json_encode($data);
            });

        $this->cacheMock->expects($this->once())->method('save');

        $this->syncProgress->updateBatch(2, false);
    }

    public function testUpdateBatchTracksPartialFailures()
    {
        $progressData = [
            'status' => 'running',
            'current_batch' => 0,
            'completed_batches' => 0,
            'failed_products' => 0,
            'last_update' => time() - 100
        ];
        $cachedData = json_encode($progressData);

        $this->cacheMock->method('load')->willReturn($cachedData);
        $this->jsonMock->expects($this->once())
            ->method('unserialize')
            ->willReturn($progressData);

        $this->jsonMock->expects($this->once())
            ->method('serialize')
            ->willReturnCallback(function ($data) {
                $this->assertEquals(1, $data['completed_batches']);
                $this->assertEquals(3, $data['failed_products']);
                return json_encode($data);
            });

        $this->cacheMock->expects($this->once())->method('save');

        $this->syncProgress->updateBatch(1, true, 0, 3);
    }

    public function testUpdateBatchTracksRetries()
    {
        $progressData = [
            'status' => 'running',
            'current_batch' => 0,
            'completed_batches' => 0,
            'retries' => 0,
            'failed_products' => 0,
            'last_update' => time() - 100
        ];
        $cachedData = json_encode($progressData);

        $this->cacheMock->method('load')->willReturn($cachedData);
        $this->jsonMock->expects($this->once())
            ->method('unserialize')
            ->willReturn($progressData);

        $this->jsonMock->expects($this->once())
            ->method('serialize')
            ->willReturnCallback(function ($data) {
                $this->assertEquals(2, $data['retries']);
                return json_encode($data);
            });

        $this->cacheMock->expects($this->once())->method('save');

        $this->syncProgress->updateBatch(1, true, 2);
    }

    // Sync Completion Tests

    public function testCompleteSyncMarksAsCompleted()
    {
        $progressData = [
            'status' => 'running',
            'total_batches' => 10,
            'completed_batches' => 10,
            'failed_batches' => 0
        ];
        $cachedData = json_encode($progressData);

        $this->cacheMock->method('load')->willReturn($cachedData);
        $this->jsonMock->expects($this->once())
            ->method('unserialize')
            ->willReturn($progressData);

        $this->jsonMock->expects($this->once())
            ->method('serialize')
            ->willReturnCallback(function ($data) {
                $this->assertEquals('completed', $data['status']);
                $this->assertArrayHasKey('completed_at', $data);
                return json_encode($data);
            });

        $this->cacheMock->expects($this->once())->method('save');

        $this->syncProgress->completeSync(true);
    }

    public function testCompleteSyncMarksAsFailedWithError()
    {
        $progressData = ['status' => 'running'];
        $cachedData = json_encode($progressData);
        $errorMessage = 'API connection failed';

        $this->cacheMock->method('load')->willReturn($cachedData);
        $this->jsonMock->expects($this->once())
            ->method('unserialize')
            ->willReturn($progressData);

        $this->jsonMock->expects($this->once())
            ->method('serialize')
            ->willReturnCallback(function ($data) use ($errorMessage) {
                $this->assertEquals('failed', $data['status']);
                $this->assertEquals($errorMessage, $data['error']);
                return json_encode($data);
            });

        $this->cacheMock->expects($this->once())->method('save');

        $this->syncProgress->completeSync(false, $errorMessage);
    }

    public function testCompleteSyncTracksSkippedBatches()
    {
        $progressData = [
            'status' => 'running',
            'total_batches' => 10,
            'completed_batches' => 7,
            'failed_batches' => 1
        ];
        $cachedData = json_encode($progressData);

        $this->cacheMock->method('load')->willReturn($cachedData);
        $this->jsonMock->expects($this->once())
            ->method('unserialize')
            ->willReturn($progressData);

        $this->jsonMock->expects($this->once())
            ->method('serialize')
            ->willReturnCallback(function ($data) {
                $this->assertEquals(2, $data['skipped_batches']); // 10 - 7 - 1 = 2
                $this->assertEquals(9, $data['completed_batches']); // Adjusted to 10 - 1
                return json_encode($data);
            });

        $this->cacheMock->expects($this->once())->method('save');

        $this->syncProgress->completeSync(true);
    }

    public function testSetErrorUpdatesProgressWithError()
    {
        $progressData = ['status' => 'running'];
        $cachedData = json_encode($progressData);
        $errorMessage = 'Database connection lost';

        $this->cacheMock->method('load')->willReturn($cachedData);
        $this->jsonMock->expects($this->once())
            ->method('unserialize')
            ->willReturn($progressData);

        $this->jsonMock->expects($this->once())
            ->method('serialize')
            ->willReturnCallback(function ($data) use ($errorMessage) {
                $this->assertEquals('failed', $data['status']);
                $this->assertEquals($errorMessage, $data['error']);
                return json_encode($data);
            });

        $this->cacheMock->expects($this->once())->method('save');

        $this->syncProgress->setError($errorMessage);
    }

    public function testSetThrottleUpdatesThrottleStatus()
    {
        $progressData = ['status' => 'running', 'throttled' => false];
        $cachedData = json_encode($progressData);

        $this->cacheMock->method('load')->willReturn($cachedData);
        $this->jsonMock->expects($this->once())
            ->method('unserialize')
            ->willReturn($progressData);

        $this->jsonMock->expects($this->once())
            ->method('serialize')
            ->willReturnCallback(function ($data) {
                $this->assertTrue($data['throttled']);
                $this->assertEquals(60, $data['throttle_wait_seconds']);
                return json_encode($data);
            });

        $this->cacheMock->expects($this->once())->method('save');

        $this->syncProgress->setThrottle(true, 60);
    }

    public function testStopSyncMarksAsStopped()
    {
        $progressData = ['status' => 'running'];
        $cachedData = json_encode($progressData);

        $this->cacheMock->method('load')->willReturn($cachedData);
        $this->jsonMock->expects($this->once())
            ->method('unserialize')
            ->willReturn($progressData);

        $this->jsonMock->expects($this->once())
            ->method('serialize')
            ->willReturnCallback(function ($data) {
                $this->assertEquals('stopped', $data['status']);
                $this->assertArrayHasKey('stopped_at', $data);
                return json_encode($data);
            });

        $this->cacheMock->expects($this->once())->method('save');

        $this->syncProgress->stopSync();
    }

    // Stop Request Tests

    public function testIsStopRequestedReturnsTrueWhenFlagSet()
    {
        $this->cacheMock->expects($this->once())
            ->method('load')
            ->with(SyncProgress::CACHE_KEY_STOP_FLAG)
            ->willReturn('1');

        $result = $this->syncProgress->isStopRequested();

        $this->assertTrue($result);
    }

    public function testIsStopRequestedReturnsFalseWhenFlagNotSet()
    {
        $this->cacheMock->expects($this->once())
            ->method('load')
            ->with(SyncProgress::CACHE_KEY_STOP_FLAG)
            ->willReturn(false);

        $result = $this->syncProgress->isStopRequested();

        $this->assertFalse($result);
    }

    public function testRequestStopSetsGlobalFlag()
    {
        $progressData = ['status' => 'running'];
        $cachedData = json_encode($progressData);

        // Expect stop flag to be saved
        $expectedCalls = [
            [SyncProgress::CACHE_KEY_STOP_FLAG],
            [SyncProgress::CACHE_KEY]
        ];
        $callIndex = 0;

        $this->cacheMock->expects($this->exactly(2))
            ->method('save')
            ->willReturnCallback(function ($data, $key) use (&$callIndex, $expectedCalls) {
                if ($callIndex === 0) {
                    \PHPUnit\Framework\Assert::assertEquals('1', $data);
                    \PHPUnit\Framework\Assert::assertEquals(SyncProgress::CACHE_KEY_STOP_FLAG, $key);
                }
                $callIndex++;
            });

        $this->cacheMock->method('load')->willReturn($cachedData);
        $this->jsonMock->method('unserialize')->willReturn($progressData);
        $this->jsonMock->method('serialize')->willReturn($cachedData);

        $this->syncProgress->requestStop();
    }

    public function testClearStopRequestRemovesFlag()
    {
        $this->cacheMock->expects($this->once())
            ->method('remove')
            ->with(SyncProgress::CACHE_KEY_STOP_FLAG);

        $this->syncProgress->clearStopRequest();
    }

    public function testShouldStopReturnsTrueWhenStopFlagSet()
    {
        $this->cacheMock->expects($this->once())
            ->method('load')
            ->with(SyncProgress::CACHE_KEY_STOP_FLAG)
            ->willReturn('1');

        $result = $this->syncProgress->shouldStop();

        $this->assertTrue($result);
    }

    public function testShouldStopReturnsTrueWhenProgressStopped()
    {
        $progressData = ['status' => 'stopped'];
        $cachedData = json_encode($progressData);

        $this->cacheMock->expects($this->exactly(2))
            ->method('load')
            ->willReturnCallback(function ($key) use ($cachedData) {
                if ($key === SyncProgress::CACHE_KEY_STOP_FLAG) {
                    return false;
                }
                return $cachedData;
            });

        $this->jsonMock->method('unserialize')->willReturn($progressData);

        $result = $this->syncProgress->shouldStop();

        $this->assertTrue($result);
    }

    public function testShouldStopReturnsFalseWhenNoStopCondition()
    {
        $progressData = ['status' => 'running'];
        $cachedData = json_encode($progressData);

        $this->cacheMock->expects($this->exactly(2))
            ->method('load')
            ->willReturnCallback(function ($key) use ($cachedData) {
                if ($key === SyncProgress::CACHE_KEY_STOP_FLAG) {
                    return false;
                }
                return $cachedData;
            });

        $this->jsonMock->method('unserialize')->willReturn($progressData);

        $result = $this->syncProgress->shouldStop();

        $this->assertFalse($result);
    }
}
