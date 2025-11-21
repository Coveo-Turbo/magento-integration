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

class SyncProgress
{
    const CACHE_KEY = 'coveo_sync_progress';
    const CACHE_LIFETIME = 7200; // 2 hours
    
    /**
     * @var CacheInterface
     */
    protected $cache;
    
    /**
     * @var Json
     */
    protected $json;
    
    /**
     * @param CacheInterface $cache
     * @param Json $json
     */
    public function __construct(
        CacheInterface $cache,
        Json $json
    ) {
        $this->cache = $cache;
        $this->json = $json;
    }
    
    /**
     * Get current sync progress
     *
     * @return array|null
     */
    public function getProgress()
    {
        $data = $this->cache->load(self::CACHE_KEY);
        
        if ($data) {
            return $this->json->unserialize($data);
        }
        
        return null;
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
     * @return void
     */
    public function startSync($totalBatches, $totalProducts, $storeCode = null, $storeName = null)
    {
        $this->updateProgress([
            'status' => 'running',
            'started_at' => time(),
            'total_batches' => $totalBatches,
            'total_products' => $totalProducts,
            'completed_batches' => 0,
            'failed_batches' => 0,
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
     * Update batch progress
     *
     * @param int $currentBatch
     * @param bool $success
     * @param int $retries
     * @return void
     */
    public function updateBatch($currentBatch, $success = true, $retries = 0)
    {
        $progress = $this->getProgress();
        if ($progress) {
            $progress['current_batch'] = $currentBatch;
            $progress['last_update'] = time();
            
            if ($success) {
                $progress['completed_batches'] = ($progress['completed_batches'] ?? 0) + 1;
            } else {
                $progress['failed_batches'] = ($progress['failed_batches'] ?? 0) + 1;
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
        return $progress && ($progress['status'] === 'stopped' || $progress['status'] === 'stopping');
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
