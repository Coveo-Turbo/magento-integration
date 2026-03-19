<?php
/**
 * Coveo Connector Observer call after delete product.
 *
 * @category: Magento
 * @package: Coveo/CoveoConnector
 * @copyright: Copyright © 2022 Magento, Inc. All rights reserved.
 * See COPYING.txt for license details.
 * @author: Perficient and Coveo
 * @keywords: Module Coveo_CoveoConnector
 */

namespace Coveo\CoveoConnector\Observer\Backend;

use Magento\Framework\Event\Observer;
use Magento\Framework\Event\ObserverInterface;
use Magento\Store\Api\StoreRepositoryInterface;
use Coveo\CoveoConnector\Helper\Email\EmailHelper;
use Coveo\CoveoConnector\Api\Constants;
use Coveo\CoveoConnector\Helper\Config\ConfigHelper;
use Coveo\CoveoConnector\Logger\Logger as CoveoLogger;

class CatalogProductDeleteAfterObserver implements ObserverInterface
{
    /**
     * @var StoreRepositoryInterface
     */
    protected $storeRepository;

    /**
     * @var EmailHelper
     */
    protected $emailHelper;

    /**
     * @var ConfigHelper
     */
    protected $configHelper;

    /**
     * @var CoveoLogger
     */
    protected $coveoLogger;

    /**
     * @var \Coveo\CoveoConnector\Helper\Sync\SyncTableHelper
     */
    protected $syncTableHelper;

    /**
     * @param StoreRepositoryInterface $storeRepository
     * @param EmailHelper $emailHelper
     * @param ConfigHelper $configHelper
     * @param CoveoLogger $coveoLogger
     * @param \Coveo\CoveoConnector\Helper\Sync\SyncTableHelper $syncTableHelper
     */
    public function __construct(
        StoreRepositoryInterface $storeRepository,
        EmailHelper $emailHelper,
        ConfigHelper $configHelper,
        CoveoLogger $coveoLogger,
        \Coveo\CoveoConnector\Helper\Sync\SyncTableHelper $syncTableHelper
    )
    {
        $this->storeRepository = $storeRepository;
        $this->emailHelper = $emailHelper;
        $this->configHelper = $configHelper;
        $this->coveoLogger = $coveoLogger;
        $this->syncTableHelper = $syncTableHelper;
    }

    /**
     * After delete product from Magento
     *
     * @param   Observer $observer
     * @return  $this
     */
    public function execute(Observer $observer)
    {
        $isEnabled = $this->configHelper->isActive();
        if ($isEnabled) {
            try {
                $eventProduct = $observer->getEvent()->getProduct();
                $sku = $eventProduct->getSku();
                if ($sku) {
                    // Use single table for deletion (dictionary fields handle all stores)
                    $apiKey = $this->configHelper->getApiKey();
                    $sourceId = $this->configHelper->getSourceId();
                    $tableName = Constants::COVEO_RECORD_TABLE;
                    if (!empty($apiKey) && !empty($sourceId)) {
                        $productId = (int)$eventProduct->getId();
                        $syncProductKey = $productId ? (string)$productId : (string)$sku;
                        $this->syncTableHelper->setDisableProduct($tableName, $syncProductKey);
                        if ($productId) {
                            $this->syncTableHelper->setDisableProduct($tableName, $syncProductKey . Constants::STANDALONE_DOCID_SUFFIX);
                        }
                    }
                }
            } catch (\Exception $e) {
                $this->coveoLogger->error($e->getMessage());
                $this->emailHelper->sendEmail($e->getMessage(), Constants::ERROR, null);
            }
        }
        return $this;
    }
}
