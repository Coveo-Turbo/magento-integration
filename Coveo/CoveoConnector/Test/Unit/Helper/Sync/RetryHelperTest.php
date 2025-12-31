<?php
/**
 * Copyright 2025 Coveo Solutions Inc.
 */

declare(strict_types=1);

namespace Coveo\CoveoConnector\Test\Unit\Helper\Sync;

use PHPUnit\Framework\TestCase;
use PHPUnit\Framework\MockObject\MockObject;
use Coveo\CoveoConnector\Helper\Sync\RetryHelper;
use Coveo\CoveoConnector\Logger\Logger as CoveoLogger;
use Coveo\CoveoConnector\Model\SyncProgress;

/**
 * Unit tests for RetryHelper
 */
class RetryHelperTest extends TestCase
{
    /**
     * @var RetryHelper
     */
    private $retryHelper;

    /**
     * @var CoveoLogger|MockObject
     */
    private $mockLogger;

    protected function setUp(): void
    {
        $this->mockLogger = $this->createMock(CoveoLogger::class);
        $this->retryHelper = new RetryHelper($this->mockLogger);
    }

    /**
     * @test
     */
    public function calculateDelayReturnsExponentialBackoff(): void
    {
        // First retry: 2^1 * 2 = 4 seconds base (plus jitter)
        $delay1 = $this->retryHelper->calculateDelay(1, 2);
        $this->assertGreaterThanOrEqual(4, $delay1);
        $this->assertLessThanOrEqual(5, $delay1); // 4 + max 25% jitter = 5

        // Second retry: 2^2 * 2 = 8 seconds base
        $delay2 = $this->retryHelper->calculateDelay(2, 2);
        $this->assertGreaterThanOrEqual(8, $delay2);
        $this->assertLessThanOrEqual(10, $delay2); // 8 + max 25% jitter = 10

        // Third retry: 2^3 * 2 = 16 seconds base
        $delay3 = $this->retryHelper->calculateDelay(3, 2);
        $this->assertGreaterThanOrEqual(16, $delay3);
        $this->assertLessThanOrEqual(20, $delay3);
    }

    /**
     * @test
     */
    public function calculateDelayRespectsMaxCap(): void
    {
        // Very high retry count should cap at MAX_DELAY_CAP (120 seconds)
        $delay = $this->retryHelper->calculateDelay(10, 2);
        $this->assertLessThanOrEqual(150, $delay); // 120 + 25% jitter = 150 max
    }

    /**
     * @test
     * Tests the regex pattern matching for burst limit messages.
     * The actual handleBurstLimit method includes a sleep, so we only verify the pattern here.
     */
    public function testBurstLimitPatternMatching(): void
    {
        $message = 'Stream API burst limit reached. Please retry after waiting 106 seconds.';
        
        // Note: This test verifies the pattern matching logic used by handleBurstLimit
        // We don't call handleBurstLimit directly to avoid the actual sleep
        $this->assertTrue(
            (bool)preg_match('/waiting (\d+) seconds/', $message, $matches),
            'Pattern should match the message'
        );
        $this->assertEquals('106', $matches[1]);
    }

    /**
     * @test
     * Tests that handleBurstLimit correctly extracts wait time and returns it.
     * Note: This test uses a 1-second wait to verify the full method behavior
     * including the actual sleep. For faster CI, pattern matching is tested separately above.
     */
    public function handleBurstLimitReturnsWaitTimeOnMatch(): void
    {
        $message = 'Stream API burst limit reached. Please retry after waiting 1 seconds.';
        
        // Logger should log a warning
        $this->mockLogger->expects($this->once())
            ->method('warning')
            ->with($this->stringContains('burst limit reached'));
        
        $startTime = time();
        $result = $this->retryHelper->handleBurstLimit($message, 'Test operation');
        $elapsed = time() - $startTime;
        
        // Should return the wait time
        $this->assertEquals(1, $result);
        
        // Should have actually slept (at least 1 second elapsed)
        $this->assertGreaterThanOrEqual(1, $elapsed);
    }

    /**
     * @test
     */
    public function handleBurstLimitReturnsNullForNoMatch(): void
    {
        $result = $this->retryHelper->handleBurstLimit(
            'Some other error message',
            'Test operation'
        );
        
        $this->assertNull($result);
    }

    /**
     * @test
     */
    public function executeWithRetryReturnsResultOnFirstSuccess(): void
    {
        $callCount = 0;
        $operation = function () use (&$callCount) {
            $callCount++;
            return 'success';
        };

        $result = $this->retryHelper->executeWithRetry($operation, 'Test operation', 3, 1);

        $this->assertEquals('success', $result);
        $this->assertEquals(1, $callCount);
    }

    /**
     * @test
     */
    public function executeWithRetryReturnsNullAfterMaxRetries(): void
    {
        $callCount = 0;
        $operation = function () use (&$callCount) {
            $callCount++;
            return null; // Always fail
        };

        $this->mockLogger->expects($this->atLeastOnce())
            ->method('warning');

        // Use max 2 retries with 0 delay for fast testing
        $result = $this->retryHelper->executeWithRetry($operation, 'Test operation', 2, 0);

        $this->assertNull($result);
        $this->assertEquals(2, $callCount);
    }

    /**
     * @test
     */
    public function executeWithRetryRetriesOnException(): void
    {
        $callCount = 0;
        $operation = function () use (&$callCount) {
            $callCount++;
            if ($callCount < 2) {
                throw new \Exception('Temporary failure');
            }
            return 'success';
        };

        $this->mockLogger->expects($this->once())
            ->method('warning');

        $result = $this->retryHelper->executeWithRetry($operation, 'Test operation', 3, 0);

        $this->assertEquals('success', $result);
        $this->assertEquals(2, $callCount);
    }

    /**
     * @test
     */
    public function constantsAreCorrectlyDefined(): void
    {
        $this->assertEquals(5, RetryHelper::DEFAULT_MAX_RETRIES);
        $this->assertEquals(2, RetryHelper::DEFAULT_BASE_DELAY);
        $this->assertEquals(120, RetryHelper::MAX_DELAY_CAP);
        $this->assertEquals(25, RetryHelper::MAX_JITTER_PERCENT);
    }
}
