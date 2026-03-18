<?php
/**
 * Unlock / Force-Reset Sync State CLI Command
 *
 * Use this when a sync was abnormally terminated (OOM kill, SIGKILL, server crash)
 * and left the cache progress record stuck in "running" status, preventing new syncs.
 *
 * What gets cleared:
 *  - coveo_sync_progress cache entry  (the main blocker after abnormal termination)
 *  - coveo_sync_stop_requested flag   (safety: remove any stale stop signal)
 *  - COVEO_SYNC_LOCK MySQL named lock  (usually auto-released on connection close,
 *    but attempt release in case the DB connection is somehow still open)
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
use Magento\Framework\App\State;
use Magento\Framework\App\Area;

class UnlockSyncCommand extends Command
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
     * @var State
     */
    protected $state;

    /**
     * @param SyncProgress $syncProgress
     * @param CoveoLogger $coveoLogger
     * @param State $state
     * @param string|null $name
     */
    public function __construct(
        SyncProgress $syncProgress,
        CoveoLogger $coveoLogger,
        State $state,
        string $name = null
    ) {
        $this->syncProgress = $syncProgress;
        $this->coveoLogger = $coveoLogger;
        $this->state = $state;
        parent::__construct($name);
    }

    /**
     * Configure command
     */
    protected function configure()
    {
        $this->setName('coveo:sync:unlock')
            ->setDescription(
                'Force-reset sync state after an abnormal termination. ' .
                'Clears stale lock/cache so new syncs can run.'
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
        try {
            $this->state->setAreaCode(Area::AREA_ADMINHTML);
        } catch (\Exception $e) {
            // Area code already set
        }

        $output->writeln('');
        $output->writeln('<info>========================================</info>');
        $output->writeln('<info>Coveo Sync Unlock / Force Reset</info>');
        $output->writeln('<info>========================================</info>');
        $output->writeln('');

        try {
            // Snapshot current state before clearing so we can report it
            $wasLocked   = $this->syncProgress->isSyncLocked();
            $progress    = $this->syncProgress->getProgress();
            $wasRunning  = $progress && in_array($progress['status'] ?? '', ['running', 'stopping']);

            if (!$wasLocked && !$wasRunning) {
                $output->writeln('<comment>No stale sync state detected (lock free, cache clear).</comment>');
                $output->writeln('<comment>Running unlock anyway to ensure a clean slate.</comment>');
                $output->writeln('');
            } else {
                if ($wasLocked) {
                    $output->writeln('<comment>⚠ MySQL sync lock is currently held.</comment>');
                }
                if ($wasRunning) {
                    $syncType = $progress['sync_type'] ?? 'unknown';
                    $age      = time() - ($progress['last_update'] ?? time());
                    $output->writeln(sprintf(
                        '<comment>⚠ Stale cache entry found: type=%s, status=%s, last_update=%ds ago</comment>',
                        $syncType,
                        $progress['status'],
                        $age
                    ));
                }
                $output->writeln('');
            }

            // 1. Release MySQL named lock (no-op if this process doesn't hold it,
            //    but safe to call – and catches the edge case where the old DB
            //    connection is still open on the same server).
            $this->syncProgress->releaseFullSyncLock();

            // 2. Clear the cache progress record – the main cause of "stuck" syncs
            $this->syncProgress->clearProgress();

            // 3. Clear any stale stop flag
            $this->syncProgress->clearStopRequest();

            $this->coveoLogger->info('Sync state force-reset via coveo:sync:unlock CLI command');

            $output->writeln('<info>✓ Sync lock released</info>');
            $output->writeln('<info>✓ Sync progress cache cleared</info>');
            $output->writeln('<info>✓ Stop flag cleared</info>');
            $output->writeln('');
            $output->writeln('You can now run a new sync:');
            $output->writeln('  bin/magento coveo:sync:full');
            $output->writeln('  bin/magento coveo:sync:delta');
            $output->writeln('');

            return Command::SUCCESS;

        } catch (\Exception $e) {
            $output->writeln('');
            $output->writeln('<error>✗ Error during unlock: ' . $e->getMessage() . '</error>');
            $this->coveoLogger->error('coveo:sync:unlock error: ' . $e->getMessage());

            return Command::FAILURE;
        }
    }
}
