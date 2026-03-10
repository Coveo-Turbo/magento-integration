<?php
/**
 * Coveo Connector Full Sync controller
 *
 * @category: Magento
 * @package: Coveo/CoveoConnector
 * @copyright: Copyright © 2022 Magento, Inc. All rights reserved.
 * SSee COPYING.txt for license details.
 * @author: Perficient and Coveo
 * @keywords: Module Coveo_CoveoConnector
 */

namespace Coveo\CoveoConnector\Controller\Adminhtml\Fullsync;

use Magento\Backend\App\Action;
use Magento\Backend\App\Action\Context;
use Magento\Backend\Model\Auth\Session as AuthSession;
use Coveo\CoveoConnector\Model\Sync\ProductSync;
use Coveo\CoveoConnector\Model\SyncProgress;
use Coveo\CoveoConnector\Logger\Logger as CoveoLogger;
use Magento\Framework\Shell;

class Index extends Action
{
    /**
     * @var ProductSync
     */
    protected $productSync;

    /**
     * @var CoveoLogger
     */
    protected $coveoLogger;

    /**
     * @var Shell
     */
    protected $shell;
    
    /**
     * @var SyncProgress
     */
    protected $syncProgress;

    /**
     * @var AuthSession
     */
    protected $authSession;

    /**
     * @param Context $context
     * @param ProductSync $productSync
     * @param CoveoLogger $coveoLogger
     * @param Shell $shell
     * @param SyncProgress $syncProgress
     * @param AuthSession $authSession
     */
    public function __construct(
        Context $context,
        ProductSync $productSync,
        CoveoLogger $coveoLogger,
        Shell $shell,
        SyncProgress $syncProgress,
        AuthSession $authSession
    ) {
        $this->productSync = $productSync;
        $this->coveoLogger = $coveoLogger;
        $this->shell = $shell;
        $this->syncProgress = $syncProgress;
        $this->authSession = $authSession;
        parent::__construct($context);
    }

    public function execute()
    {
        try {
            $this->coveoLogger->info('Admin initiated full sync via button');
            
            // Use fastcgi_finish_request to close the connection and continue processing
            if (function_exists('fastcgi_finish_request')) {
                // Initialize sync progress BEFORE redirect so monitor page has data immediately
                // We'll update with actual count once ProductSync starts
                $this->syncProgress->startSync(0, 0);
                
                // Set success messages
                $this->messageManager->addSuccessMessage(
                    __('Full product sync has been started.')
                );
                $this->messageManager->addNoticeMessage(
                    __('View real-time progress in Coveo → Sync Monitor')
                );
                
                // Create and send the redirect response immediately
                $resultRedirect = $this->resultRedirectFactory->create();
                $resultRedirect->setPath('coveo/monitor/index');

                // Release backend session lock so admin follow-up requests do not block.
                $this->authSession->writeClose();
                
                // Send the response to browser
                $response = $this->getResponse();
                $response->setRedirect($this->_url->getUrl('coveo/monitor/index'));
                $response->sendResponse();
                
                // Flush all output buffers
                if (ob_get_level()) {
                    ob_end_flush();
                }
                flush();
                
                // Close connection to browser - sync continues in background
                fastcgi_finish_request();
                
                $this->coveoLogger->info('Connection closed, starting background sync');
                
                // Now run the sync without blocking the user
                @set_time_limit(3600);
                @ini_set('memory_limit', '2G');
                
                try {
                    $this->coveoLogger->info('About to call stageFullSyncData()');
                    $result = $this->productSync->stageFullSyncData();
                    $this->coveoLogger->info('stageFullSyncData() completed with result: ' . ($result ? 'true' : 'false'));
                } catch (\Exception $e) {
                    $this->coveoLogger->error('Background sync failed: ' . $e->getMessage());
                    $this->coveoLogger->error('Stack trace: ' . $e->getTraceAsString());
                    
                    // Update progress with error
                    $this->syncProgress->setError($e->getMessage() . "\n" . $e->getTraceAsString());
                }
                
                return $resultRedirect;
            } else {
                // Fallback: regular sync with high limits
                @set_time_limit(3600);
                @ini_set('memory_limit', '2G');
                
                $result = $this->productSync->stageFullSyncData();
                
                $resultRedirect = $this->resultRedirectFactory->create();
                
                if ($result) {
                    $this->messageManager->addSuccessMessage(
                        __('Full product sync completed successfully.')
                    );
                } else {
                    $this->messageManager->addWarningMessage(
                        __('Sync completed with warnings. Check logs for details.')
                    );
                }
                
                return $resultRedirect->setPath('coveo/monitor/index');
            }
            
        } catch (\Exception $e) {
            $this->messageManager->addExceptionMessage($e, __('Error during sync: %1', $e->getMessage()));
            $this->coveoLogger->error('Admin full sync error: ' . $e->getMessage());
            $this->coveoLogger->error('Stack trace: ' . $e->getTraceAsString());
            
            $resultRedirect = $this->resultRedirectFactory->create();
            return $resultRedirect->setPath('coveo/monitor/index');
        }
    }
}
