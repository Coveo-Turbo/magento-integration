<?php
/**
 * Sync Progress Tracker
 *
 * @category: Magento
 * @package: Coveo/CoveoConnector
 * @copyright: Copyright © 2022 Magento, Inc. All rights reserved.
 * @author: Perficient and Coveo
 */

namespace Coveo\CoveoConnector\Model;

use Magento\Framework\App\CacheInterface;
use Magento\Framework\Serialize\Serializer\Json;
use Magento\Framework\Lock\LockManagerInterface;

class SyncProgress
{
    const CACHE_KEY = 'coveo_sync_progress';
    const CACHE_KEY_STOP_FLAG = 'coveo_sync_stop_requested';
    const CACHE_LIFETIME = 7200; // 2 hours
    const STOP_FLAG_LIFETIME = 300; // 5 minutes - auto-expires to prevent stale flags
    
    // Single lock for all sync operations - simpler, no race conditions
    const LOCK_NAME = 'COVEO_SYNC_LOCK';
    
    /**
     * Lock timeout for delta/changelog sync (non-blocking)
     * Value 0 means the lock attempt returns immediately:
     * - Returns true if lock acquired successfully
     * - Returns false if lock is held by another process (no waiting)
     */
    const LOCK_TIMEOUT = 0;
    
    /**
     * Lock timeout for full sync in seconds
     * 
     * Full sync will wait up to this duration for a running delta/changelog sync to finish.
     * This allows full syncs to gracefully wait for short-running delta operations.
     * 
     * Behavior when timeout expires:
     * - Magento's default LockManagerInterface (MySQL-based via GET_LOCK) returns false
     * - The lock() method does NOT throw an exception on timeout
     * - Caller should check return value and handle accordingly
     * 
     * Note: The actual timeout behavior depends on the LockManagerInterface implementation.
     * Magento's default MySQL-based implementation (using GET_LOCK with timeout) supports
     * this timeout parameter. Custom implementations should verify timeout support.
     * 
     * @see \Magento\Framework\Lock\Backend\Database for default implementation
     */
    const LOCK_TIMEOUT_FULL_SYNC = 300; // 5 minutes
    
    // Sync types
    const SYNC_TYPE_FULL = 'full';
    const SYNC_TYPE_DELTA = 'delta';
    const SYNC_TYPE_CHANGELOG = 'changelog';
    
    // Stale timeout in seconds (if no update for this long, consider sync dead)
    const STALE_TIMEOUT = 1800; // 30 minutes
    
    /**
     * @var CacheInterface
     */
    protected $cache;
    
    /**
     * @var Json
     */
    protected $json;
    
    /**
     * @var LockManagerInterface
     */
    protected $lockManager;
    
    /**
     * @param CacheInterface $cache
     * @param Json $json
     * @param LockManagerInterface $lockManager
     */
    public function __construct(
        CacheInterface $cache,
        Json $json,
        LockManagerInterface $lockManager
    ) {
        $this->cache = $cache;
        $this->json = $json;
        $this->lockManager = $lockManager;
    }
    
    /**
     * Acquire lock for full sync
     * Waits up to 5 minutes for any running sync to finish
     * 
     * @return bool True if lock acquired, false on timeout
     */
    public function acquireFullSyncLock(): bool
    {
        return $this->lockManager->lock(self::LOCK_NAME, self::LOCK_TIMEOUT_FULL_SYNC);
    }
    
    /**
     * Release full sync lock
     * 
     * @return bool
     */
    public function releaseFullSyncLock(): bool
    {
        return $this->lockManager->unlock(self::LOCK_NAME);
    }
    
    /**
     * Acquire lock for delta/changelog sync (non-blocking)
     * 
     * @return bool True if lock acquired, false if another sync is running
     */
    public function acquireDeltaSyncLock(): bool
    {
        return $this->lockManager->lock(self::LOCK_NAME, self::LOCK_TIMEOUT);
    }
    
    /**
     * Release delta/changelog sync lock
     * 
     * @return bool
     */
    public function releaseDeltaSyncLock(): bool
    {
        return $this->lockManager->unlock(self::LOCK_NAME);
    }
    
    /**
     * Check if sync lock is held (non-blocking)
     * 
     * @return bool
     */
    public function isSyncLocked(): bool
    {
        return $this->lockManager->isLocked(self::LOCK_NAME);
    }
    
    /**
     * @deprecated Use isSyncLocked() instead
     */
    public function isFullSyncLocked(): bool
    {
        return $this->isSyncLocked();
    }
    
    /**
     * @deprecated Use isSyncLocked() instead
     */
    public function isAnySyncLocked(): bool
    {
        return $this->isSyncLocked();
    }
    
    /**
     * Get current sync progress
     *
     * @return array|null
     */
    public function getProgress()
    {
        $data = $this->cache->load(self::CACHE_KEY);
        return $data ? $this->json->unserialize($data) : null;
    }
    
    /**
     * Update sync progress
     *
     * @param array $data
     * @return void
     */
    public function updateProgress($data)
    {
        $this->cache->save(
            $this->json->serialize($data),
            self::CACHE_KEY,
            [\Magento\Framework\App\Cache\Type\Config::CACHE_TAG],
            self::CACHE_LIFETIME
        );
    }
    
    /**
     * Clear sync progress
     *
     * @return void
     */
    public function clearProgress()
    {
        $this->cache->remove(self::CACHE_KEY);
    }
    
    /**
     * Start sync tracking
     *
     * @param int $totalBatches
     * @param int $totalProducts
     * @param string|null $storeCode
     * @param string|null $storeName
     * @param string $syncType Type of sync: full, delta, or changelog
     * @return void
     */
    public function startSync($totalBatches, $totalProducts, $storeCode = null, $storeName = null, $syncType = self::SYNC_TYPE_FULL)
    {
        $this->updateProgress([
            'status' => 'running',
            'sync_type' => $syncType,
            'started_at' => time(),
            'total_batches' => $totalBatches,
            'total_products' => $totalProducts,
            'batch_size' => $totalBatches > 0 ? (int)ceil($totalProducts / $totalBatches) : 0,
            'completed_batches' => 0,
            'failed_batches' => 0,
            'failed_products' => 0,
            'skipped_batches' => 0,
            'current_batch' => 0,
            'retries' => 0,
            'last_update' => time(),
            'error' => null,
            'throttled' => false,
            'throttle_wait_seconds' => 0,
            'store_code' => $storeCode,
            'store_name' => $storeName
        ]);
    }
    
    /**
     * Check if a sync is currently running (uses atomic lock + cache fallback)
     * 
     * This is a read-only check with no side effects. Use detectAndHandleStaleSync()
     * separately if you need to detect and report stale sync processes.
     *
     * @return bool
     */
    public function isSyncRunning()
    {
        if ($this->isSyncLocked()) {
            return true;
        }
        
        $progress = $this->getProgress();
        if (!$progress || !in_array($progress['status'] ?? '', ['running', 'stopping'])) {
            return false;
        }
        
        // Check if sync is stale (process may have died) - no side effects, just return false
        if ((time() - ($progress['last_update'] ?? 0)) > self::STALE_TIMEOUT) {
            return false;
        }
        
        return true;
    }
    
    /**
     * Detect and handle stale sync processes
     * 
     * Checks if a sync process appears to have died (no updates within STALE_TIMEOUT)
     * and sets an error state if so. This method has side effects and should be called
     * explicitly when stale sync detection and error reporting is needed.
     *
     * @return bool True if a stale sync was detected and handled
     */
    public function detectAndHandleStaleSync()
    {
        // Don't check if lock is held - process is still running
        if ($this->isSyncLocked()) {
            return false;
        }
        
        $progress = $this->getProgress();
        if (!$progress || !in_array($progress['status'] ?? '', ['running', 'stopping'])) {
            return false;
        }
        
        // Check if sync is stale (process may have died)
        if ((time() - ($progress['last_update'] ?? 0)) > self::STALE_TIMEOUT) {
            $this->setError('Sync process appears to have died (no updates for ' . self::STALE_TIMEOUT . ' seconds)');
            return true;
        }
        
        return false;
    }
    
    /**
     * Get the type of currently running sync
     *
     * @return string|null
     */
    public function getRunningSyncType()
    {
        $progress = $this->getProgress();
        
        if (!$progress) {
            return $this->isSyncLocked() ? self::SYNC_TYPE_FULL : null;
        }
        
        if (!in_array($progress['status'] ?? '', ['running', 'stopping'])) {
            return null;
        }
        
        return $progress['sync_type'] ?? self::SYNC_TYPE_FULL;
    }
    
    /**
     * Check if a full sync is currently running (uses atomic lock + cache for type)
     * 
     * First verifies the lock is actually held, then uses cache to determine sync type.
     * This prevents false positives where stale cache might block delta syncs
     * after a full sync has completed but cache hasn't been cleared yet.
     *
     * @return bool
     */
    public function isFullSyncRunning()
    {
        // First check if any sync lock is actually held
        if (!$this->isSyncLocked()) {
            return false;
        }
        
        // Lock is held - check cache to determine if it's a full sync
        $progress = $this->getProgress();
        
        if ($progress && in_array($progress['status'] ?? '', ['running', 'stopping'])) {
            if ((time() - ($progress['last_update'] ?? 0)) <= self::STALE_TIMEOUT) {
                return ($progress['sync_type'] ?? self::SYNC_TYPE_FULL) === self::SYNC_TYPE_FULL;
            }
        }
        
        // Lock is held but no valid cache - assume full sync for safety
        return true;
    }
    
    /**
     * Update batch progress
     *
     * @param int $currentBatch
     * @param bool $success
     * @param int $retries
     * @param int $failedProductsInBatch Number of products that failed within this batch
     * @return void
     */
    public function updateBatch($currentBatch, $success = true, $retries = 0, $failedProductsInBatch = 0)
    {
        $progress = $this->getProgress();
        if ($progress) {
            $progress['current_batch'] = $currentBatch;
            $progress['last_update'] = time();
            
            if ($success) {
                $progress['completed_batches'] = ($progress['completed_batches'] ?? 0) + 1;
                // Track partial failures (products that failed within successful batches)
                if ($failedProductsInBatch > 0) {
                    $progress['failed_products'] = ($progress['failed_products'] ?? 0) + $failedProductsInBatch;
                }
            } else {
                $progress['failed_batches'] = ($progress['failed_batches'] ?? 0) + 1;
                // For completely failed batches, count all products as failed
                if ($failedProductsInBatch > 0) {
                    $progress['failed_products'] = ($progress['failed_products'] ?? 0) + $failedProductsInBatch;
                } else {
                    // Fallback: calculate products in this failed batch
                    $batchSize = $progress['batch_size'] ?? 100;
                    $totalProducts = $progress['total_products'] ?? 0;
                    $productsInBatch = min($batchSize, $totalProducts - (($currentBatch - 1) * $batchSize));
                    $progress['failed_products'] = ($progress['failed_products'] ?? 0) + $productsInBatch;
                }
            }
            
            if ($retries > 0) {
                $progress['retries'] = ($progress['retries'] ?? 0) + $retries;
            }
            
            $this->updateProgress($progress);
        }
    }
    
    /**
     * Complete sync
     *
     * @param bool $success
     * @param string|null $error
     * @return void
     */
    public function completeSync($success = true, $error = null)
    {
        $progress = $this->getProgress();
        if ($progress) {
            $progress['status'] = $success ? 'completed' : 'failed';
            $progress['completed_at'] = time();
            $progress['last_update'] = time();
            if ($error) {
                $progress['error'] = $error;
            }
            // If sync completed successfully, check if any batches were missed
            if ($success && isset($progress['total_batches'])) {
                $reportedBatches = ($progress['completed_batches'] ?? 0) + ($progress['failed_batches'] ?? 0);
                $expectedBatches = $progress['total_batches'];
                
                if ($reportedBatches < $expectedBatches) {
                    // Some batches didn't report progress - mark as skipped
                    $progress['skipped_batches'] = $expectedBatches - $reportedBatches;
                    // Add them to completed count so progress shows 100%
                    $progress['completed_batches'] = $expectedBatches - ($progress['failed_batches'] ?? 0);
                }
            }
            $this->updateProgress($progress);
        }
    }
    
    /**
     * Set sync error
     *
     * @param string $error
     * @return void
     */
    public function setError($error)
    {
        $progress = $this->getProgress();
        if ($progress) {
            $progress['error'] = $error;
            $progress['status'] = 'failed';
            $progress['last_update'] = time();
            $this->updateProgress($progress);
        }
    }
    
    /**
     * Set throttle status
     *
     * @param bool $throttled
     * @param int $waitSeconds
     * @return void
     */
    public function setThrottle($throttled, $waitSeconds = 0)
    {
        $progress = $this->getProgress();
        if ($progress) {
            $progress['throttled'] = $throttled;
            $progress['throttle_wait_seconds'] = $waitSeconds;
            $progress['last_update'] = time();
            $this->updateProgress($progress);
        }
    }
    
    /**
     * Stop sync gracefully
     *
     * @return void
     */
    public function stopSync()
    {
        $progress = $this->getProgress();
        if ($progress) {
            $progress['status'] = 'stopped';
            $progress['stopped_at'] = time();
            $progress['last_update'] = time();
            $this->updateProgress($progress);
        }
    }
    
    /**
     * Check if sync should stop
     * Checks both the full sync progress status and the global stop flag
     *
     * @return bool
     */
    public function shouldStop()
    {
        // Check global stop flag (works for all sync types)
        if ($this->isStopRequested()) {
            return true;
        }
        
        // Check full sync progress status (legacy behavior)
        $progress = $this->getProgress();
        return $progress && in_array($progress['status'], ['stopped', 'stopping']);
    }
    
    /**
     * Check if stop has been requested via the global flag
     *
     * @return bool
     */
    public function isStopRequested(): bool
    {
        $flag = $this->cache->load(self::CACHE_KEY_STOP_FLAG);
        return $flag === '1';
    }
    
    /**
     * Request sync to stop (works for all sync types: full, delta, changelog)
     *
     * @return void
     */
    public function requestStop()
    {
        // Set global stop flag that all sync types check
        $this->cache->save(
            '1',
            self::CACHE_KEY_STOP_FLAG,
            [\Magento\Framework\App\Cache\Type\Config::CACHE_TAG],
            self::STOP_FLAG_LIFETIME
        );
        
        // Also update full sync progress status if running (legacy behavior)
        $progress = $this->getProgress();
        if ($progress && $progress['status'] === 'running') {
            $progress['status'] = 'stopping';
            $progress['last_update'] = time();
            $this->updateProgress($progress);
        }
    }
    
    /**
     * Clear the stop request flag
     * Should be called when starting a new sync
     *
     * @return void
     */
    public function clearStopRequest()
    {
        $this->cache->remove(self::CACHE_KEY_STOP_FLAG);
    }
}
