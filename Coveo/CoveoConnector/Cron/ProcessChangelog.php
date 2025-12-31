<?php
/**
 * Cron job to process MView changelog for Coveo sync
 * 
 * This cron processes the coveo_products_cl changelog table and queues
 * changed products for delta sync. It captures all product changes including:
 * - RapidFlow imports
 * - Direct database modifications
 * - API updates
 * - Admin UI changes (backup for observer failures)
 *
 * @category: Magento
 * @package: Coveo/CoveoConnector
 * @copyright: Copyright © 2022 Magento, Inc. All rights reserved.
 * See COPYING.txt for license details.
 * @author: Perficient and Coveo
 * @keywords: Module Coveo_CoveoConnector
 */

namespace Coveo\CoveoConnector\Cron;

use Magento\Framework\Indexer\IndexerRegistry;
use Coveo\CoveoConnector\Helper\Email\EmailHelper;
use Coveo\CoveoConnector\Api\Constants;
use Coveo\CoveoConnector\Helper\Config\ConfigHelper;
use Coveo\CoveoConnector\Model\ProductSync;
use Coveo\CoveoConnector\Model\SyncProgress;
use Coveo\CoveoConnector\Logger\Logger as CoveoLogger;

/**
 * Class ProcessChangelog
 * @package Coveo\CoveoConnector\Cron
 */
class ProcessChangelog
{
    /**
     * @var IndexerRegistry
     */
    protected $indexerRegistry;

    /**
     * @var EmailHelper
     */
    protected $emailHelper;

    /**
     * @var ConfigHelper
     */
    protected $configHelper;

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
     * @param IndexerRegistry $indexerRegistry
     * @param EmailHelper $emailHelper
     * @param ConfigHelper $configHelper
     * @param ProductSync $productSync
     * @param CoveoLogger $coveoLogger
     * @param SyncProgress $syncProgress
     */
    public function __construct(
        IndexerRegistry $indexerRegistry,
        EmailHelper $emailHelper,
        ConfigHelper $configHelper,
        ProductSync $productSync,
        CoveoLogger $coveoLogger,
        SyncProgress $syncProgress
    ) {
        $this->indexerRegistry = $indexerRegistry;
        $this->emailHelper = $emailHelper;
        $this->configHelper = $configHelper;
        $this->productSync = $productSync;
        $this->coveoLogger = $coveoLogger;
        $this->syncProgress = $syncProgress;
    }

    /**
     * Process MView changelog and queue products for delta sync
     * 
     * This runs on a schedule set via the Magento admin configuration
     * (crontab.xml references a config_path, allowing interval to be customized) and:
     * 1. Gets pending product IDs from coveo_products_cl changelog
     * 2. Queues them in coveo_record_sync table
     * 3. Updates the MView state version
     * 
     * The delta sync cron then picks up these queued products and sends to Coveo.
     *
     * @return bool
     */
    public function execute(): bool
    {
        try {
            $isEnabled = $this->configHelper->isActive();
            
            if (!$isEnabled) {
                return false;
            }
            
            // Check if a full sync is currently running - skip changelog processing to avoid conflicts
            if ($this->syncProgress->isFullSyncRunning()) {
                $this->coveoLogger->info('Skipping changelog processing: Full sync is currently running');
                return true;
            }
            
            // Acquire lock to prevent concurrent changelog processing
            if (!$this->syncProgress->acquireDeltaSyncLock()) {
                $this->coveoLogger->info('Skipping changelog processing: Another sync is currently running');
                return true;
            }
            
            // Clear any stale stop request from previous runs
            // Stop flag is only for interrupting running syncs, not preventing new ones
            $this->syncProgress->clearStopRequest();
            
            try {
                // Get the Coveo indexer
                $indexer = $this->indexerRegistry->get('coveo_products');
                
                // Only process if indexer is in "schedule" mode
                if (!$indexer->isScheduled()) {
                    // Indexer is in "Update on Save" mode - observers handle changes
                    return true;
                }
                
                $view = $indexer->getView();
                $state = $view->getState();
                $changelog = $view->getChangelog();
                
                // Get version information
                $currentVersion = $state->getVersionId();
                $latestVersion = $changelog->getVersion();
                
                if ($currentVersion >= $latestVersion) {
                    // No pending changes
                    return true;
                }
                
                // Get list of changed product IDs
                // Note: Duplicates are possible if a product was modified multiple times.
                // Deduplication is handled downstream in Product::execute() to avoid
                // redundant array_unique() calls on large arrays.
                $productIds = $changelog->getList($currentVersion, $latestVersion);
                
                if (empty($productIds)) {
                    // Update state even if no IDs (version still changed)
                    $state->setVersionId($latestVersion);
                    $state->save();
                    return true;
                }
                
                $this->coveoLogger->info(
                    "Cron ProcessChangelog: Processing " . count($productIds) . 
                    " product IDs from MView changelog (version {$currentVersion} to {$latestVersion})"
                );
                
                // Run the indexer's execute method to queue products
                $indexerAction = $indexer->getActionInstance();
                $indexerAction->execute($productIds);
                
                // Update the state version to mark these as processed
                $state->setVersionId($latestVersion);
                $state->save();
                
                $this->coveoLogger->info(
                    "Cron ProcessChangelog: Queued " . count($productIds) . 
                    " products for delta sync, updated state to version {$latestVersion}"
                );
                
                return true;
            } finally {
                try {
                    $this->syncProgress->releaseDeltaSyncLock();
                } catch (\Exception $lockException) {
                    $this->coveoLogger->error('Failed to release delta sync lock: ' . $lockException->getMessage());
                }
            }
            
        } catch (\Exception $e) {
            $this->coveoLogger->error("Cron ProcessChangelog error: " . $e->getMessage());
            $this->emailHelper->sendEmail($e->getMessage(), Constants::ERROR, null);
            return false;
        }
    }
}
