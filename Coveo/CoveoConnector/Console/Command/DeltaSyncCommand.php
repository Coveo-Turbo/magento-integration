<?php
/**
 * Coveo Connector Delta Sync CLI Command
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
 * Class DeltaSyncCommand
 * CLI command to trigger delta product sync to Coveo
 */
class DeltaSyncCommand extends Command
{
    const COMMAND_NAME = 'coveo:sync:delta';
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
            ->setDescription('Run delta product sync to Coveo (syncs only pending changes)')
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
            $output->writeln('<info>Coveo Delta Product Sync</info>');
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
            if ($this->syncProgress->isFullSyncRunning()) {
                $output->writeln('<comment>Another sync is currently running.</comment>');
                $output->writeln('<comment>Delta sync skipped to avoid conflicts.</comment>');
                $this->coveoLogger->info('CLI delta sync skipped: Another sync is currently running');
                return Command::SUCCESS;
            }

            // Acquire lock to prevent concurrent delta syncs
            if (!$this->syncProgress->acquireDeltaSyncLock()) {
                $output->writeln('<comment>Another sync is currently running.</comment>');
                $output->writeln('<comment>Delta sync skipped to avoid conflicts.</comment>');
                $this->coveoLogger->info('CLI delta sync skipped: Another sync is currently running');
                return Command::SUCCESS;
            }
            
            // Check if stop was requested
            if ($this->syncProgress->shouldStop()) {
                $output->writeln('<comment>Stop was requested. Clearing stop flag and exiting.</comment>');
                $this->syncProgress->clearStopRequest();
                $this->syncProgress->releaseDeltaSyncLock();
                return Command::SUCCESS;
            }
            
            // Clear any stale stop request from previous runs
            $this->syncProgress->clearStopRequest();

            try {
                $output->writeln('<comment>Starting delta sync for pending product updates...</comment>');
                $output->writeln('<comment>Monitor detailed progress in: var/log/CoveoConnectorLog.log</comment>');
                $output->writeln('');

                // Log command execution
                $this->coveoLogger->info('CLI delta sync command started' . ($storeId ? " for store ID: {$storeId}" : ' for all stores'));

                // Run delta sync for updates (U)
                $output->writeln('<comment>Processing product updates...</comment>');
                $this->productSync->deltaSyncToCoveo('U');
                
                // Run delta sync for deletions (D)
                $output->writeln('<comment>Processing product deletions...</comment>');
                $this->productSync->deltaSyncToCoveo('D');

                $executionTime = round(microtime(true) - $startTime, 2);

                $output->writeln('');
                $output->writeln('<info>✓ Delta sync completed successfully!</info>');
                $output->writeln("<comment>Execution time: {$executionTime} seconds</comment>");
                $output->writeln('<comment>Check var/log/CoveoConnectorLog.log for detailed results</comment>');
                
                $this->coveoLogger->info("CLI delta sync command completed successfully in {$executionTime} seconds");
                
                return Command::SUCCESS;
            } finally {
                try {
                    $this->syncProgress->releaseDeltaSyncLock();
                } catch (\Exception $lockException) {
                    $this->coveoLogger->error('Failed to release delta sync lock: ' . $lockException->getMessage());
                }
            }

        } catch (\Exception $e) {
            $output->writeln('');
            $output->writeln('<error>✗ Error during sync: ' . $e->getMessage() . '</error>');
            $output->writeln('<comment>Check var/log/CoveoConnectorLog.log for full error details</comment>');
            
            $this->coveoLogger->error('CLI delta sync command error: ' . $e->getMessage());
            $this->coveoLogger->error('Stack trace: ' . $e->getTraceAsString());
            
            return Command::FAILURE;
        }
    }
}
