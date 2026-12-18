<?php
/**
 * Admin action behind the Listing Page Sync buttons.
 * POST coveo/listing/sync  mode=preview|apply  store_id  website_id
 *
 * @category: Magento
 * @package: Coveo/CoveoConnector
 * @author: Perficient and Coveo
 */

namespace Coveo\CoveoConnector\Controller\Adminhtml\Listing;

use Coveo\CoveoConnector\Helper\Config\ListingSyncConfigHelper;
use Coveo\CoveoConnector\Logger\Logger as CoveoLogger;
use Coveo\CoveoConnector\Model\Listing\ListingSync;
use Magento\Backend\App\Action;
use Magento\Backend\App\Action\Context;
use Magento\Framework\App\Action\HttpPostActionInterface;
use Magento\Framework\Controller\Result\JsonFactory;
use Magento\Framework\Exception\LocalizedException;
use Magento\Store\Model\StoreManagerInterface;

class Sync extends Action implements HttpPostActionInterface
{
    const ADMIN_RESOURCE = 'Coveo_CoveoConnector::coveo';
    const SAMPLE_LINES = 25;

    /**
     * @var JsonFactory
     */
    private $jsonFactory;

    /**
     * @var ListingSync
     */
    private $sync;

    /**
     * @var ListingSyncConfigHelper
     */
    private $syncConfig;

    /**
     * @var StoreManagerInterface
     */
    private $storeManager;

    /**
     * @var CoveoLogger
     */
    private $logger;

    /**
     * @param Context $context
     * @param JsonFactory $jsonFactory
     * @param ListingSync $sync
     * @param ListingSyncConfigHelper $syncConfig
     * @param StoreManagerInterface $storeManager
     * @param CoveoLogger $logger
     */
    public function __construct(
        Context $context,
        JsonFactory $jsonFactory,
        ListingSync $sync,
        ListingSyncConfigHelper $syncConfig,
        StoreManagerInterface $storeManager,
        CoveoLogger $logger
    ) {
        parent::__construct($context);
        $this->jsonFactory = $jsonFactory;
        $this->sync = $sync;
        $this->syncConfig = $syncConfig;
        $this->storeManager = $storeManager;
        $this->logger = $logger;
    }

    /**
     * @return \Magento\Framework\Controller\Result\Json
     */
    public function execute()
    {
        $result = $this->jsonFactory->create();
        $apply = $this->getRequest()->getParam('mode') === 'apply';

        @set_time_limit(900);

        $stores = $this->selectStores(
            (int)$this->getRequest()->getParam('store_id'),
            (int)$this->getRequest()->getParam('website_id')
        );
        if (!$stores) {
            return $result->setHttpResponseCode(400)->setData([
                'error' => (string)__(
                    'No store view has Listing Page Sync enabled. Enable it and save the settings first.'
                ),
            ]);
        }

        $this->logger->info(sprintf(
            'Admin %s of listing pages for %d store view(s)',
            $apply ? 'sync' : 'preview',
            count($stores)
        ));

        $rows = [];
        foreach ($stores as $store) {
            $rows[] = $this->runStore($store, $apply);
        }
        return $result->setData(['mode' => $apply ? 'apply' : 'preview', 'stores' => $rows]);
    }

    /**
     * @param \Magento\Store\Api\Data\StoreInterface $store
     * @param bool $apply
     * @return array
     */
    private function runStore($store, bool $apply): array
    {
        $row = ['store' => $store->getCode()];
        try {
            $plan = $this->sync->plan((int)$store->getId());
            if ($apply) {
                $this->sync->apply($plan);
            }
            $lines = [];
            foreach (['create' => '+', 'update' => '~', 'delete' => '-'] as $key => $sign) {
                foreach ($plan[$key] as $page) {
                    $lines[] = $sign . ' ' . ($page['name'] ?? '');
                }
            }
            $row += [
                'create' => count($plan['create']),
                'update' => count($plan['update']),
                'delete' => count($plan['delete']),
                'unchanged' => $plan['unchanged'],
                'samples' => array_slice($lines, 0, self::SAMPLE_LINES),
                'more' => max(0, count($lines) - self::SAMPLE_LINES),
            ];
        } catch (LocalizedException $e) {
            $row['error'] = $e->getMessage();
        } catch (\Throwable $e) {
            $this->logger->error('Admin listing sync failed: ' . $e->getMessage());
            $row['error'] = (string)__('Unexpected error. See CoveoConnectorLog.log.');
        }
        return $row;
    }

    /**
     * The store view shown in the settings page, or every store view that has the sync enabled.
     *
     * @param int $storeId
     * @param int $websiteId
     * @return \Magento\Store\Api\Data\StoreInterface[]
     */
    private function selectStores(int $storeId, int $websiteId): array
    {
        if ($storeId) {
            return [$this->storeManager->getStore($storeId)];
        }
        if ($websiteId) {
            return [$this->storeManager->getWebsite($websiteId)->getDefaultStore()];
        }
        return array_values(array_filter($this->storeManager->getStores(), function ($store) {
            return $this->syncConfig->isEnabled($store->getId());
        }));
    }
}
