<?php
/**
 * Coveo Connector Plugin for save shared catalog model.
 *
 * @category: Magento
 * @package: Coveo/CoveoConnector
 * @copyright: Copyright © 2022 Magento, Inc. All rights reserved.
 * See COPYING.txt for license details.
 * @author: Perficient Developer <prajapati.anantkumar@perficient.com>
 * @keywords: Module Coveo_CoveoConnector
 */

namespace Coveo\CoveoConnector\Plugin\Adminhtml\SharedCatalog;

use Coveo\CoveoConnector\Model\CreateDropTable;
use Coveo\CoveoConnector\Helper\Data;
use Coveo\CoveoConnector\Logger\Logger as CoveoLogger;

/**
 * Class SavePlugin
 * @package Coveo\CoveoConnector\Plugin\Adminhtml\SharedCatalog
 */
class SavePlugin
{
    const SYNC_TABLE = 'coveo_record_sync_sharedcatalog_';

    /**
     * @var CreateDropTable
     */
    protected $createDropTable;

    /**
     * @var Data
     */
    protected $dataHelper;

    /**
     * @var CoveoLogger
     */
    protected $coveoLogger;

    /**
     * @param CreateDropTable $createDropTable
     * @param Data $dataHelper
     * @param CoveoLogger $coveoLogger
     */
    public function __construct(
        CreateDropTable $createDropTable,
        Data $dataHelper,
        CoveoLogger $coveoLogger
    )
    {
        $this->createDropTable = $createDropTable;
        $this->dataHelper = $dataHelper;
        $this->coveoLogger = $coveoLogger;
    }

    public function afterSave(\Magento\SharedCatalog\Model\Repository $subject, $result, \Magento\SharedCatalog\Api\Data\SharedCatalogInterface $sharedCatalog)
    {
        $isEnabled = $this->dataHelper->isActive();
        if ($isEnabled) {
            $apiKey = $sharedCatalog->getCoveoApiKey();
            $sourceId = $sharedCatalog->getCoveoSourceId();
            $tableName = self::SYNC_TABLE . $sharedCatalog->getId();
            if (!empty($apiKey) && !empty($sourceId)) {
                $this->createDropTable->getCreateTable($tableName);
            } else {
                $this->createDropTable->getDropTable($tableName);
            }
        }
        return $result;
    }

    public function afterDelete(\Magento\SharedCatalog\Model\Repository $subject, $result, \Magento\SharedCatalog\Api\Data\SharedCatalogInterface $sharedCatalog)
    {
        $isEnabled = $this->dataHelper->isActive();
        if ($isEnabled) {
            $tableName = self::SYNC_TABLE . $sharedCatalog->getId();
            $this->createDropTable->getDropTable($tableName);
        }
        return $result;
    }
}
