<?php
/**
 * Coveo Connector Product Full Sync button
 *
 * @category: Magento
 * @package: Coveo/CoveoConnector
 * @copyright: Copyright © 2022 Magento, Inc. All rights reserved.
 * See COPYING.txt for license details.
 * @author: Perficient and Coveo
 * @keywords: Module Coveo_CoveoConnector
 */

namespace Coveo\CoveoConnector\Block\Adminhtml\Product\Edit;

use Magento\Framework\View\Element\UiComponent\Control\ButtonProviderInterface;
use Magento\Backend\Block\Widget\Context;
use Magento\Framework\App\Request\Http;
use Coveo\CoveoConnector\Block\Adminhtml\GenericButton;
use Coveo\CoveoConnector\Helper\Data;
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
     * @var Data
     */
    protected $dataHelper;

    /**
     * @var ConfigHelper
     */
    protected $configHelper;

    /**
     * Constructor
     *
     * @param Context $context
     * @param Http $request
     * @param Data $dataHelper
     * @param ConfigHelper $configHelper
     */
    public function __construct(
        Context $context,
        Http $request,
        Data $dataHelper,
        ConfigHelper $configHelper
    )
    {
        $this->authorization = $context->getAuthorization();
        $this->dataHelper = $dataHelper;
        $this->configHelper = $configHelper;
        parent::__construct($context, $request);
    }

    /**
     * @return array
     */
    public function getButtonData()
    {
        $data = [];
        $isEnabled = $this->configHelper->isActive();
        $message = __('Do you want to sync products to Coveo?');
        if ($isEnabled) {
            $data = [
                'label' => __('Sync Products to Coveo'),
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
