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
    const CACHE_LIFETIME = 7200; // 2 hours
    
    // Lock names for atomic locking
    const LOCK_NAME_FULL = 'COVEO_FULL_SYNC_LOCK';
    const LOCK_NAME_ANY = 'COVEO_SYNC_LOCK';
    
    // Lock timeout (0 = non-blocking check, -1 = wait forever)
    const LOCK_TIMEOUT = 0;
    const LOCK_TIMEOUT_FULL_SYNC = 300; // 5 minutes - full sync waits for delta to finish
    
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
     * Acquire lock for full sync (blocks all other syncs)
     * Waits up to 5 minutes for any running delta/changelog to finish
     * 
     * @return bool True if lock acquired, false if another full sync is running or timeout
     */
    public function acquireFullSyncLock(): bool
    {
        // First check if another FULL sync is already running (non-blocking check)
        // We don't want to wait for another full sync - that should fail immediately
        if ($this->lockManager->isLocked(self::LOCK_NAME_FULL)) {
            return false;
        }
        
        // Wait for any delta/changelog to finish (up to 5 minutes)
        // This allows full sync to proceed after delta completes
        if (!$this->lockManager->lock(self::LOCK_NAME_ANY, self::LOCK_TIMEOUT_FULL_SYNC)) {
            return false;
        }
        
        // Now try to acquire the full sync lock (should succeed since we checked above)
        if (!$this->lockManager->lock(self::LOCK_NAME_FULL, self::LOCK_TIMEOUT)) {
            // Release the first lock if we can't get the second
            $this->lockManager->unlock(self::LOCK_NAME_ANY);
            return false;
        }
        
        return true;
    }
    
    /**
     * Release full sync lock
     * 
     * @return bool
     */
    public function releaseFullSyncLock(): bool
    {
        $result1 = $this->lockManager->unlock(self::LOCK_NAME_FULL);
        $result2 = $this->lockManager->unlock(self::LOCK_NAME_ANY);
        return $result1 && $result2;
    }
    
    /**
     * Acquire lock for delta/changelog sync (blocks other delta/changelog, but not full sync check)
     * 
     * @return bool True if lock acquired, false if another sync is running
     */
    public function acquireDeltaSyncLock(): bool
    {
        return $this->lockManager->lock(self::LOCK_NAME_ANY, self::LOCK_TIMEOUT);
    }
    
    /**
     * Release delta/changelog sync lock
     * 
     * @return bool
     */
    public function releaseDeltaSyncLock(): bool
    {
        return $this->lockManager->unlock(self::LOCK_NAME_ANY);
    }
    
    /**
     * Check if full sync lock is held (non-blocking)
     * 
     * @return bool
     */
    public function isFullSyncLocked(): bool
    {
        return $this->lockManager->isLocked(self::LOCK_NAME_FULL);
    }
    
    /**
     * Check if any sync lock is held (non-blocking)
     * 
     * @return bool
     */
    public function isAnySyncLocked(): bool
    {
        return $this->lockManager->isLocked(self::LOCK_NAME_ANY);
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
     * @return bool
     */
    public function isSyncRunning()
    {
        if ($this->isAnySyncLocked()) {
            return true;
        }
        
        $progress = $this->getProgress();
        if (!$progress || !in_array($progress['status'] ?? '', ['running', 'stopping'])) {
            return false;
        }
        
        // Check if sync is stale (process may have died)
        if ((time() - ($progress['last_update'] ?? 0)) > self::STALE_TIMEOUT) {
            $this->setError('Sync process appears to have died (no updates for ' . self::STALE_TIMEOUT . ' seconds)');
            return false;
        }
        
        return true;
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
            return $this->isFullSyncLocked() ? self::SYNC_TYPE_FULL : null;
        }
        
        if (!in_array($progress['status'] ?? '', ['running', 'stopping'])) {
            return null;
        }
        
        return $progress['sync_type'] ?? self::SYNC_TYPE_FULL;
    }
    
    /**
     * Check if a full sync is currently running (uses atomic lock + cache fallback)
     *
     * @return bool
     */
    public function isFullSyncRunning()
    {
        if ($this->isFullSyncLocked()) {
            return true;
        }
        
        $progress = $this->getProgress();
        if (!$progress || !in_array($progress['status'] ?? '', ['running', 'stopping'])) {
            return false;
        }
        
        if ((time() - ($progress['last_update'] ?? 0)) > self::STALE_TIMEOUT) {
            return false;
        }
        
        return ($progress['sync_type'] ?? self::SYNC_TYPE_FULL) === self::SYNC_TYPE_FULL;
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
     *
     * @return bool
     */
    public function shouldStop()
    {
        $progress = $this->getProgress();
        return $progress && in_array($progress['status'], ['stopped', 'stopping']);
    }
    
    /**
     * Request sync to stop
     *
     * @return void
     */
    public function requestStop()
    {
        $progress = $this->getProgress();
        if ($progress && $progress['status'] === 'running') {
            $progress['status'] = 'stopping';
            $progress['last_update'] = time();
            $this->updateProgress($progress);
        }
    }
}
