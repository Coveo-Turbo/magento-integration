<?php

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
            $result = $this->productSync->getFullSync();
            if ($result) {
                $this->messageManager->addSuccessMessage(__('Submitted Successfully.'));
            } else {
                $this->messageManager->addError(__('Something went wrong while.'));
            }
        } catch (\Exception $e) {
            $this->messageManager->addExceptionMessage($e, __('Something went wrong while.'));
        }
        return $resultRedirect->setPath('catalog/product/index');
    }
}
