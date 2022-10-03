<?php
/**
 * Coveo Connector Full Sync controller
 *
 * @category: Magento
 * @package: Coveo/CoveoConnector
 * @copyright: Copyright © 2022 Magento, Inc. All rights reserved.
 * SSee COPYING.txt for license details.
 * @author: Perficient Developer <prajapati.anantkumar@perficient.com>
 * @keywords: Module Coveo_CoveoConnector
 */

namespace Coveo\CoveoConnector\Controller\Adminhtml\Fullsync;

use Magento\Backend\App\Action;
use Magento\Backend\App\Action\Context;
use Coveo\CoveoConnector\Model\ProductSync;

class Index extends Action
{
    /**
     * @var ProductSync
     */
    protected $productSync;

    /**
     * @param Context $context
     * @param ProductSync $productSync
     */
    public function __construct(
        Context $context,
        ProductSync $productSync
    )
    {
        $this->productSync = $productSync;
        parent::__construct($context);
    }

    public function execute()
    {
        $resultRedirect = $this->resultRedirectFactory->create();
        try {
            $result = $this->productSync->getStoreLevelFullSync();
            if ($result) {
                $this->messageManager->addSuccessMessage(__('Submitted Successfully.'));
            } else {
                $this->messageManager->addError(__('Something went wrong.'));
            }
        } catch (\Exception $e) {
            $this->messageManager->addExceptionMessage($e, __('Something went wrong.'));
        }
        return $resultRedirect->setPath('catalog/product/index');
    }
}
