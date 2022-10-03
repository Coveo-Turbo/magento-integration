<?php
/**
 * Coveo Connector Generic Button
 *
 * @category: Magento
 * @package: Coveo/CoveoConnector
 * @copyright: Copyright © 2022 Magento, Inc. All rights reserved.
 * SSee COPYING.txt for license details.
 * @author: Perficient Developer <prajapati.anantkumar@perficient.com>
 * @keywords: Module Coveo_CoveoConnector
 */

namespace Coveo\CoveoConnector\Block\Adminhtml;

use Magento\Backend\Block\Widget\Context;
use Magento\Framework\App\Request\Http;

/**
 * Class GenericButton
 * @package Coveo\CoveoConnector\Block\Adminhtml
 */
class GenericButton
{
    /**
     * Url Builder
     *
     * @var \Magento\Framework\UrlInterface
     */
    protected $urlBuilder;

    /**
     * @var Http
     */
    protected $request;

    /**
     * Constructor
     *
     * @param Context $context
     * @param Http $request
     */
    public function __construct(
        Context $context,
        Http $request
    )
    {
        $this->urlBuilder = $context->getUrlBuilder();
        $this->request = $request;
    }

    /**
     * Get shared catalog id from url
     *
     * @return int
     */
    public function getSharedCatalogId()
    {
        return $this->request->getParam('shared_catalog_id');
    }

    /**
     * Generate url by route and parameters
     *
     * @param   string $route
     * @param   array $params
     * @return  string
     */
    public function getUrl($route = '', $params = [])
    {
        return $this->urlBuilder->getUrl($route, $params);
    }
}
