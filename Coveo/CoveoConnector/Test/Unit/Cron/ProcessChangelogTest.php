<?php
/**
 * Unit tests for ProcessChangelog Cron
 *
 * @category: Magento
 * @package: Coveo/CoveoConnector
 * @copyright: Copyright © 2025 Magento, Inc. All rights reserved.
 * @author: Perficient and Coveo
 */

namespace Coveo\CoveoConnector\Test\Unit\Cron;

use Coveo\CoveoConnector\Cron\ProcessChangelog;
use Coveo\CoveoConnector\Api\Constants;
use Coveo\CoveoConnector\Helper\Email\EmailHelper;
use Coveo\CoveoConnector\Helper\Config\ConfigHelper;
use Coveo\CoveoConnector\Logger\Logger as CoveoLogger;
use Coveo\CoveoConnector\Model\ProductSync;
use Coveo\CoveoConnector\Model\SyncProgress;
use Magento\Framework\Indexer\IndexerInterface;
use Magento\Framework\Indexer\IndexerRegistry;
use Magento\Framework\Mview\ViewInterface;
use Magento\Framework\Mview\View\StateInterface;
use Magento\Framework\Mview\View\ChangelogInterface;
use Magento\Framework\TestFramework\Unit\Helper\ObjectManager;
use PHPUnit\Framework\TestCase;

class ProcessChangelogTest extends TestCase
{
    /**
     * @var ProcessChangelog
     */
    protected $cron;

    /**
     * @var IndexerRegistry|\PHPUnit\Framework\MockObject\MockObject
     */
    protected $indexerRegistryMock;

    /**
     * @var EmailHelper|\PHPUnit\Framework\MockObject\MockObject
     */
    protected $emailHelperMock;

    /**
     * @var ConfigHelper|\PHPUnit\Framework\MockObject\MockObject
     */
    protected $configHelperMock;

    /**
     * @var ProductSync|\PHPUnit\Framework\MockObject\MockObject
     */
    protected $productSyncMock;

    /**
     * @var CoveoLogger|\PHPUnit\Framework\MockObject\MockObject
     */
    protected $loggerMock;

    /**
     * @var SyncProgress|\PHPUnit\Framework\MockObject\MockObject
     */
    protected $syncProgressMock;

    protected function setUp(): void
    {
        $this->indexerRegistryMock = $this->createMock(IndexerRegistry::class);
        $this->emailHelperMock = $this->createMock(EmailHelper::class);
        $this->configHelperMock = $this->createMock(ConfigHelper::class);
        $this->productSyncMock = $this->createMock(ProductSync::class);
        $this->loggerMock = $this->createMock(CoveoLogger::class);
        $this->syncProgressMock = $this->createMock(SyncProgress::class);

        $objectManager = new ObjectManager($this);
        $this->cron = $objectManager->getObject(
            ProcessChangelog::class,
            [
                'indexerRegistry' => $this->indexerRegistryMock,
                'emailHelper' => $this->emailHelperMock,
                'configHelper' => $this->configHelperMock,
                'productSync' => $this->productSyncMock,
                'coveoLogger' => $this->loggerMock,
                'syncProgress' => $this->syncProgressMock
            ]
        );
    }

    /**
     * Helper method to setup indexer mocks for execute() tests
     *
     * @param int $currentVersion
     * @param int $latestVersion
     * @param array $productIds
     * @param bool $isScheduled
     * @return array
     */
    protected function setupIndexerMocks($currentVersion, $latestVersion, $productIds = [], $isScheduled = true)
    {
        // Note: getActionInstance() exists in concrete Indexer implementations but not in IndexerInterface.
        // Using addMethods() allows mocking this real method without requiring the concrete class.
        $indexerMock = $this->getMockBuilder(IndexerInterface::class)
            ->addMethods(['getActionInstance'])
            ->getMockForAbstractClass();
        $viewMock = $this->createMock(ViewInterface::class);
        $stateMock = $this->createMock(StateInterface::class);
        $changelogMock = $this->createMock(ChangelogInterface::class);
        $actionMock = $this->createMock(\Coveo\CoveoConnector\Model\Indexer\Product::class);

        $this->indexerRegistryMock->method('get')->with('coveo_products')->willReturn($indexerMock);
        $indexerMock->method('isScheduled')->willReturn($isScheduled);
        $indexerMock->method('getView')->willReturn($viewMock);
        $indexerMock->method('getActionInstance')->willReturn($actionMock);
        
        $viewMock->method('getState')->willReturn($stateMock);
        $viewMock->method('getChangelog')->willReturn($changelogMock);
        
        $stateMock->method('getVersionId')->willReturn($currentVersion);
        $changelogMock->method('getVersion')->willReturn($latestVersion);
        $changelogMock->method('getList')->with($currentVersion, $latestVersion)->willReturn($productIds);

        return [
            'indexer' => $indexerMock,
            'view' => $viewMock,
            'state' => $stateMock,
            'changelog' => $changelogMock,
            'action' => $actionMock
        ];
    }

    // Test execute() - disabled module

    public function testExecuteReturnsFalseWhenModuleDisabled()
    {
        $this->configHelperMock->method('isActive')->willReturn(false);

        $this->syncProgressMock->expects($this->never())->method('isFullSyncRunning');
        $this->loggerMock->expects($this->never())->method('info');

        $result = $this->cron->execute();

        $this->assertFalse($result);
    }

    // Test execute() - full sync running

    public function testExecuteSkipsWhenFullSyncRunning()
    {
        $this->configHelperMock->method('isActive')->willReturn(true);
        $this->syncProgressMock->method('isFullSyncRunning')->willReturn(true);

        $this->syncProgressMock->expects($this->never())->method('acquireDeltaSyncLock');
        
        $this->loggerMock->expects($this->once())
            ->method('info')
            ->with($this->stringContains('Full sync is currently running'));

        $result = $this->cron->execute();

        $this->assertTrue($result);
    }

    // Test execute() - lock acquisition failure

    public function testExecuteSkipsWhenCannotAcquireLock()
    {
        $this->configHelperMock->method('isActive')->willReturn(true);
        $this->syncProgressMock->method('isFullSyncRunning')->willReturn(false);
        $this->syncProgressMock->method('acquireDeltaSyncLock')->willReturn(false);

        $this->loggerMock->expects($this->once())
            ->method('info')
            ->with($this->stringContains('Another sync is currently running'));

        $result = $this->cron->execute();

        $this->assertTrue($result);
    }

    // Test execute() - indexer not scheduled

    public function testExecuteSkipsWhenIndexerNotScheduled()
    {
        $this->configHelperMock->method('isActive')->willReturn(true);
        $this->syncProgressMock->method('isFullSyncRunning')->willReturn(false);
        $this->syncProgressMock->method('acquireDeltaSyncLock')->willReturn(true);

        $mocks = $this->setupIndexerMocks(100, 100, [], false);

        $this->syncProgressMock->expects($this->once())
            ->method('clearStopRequest');

        $this->syncProgressMock->expects($this->once())
            ->method('releaseDeltaSyncLock');

        $this->loggerMock->expects($this->never())->method('info');

        $result = $this->cron->execute();

        $this->assertTrue($result);
    }

    // Test execute() - no pending changes

    public function testExecuteSkipsWhenNoVersionChange()
    {
        $this->configHelperMock->method('isActive')->willReturn(true);
        $this->syncProgressMock->method('isFullSyncRunning')->willReturn(false);
        $this->syncProgressMock->method('acquireDeltaSyncLock')->willReturn(true);

        $mocks = $this->setupIndexerMocks(100, 100);

        $this->syncProgressMock->expects($this->once())
            ->method('clearStopRequest');

        $this->syncProgressMock->expects($this->once())
            ->method('releaseDeltaSyncLock');

        $this->loggerMock->expects($this->never())->method('info');

        $result = $this->cron->execute();

        $this->assertTrue($result);
    }

    // Test execute() - version changed but no product IDs

    public function testExecuteUpdatesStateWhenVersionChangedButNoIds()
    {
        $this->configHelperMock->method('isActive')->willReturn(true);
        $this->syncProgressMock->method('isFullSyncRunning')->willReturn(false);
        $this->syncProgressMock->method('acquireDeltaSyncLock')->willReturn(true);

        $mocks = $this->setupIndexerMocks(100, 105, []);

        $this->syncProgressMock->expects($this->once())
            ->method('clearStopRequest');

        $mocks['state']->expects($this->once())
            ->method('setVersionId')
            ->with(105);
        
        $mocks['state']->expects($this->once())
            ->method('save');

        $this->syncProgressMock->expects($this->once())
            ->method('releaseDeltaSyncLock');

        $this->loggerMock->expects($this->never())->method('info');

        $result = $this->cron->execute();

        $this->assertTrue($result);
    }

    // Test execute() - success with product IDs

    public function testExecuteProcessesProductIds()
    {
        $productIds = [1, 2, 3, 4, 5];
        
        $this->configHelperMock->method('isActive')->willReturn(true);
        $this->syncProgressMock->method('isFullSyncRunning')->willReturn(false);
        $this->syncProgressMock->method('acquireDeltaSyncLock')->willReturn(true);

        $mocks = $this->setupIndexerMocks(100, 105, $productIds);

        $this->syncProgressMock->expects($this->once())
            ->method('clearStopRequest');

        $mocks['action']->expects($this->once())
            ->method('execute')
            ->with($productIds);

        $mocks['state']->expects($this->once())
            ->method('setVersionId')
            ->with(105);
        
        $mocks['state']->expects($this->once())
            ->method('save');

        $this->syncProgressMock->expects($this->once())
            ->method('releaseDeltaSyncLock');

        $loggedMessages = [];
        $this->loggerMock->expects($this->exactly(2))
            ->method('info')
            ->willReturnCallback(function ($message) use (&$loggedMessages) {
                $loggedMessages[] = $message;
            });

        $result = $this->cron->execute();

        // Assert log messages contain expected content and structure
        $this->assertCount(2, $loggedMessages);

        // First log should mention the product count and version range in order
        $this->assertMatchesRegularExpression(
            '/\b' . count($productIds) . '\s+product IDs\b.*\bversion 100 to 105\b/',
            $loggedMessages[0]
        );

        // Second log should mention that items are queued and the final version in order
        $this->assertMatchesRegularExpression(
            '/\bQueued\b.*\bversion 105\b/',
            $loggedMessages[1]
        );
        
        $this->assertTrue($result);
    }

    // Test execute() - large batch processing

    public function testExecuteProcessesLargeBatch()
    {
        $productIds = range(1, 500);
        
        $this->configHelperMock->method('isActive')->willReturn(true);
        $this->syncProgressMock->method('isFullSyncRunning')->willReturn(false);
        $this->syncProgressMock->method('acquireDeltaSyncLock')->willReturn(true);

        $mocks = $this->setupIndexerMocks(1000, 1050, $productIds);

        $this->syncProgressMock->expects($this->once())
            ->method('clearStopRequest');

        $mocks['action']->expects($this->once())
            ->method('execute')
            ->with($productIds);

        $mocks['state']->expects($this->once())
            ->method('setVersionId')
            ->with(1050);

        $this->syncProgressMock->expects($this->once())
            ->method('releaseDeltaSyncLock');

        $this->loggerMock->expects($this->atLeastOnce())
            ->method('info');

        $result = $this->cron->execute();

        $this->assertTrue($result);
    }

    // Test execute() - exception handling releases lock

    public function testExecuteReleasesLockOnException()
    {
        $this->configHelperMock->method('isActive')->willReturn(true);
        $this->syncProgressMock->method('isFullSyncRunning')->willReturn(false);
        $this->syncProgressMock->method('acquireDeltaSyncLock')->willReturn(true);

        $this->syncProgressMock->expects($this->once())
            ->method('clearStopRequest');

        $this->indexerRegistryMock->method('get')
            ->willThrowException(new \Exception('Indexer not found'));

        $this->syncProgressMock->expects($this->once())
            ->method('releaseDeltaSyncLock');

        $this->loggerMock->expects($this->once())
            ->method('error')
            ->with($this->stringContains('Cron ProcessChangelog error: Indexer not found'));

        $this->emailHelperMock->expects($this->once())
            ->method('sendEmail')
            ->with(
                $this->stringContains('Indexer not found'),
                Constants::ERROR,
                null
            );

        $result = $this->cron->execute();

        $this->assertFalse($result);
    }

    // Test execute() - exception during lock release

    public function testExecuteLogsErrorWhenLockReleaseFailsAfterException()
    {
        $this->configHelperMock->method('isActive')->willReturn(true);
        $this->syncProgressMock->method('isFullSyncRunning')->willReturn(false);
        $this->syncProgressMock->method('acquireDeltaSyncLock')->willReturn(true);

        $this->syncProgressMock->expects($this->once())
            ->method('clearStopRequest');

        $this->indexerRegistryMock->method('get')
            ->willThrowException(new \Exception('Primary exception'));

        $this->syncProgressMock->method('releaseDeltaSyncLock')
            ->willThrowException(new \Exception('Lock release failed'));

        // Note: Using callback instead of withConsecutive() (deprecated in PHPUnit 9, removed in 10)
        $errorCalls = [];
        $this->loggerMock->expects($this->exactly(2))
            ->method('error')
            ->willReturnCallback(function ($message) use (&$errorCalls) {
                $errorCalls[] = $message;
            });

        $this->emailHelperMock->expects($this->once())
            ->method('sendEmail')
            ->with(
                $this->stringContains('Primary exception'),
                Constants::ERROR,
                null
            );

        $result = $this->cron->execute();

        // Verify error messages after execution
        $this->assertCount(2, $errorCalls);
        $this->assertStringContainsString('Failed to release delta sync lock', $errorCalls[0]);
        $this->assertStringContainsString('Cron ProcessChangelog error: Primary exception', $errorCalls[1]);

        $this->assertFalse($result);
    }

    // Test execute() - exception during indexer action execution

    public function testExecuteHandlesIndexerActionException()
    {
        $productIds = [1, 2, 3];
        
        $this->configHelperMock->method('isActive')->willReturn(true);
        $this->syncProgressMock->method('isFullSyncRunning')->willReturn(false);
        $this->syncProgressMock->method('acquireDeltaSyncLock')->willReturn(true);

        $mocks = $this->setupIndexerMocks(100, 105, $productIds);

        $this->syncProgressMock->expects($this->once())
            ->method('clearStopRequest');

        $mocks['action']->method('execute')
            ->willThrowException(new \Exception('Indexer execution failed'));

        $this->syncProgressMock->expects($this->once())
            ->method('releaseDeltaSyncLock');

        $this->loggerMock->expects($this->once())
            ->method('error')
            ->with($this->stringContains('Indexer execution failed'));

        $this->emailHelperMock->expects($this->once())
            ->method('sendEmail');

        $result = $this->cron->execute();

        $this->assertFalse($result);
    }

    // Test execute() - state save exception

    public function testExecuteHandlesStateSaveException()
    {
        $productIds = [1, 2, 3];
        
        $this->configHelperMock->method('isActive')->willReturn(true);
        $this->syncProgressMock->method('isFullSyncRunning')->willReturn(false);
        $this->syncProgressMock->method('acquireDeltaSyncLock')->willReturn(true);

        $mocks = $this->setupIndexerMocks(100, 105, $productIds);

        $this->syncProgressMock->expects($this->once())
            ->method('clearStopRequest');

        $mocks['state']->method('save')
            ->willThrowException(new \Exception('Database error'));

        $this->syncProgressMock->expects($this->once())
            ->method('releaseDeltaSyncLock');

        $this->loggerMock->expects($this->once())
            ->method('error')
            ->with($this->stringContains('Database error'));

        $this->emailHelperMock->expects($this->once())
            ->method('sendEmail')
            ->with(
                $this->stringContains('Database error'),
                Constants::ERROR,
                null
            );

        $result = $this->cron->execute();

        $this->assertFalse($result);
    }

    // Test execute() - clears stop request flag

    public function testExecuteClearsStopRequestFlag()
    {
        $this->configHelperMock->method('isActive')->willReturn(true);
        $this->syncProgressMock->method('isFullSyncRunning')->willReturn(false);
        $this->syncProgressMock->method('acquireDeltaSyncLock')->willReturn(true);

        $mocks = $this->setupIndexerMocks(100, 100);

        $this->syncProgressMock->expects($this->once())
            ->method('clearStopRequest');

        $result = $this->cron->execute();
        
        $this->assertTrue($result);
    }

    // Test execute() - releases lock on success

    public function testExecuteReleasesLockOnSuccess()
    {
        $productIds = [1, 2, 3];
        
        $this->configHelperMock->method('isActive')->willReturn(true);
        $this->syncProgressMock->method('isFullSyncRunning')->willReturn(false);
        $this->syncProgressMock->method('acquireDeltaSyncLock')->willReturn(true);

        $mocks = $this->setupIndexerMocks(100, 105, $productIds);

        $this->syncProgressMock->expects($this->once())
            ->method('clearStopRequest');

        // Verify lock is released on success
        $this->syncProgressMock->expects($this->once())
            ->method('releaseDeltaSyncLock');

        $result = $this->cron->execute();
        
        $this->assertTrue($result);
    }
}
