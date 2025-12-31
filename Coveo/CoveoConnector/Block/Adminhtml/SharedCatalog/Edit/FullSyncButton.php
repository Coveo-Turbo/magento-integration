<?php
/**
 * Coveo Connector Shared Catalog Full Sync button on Shared Catalog page
 *
 * @category: Magento
 * @package: Coveo/CoveoConnector
 * @copyright: Copyright © 2022 Magento, Inc. All rights reserved.
 * SSee COPYING.txt for license details.
 * @author: Perficient and Coveo
 * @keywords: Module Coveo_CoveoConnector
 */

namespace Coveo\CoveoConnector\Block\Adminhtml\SharedCatalog\Edit;

use Magento\Framework\View\Element\UiComponent\Control\ButtonProviderInterface;
use Magento\Backend\Block\Widget\Context;
use Magento\Framework\App\Request\Http;
use Coveo\CoveoConnector\Block\Adminhtml\GenericButton;
use Coveo\CoveoConnector\Model\ProductSync;
use Coveo\CoveoConnector\Helper\Product\SharedCatalogProcessor;
use Coveo\CoveoConnector\Api\Constants;
use Coveo\CoveoConnector\Helper\Config\ConfigHelper;

/**
 * Class FullSyncButton
 */
class FullSyncButton extends GenericButton implements ButtonProviderInterface
{
    /**
     * @var \Magento\Framework\AuthorizationInterface
     */
    protected $authorization;

    /**
     * @var Http
     */
    protected $request;

    /**
     * @var ProductSync
     */
    protected $productSync;

    /**
     * @var ConfigHelper
     */
    protected $configHelper;

    /**
     * @var SharedCatalogProcessor
     */
    protected $sharedCatalogProcessor;

    /**
     * Constructor
     *
     * @param Context $context
     * @param Http $request
     * @param ProductSync $productSync
     * @param ConfigHelper $configHelper
     * @param SharedCatalogProcessor $sharedCatalogProcessor
     */
    public function __construct(
        Context $context,
        Http $request,
        ProductSync $productSync,
        ConfigHelper $configHelper,
        SharedCatalogProcessor $sharedCatalogProcessor
    )
    {
        $this->authorization = $context->getAuthorization();
        $this->productSync = $productSync;
        $this->configHelper = $configHelper;
        $this->sharedCatalogProcessor = $sharedCatalogProcessor;
        parent::__construct($context, $request);
    }

    /**
     * @return array
     */
    public function getButtonData()
    {
        $sharedCatalogId = $this->getSharedCatalogId();
        $data = [];
        if ($sharedCatalogId) {
            $message = __('Do you want full sync to Coveo for this Shared Catalog ?');
            $isEnabled = $this->configHelper->isActive();
            if ($isEnabled) {
                $sharedCatalog = $this->sharedCatalogProcessor->getSharedCatalog($sharedCatalogId);
                $getCredential = $sharedCatalog[Constants::CREDENTIAL];
                $apiKey = '';
                $sourceId = '';
                if (!empty($getCredential)) {
                    $apiKey = $getCredential[Constants::COVEO_API_KEY];
                    $sourceId = $getCredential[Constants::COVEO_SOURCE_ID];
                }
                $data = [
                    'label' => __('Full Sync to Coveo'),
                    'on_click' => "confirmSetLocation('{$message}', '{$this->getFullSyncUrl()}')",
                    'class' => 'add',
                    'sort_order' => 40,
                ];
                if ($apiKey == '' || $sourceId == '') {
                    $data['disabled'] = 'disabled';
                }
            }
        }
        return $data;
    }

    /**
     * Retrieve the Url.
     *
     * @return string
     */
    public function getFullSyncUrl()
    {
        return $this->getUrl('coveo_coveoconnector/fullsync/sharedCatalog', ['shared_catalog_id' => $this->getSharedCatalogId()]);
    }
}
