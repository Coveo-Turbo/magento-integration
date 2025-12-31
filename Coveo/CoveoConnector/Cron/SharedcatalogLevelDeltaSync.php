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
use Coveo\CoveoConnector\Model\ProductSync;
use Coveo\CoveoConnector\Model\SyncProgress;
use Coveo\CoveoConnector\Logger\Logger as CoveoLogger;

/**
 * Class SharedcatalogLevelDeltaSync
 * @package Coveo\CoveoConnector\Cron
 */
class SharedcatalogLevelDeltaSync
{
    /**
     * @var EmailHelper
     */
    protected $emailHelper;

    /**
     * @var ProductSync
     */
    protected $productSync;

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
     * @param ProductSync $productSync
     * @param CoveoLogger $coveoLogger
     * @param SyncProgress $syncProgress
     */
    public function __construct(
        EmailHelper $emailHelper,
        ProductSync $productSync,
        CoveoLogger $coveoLogger,
        SyncProgress $syncProgress
    )
    {
        $this->emailHelper = $emailHelper;
        $this->productSync = $productSync;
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
                $this->coveoLogger->info('Skipping SharedcatalogLevelDeltaSync: Full sync is currently running');
                return true;
            }
            
            // Lock acquisition is handled internally by getSharedcatalogLevelDeltaSync() for defense in depth
            $this->productSync->getSharedcatalogLevelDeltaSync();
            return true;
        } catch (\Exception $e) {
            $this->coveoLogger->error($e->getMessage());
            $this->emailHelper->sendEmail($e->getMessage(), Constants::ERROR, null);
        }
    }
}
