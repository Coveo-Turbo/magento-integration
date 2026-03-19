<?php
/**
 * Stop Sync Controller
 *
 * @category: Magento
 * @package: Coveo/CoveoConnector
 * @copyright: Copyright © 2022 Magento, Inc. All rights reserved.
 * @author: Perficient and Coveo
 */

namespace Coveo\CoveoConnector\Controller\Adminhtml\Stop;

use Magento\Backend\App\Action;
use Magento\Backend\App\Action\Context;
use Magento\Framework\Controller\Result\JsonFactory;
use Coveo\CoveoConnector\Model\SyncProgress;
use Coveo\CoveoConnector\Logger\Logger as CoveoLogger;

class Index extends Action
{
    /**
     * @var JsonFactory
     */
    protected $resultJsonFactory;
    
    /**
     * @var SyncProgress
     */
    protected $syncProgress;
    
    /**
     * @var CoveoLogger
     */
    protected $coveoLogger;
    
    /**
     * @param Context $context
     * @param JsonFactory $resultJsonFactory
     * @param SyncProgress $syncProgress
     * @param CoveoLogger $coveoLogger
     */
    public function __construct(
        Context $context,
        JsonFactory $resultJsonFactory,
        SyncProgress $syncProgress,
        CoveoLogger $coveoLogger
    ) {
        parent::__construct($context);
        $this->resultJsonFactory = $resultJsonFactory;
        $this->syncProgress = $syncProgress;
        $this->coveoLogger = $coveoLogger;
    }
    
    /**
     * Request sync to stop
     *
     * @return \Magento\Framework\Controller\Result\Json
     */
    public function execute()
    {
        $result = $this->resultJsonFactory->create();
        
        try {
            $progress = $this->syncProgress->getProgress();
            
            if (!$progress) {
                return $result->setData([
                    'success' => false,
                    'message' => 'No sync is currently running'
                ]);
            }
            
            if ($progress['status'] !== 'running') {
                return $result->setData([
                    'success' => false,
                    'message' => 'Sync is not running (status: ' . $progress['status'] . ')'
                ]);
            }
            
            $this->syncProgress->requestStop();
            $this->coveoLogger->info('Sync stop requested via admin UI');
            
            return $result->setData([
                'success' => true,
                'message' => 'Sync stop requested. The sync will stop after the current batch completes.'
            ]);
            
        } catch (\Exception $e) {
            $this->coveoLogger->error('Error stopping sync: ' . $e->getMessage());
            return $result->setData([
                'success' => false,
                'message' => $e->getMessage()
            ]);
        }
    }
    
    /**
     * Check admin permissions
     *
     * @return bool
     */
    protected function _isAllowed()
    {
        return $this->_authorization->isAllowed('Coveo_CoveoConnector::config');
    }
}
