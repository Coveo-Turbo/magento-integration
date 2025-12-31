<?php
/**
 * Copyright 2025 Coveo Solutions Inc.
 */

declare(strict_types=1);

namespace Coveo\CoveoConnector\Helper\Sync;

use Coveo\CoveoConnector\Logger\Logger as CoveoLogger;
use Coveo\CoveoConnector\Model\SyncProgress;

/**
 * Helper class for retry operations with exponential backoff.
 *
 * Provides reusable retry logic with exponential backoff and jitter
 * for resilient API calls to Coveo services.
 */
class RetryHelper
{
    /**
     * Default maximum number of retry attempts.
     */
    public const DEFAULT_MAX_RETRIES = 5;

    /**
     * Default base delay in seconds.
     */
    public const DEFAULT_BASE_DELAY = 2;

    /**
     * Maximum delay cap in seconds (2 minutes).
     */
    public const MAX_DELAY_CAP = 120;

    /**
     * Maximum jitter percentage (0-25%).
     */
    public const MAX_JITTER_PERCENT = 25;

    /**
     * @var CoveoLogger
     */
    protected $coveoLogger;

    /**
     * Constructor.
     *
     * @param CoveoLogger $coveoLogger
     */
    public function __construct(CoveoLogger $coveoLogger)
    {
        $this->coveoLogger = $coveoLogger;
    }

    /**
     * Handle Coveo API burst limit with server-specified wait time.
     *
     * @param string $message The error message from Coveo API.
     * @param string $operationName Human-readable name for logging.
     * @param SyncProgress|null $syncProgress Optional progress tracker for throttle status.
     * @return int|null The wait time in seconds if found, null otherwise.
     */
    public function handleBurstLimit(
        string $message,
        string $operationName,
        ?SyncProgress $syncProgress = null
    ): ?int {
        // Extract wait time from message (e.g., "retry after waiting 106 seconds")
        if (preg_match('/waiting (\d+) seconds/', $message, $matches)) {
            $waitTime = (int)$matches[1];
            
            $this->coveoLogger->warning(
                "{$operationName}: Stream API burst limit reached. Waiting {$waitTime} seconds as instructed..."
            );
            
            if ($syncProgress !== null) {
                $syncProgress->setThrottle(true, $waitTime);
            }
            
            sleep($waitTime);
            
            if ($syncProgress !== null) {
                $syncProgress->setThrottle(false, 0);
            }
            
            return $waitTime;
        }

        return null;
    }

    /**
     * Calculate delay with exponential backoff and jitter.
     *
     * Uses the formula: min(2^retryCount * baseDelay, maxCap) + random jitter
     * Jitter helps prevent thundering herd problem when multiple clients retry.
     *
     * @param int $retryCount Current retry attempt number (1-based).
     * @param int $baseDelay Base delay in seconds.
     * @return int Calculated delay in seconds.
     */
    public function calculateDelay(int $retryCount, int $baseDelay = self::DEFAULT_BASE_DELAY): int
    {
        // Exponential backoff: 2^retryCount * baseDelay with max cap
        $delay = min(pow(2, $retryCount) * $baseDelay, self::MAX_DELAY_CAP);
        
        // Add jitter (random 0-25% variation) to prevent thundering herd
        $jitter = $delay * (rand(0, self::MAX_JITTER_PERCENT) / 100);
        
        return (int)($delay + $jitter);
    }
}
