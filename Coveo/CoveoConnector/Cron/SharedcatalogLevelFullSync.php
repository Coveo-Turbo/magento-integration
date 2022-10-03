<?php
/**
 * Cron script for Coveo Connector data sync
 *
 * @category: Magento
 * @package: Coveo/CoveoConnector
 * @copyright: Copyright © 2022 Magento, Inc. All rights reserved.
 * See COPYING.txt for license details.
 * @author: Perficient Developer <prajapati.anantkumar@perficient.com>
 * @keywords: Module Coveo_CoveoConnector
 */

namespace Coveo\CoveoConnector\Cron;

use Coveo\CoveoConnector\Helper\Data;
use Coveo\CoveoConnector\Model\ProductSync;
use Coveo\CoveoConnector\Logger\Logger as CoveoLogger;

/**
 * Class SharedcatalogLevelFullSync
 * @package Coveo\CoveoConnector\Cron
 */
class SharedcatalogLevelFullSync
{
    /**
     * @var Data
     */
    protected $dataHelper;

    /**
     * @var ProductSync
     */
    protected $productSync;

    /**
     * @var CoveoLogger
     */
    protected $coveoLogger;

    /**
     * @param Data $dataHelper
     * @param ProductSync $productSync
     * @param CoveoLogger $coveoLogger
     */
    public function __construct(
        Data $dataHelper,
        ProductSync $productSync,
        CoveoLogger $coveoLogger
    )
    {
        $this->dataHelper = $dataHelper;
        $this->productSync = $productSync;
        $this->coveoLogger = $coveoLogger;
    }

    /**
     * Data sync cron
     */
    public function execute()
    {
        try {
            $this->productSync->getSharedCatalogLevelFullSync();
            return true;
        } catch (\Exception $e) {
            $this->coveoLogger->error($e->getMessage());
            $this->dataHelper->getSendEmail($e->getMessage(),Data::ERROR, null);
        }
    }
}
