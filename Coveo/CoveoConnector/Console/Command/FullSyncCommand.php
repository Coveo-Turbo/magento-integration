<?php
/**
 * Coveo Connector Full Sync CLI Command
 *
 * @category: Magento
 * @package: Coveo/CoveoConnector
 * @copyright: Copyright © 2022 Magento, Inc. All rights reserved.
 * @license: Magento Enterprise Edition (MEE) license
 * @keywords: Module Coveo_CoveoConnector
 */

namespace Coveo\CoveoConnector\Console\Command;

use Symfony\Component\Console\Command\Command;
use Symfony\Component\Console\Input\InputInterface;
use Symfony\Component\Console\Output\OutputInterface;
use Symfony\Component\Console\Input\InputOption;
use Coveo\CoveoConnector\Model\ProductSync;
use Coveo\CoveoConnector\Model\SyncProgress;
use Coveo\CoveoConnector\Logger\Logger as CoveoLogger;
use Coveo\CoveoConnector\Helper\Data;
use Magento\Framework\App\Area;
use Magento\Framework\App\State;

/**
 * Class FullSyncCommand
 * CLI command to trigger full product sync to Coveo
 */
class FullSyncCommand extends Command
{
    const COMMAND_NAME = 'coveo:sync:full';
    const OPTION_STORE = 'store';

    /**
     * @var ProductSync
     */
    protected $productSync;

    /**
     * @var CoveoLogger
     */
    protected $coveoLogger;

    /**
     * @var Data
     */
    protected $dataHelper;

    /**
     * @var State
     */
    protected $state;

    /**
     * @var SyncProgress
     */
    protected $syncProgress;

    /**
     * @param ProductSync $productSync
     * @param CoveoLogger $coveoLogger
     * @param Data $dataHelper
     * @param State $state
     * @param SyncProgress $syncProgress
     * @param string|null $name
     */
    public function __construct(
        ProductSync $productSync,
        CoveoLogger $coveoLogger,
        Data $dataHelper,
        State $state,
        SyncProgress $syncProgress,
        $name = null
    ) {
        $this->productSync = $productSync;
        $this->coveoLogger = $coveoLogger;
        $this->dataHelper = $dataHelper;
        $this->state = $state;
        $this->syncProgress = $syncProgress;
        parent::__construct($name);
    }

    /**
     * Configure command
     */
    protected function configure()
    {
        $this->setName(self::COMMAND_NAME)
            ->setDescription('Run full product sync to Coveo (with batching for large catalogs)')
            ->addOption(
                self::OPTION_STORE,
                's',
                InputOption::VALUE_OPTIONAL,
                'Store ID to sync (if not specified, syncs all stores)'
            );

        parent::configure();
    }

    /**
     * Execute command
     *
     * @param InputInterface $input
     * @param OutputInterface $output
     * @return int
     */
    protected function execute(InputInterface $input, OutputInterface $output)
    {
        $startTime = microtime(true);
        $storeId = $input->getOption(self::OPTION_STORE);

        // Set area code before any operations
        try {
            $this->state->setAreaCode(Area::AREA_ADMINHTML);
        } catch (\Exception $e) {
            // Area code already set, continue
        }

        try {
            $output->writeln('<info>========================================</info>');
            $output->writeln('<info>Coveo Full Product Sync</info>');
            $output->writeln('<info>========================================</info>');
            $output->writeln('');

            // Check if module is enabled
            if (!$this->dataHelper->isActive()) {
                $output->writeln('<error>Coveo Connector module is not enabled!</error>');
                $output->writeln('<comment>Enable it at: Stores > Configuration > Coveo > Coveo Connector > General Configuration</comment>');
                return Command::FAILURE;
            }

            // Check if data index is enabled
            if (!$this->dataHelper->getDataIndex($storeId)) {
                $output->writeln('<error>Product data index is not enabled!</error>');
                $output->writeln('<comment>Enable it at: Stores > Configuration > Coveo > Coveo Connector > Data Index</comment>');
                return Command::FAILURE;
            }

            // Check if another sync is currently running
            if ($this->syncProgress->isSyncRunning()) {
                $progress = $this->syncProgress->getProgress();
                $syncType = $progress['sync_type'] ?? 'unknown';
                $startedAt = isset($progress['started_at']) ? date('Y-m-d H:i:s', $progress['started_at']) : 'unknown';
                $output->writeln('<error>Another sync is currently running!</error>');
                $output->writeln("<comment>Sync type: {$syncType}, started at: {$startedAt}</comment>");
                $output->writeln('<comment>Full sync cannot start while another sync is in progress.</comment>');
                $output->writeln('<comment>Use "bin/magento coveo:sync:stop" to stop the running sync if needed.</comment>');
                $this->coveoLogger->warning('CLI full sync blocked: Another sync is currently running (type: ' . $syncType . ')');
                return Command::FAILURE;
            }

            $output->writeln('<comment>Starting full sync with batching enabled...</comment>');
            $output->writeln('<comment>Monitor detailed progress in: var/log/CoveoConnectorLog.log</comment>');
            $output->writeln('<comment>View progress in admin: Coveo > Sync Monitor</comment>');
            $output->writeln('');

            // Log command execution
            $this->coveoLogger->info('CLI full sync command started' . ($storeId ? " for store ID: {$storeId}" : ' for all stores'));

            // Run the sync with batching (pass null to enable progress tracking)
            $result = $this->productSync->getFullSync(null);

            $executionTime = round(microtime(true) - $startTime, 2);

            if ($result) {
                $output->writeln('');
                $output->writeln('<info>✓ Full sync completed successfully!</info>');
                $output->writeln("<comment>Execution time: {$executionTime} seconds</comment>");
                $output->writeln('<comment>Check var/log/CoveoConnectorLog.log for detailed results</comment>');
                
                $this->coveoLogger->info("CLI full sync command completed successfully in {$executionTime} seconds");
                
                return Command::SUCCESS;
            } else {
                $output->writeln('');
                $output->writeln('<error>✗ Sync completed with errors</error>');
                $output->writeln('<comment>Check var/log/CoveoConnectorLog.log for details</comment>');
                
                return Command::FAILURE;
            }

        } catch (\Exception $e) {
            $output->writeln('');
            $output->writeln('<error>✗ Error during sync: ' . $e->getMessage() . '</error>');
            $output->writeln('<comment>Check var/log/CoveoConnectorLog.log for full error details</comment>');
            
            $this->coveoLogger->error('CLI full sync command error: ' . $e->getMessage());
            $this->coveoLogger->error('Stack trace: ' . $e->getTraceAsString());
            
            return Command::FAILURE;
        }
    }
}
