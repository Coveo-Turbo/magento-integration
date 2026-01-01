<?php
/**
 * Cron script for Coveo Connector data sync
 *
 * @category: Magento
 * @package: Coveo/CoveoConnector
 * @copyright: Copyright © 2022 Magento, Inc. All rights reserved.
 * See COPYING.txt for license details.
 * @author: Perficient and Coveo
 * @keywords: Module Coveo_CoveoConnector
 */

namespace Coveo\CoveoConnector\Cron;

use Coveo\CoveoConnector\Model\Sync\StoreLevelProductSync;
use Coveo\CoveoConnector\Model\SyncProgress;
use Coveo\CoveoConnector\Logger\Logger as CoveoLogger;

/**
 * Class ProductDisableSync
 * @package Coveo\CoveoConnector\Cron
 */
class ProductDisableSync
{
    /**
     * @var StoreLevelProductSync
     */
    protected $storeLevelSync;

    /**
     * @var CoveoLogger
     */
    protected $coveoLogger;

    /**
     * @var SyncProgress
     */
    protected $syncProgress;

    /**
     * @param StoreLevelProductSync $storeLevelSync
     * @param CoveoLogger $coveoLogger
     * @param SyncProgress $syncProgress
     */
    public function __construct(
        StoreLevelProductSync $storeLevelSync,
        CoveoLogger $coveoLogger,
        SyncProgress $syncProgress
    ) {
        $this->storeLevelSync = $storeLevelSync;
        $this->coveoLogger = $coveoLogger;
        $this->syncProgress = $syncProgress;
    }

    /**
     * Data sync cron
     */
    public function execute()
    {
        try {
            // Check if a full sync is currently running - skip delete sync to avoid conflicts
            if ($this->syncProgress->isFullSyncRunning()) {
                $this->coveoLogger->info('Skipping ProductDisableSync: Full sync is currently running');
                return true;
            }
            
            // Acquire lock to prevent concurrent delta syncs
            // (runDeltaSync() does not handle locking internally)
            if (!$this->syncProgress->acquireDeltaSyncLock()) {
                $this->coveoLogger->info('Skipping ProductDisableSync: Another sync is currently running');
                return true;
            }
            
            try {
                $this->storeLevelSync->runDeltaSync('D');
                return true;
            } finally {
                try {
                    $this->syncProgress->releaseDeltaSyncLock();
                } catch (\Exception $lockException) {
                    $this->coveoLogger->error('Failed to release delta sync lock: ' . $lockException->getMessage());
                }
            }
        } catch (\Exception $e) {
            $this->coveoLogger->error($e->getMessage());
            return false;
        }
    }
}
