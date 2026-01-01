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
use Coveo\CoveoConnector\Model\Sync\StoreLevelProductSync;
use Coveo\CoveoConnector\Model\SyncProgress;
use Coveo\CoveoConnector\Logger\Logger as CoveoLogger;

/**
 * Class StoreLevelFullSync
 * @package Coveo\CoveoConnector\Cron
 */
class StoreLevelFullSync
{
    /**
     * @var EmailHelper
     */
    protected $emailHelper;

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
     * @param EmailHelper $emailHelper
     * @param StoreLevelProductSync $storeLevelSync
     * @param CoveoLogger $coveoLogger
     * @param SyncProgress $syncProgress
     */
    public function __construct(
        EmailHelper $emailHelper,
        StoreLevelProductSync $storeLevelSync,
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
            // Check if another sync is currently running - skip to avoid conflicts
            if ($this->syncProgress->isSyncRunning()) {
                $progress = $this->syncProgress->getProgress();
                $syncType = $progress['sync_type'] ?? 'unknown';
                $this->coveoLogger->info('Skipping StoreLevelFullSync: Another sync is currently running (type: ' . $syncType . ')');
                return true;
            }
            
            $this->storeLevelSync->runStoreLevelFullSync();
            return true;
        } catch (\Exception $e) {
            $this->coveoLogger->error($e->getMessage());
            $this->emailHelper->sendEmail($e->getMessage(), Constants::ERROR, null);
        }
    }
}
