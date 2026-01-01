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

use Coveo\CoveoConnector\Helper\Email\EmailHelper;
use Coveo\CoveoConnector\Api\Constants;
use Coveo\CoveoConnector\Model\Sync\ProductSync;
use Coveo\CoveoConnector\Model\SyncProgress;
use Coveo\CoveoConnector\Logger\Logger as CoveoLogger;

/**
 * Class DeltaSync
 * @package Coveo\CoveoConnector\Cron
 */
class DeltaSync
{
    /**
     * @var EmailHelper
     */
    protected $emailHelper;

    /**
     * @var ProductSync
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
     * @param EmailHelper $emailHelper
     * @param ProductSync $storeLevelSync
     * @param CoveoLogger $coveoLogger
     * @param SyncProgress $syncProgress
     */
    public function __construct(
        EmailHelper $emailHelper,
        ProductSync $storeLevelSync,
        CoveoLogger $coveoLogger,
        SyncProgress $syncProgress
    ) {
        $this->emailHelper = $emailHelper;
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
            // Check if a full sync is currently running - skip delta sync to avoid conflicts
            if ($this->syncProgress->isFullSyncRunning()) {
                $this->coveoLogger->info('Skipping delta sync: Full sync is currently running');
                return true;
            }
            
            // Lock acquisition is handled internally by runDeltaSync() for defense in depth
            $this->storeLevelSync->runDeltaSync();
            return true;
        } catch (\Exception $e) {
            $this->coveoLogger->error($e->getMessage());
            $this->emailHelper->sendEmail($e->getMessage(), Constants::ERROR, null);
        }
    }
}
