<?php
/**
 * Coveo Connector Product URL Helper.
 *
 * @category: Magento
 * @package: Coveo/CoveoConnector
 * @copyright: Copyright © 2022 Magento, Inc. All rights reserved.
 * See COPYING.txt for license details.
 * @author: Perficient and Coveo
 * @keywords: Module Coveo_CoveoConnector
 */

namespace Coveo\CoveoConnector\Helper\Product;

use Magento\Store\Model\StoreManagerInterface;
use Magento\Store\Model\App\Emulation;
use Magento\Framework\App\Config\ScopeConfigInterface;
use Magento\Store\Model\ScopeInterface;
use Magento\Framework\UrlInterface;
use Magento\Catalog\Helper\Image as ImageHelper;
use Coveo\CoveoConnector\Logger\Logger as CoveoLogger;

/**
 * Class ProductUrlHelper
 * Handles product URL and image URL generation
 * @package Coveo\CoveoConnector\Helper\Product
 */
class ProductUrlHelper
{
    /**
     * URL key attribute code
     */
    const URL_KEY = 'url_key';

    /**
     * @var StoreManagerInterface
     */
    protected $storeManager;

    /**
     * @var Emulation
     */
    protected $appEmulation;

    /**
     * @var ScopeConfigInterface
     */
    protected $scopeConfig;

    /**
     * @var UrlInterface
     */
    protected $frontUrlModel;

    /**
     * @var ImageHelper
     */
    protected $imageHelper;

    /**
     * @var CoveoLogger
     */
    protected $coveoLogger;

    /**
     * @param StoreManagerInterface $storeManager
     * @param Emulation $appEmulation
     * @param ScopeConfigInterface $scopeConfig
     * @param UrlInterface $frontUrlModel
     * @param ImageHelper $imageHelper
     * @param CoveoLogger $coveoLogger
     */
    public function __construct(
        StoreManagerInterface $storeManager,
        Emulation $appEmulation,
        ScopeConfigInterface $scopeConfig,
        UrlInterface $frontUrlModel,
        ImageHelper $imageHelper,
        CoveoLogger $coveoLogger
    ) {
        $this->storeManager = $storeManager;
        $this->appEmulation = $appEmulation;
        $this->scopeConfig = $scopeConfig;
        $this->frontUrlModel = $frontUrlModel;
        $this->imageHelper = $imageHelper;
        $this->coveoLogger = $coveoLogger;
    }

    /**
     * Build SEO-friendly product URL using url_key
     * Format: base_url + url_key + url_suffix (e.g., https://example.com/my-product.html)
     *
     * @param \Magento\Catalog\Model\Product $product
     * @return string
     */
    public function buildProductSeoUrl($product)
    {
        $storeId = $product->getStoreId() ?: $this->storeManager->getStore()->getId();
        $urlKey = $product->getData(self::URL_KEY);
        
        if (!$urlKey) {
            // Fallback to standard product URL if no url_key
            return $this->getProductUrl($product);
        }
        
        try {
            $store = $this->storeManager->getStore($storeId);
            $baseUrl = rtrim($store->getBaseUrl(\Magento\Framework\UrlInterface::URL_TYPE_WEB), '/');
            $urlSuffix = $this->scopeConfig->getValue(
                'catalog/seo/product_url_suffix',
                ScopeInterface::SCOPE_STORE,
                $storeId
            );
            
            return $baseUrl . '/' . $urlKey . ($urlSuffix ?: '');
        } catch (\Exception $e) {
            $this->coveoLogger->debug("Failed to build SEO URL for product: " . $e->getMessage());
            return $this->getProductUrl($product);
        }
    }

    /**
     * Get Product URL
     *
     * @param \Magento\Catalog\Model\Product $product
     * @param callable|null $sendEmailCallback Optional callback for error notifications
     * @return string
     */
    public function getProductUrl($product, $sendEmailCallback = null)
    {
        try {
            $routeParams = [ '_nosid' => true];
            $routeParams['id'] = $product->getId();
        } catch (\Exception $e) {
            $this->coveoLogger->error($e->getMessage());
            if ($sendEmailCallback !== null) {
                $sendEmailCallback($e->getMessage(), 'error', null);
            }
        }
        return $this->frontUrlModel->getUrl('catalog/product/view', $routeParams);
    }

    /**
     * Get Image URL
     *
     * @param \Magento\Catalog\Model\Product $product
     * @param string $imageType
     * @param callable|null $sendEmailCallback Optional callback for error notifications
     * @return string
     */
    public function getProductImageUrl($product, $imageType, $sendEmailCallback = null)
    {
        try {
            $storeId = $product->getStoreId() ?: $this->storeManager->getStore()->getId();
            $initialEnvironment = $this->appEmulation->startEnvironmentEmulation($storeId, \Magento\Framework\App\Area::AREA_FRONTEND, true);
            $image_url = $this->imageHelper->init($product, $imageType)->getUrl();
            if (isset($initialEnvironment)) {
                $this->appEmulation->stopEnvironmentEmulation($initialEnvironment);
            }
            return $image_url;
        } catch (\Exception $e) {
            $this->coveoLogger->error($e->getMessage());
            if ($sendEmailCallback !== null) {
                $sendEmailCallback($e->getMessage(), 'error', null);
            }
            return '';
        }
    }
}
