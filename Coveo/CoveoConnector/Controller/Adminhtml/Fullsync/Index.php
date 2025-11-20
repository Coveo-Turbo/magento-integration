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
use Coveo\CoveoConnector\Model\ProductSync;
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
     * @param Context $context
     * @param ProductSync $productSync
     * @param CoveoLogger $coveoLogger
     * @param Shell $shell
     */
    public function __construct(
        Context $context,
        ProductSync $productSync,
        CoveoLogger $coveoLogger,
        Shell $shell
    )
    {
        $this->productSync = $productSync;
        $this->coveoLogger = $coveoLogger;
        $this->shell = $shell;
        parent::__construct($context);
    }

    public function execute()
    {
        $resultRedirect = $this->resultRedirectFactory->create();
        
        try {
            // For now, run synchronously with batching
            // The batch processing in ProductSync prevents memory issues
            $this->coveoLogger->info('Admin initiated full sync via button');
            
            // Set longer timeout if possible
            @set_time_limit(3600); // 1 hour
            @ini_set('memory_limit', '2G');
            
            // Run sync with batching - this is now memory-safe
            $result = $this->productSync->getFullSync();
            
            if ($result) {
                $this->messageManager->addSuccessMessage(
                    __('Full product sync has been initiated successfully. Products are being synced in batches.')
                );
                $this->messageManager->addNoticeMessage(
                    __('Check src/var/log/CoveoConnectorLog.log for detailed progress.')
                );
            } else {
                $this->messageManager->addErrorMessage(
                    __('Sync could not be completed. Please check configuration and logs at src/var/log/CoveoConnectorLog.log')
                );
            }
            
        } catch (\Exception $e) {
            $this->messageManager->addExceptionMessage($e, __('Error during sync: %1', $e->getMessage()));
            $this->coveoLogger->error('Admin full sync error: ' . $e->getMessage());
            $this->coveoLogger->error('Stack trace: ' . $e->getTraceAsString());
        }
        
        return $resultRedirect->setPath('catalog/product/index');
    }
}
