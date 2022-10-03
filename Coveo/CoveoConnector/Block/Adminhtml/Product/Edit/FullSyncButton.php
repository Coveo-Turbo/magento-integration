<?php
/**
 * Coveo Connector Product Full Sync button on product grid page
 *
 * @category: Magento
 * @package: Coveo/CoveoConnector
 * @copyright: Copyright © 2022 Magento, Inc. All rights reserved.
 * SSee COPYING.txt for license details.
 * @author: Perficient Developer <prajapati.anantkumar@perficient.com>
 * @keywords: Module Coveo_CoveoConnector
 */

namespace Coveo\CoveoConnector\Block\Adminhtml\Product\Edit;

use Magento\Framework\View\Element\UiComponent\Control\ButtonProviderInterface;
use Magento\Backend\Block\Widget\Context;
use Magento\Framework\App\Request\Http;
use Coveo\CoveoConnector\Block\Adminhtml\GenericButton;
use Coveo\CoveoConnector\Helper\Data;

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
     * @var Data
     */
    protected $dataHelper;

    /**
     * Constructor
     *
     * @param Context $context
     * @param Http $request
     * @param Data $dataHelper
     */
    public function __construct(
        Context $context,
        Http $request,
        Data $dataHelper
    )
    {
        $this->authorization = $context->getAuthorization();
        $this->dataHelper = $dataHelper;
        parent::__construct($context, $request);
    }

    /**
     * @return array
     */
    public function getButtonData()
    {
        $data = [];
        $isEnabled = $this->dataHelper->isActive();
        $message = __('Do you want Sync All Product Catalogs to Coveo ?');
        if ($isEnabled) {
            $data = [
                'label' => __('Sync All Product Catalogs to Coveo'),
                'on_click' => "confirmSetLocation('{$message}', '{$this->getFullSyncUrl()}')",
                'class' => 'action-secondary',
                'sort_order' => 40,
            ];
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
        return $this->getUrl('coveo_coveoconnector/fullsync/index');
    }
}
