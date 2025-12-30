<?php
/**
 * Coveo Connector event for backend save config
 *
 * @category: Magento
 * @package: Coveo/CoveoConnector
 * @copyright: Copyright © 2022 Magento, Inc. All rights reserved.
 * SSee COPYING.txt for license details.
 * @author: Perficient and Coveo
 * @keywords: Module Coveo_CoveoConnector
 */

namespace Coveo\CoveoConnector\Observer\Backend;

use Magento\Framework\Event\ObserverInterface;
use Magento\Framework\Event\Observer as EventObserver;
use Magento\Framework\App\RequestInterface;
use Magento\Framework\App\Config\Storage\WriterInterface;
use Magento\Store\Api\StoreRepositoryInterface;
use Coveo\CoveoConnector\Helper\Email\EmailHelper;
use Coveo\CoveoConnector\Api\Constants;
use Coveo\CoveoConnector\Helper\Config\ConfigHelper;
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
     * @var EmailHelper
     */
    protected $emailHelper;

    /**
     * @var ConfigHelper
     */
    protected $configHelper;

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
     * @param EmailHelper $emailHelper
     * @param ConfigHelper $configHelper
     * @param CreateDropTable $createDropTable
     * @param CoveoLogger $coveoLogger
     */
    public function __construct(
        RequestInterface $request,
        WriterInterface $configWriter,
        StoreRepositoryInterface $storeRepository,
        EmailHelper $emailHelper,
        ConfigHelper $configHelper,
        CreateDropTable $createDropTable,
        CoveoLogger $coveoLogger
    )
    {
        $this->request = $request;
        $this->configWriter = $configWriter;
        $this->storeRepository = $storeRepository;
        $this->emailHelper = $emailHelper;
        $this->configHelper = $configHelper;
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
        $isEnabled = $this->configHelper->isActive();
        if ($isEnabled) {
            try {
                // Get API key and Source ID from default scope
                $apiKey = $this->configHelper->getApiKey();
                $sourceId = $this->configHelper->getSourceId();

                // Use single table for all stores (dictionary fields handle per-store values)
                $tableName = Constants::COVEO_RECORD_TABLE;

                if (!empty($apiKey) && !empty($sourceId)) {
                    $this->createDropTable->getCreateTable($tableName);
                } else {
                    $this->createDropTable->getDropTable($tableName);
                }
            } catch (\Exception $e) {
                $this->coveoLogger->error($e->getMessage());
                $this->emailHelper->sendEmail($e->getMessage(), Constants::ERROR, null);
            }
        }
        return $this;
    }
}
