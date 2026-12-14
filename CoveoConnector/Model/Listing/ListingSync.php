<?php
/**
 * Syncs Magento categories to Coveo listing pages (Merchandising Hub), per store view.
 * Only pages whose name starts with "<prefix> [<store code>]" are managed.
 *
 * @category: Magento
 * @package: Coveo/CoveoConnector
 * @author: Perficient and Coveo
 */

namespace Coveo\CoveoConnector\Model\Listing;

use Coveo\CoveoConnector\Helper\Config\ConfigHelper;
use Coveo\CoveoConnector\Helper\Config\ListingSyncConfigHelper;
use Coveo\CoveoConnector\Helper\Config\UiConfigHelper;
use Coveo\CoveoConnector\Logger\Logger as CoveoLogger;
use Magento\Framework\Exception\LocalizedException;
use Magento\Store\Model\StoreManagerInterface;

class ListingSync
{
    /**
     * @var CategoryProvider
     */
    private $categories;

    /**
     * @var ListingPageBuilder
     */
    private $builder;

    /**
     * @var ListingPageApi
     */
    private $api;

    /**
     * @var ConfigHelper
     */
    private $config;

    /**
     * @var UiConfigHelper
     */
    private $uiConfig;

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
     * @param CategoryProvider $categories
     * @param ListingPageBuilder $builder
     * @param ListingPageApi $api
     * @param ConfigHelper $config
     * @param UiConfigHelper $uiConfig
     * @param ListingSyncConfigHelper $syncConfig
     * @param StoreManagerInterface $storeManager
     * @param CoveoLogger $logger
     */
    public function __construct(
        CategoryProvider $categories,
        ListingPageBuilder $builder,
        ListingPageApi $api,
        ConfigHelper $config,
        UiConfigHelper $uiConfig,
        ListingSyncConfigHelper $syncConfig,
        StoreManagerInterface $storeManager,
        CoveoLogger $logger
    ) {
        $this->categories = $categories;
        $this->builder = $builder;
        $this->api = $api;
        $this->config = $config;
        $this->uiConfig = $uiConfig;
        $this->syncConfig = $syncConfig;
        $this->storeManager = $storeManager;
        $this->logger = $logger;
    }

    /**
     * Work out what to create, update and delete. Reads Coveo, changes nothing.
     *
     * @param int $storeId
     * @return array{create: array, update: array, delete: array, unchanged: int, settings: array}
     * @throws LocalizedException
     */
    public function plan(int $storeId): array
    {
        $settings = $this->settings($storeId);

        $wanted = [];
        foreach ($this->categories->getCategories($storeId) as $category) {
            $wanted[$category['id']] = $this->builder->build(
                $category,
                $settings['prefix'],
                $settings['storeCode'],
                $settings['trackingId'],
                $settings['field']
            );
        }

        $existing = [];
        $all = $this->api->getAll($settings['baseUrl'], $settings['orgId'], $settings['apiKey'], $settings['trackingId']);
        foreach ($all as $page) {
            $id = $this->builder->parseOwnedCategoryId((string)($page['name'] ?? ''), $settings['prefix'], $settings['storeCode']);
            if ($id !== null) {
                $existing[$id] = $page;
            }
        }

        $plan = ['create' => [], 'update' => [], 'delete' => [], 'unchanged' => 0, 'settings' => $settings];
        foreach ($wanted as $categoryId => $page) {
            if (!isset($existing[$categoryId])) {
                $plan['create'][] = $page;
            } elseif ($this->builder->differs($existing[$categoryId], $page)) {
                $plan['update'][] = ['id' => $existing[$categoryId]['id']] + $page;
            } else {
                $plan['unchanged']++;
            }
        }
        if ($settings['deleteOrphans']) {
            foreach ($existing as $categoryId => $page) {
                if (!isset($wanted[$categoryId]) && !empty($page['id'])) {
                    $plan['delete'][] = ['id' => $page['id'], 'name' => $page['name'] ?? ''];
                }
            }
        }
        return $plan;
    }

    /**
     * Send a plan to Coveo.
     *
     * @param array $plan From plan()
     * @return void
     * @throws LocalizedException
     */
    public function apply(array $plan): void
    {
        $s = $plan['settings'];
        if ($plan['create']) {
            $this->api->bulkCreate($s['baseUrl'], $s['orgId'], $s['apiKey'], $plan['create']);
        }
        if ($plan['update']) {
            $this->api->bulkUpdate($s['baseUrl'], $s['orgId'], $s['apiKey'], $plan['update']);
        }
        if ($plan['delete']) {
            $this->api->bulkDelete($s['baseUrl'], $s['orgId'], $s['apiKey'], array_column($plan['delete'], 'id'));
        }
        $this->logger->info(sprintf(
            'Coveo listing sync for store %s: %d created, %d updated, %d deleted, %d unchanged.',
            $s['storeCode'],
            count($plan['create']),
            count($plan['update']),
            count($plan['delete']),
            $plan['unchanged']
        ));
    }

    /**
     * @param int $storeId
     * @return array
     * @throws LocalizedException
     */
    private function settings(int $storeId): array
    {
        if (!$this->syncConfig->isEnabled($storeId)) {
            throw new LocalizedException(__('Listing page sync is not enabled for this store view.'));
        }
        if ($this->uiConfig->isSampleMode($storeId)) {
            throw new LocalizedException(__('Listing page sync cannot run in sample mode.'));
        }
        $settings = [
            'storeCode' => (string)$this->storeManager->getStore($storeId)->getCode(),
            'baseUrl' => (string)$this->config->getPlatformUrl($storeId),
            'orgId' => (string)$this->config->getOrganizationId($storeId),
            'apiKey' => $this->syncConfig->getApiKey($storeId),
            'trackingId' => $this->uiConfig->getTrackingId($storeId),
            'field' => $this->syncConfig->getCategoryField($storeId),
            'prefix' => $this->syncConfig->getNamePrefix($storeId),
            'deleteOrphans' => $this->syncConfig->shouldDeleteOrphans($storeId),
        ];
        foreach (['baseUrl' => 'Platform URL', 'orgId' => 'Organization ID',
                     'apiKey' => 'Merchandising Hub API Key', 'trackingId' => 'Tracking ID'] as $key => $label) {
            if ($settings[$key] === '') {
                throw new LocalizedException(__('Missing setting: %1.', $label));
            }
        }
        return $settings;
    }
}
