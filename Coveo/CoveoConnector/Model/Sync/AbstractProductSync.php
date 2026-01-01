<?php
/**
 * Abstract Product Sync - Shared logic for all sync operations
 *
 * @category: Magento
 * @package: Coveo/CoveoConnector
 * @copyright: Copyright © 2025 Magento, Inc. All rights reserved.
 * See COPYING.txt for license details.
 * @author: Perficient and Coveo
 * @keywords: Module Coveo_CoveoConnector
 */

namespace Coveo\CoveoConnector\Model\Sync;

use Coveo\CoveoConnector\Api\Constants;
use Coveo\CoveoConnector\Helper\Config\ConfigHelper;
use Coveo\CoveoConnector\Helper\Email\EmailHelper;
use Coveo\CoveoConnector\Helper\Sync\CoveoSyncUploader;
use Coveo\CoveoConnector\Helper\Sync\StreamProcessor;
use Coveo\CoveoConnector\Helper\Sync\SyncTableHelper;
use Coveo\CoveoConnector\Logger\Logger as CoveoLogger;
use Coveo\CoveoConnector\Model\CoveoStreamApi;
use Coveo\CoveoConnector\Model\SyncProgress;

/**
 * Abstract class providing shared functionality for product sync operations.
 *
 * Contains common dependencies, lock handling patterns, and error handling
 * used by both StoreLevelProductSync and SharedCatalogProductSync.
 */
abstract class AbstractProductSync
{
    /**
     * @var ConfigHelper
     */
    protected $configHelper;

    /**
     * @var CoveoLogger
     */
    protected $coveoLogger;

    /**
     * @var SyncProgress
     */
    protected $syncProgress;

    /**
     * @var EmailHelper
     */
    protected $emailHelper;

    /**
     * @var CoveoStreamApi
     */
    protected $coveoStreamApi;

    /**
     * @var SyncTableHelper
     */
    protected $syncTableHelper;

    /**
     * @var CoveoSyncUploader
     */
    protected $coveoSyncUploader;

    /**
     * @var StreamProcessor
     */
    protected $streamProcessor;

    /**
     * @param ConfigHelper $configHelper
     * @param CoveoLogger $coveoLogger
     * @param SyncProgress $syncProgress
     * @param EmailHelper $emailHelper
     * @param CoveoStreamApi $coveoStreamApi
     * @param SyncTableHelper $syncTableHelper
     * @param CoveoSyncUploader $coveoSyncUploader
     * @param StreamProcessor $streamProcessor
     */
    public function __construct(
        ConfigHelper $configHelper,
        CoveoLogger $coveoLogger,
        SyncProgress $syncProgress,
        EmailHelper $emailHelper,
        CoveoStreamApi $coveoStreamApi,
        SyncTableHelper $syncTableHelper,
        CoveoSyncUploader $coveoSyncUploader,
        StreamProcessor $streamProcessor
    ) {
        $this->configHelper = $configHelper;
        $this->coveoLogger = $coveoLogger;
        $this->syncProgress = $syncProgress;
        $this->emailHelper = $emailHelper;
        $this->coveoStreamApi = $coveoStreamApi;
        $this->syncTableHelper = $syncTableHelper;
        $this->coveoSyncUploader = $coveoSyncUploader;
        $this->streamProcessor = $streamProcessor;
    }

    /**
     * Check if the module is enabled.
     *
     * @return bool
     */
    protected function isModuleEnabled(): bool
    {
        return (bool) $this->configHelper->isActive();
    }

    /**
     * Log and notify about a configuration error.
     *
     * @param string $message
     * @return void
     */
    protected function logConfigError(string $message): void
    {
        $this->coveoLogger->info(__($message));
    }

    /**
     * Handle exception with logging and email notification.
     *
     * @param \Exception $e
     * @return void
     */
    protected function handleException(\Exception $e): void
    {
        $this->coveoLogger->error($e->getMessage());
        $this->emailHelper->sendEmail($e->getMessage(), Constants::ERROR, null);
    }

    /**
     * Get common API configuration.
     *
     * @param int|null $storeId
     * @return array{apiKey: string|null, sourceId: string|null, apiUrl: string|null, organizationId: string|null}
     */
    protected function getApiConfig(?int $storeId = null): array
    {
        return [
            'apiKey' => $this->configHelper->getApiKey(),
            'sourceId' => $this->configHelper->getSourceId(),
            'apiUrl' => $this->configHelper->getCategoryApiUrl($storeId),
            'organizationId' => $this->configHelper->getOrganizationId($storeId),
        ];
    }

    /**
     * Check if API credentials are configured.
     *
     * @param string|null $apiKey
     * @param string|null $sourceId
     * @return bool
     */
    protected function hasValidCredentials(?string $apiKey, ?string $sourceId): bool
    {
        return !empty($apiKey) && !empty($sourceId);
    }
}
