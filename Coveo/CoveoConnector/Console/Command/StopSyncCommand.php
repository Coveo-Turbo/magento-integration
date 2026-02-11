<?php
/**
 * Stop Sync CLI Command
 *
 * @category: Magento
 * @package: Coveo/CoveoConnector
 * @copyright: Copyright © 2022 Magento, Inc. All rights reserved.
 * @author: Perficient and Coveo
 */

namespace Coveo\CoveoConnector\Console\Command;

use Symfony\Component\Console\Command\Command;
use Symfony\Component\Console\Input\InputInterface;
use Symfony\Component\Console\Output\OutputInterface;
use Coveo\CoveoConnector\Model\SyncProgress;
use Coveo\CoveoConnector\Logger\Logger as CoveoLogger;

class StopSyncCommand extends Command
{
    /**
     * @var SyncProgress
     */
    protected $syncProgress;
    
    /**
     * @var CoveoLogger
     */
    protected $coveoLogger;
    
    /**
     * @param SyncProgress $syncProgress
     * @param CoveoLogger $coveoLogger
     * @param string|null $name
     */
    public function __construct(
        SyncProgress $syncProgress,
        CoveoLogger $coveoLogger,
        string $name = null
    ) {
        $this->syncProgress = $syncProgress;
        $this->coveoLogger = $coveoLogger;
        parent::__construct($name);
    }
    
    /**
     * Configure command
     */
    protected function configure()
    {
        $this->setName('coveo:sync:stop')
            ->setDescription('Stop the currently running Coveo product sync');
        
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
        $output->writeln('');
        $output->writeln('========================================');
        $output->writeln('Coveo Stop Sync Command');
        $output->writeln('========================================');
        $output->writeln('');
        
        try {
            // Check if any sync lock is held (full, delta, or changelog)
            $isLocked = $this->syncProgress->isSyncLocked();
            $progress = $this->syncProgress->getProgress();
            
            if (!$isLocked && !$progress) {
                $output->writeln('<comment>No sync appears to be running.</comment>');
                $output->writeln('<info>Setting stop flag anyway in case a sync starts...</info>');
                $output->writeln('');
            }
            
            // Request stop - this sets a global flag that all sync types check
            $this->syncProgress->requestStop();
            $this->coveoLogger->info('Sync stop requested via CLI command');
            
            $output->writeln('<info>✓ Sync stop requested successfully</info>');
            $output->writeln('');
            $output->writeln('The sync will stop after the current operation completes.');
            $output->writeln('This affects: Full Sync, Delta Sync, and Changelog Processing.');
            $output->writeln('');
            
            if ($progress && $progress['status'] === 'running') {
                $output->writeln('Full sync status:');
                $output->writeln('  - Total batches: ' . ($progress['total_batches'] ?? 'N/A'));
                $output->writeln('  - Completed: ' . ($progress['completed_batches'] ?? 'N/A'));
                $output->writeln('  - Current batch: ' . ($progress['current_batch'] ?? 'N/A'));
                $output->writeln('');
            }
            
            if ($isLocked) {
                $output->writeln('<comment>A sync lock is currently held - waiting for release...</comment>');
            }
            
            $output->writeln('View progress in admin: Coveo > Sync Monitor');
            $output->writeln('');
            
            return Command::SUCCESS;
            
        } catch (\Exception $e) {
            $output->writeln('<error>Error stopping sync: ' . $e->getMessage() . '</error>');
            $output->writeln('');
            $this->coveoLogger->error('CLI stop sync error: ' . $e->getMessage());
            return Command::FAILURE;
        }
    }
}
