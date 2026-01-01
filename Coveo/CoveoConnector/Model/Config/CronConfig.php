<?php
/**
 * Coveo Connector Cron config
 *
 * @category: Magento
 * @package: Coveo/CoveoConnector
 * @copyright: Copyright © 2022 Magento, Inc. All rights reserved.
 * SSee COPYING.txt for license details.
 * @author: Perficient and Coveo
 * @keywords: Module Coveo_CoveoConnector
 */

namespace Coveo\CoveoConnector\Model\Config;

class CronConfig extends \Magento\Framework\App\Config\Value
{
    /**
     * Cron string path store level full sync
     */
    const CRON_STRING_PATH_FULL_SYNC = 'crontab/default/jobs/full_sync_cron_job/schedule/cron_expr';

    /**
     * Cron model path store level full sync
     */
    const CRON_MODEL_PATH_FULL_SYNC = 'crontab/default/jobs/full_sync_cron_job/run/model';

    /**
     * Cron string path store level delta sync
     */
    const CRON_STRING_PATH_DELTA_SYNC = 'crontab/default/jobs/delta_sync_cron_job/schedule/cron_expr';

    /**
     * Cron model path store level delta sync
     */
    const CRON_MODEL_PATH_DELTA_SYNC = 'crontab/default/jobs/delta_sync_cron_job/run/model';

    /**
     * @var \Magento\Framework\App\Config\ValueFactory
     */
    protected $_configValueFactory;
    /**
     * @var string
     */
    protected $_runModelPath = '';

    /**
     * @param \Magento\Framework\Model\Context $context
     * @param \Magento\Framework\Registry $registry
     * @param \Magento\Framework\App\Config\ScopeConfigInterface $config
     * @param \Magento\Framework\App\Cache\TypeListInterface $cacheTypeList
     * @param \Magento\Framework\App\Config\ValueFactory $configValueFactory
     * @param \Magento\Framework\Model\ResourceModel\AbstractResource $resource
     * @param \Magento\Framework\Data\Collection\AbstractDb $resourceCollection
     * @param string $runModelPath
     * @param array $data
     */

    public function __construct(
        \Magento\Framework\Model\Context $context,
        \Magento\Framework\Registry $registry,
        \Magento\Framework\App\Config\ScopeConfigInterface $config,
        \Magento\Framework\App\Cache\TypeListInterface $cacheTypeList,
        \Magento\Framework\App\Config\ValueFactory $configValueFactory,
        \Magento\Framework\Model\ResourceModel\AbstractResource $resource = null,
        \Magento\Framework\Data\Collection\AbstractDb $resourceCollection = null,
        $runModelPath = '',
        array $data = []
    ) {
        $this->_runModelPath = $runModelPath;
        $this->_configValueFactory = $configValueFactory;
        parent::__construct($context, $registry, $config, $cacheTypeList, $resource, $resourceCollection, $data);
    }

    /**
     * {@inheritdoc}
     *
     * @return $this
     * @throws \Exception
     */
    public function afterSave()
    {
        $fullSyncStoreTime = $this->getData('groups/data_index_tab/fields/full_sync_time/value');
        $fullSyncStoreFrequency = $this->getData('groups/data_index_tab/fields/full_sync_frequency/value');
        
        // Check if frequency is empty (disabled)
        if (empty($fullSyncStoreFrequency)) {
            $fullSyncStoreCronExprString = '';
        } else {
            $fullSyncStoreCronExprArray = [
                intval($fullSyncStoreTime[1]), //Minute
                intval($fullSyncStoreTime[0]), //Hour
                $fullSyncStoreFrequency == \Magento\Cron\Model\Config\Source\Frequency::CRON_MONTHLY ? '1' : '*', //Day of the Month
                '*', //Month of the Year
                $fullSyncStoreFrequency == \Magento\Cron\Model\Config\Source\Frequency::CRON_WEEKLY ? '1' : '*', //Day of the Week
            ];
            $fullSyncStoreCronExprString = join(' ', $fullSyncStoreCronExprArray);
        }

        $deltaSyncStoreTime = $this->getData('groups/data_index_tab/fields/delta_sync_time/value');
        $deltaSyncStoreFrequency = $this->getData('groups/data_index_tab/fields/delta_sync_frequency/value');
        
        // Check if frequency is empty (disabled)
        if (empty($deltaSyncStoreFrequency)) {
            $deltaSyncStoreCronExprString = '';
        } else {
            $deltaSyncStoreCronExprArray = [
                intval($deltaSyncStoreTime[1]), //Minute
                intval($deltaSyncStoreTime[0]), //Hour
                $deltaSyncStoreFrequency == \Magento\Cron\Model\Config\Source\Frequency::CRON_MONTHLY ? '1' : '*', //Day of the Month
                '*', //Month of the Year
                $deltaSyncStoreFrequency == \Magento\Cron\Model\Config\Source\Frequency::CRON_WEEKLY ? '1' : '*', //Day of the Week
            ];
            $deltaSyncStoreCronExprString = join(' ', $deltaSyncStoreCronExprArray);
        }

        try {
            $this->_configValueFactory->create()->load(
                self::CRON_STRING_PATH_FULL_SYNC,
                'path'
            )->setValue(
                $fullSyncStoreCronExprString
            )->setPath(
                self::CRON_STRING_PATH_FULL_SYNC
            )->save();
            $this->_configValueFactory->create()->load(
                self::CRON_MODEL_PATH_FULL_SYNC,
                'path'
            )->setValue(
                $this->_runModelPath
            )->setPath(
                self::CRON_MODEL_PATH_FULL_SYNC
            )->save();

            $this->_configValueFactory->create()->load(
                self::CRON_STRING_PATH_DELTA_SYNC,
                'path'
            )->setValue(
                $deltaSyncStoreCronExprString
            )->setPath(
                self::CRON_STRING_PATH_DELTA_SYNC
            )->save();
            $this->_configValueFactory->create()->load(
                self::CRON_MODEL_PATH_DELTA_SYNC,
                'path'
            )->setValue(
                $this->_runModelPath
            )->setPath(
                self::CRON_MODEL_PATH_DELTA_SYNC
            )->save();
        } catch (\Exception $e) {
            throw new \Exception(__('We can\'t save the cron expression.'));
        }
        return parent::afterSave();
    }
}
