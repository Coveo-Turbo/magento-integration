<?php
/**
 * Coveo Connector Process Changelog CLI Command
 *
 * This command processes the MView changelog (coveo_products_cl) and queues
 * the changed products for Coveo delta sync. It's useful for:
 * - Manual processing after RapidFlow imports
 * - Testing the MView integration
 * - Catching up on changelog entries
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
use Magento\Framework\Indexer\IndexerRegistry;
use Magento\Framework\Mview\ViewInterface;
use Magento\Framework\Mview\View\CollectionFactory as ViewCollectionFactory;
use Coveo\CoveoConnector\Model\ProductSync;
use Coveo\CoveoConnector\Model\SyncProgress;
use Coveo\CoveoConnector\Model\Indexer\Product as ProductIndexer;
use Coveo\CoveoConnector\Logger\Logger as CoveoLogger;
use Coveo\CoveoConnector\Helper\Data;
use Magento\Framework\App\Area;
use Magento\Framework\App\State;

/**
 * Class ProcessChangelogCommand
 * CLI command to process the MView changelog for Coveo sync
 */
class ProcessChangelogCommand extends Command
{
    const COMMAND_NAME = 'coveo:sync:changelog';
    const OPTION_DRY_RUN = 'dry-run';
    const OPTION_PROCESS = 'process';

    /**
     * @var IndexerRegistry
     */
    protected $indexerRegistry;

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
     * @var ViewCollectionFactory
     */
    protected $viewCollectionFactory;

    /**
     * @var ProductIndexer
     */
    protected $productIndexer;

    /**
     * @var SyncProgress
     */
    protected $syncProgress;

    /**
     * @param IndexerRegistry $indexerRegistry
     * @param ProductSync $productSync
     * @param CoveoLogger $coveoLogger
     * @param Data $dataHelper
     * @param State $state
     * @param ViewCollectionFactory $viewCollectionFactory
     * @param ProductIndexer $productIndexer
     * @param SyncProgress $syncProgress
     * @param string|null $name
     */
    public function __construct(
        IndexerRegistry $indexerRegistry,
        ProductSync $productSync,
        CoveoLogger $coveoLogger,
        Data $dataHelper,
        State $state,
        ViewCollectionFactory $viewCollectionFactory,
        ProductIndexer $productIndexer,
        SyncProgress $syncProgress,
        $name = null
    ) {
        $this->indexerRegistry = $indexerRegistry;
        $this->productSync = $productSync;
        $this->coveoLogger = $coveoLogger;
        $this->dataHelper = $dataHelper;
        $this->state = $state;
        $this->viewCollectionFactory = $viewCollectionFactory;
        $this->productIndexer = $productIndexer;
        $this->syncProgress = $syncProgress;
        parent::__construct($name);
    }

    /**
     * Configure command
     */
    protected function configure(): void
    {
        $this->setName(self::COMMAND_NAME)
            ->setDescription('Process MView changelog for Coveo sync (captures RapidFlow and other DB changes)')
            ->addOption(
                self::OPTION_DRY_RUN,
                'd',
                InputOption::VALUE_NONE,
                'Show changelog entries without processing them'
            )
            ->addOption(
                self::OPTION_PROCESS,
                'p',
                InputOption::VALUE_NONE,
                'Process changelog AND run delta sync to send to Coveo'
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
    protected function execute(InputInterface $input, OutputInterface $output): int
    {
        $startTime = microtime(true);
        
        try {
            // Set area code if not already set
            try {
                $this->state->getAreaCode();
            } catch (\Magento\Framework\Exception\LocalizedException $e) {
                $this->state->setAreaCode(Area::AREA_CRONTAB);
            }
            
            // Check if another sync is currently running
            if ($this->syncProgress->isFullSyncRunning()) {
                $output->writeln('');
                $output->writeln('<info>Changelog processing skipped: Another sync is currently running.</info>');
                $output->writeln('');
                return Command::SUCCESS;
            }
            
            // Acquire lock to prevent concurrent changelog processing
            if (!$this->syncProgress->acquireDeltaSyncLock()) {
                $output->writeln('');
                $output->writeln('<info>Changelog processing skipped: Another sync is currently running.</info>');
                $output->writeln('');
                return Command::SUCCESS;
            }
            
            // Clear any stale stop request from previous runs
            // Stop flag is only for interrupting running syncs, not preventing new ones
            $this->syncProgress->clearStopRequest();
            
            try {
                $output->writeln('');
                $output->writeln('<info>========================================</info>');
                $output->writeln('<info>Coveo MView Changelog Processing</info>');
                $output->writeln('<info>========================================</info>');
                $output->writeln('');
                
                $isDryRun = $input->getOption(self::OPTION_DRY_RUN);
                $shouldProcess = $input->getOption(self::OPTION_PROCESS);
                
                // Get the Coveo indexer
                $indexer = $this->indexerRegistry->get('coveo_products');
                $view = $indexer->getView();
                $state = $view->getState();
                $changelog = $view->getChangelog();
                
                // Get version information
                $currentVersion = $state->getVersionId();
                $latestVersion = $changelog->getVersion();
                
                $output->writeln("<comment>Indexer ID:</comment> coveo_products");
                $output->writeln("<comment>Indexer Mode:</comment> " . ($indexer->isScheduled() ? 'Update by Schedule' : 'Update on Save'));
                $output->writeln("<comment>State Version:</comment> {$currentVersion}");
                $output->writeln("<comment>Changelog Version:</comment> {$latestVersion}");
                $output->writeln('');
                
                if ($currentVersion >= $latestVersion) {
                    $output->writeln('<info>✓ Changelog is up to date. No pending changes.</info>');
                    $output->writeln('');
                    return Command::SUCCESS;
                }
                
                // Get list of changed product IDs
                $productIds = $changelog->getList($currentVersion, $latestVersion);
                $productIds = array_unique($productIds);
                
                $output->writeln("<comment>Pending product changes:</comment> " . count($productIds));
                
                if (empty($productIds)) {
                    $output->writeln('<info>✓ No product changes to process.</info>');
                    $output->writeln('');
                    return Command::SUCCESS;
                }
                
                // Show first few IDs
                $sampleIds = array_slice($productIds, 0, 10);
                $output->writeln("<comment>Sample IDs:</comment> " . implode(', ', $sampleIds) . (count($productIds) > 10 ? '...' : ''));
                $output->writeln('');
                
                if ($isDryRun) {
                    $output->writeln('<comment>Dry run mode - no changes made.</comment>');
                    $output->writeln('');
                    $output->writeln('To process changelog: <info>bin/magento coveo:sync:changelog</info>');
                    $output->writeln('To process and sync:  <info>bin/magento coveo:sync:changelog --process</info>');
                    $output->writeln('');
                    return Command::SUCCESS;
                }
                
                // Process the changelog
                $output->writeln('<info>Processing changelog...</info>');
                $this->coveoLogger->info("CLI: Processing MView changelog with " . count($productIds) . " product IDs");
                
                // Execute the indexer to queue the products
                $actionClassName = get_class($this->productIndexer);
                $this->coveoLogger->info("CLI: Action instance class: {$actionClassName}");
                $this->coveoLogger->info("CLI: Calling execute() with " . count($productIds) . " IDs: " . json_encode(array_slice($productIds, 0, 10)));
                
                $this->productIndexer->execute($productIds);
                
                $this->coveoLogger->info("CLI: execute() call completed");
                
                // Update the state version to mark these as processed
                $state->setVersionId($latestVersion);
                $state->save();
                
                $output->writeln("<info>✓ Queued " . count($productIds) . " products for sync</info>");
                $output->writeln("<info>✓ Updated state version to {$latestVersion}</info>");
                
                // Optionally run the delta sync
                if ($shouldProcess) {
                    $output->writeln('');
                    $output->writeln('<info>Running delta sync to Coveo...</info>');
                    
                    // Run updates
                    $this->productSync->deltaSyncToCoveo('U');
                    
                    // Run deletes
                    $this->productSync->deltaSyncToCoveo('D');
                    
                    $output->writeln('<info>✓ Delta sync completed</info>');
                } else {
                    $output->writeln('');
                    $output->writeln('<comment>Products queued. Run delta sync to send to Coveo:</comment>');
                    $output->writeln('  <info>bin/magento coveo:sync:delta</info>');
                }
                
                $executionTime = round(microtime(true) - $startTime, 2);
                
                $output->writeln('');
                $output->writeln("<info>✓ Changelog processing completed successfully!</info>");
                $output->writeln("<comment>Execution time:</comment> {$executionTime} seconds");
                $output->writeln('<comment>Check var/log/CoveoConnectorLog.log for detailed results</comment>');
                $output->writeln('');
                
                $this->coveoLogger->info("CLI: Changelog processing completed in {$executionTime} seconds");
                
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
            $output->writeln("<error>Error: {$e->getMessage()}</error>");
            $this->coveoLogger->error("CLI changelog processing error: " . $e->getMessage());
            return Command::FAILURE;
        }
    }
}
