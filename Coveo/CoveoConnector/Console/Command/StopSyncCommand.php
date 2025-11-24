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
            $progress = $this->syncProgress->getProgress();
            
            if (!$progress) {
                $output->writeln('<error>No sync is currently running</error>');
                $output->writeln('');
                return Command::FAILURE;
            }
            
            if ($progress['status'] !== 'running') {
                $output->writeln('<error>Sync is not running (status: ' . $progress['status'] . ')</error>');
                $output->writeln('');
                return Command::FAILURE;
            }
            
            $this->syncProgress->requestStop();
            $this->coveoLogger->info('Sync stop requested via CLI command');
            
            $output->writeln('<info>✓ Sync stop requested successfully</info>');
            $output->writeln('');
            $output->writeln('The sync will stop after the current batch completes.');
            $output->writeln('');
            $output->writeln('Current status:');
            $output->writeln('  - Total batches: ' . $progress['total_batches']);
            $output->writeln('  - Completed: ' . $progress['completed_batches']);
            $output->writeln('  - Current batch: ' . $progress['current_batch']);
            $output->writeln('');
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
