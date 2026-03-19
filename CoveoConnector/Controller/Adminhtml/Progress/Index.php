<?php
/**
 * Sync Progress API Controller
 *
 * @category: Magento
 * @package: Coveo/CoveoConnector
 * @copyright: Copyright © 2022 Magento, Inc. All rights reserved.
 * @author: Perficient and Coveo
 */

namespace Coveo\CoveoConnector\Controller\Adminhtml\Progress;

use Magento\Backend\App\Action;
use Magento\Backend\App\Action\Context;
use Magento\Framework\Controller\Result\JsonFactory;
use Coveo\CoveoConnector\Model\SyncProgress;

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
     * @param Context $context
     * @param JsonFactory $resultJsonFactory
     * @param SyncProgress $syncProgress
     */
    public function __construct(
        Context $context,
        JsonFactory $resultJsonFactory,
        SyncProgress $syncProgress
    ) {
        parent::__construct($context);
        $this->resultJsonFactory = $resultJsonFactory;
        $this->syncProgress = $syncProgress;
    }
    
    /**
     * Get sync progress
     *
     * @return \Magento\Framework\Controller\Result\Json
     */
    public function execute()
    {
        $result = $this->resultJsonFactory->create();
        
        try {
            $progress = $this->syncProgress->getProgress();
            
            if ($progress) {
                // Calculate percentage and estimated time
                if ($progress['total_batches'] > 0) {
                    // Count both successful and failed batches as processed
                    $processedBatches = ($progress['completed_batches'] ?? 0) + ($progress['failed_batches'] ?? 0);
                    $progress['percentage'] = round(
                        ($processedBatches / $progress['total_batches']) * 100,
                        2
                    );
                    
                    // Calculate ETA based on successful batches
                    if ($progress['completed_batches'] > 0) {
                        $elapsed = time() - $progress['started_at'];
                        $avgTimePerBatch = $elapsed / $progress['completed_batches'];
                        $remainingBatches = $progress['total_batches'] - $processedBatches;
                        $progress['eta_seconds'] = (int)($remainingBatches * $avgTimePerBatch);
                    }
                }
                
                // Calculate elapsed time
                if (isset($progress['completed_at'])) {
                    // Sync is complete, use completed_at for elapsed time
                    $progress['elapsed_seconds'] = $progress['completed_at'] - $progress['started_at'];
                } else {
                    // Sync is still running, calculate from current time
                    $progress['elapsed_seconds'] = time() - $progress['started_at'];
                }
                
                return $result->setData([
                    'success' => true,
                    'progress' => $progress
                ]);
            } else {
                return $result->setData([
                    'success' => true,
                    'progress' => null,
                    'message' => 'No sync in progress'
                ]);
            }
        } catch (\Exception $e) {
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
