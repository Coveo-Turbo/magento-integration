<?php
/**
 * Coveo Connector Shared Catalog Full sync controller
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
use Magento\Framework\App\Request\Http;
use Coveo\CoveoConnector\Model\Sync\SharedCatalogProductSync;

class SharedCatalog extends Action
{
    /**
     * @var SharedCatalogProductSync
     */
    protected $sharedCatalogSync;

    /**
     * @var Http
     */
    protected $request;

    /**
     * @param Context $context
     * @param Http $request
     * @param SharedCatalogProductSync $sharedCatalogSync
     */
    public function __construct(
        Context $context,
        Http $request,
        SharedCatalogProductSync $sharedCatalogSync
    ) {
        $this->request = $request;
        $this->sharedCatalogSync = $sharedCatalogSync;
        parent::__construct($context);
    }

    public function execute()
    {
        $resultRedirect = $this->resultRedirectFactory->create();
        try {
            $sharedCatalogId = $this->request->getParam('shared_catalog_id');
            $result = $this->sharedCatalogSync->stageSharedCatalogFullSyncData($sharedCatalogId);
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
