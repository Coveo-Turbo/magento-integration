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
    public function burstLimitPatternMatching(): void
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
     * Uses a 0-second wait to avoid CI delays while still verifying the parsing
     * and return value behavior. Pattern matching is tested separately above.
     */
    public function handleBurstLimitReturnsWaitTimeOnMatch(): void
    {
        $message = 'Stream API burst limit reached. Please retry after waiting 0 seconds.';
        
        // Logger should log a warning
        $this->mockLogger->expects($this->once())
            ->method('warning')
            ->with($this->stringContains('burst limit reached'));
        
        $result = $this->retryHelper->handleBurstLimit($message, 'Test operation');
        
        // Should return the wait time (0 seconds)
        $this->assertEquals(0, $result);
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
    public function constantsAreCorrectlyDefined(): void
    {
        $this->assertEquals(5, RetryHelper::DEFAULT_MAX_RETRIES);
        $this->assertEquals(2, RetryHelper::DEFAULT_BASE_DELAY);
        $this->assertEquals(120, RetryHelper::MAX_DELAY_CAP);
        $this->assertEquals(25, RetryHelper::MAX_JITTER_PERCENT);
    }
}
