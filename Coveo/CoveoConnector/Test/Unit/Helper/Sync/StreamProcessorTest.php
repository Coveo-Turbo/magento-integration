<?php
/**
 * Copyright 2025 Coveo Solutions Inc.
 */

declare(strict_types=1);

namespace Coveo\CoveoConnector\Test\Unit\Helper\Sync;

use PHPUnit\Framework\TestCase;
use PHPUnit\Framework\MockObject\MockObject;
use Coveo\CoveoConnector\Helper\Sync\StreamProcessor;
use Coveo\CoveoConnector\Helper\Sync\SyncTableHelper;
use Coveo\CoveoConnector\Helper\Sync\CoveoSyncUploader;
use Coveo\CoveoConnector\Helper\Sync\RetryHelper;
use Coveo\CoveoConnector\Model\CoveoStreamApi;
use Coveo\CoveoConnector\Logger\Logger as CoveoLogger;
use Coveo\CoveoConnector\Api\Constants;
use Coveo\CoveoConnector\Model\SyncProgress;

/**
 * Unit tests for StreamProcessor
 */
class StreamProcessorTest extends TestCase
{
    /**
     * @var StreamProcessor
     */
    private $streamProcessor;

    /**
     * @var CoveoStreamApi|MockObject
     */
    private $mockCoveoStreamApi;

    /**
     * @var CoveoLogger|MockObject
     */
    private $mockLogger;

    /**
     * @var SyncTableHelper|MockObject
     */
    private $mockSyncTableHelper;

    /**
     * @var CoveoSyncUploader|MockObject
     */
    private $mockCoveoSyncUploader;

    /**
     * @var RetryHelper|MockObject
     */
    private $mockRetryHelper;

    protected function setUp(): void
    {
        $this->mockCoveoStreamApi = $this->createMock(CoveoStreamApi::class);
        $this->mockLogger = $this->createMock(CoveoLogger::class);
        $this->mockSyncTableHelper = $this->createMock(SyncTableHelper::class);
        $this->mockCoveoSyncUploader = $this->createMock(CoveoSyncUploader::class);
        $this->mockRetryHelper = $this->createMock(RetryHelper::class);

        $this->streamProcessor = new StreamProcessor(
            $this->mockCoveoStreamApi,
            $this->mockLogger,
            $this->mockSyncTableHelper,
            $this->mockCoveoSyncUploader,
            $this->mockRetryHelper
        );
    }

    /**
     * @test
     */
    public function calculateTotalBatchesReturnsCorrectValue(): void
    {
        // 100 records with batch size 25 = 4 batches
        $this->assertEquals(4, $this->streamProcessor->calculateTotalBatches(100, 25));

        // 101 records with batch size 25 = 5 batches (ceiling)
        $this->assertEquals(5, $this->streamProcessor->calculateTotalBatches(101, 25));

        // 50 records with batch size 100 = 1 batch
        $this->assertEquals(1, $this->streamProcessor->calculateTotalBatches(50, 100));
    }

    /**
     * @test
     */
    public function calculateTotalBatchesHandlesZeroBatchSize(): void
    {
        $this->assertEquals(1, $this->streamProcessor->calculateTotalBatches(100, 0));
    }

    /**
     * @test
     */
    public function processPendingRecordsViaStreamReturnsTrueForEmptyRecords(): void
    {
        $this->mockSyncTableHelper->expects($this->once())
            ->method('getTableRecords')
            ->with('test_table', Constants::PENDING)
            ->willReturn([]);

        $result = $this->streamProcessor->processPendingRecordsViaStream(
            'https://api.test.com',
            'test-api-key',
            'test-org',
            'test-source',
            'test_table',
            100
        );

        $this->assertTrue($result);
    }

    /**
     * @test
     */
    public function processPendingRecordsViaStreamReturnsFalseOnOpenStreamFailure(): void
    {
        $this->mockSyncTableHelper->expects($this->once())
            ->method('getTableRecords')
            ->willReturn([['id' => 1]]);

        $this->mockCoveoStreamApi->expects($this->once())
            ->method('getOpenStream')
            ->willReturn(null);

        $this->mockLogger->expects($this->once())
            ->method('error');

        $result = $this->streamProcessor->processPendingRecordsViaStream(
            'https://api.test.com',
            'test-api-key',
            'test-org',
            'test-source',
            'test_table',
            100
        );

        $this->assertFalse($result);
    }

    /**
     * @test
     * Tests that an error is logged when getUploadUri returns null during batch processing.
     * This would catch bugs like using $this->logger instead of $this->coveoLogger.
     */
    public function processBatchLogsErrorWhenUploadUriFails(): void
    {
        // Prepare mock data - enough for one batch
        $records = [
            [
                'id' => 1,
                Constants::RECORD_ID => 101,
                Constants::JSON_STRING => '{"sku":"TEST-001"}'
            ]
        ];

        // Call sequence:
        // 1. First call to count total records (returns records)
        // 2. Second call in processBatchFromTable for batch 1 (returns records)
        $this->mockSyncTableHelper->expects($this->exactly(2))
            ->method('getTableRecords')
            ->willReturn($records);

        // Stream opens successfully but with null uploadUri (simulating first batch failure)
        $openStreamResponse = (object)[
            'uploadUri' => null,  // This is the key - null uploadUri for first batch
            'streamId' => 'stream-123'
        ];

        $this->mockCoveoStreamApi->expects($this->once())
            ->method('getOpenStream')
            ->willReturn(json_encode($openStreamResponse));

        // Error should be logged when uploadUri is null for batch
        $this->mockLogger->expects($this->once())
            ->method('error')
            ->with($this->stringContains('Failed to obtain upload URI for batch'));
        
        // Warning should be logged about failed batches at end
        $this->mockLogger->expects($this->once())
            ->method('warning')
            ->with($this->stringContains('failed batch'));

        // Close stream should still be called
        $this->mockCoveoStreamApi->expects($this->once())
            ->method('getCloseStream')
            ->willReturn(true);

        $result = $this->streamProcessor->processPendingRecordsViaStream(
            'https://api.test.com',
            'test-api-key',
            'test-org',
            'test-source',
            'test_table',
            100
        );

        // Method should return false when batches fail (changed behavior - now tracks failures)
        $this->assertFalse($result);
    }

    /**
     * @test
     */
    public function getUploadUriWithRetryReturnsFirstBatchUri(): void
    {
        $openStreamArray = new \stdClass();
        $openStreamArray->uploadUri = 'https://upload.test.com/first';
        $openStreamArray->streamId = 'stream-123';

        $result = $this->streamProcessor->getUploadUriWithRetry(
            1, // First batch
            10,
            $openStreamArray,
            'https://api.test.com',
            'test-api-key',
            'test-org',
            'test-source'
        );

        $this->assertEquals('https://upload.test.com/first', $result['uploadUri']);
        $this->assertEquals(0, $result['retryCount']);
    }

    /**
     * @test
     */
    public function getUploadUriWithRetryGetsChunkForSubsequentBatches(): void
    {
        $openStreamArray = new \stdClass();
        $openStreamArray->uploadUri = 'https://upload.test.com/first';
        $openStreamArray->streamId = 'stream-123';

        $chunkResponse = json_encode(['uploadUri' => 'https://upload.test.com/chunk2']);

        $this->mockCoveoStreamApi->expects($this->once())
            ->method('getChunkForStream')
            ->with(
                'https://api.test.com',
                'test-api-key',
                'test-org',
                'test-source',
                'stream-123'
            )
            ->willReturn($chunkResponse);

        $result = $this->streamProcessor->getUploadUriWithRetry(
            2, // Second batch
            10,
            $openStreamArray,
            'https://api.test.com',
            'test-api-key',
            'test-org',
            'test-source'
        );

        $this->assertEquals('https://upload.test.com/chunk2', $result['uploadUri']);
        $this->assertEquals(0, $result['retryCount']);
    }

    /**
     * @test
     */
    public function getUploadUriWithRetryHandlesBurstLimit(): void
    {
        $openStreamArray = new \stdClass();
        $openStreamArray->uploadUri = 'https://upload.test.com/first';
        $openStreamArray->streamId = 'stream-123';

        $burstLimitResponse = json_encode([
            'errorCode' => 'STREAM_API_BURST_LIMIT_REACHED',
            'message' => 'Please retry after waiting 5 seconds.'
        ]);
        $successResponse = json_encode(['uploadUri' => 'https://upload.test.com/chunk2']);

        $this->mockCoveoStreamApi->expects($this->exactly(2))
            ->method('getChunkForStream')
            ->willReturnOnConsecutiveCalls($burstLimitResponse, $successResponse);

        $this->mockRetryHelper->expects($this->once())
            ->method('handleBurstLimit')
            ->willReturn(5); // Simulates sleeping 5 seconds

        $mockSyncProgress = $this->createMock(SyncProgress::class);

        $result = $this->streamProcessor->getUploadUriWithRetry(
            2,
            10,
            $openStreamArray,
            'https://api.test.com',
            'test-api-key',
            'test-org',
            'test-source',
            $mockSyncProgress
        );

        $this->assertEquals('https://upload.test.com/chunk2', $result['uploadUri']);
        $this->assertEquals(1, $result['retryCount']);
    }

    /**
     * @test
     */
    public function getUploadUriWithRetryReturnsNullAfterMaxRetries(): void
    {
        $openStreamArray = new \stdClass();
        $openStreamArray->uploadUri = 'https://upload.test.com/first';
        $openStreamArray->streamId = 'stream-123';

        // Always return empty/failure
        $this->mockCoveoStreamApi->expects($this->exactly(5)) // DEFAULT_MAX_RETRIES
            ->method('getChunkForStream')
            ->willReturn('');

        $this->mockRetryHelper->expects($this->exactly(4)) // 5 retries - 1 = 4 delays
            ->method('calculateDelay')
            ->willReturn(0); // No actual delay for testing

        $this->mockLogger->expects($this->atLeastOnce())
            ->method('warning');
        
        $this->mockLogger->expects($this->once())
            ->method('error');

        $result = $this->streamProcessor->getUploadUriWithRetry(
            2,
            10,
            $openStreamArray,
            'https://api.test.com',
            'test-api-key',
            'test-org',
            'test-source'
        );

        $this->assertNull($result['uploadUri']);
        $this->assertEquals(5, $result['retryCount']);
    }
}
