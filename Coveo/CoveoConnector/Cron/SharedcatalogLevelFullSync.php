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

use Coveo\CoveoConnector\Helper\Data;
use Coveo\CoveoConnector\Model\ProductSync;
use Coveo\CoveoConnector\Model\SyncProgress;
use Coveo\CoveoConnector\Logger\Logger as CoveoLogger;

/**
 * Class SharedcatalogLevelFullSync
 * @package Coveo\CoveoConnector\Cron
 */
class SharedcatalogLevelFullSync
{
    /**
     * @var Data
     */
    protected $dataHelper;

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
     * @param Data $dataHelper
     * @param ProductSync $productSync
     * @param CoveoLogger $coveoLogger
     * @param SyncProgress $syncProgress
     */
    public function __construct(
        Data $dataHelper,
        ProductSync $productSync,
        CoveoLogger $coveoLogger,
        SyncProgress $syncProgress
    )
    {
        $this->dataHelper = $dataHelper;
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
            // Check if another sync is currently running - skip to avoid conflicts
            if ($this->syncProgress->isSyncRunning()) {
                $progress = $this->syncProgress->getProgress();
                $syncType = $progress['sync_type'] ?? 'unknown';
                $this->coveoLogger->info('Skipping SharedcatalogLevelFullSync: Another sync is currently running (type: ' . $syncType . ')');
                return true;
            }
            
            $this->productSync->getSharedCatalogLevelFullSync();
            return true;
        } catch (\Exception $e) {
            $this->coveoLogger->error($e->getMessage());
            $this->dataHelper->getSendEmail($e->getMessage(),Data::ERROR, null);
        }
    }
}
