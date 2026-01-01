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
use Coveo\CoveoConnector\Model\Sync\SharedCatalogProductSync;
use Coveo\CoveoConnector\Model\SyncProgress;
use Coveo\CoveoConnector\Logger\Logger as CoveoLogger;

/**
 * Class SharedcatalogLevelFullSync
 * @package Coveo\CoveoConnector\Cron
 */
class SharedcatalogLevelFullSync
{
    /**
     * @var EmailHelper
     */
    protected $emailHelper;

    /**
     * @var SharedCatalogProductSync
     */
    protected $sharedCatalogSync;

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
     * @param SharedCatalogProductSync $sharedCatalogSync
     * @param CoveoLogger $coveoLogger
     * @param SyncProgress $syncProgress
     */
    public function __construct(
        EmailHelper $emailHelper,
        SharedCatalogProductSync $sharedCatalogSync,
        CoveoLogger $coveoLogger,
        SyncProgress $syncProgress
    ) {
        $this->emailHelper = $emailHelper;
        $this->sharedCatalogSync = $sharedCatalogSync;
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
                $this->coveoLogger->info('Skipping SharedcatalogLevelFullSync: Another sync is currently running (type: ' . $syncType . ')');
                return true;
            }
            
            $this->sharedCatalogSync->runSharedCatalogFullSync();
            return true;
        } catch (\Exception $e) {
            $this->coveoLogger->error($e->getMessage());
            $this->emailHelper->sendEmail($e->getMessage(), Constants::ERROR, null);
        }
    }
}
