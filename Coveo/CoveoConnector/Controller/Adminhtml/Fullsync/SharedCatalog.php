<?php
/**
 * Coveo Connector Shared Catalog Full sync controller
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
use Magento\Framework\App\Request\Http;
use Coveo\CoveoConnector\Model\ProductSync;

class SharedCatalog extends Action
{
    /**
     * @var ProductSync
     */
    protected $productSync;

    /**
     * @var Http
     */
    protected $request;

    /**
     * @param Context $context
     * @param Http $request
     * @param ProductSync $productSync
     */
    public function __construct(
        Context $context,
        Http $request,
        ProductSync $productSync
    )
    {
        $this->request = $request;
        $this->productSync = $productSync;
        parent::__construct($context);
    }

    public function execute()
    {
        $resultRedirect = $this->resultRedirectFactory->create();
        try {
            $sharedCatalogId = $this->request->getParam('shared_catalog_id');
            $result = $this->productSync->getSharedCatalogFullSync($sharedCatalogId);
            if ($result) {
                $this->messageManager->addSuccessMessage(__('Submitted Successfully.'));
            } else {
                $this->messageManager->addError(__('Something went wrong.'));
            }
        } catch (\Exception $e) {
            $this->messageManager->addExceptionMessage($e, __('Something went wrong.'));
        }
        return $resultRedirect->setPath('shared_catalog/sharedCatalog/index');
    }
}
