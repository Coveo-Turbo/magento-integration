<?php
/**
 * Coveo Connector Observer call before save product.
 *
 * @category: Magento
 * @package: Coveo/CoveoConnector
 * @copyright: Copyright © 2022 Magento, Inc. All rights reserved.
 * See COPYING.txt for license details.
 * @author: Perficient and Coveo
 * @keywords: Module Coveo_CoveoConnector
 */

namespace Coveo\CoveoConnector\Observer\Backend;

use Magento\Framework\Event\ObserverInterface;
use Magento\Quote\Model\ResourceModel\Quote;
use Coveo\CoveoConnector\Helper\Email\EmailHelper;
use Coveo\CoveoConnector\Api\Constants;
use Coveo\CoveoConnector\Logger\Logger as CoveoLogger;

class CatalogProductSaveBeforeObserver implements ObserverInterface
{
    /**
     * @var Quote
     */
    protected $quote;

    /**
     * @var EmailHelper
     */
    protected $emailHelper;

    /**
     * @var CoveoLogger
     */
    protected $coveoLogger;

    /**
     * @param Quote $quote
     * @param EmailHelper $emailHelper
     * @param CoveoLogger $coveoLogger
     */
    public function __construct(
        Quote $quote,
        EmailHelper $emailHelper,
        CoveoLogger $coveoLogger
    )
    {
        $this->quote = $quote;
        $this->emailHelper = $emailHelper;
        $this->coveoLogger = $coveoLogger;
    }

    /**
     * Mark recollect contain product(s) quotes
     *
     * @param int $productId
     * @param int $status
     * @return void
     */
    protected function _recollectQuotes($productId, $status)
    {
        if ($status != \Magento\Catalog\Model\Product\Attribute\Source\Status::STATUS_ENABLED) {
            $this->quote->markQuotesRecollect($productId);
        }
    }

    /**
     * Catalog Product Before Save (change status process)
     *
     * @param \Magento\Framework\Event\Observer $observer
     * @return void
     */
    public function execute(\Magento\Framework\Event\Observer $observer)
    {
        $product = $observer->getEvent()->getProduct();
        $productId = $product->getId();
        $productStatus = $product->getStatus();
        $sharedCatalogIds = $product->getSharedCatalog();
        $productStoreId = $product->getStoreId();
        try {
            if ($product->getWebsiteIds()) {
                $product->setCustomAttribute('coveo_store_website', implode(',',$product->getWebsiteIds()),$productStoreId);
            } else {
                $product->setCustomAttribute('coveo_store_website', '',$productStoreId);
            }
            if ($sharedCatalogIds) {
                $product->setCustomAttribute('coveo_shared_catalog', implode(',',$sharedCatalogIds),$productStoreId);
            } else {
                $product->setCustomAttribute('coveo_shared_catalog', '',$productStoreId);
            }
        } catch (\Exception $e) {
            $this->coveoLogger->error($e->getMessage());
            $this->emailHelper->sendEmail($e->getMessage(), Constants::ERROR, null);
        }
        $this->_recollectQuotes($productId, $productStatus);
    }
}
