<?php
/**
 * Coveo Connector event for backend save config
 *
 * @category: Magento
 * @package: Coveo/CoveoConnector
 * @copyright: Copyright © 2022 Magento, Inc. All rights reserved.
 * SSee COPYING.txt for license details.
 * @author: Perficient Developer <prajapati.anantkumar@perficient.com>
 * @keywords: Module Coveo_CoveoConnector
 */

namespace Coveo\CoveoConnector\Observer\Backend;

use Magento\Framework\Event\ObserverInterface;
use Magento\Framework\Event\Observer as EventObserver;
use Magento\Framework\App\RequestInterface;
use Magento\Framework\App\Config\Storage\WriterInterface;
use Magento\Store\Api\StoreRepositoryInterface;
use Coveo\CoveoConnector\Helper\Data;
use Coveo\CoveoConnector\Model\CreateDropTable;
use Coveo\CoveoConnector\Logger\Logger as CoveoLogger;

/**
 * Class ConfigChange
 * @package Coveo\CoveoConnector\Observer\Backend
 */
class ConfigChange implements ObserverInterface
{
    /**
     * @var RequestInterface
     */
    private $request;

    /**
     * @var WriterInterface
     */
    private $configWriter;

    /**
     * @var StoreRepositoryInterface
     */
    protected $storeRepository;

    /**
     * @var Data
     */
    protected $dataHelper;

    /**
     * @var CreateDropTable
     */
    protected $createDropTable;

    /**
     * @var CoveoLogger
     */
    protected $coveoLogger;

    /**
     * @param RequestInterface $request
     * @param WriterInterface $configWriter
     * @param StoreRepositoryInterface $storeRepository
     * @param Data $dataHelper
     * @param CreateDropTable $createDropTable
     * @param CoveoLogger $coveoLogger
     */
    public function __construct(
        RequestInterface $request,
        WriterInterface $configWriter,
        StoreRepositoryInterface $storeRepository,
        Data $dataHelper,
        CreateDropTable $createDropTable,
        CoveoLogger $coveoLogger
    )
    {
        $this->request = $request;
        $this->configWriter = $configWriter;
        $this->storeRepository = $storeRepository;
        $this->dataHelper = $dataHelper;
        $this->createDropTable = $createDropTable;
        $this->coveoLogger = $coveoLogger;
    }

    /**
     * Backend save config after
     *
     * @param Observer $observer
     * @return void
     */
    public function execute(EventObserver $observer)
    {
        $isEnabled = $this->dataHelper->isActive();
        if ($isEnabled) {
            try {
                foreach ($this->storeRepository->getList() as $store) {
                    if ($store->getId() == 0) continue;
                    $apiKeyArray = $this->dataHelper->getStoreConfig($store->getId(), Data::XML_PATH_API_KEY);
                    $sourceIdArray = $this->dataHelper->getStoreConfig($store->getId(), Data::XML_PATH_SOURCE_ID);
                    if (!empty($apiKeyArray)) {
                        $apiKey = $apiKeyArray['value'];
                    } else {
                        $apiKey = '';
                    }
                    if (!empty($sourceIdArray)) {
                        $sourceId = $sourceIdArray['value'];
                    } else {
                        $sourceId = '';
                    }
                    $tableName = Data::COVEO_RECORD_TABLE . $store->getCode();

                    if (!empty($apiKey) && !empty($sourceId)) {
                        $this->createDropTable->getCreateTable($tableName);
                    } else {
                        $this->createDropTable->getDropTable($tableName);
                    }
                }
            } catch (\Exception $e) {
                $this->coveoLogger->error($e->getMessage());
                $this->dataHelper->getSendEmail($e->getMessage(),Data::ERROR, null);
            }
        }
        return $this;
    }
}
