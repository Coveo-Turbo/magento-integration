<?php
/**
 * Frontend endpoint that returns a short-lived Coveo search token.
 * URL: /coveoui/token
 *
 * @category: Magento
 * @package: Coveo/CoveoConnector
 * @author: Perficient and Coveo
 */

namespace Coveo\CoveoConnector\Controller\Token;

use Coveo\CoveoConnector\Helper\Config\ConfigHelper;
use Coveo\CoveoConnector\Helper\Config\UiConfigHelper;
use Coveo\CoveoConnector\Model\SearchToken;
use Magento\Framework\App\Action\HttpGetActionInterface;
use Magento\Framework\Controller\Result\Json;
use Magento\Framework\Controller\Result\JsonFactory;
use Magento\Framework\Exception\LocalizedException;
use Magento\Store\Model\StoreManagerInterface;

class Index implements HttpGetActionInterface
{
    /**
     * @var JsonFactory
     */
    private $jsonFactory;

    /**
     * @var SearchToken
     */
    private $searchToken;

    /**
     * @var ConfigHelper
     */
    private $configHelper;

    /**
     * @var UiConfigHelper
     */
    private $uiConfig;

    /**
     * @var StoreManagerInterface
     */
    private $storeManager;

    /**
     * @param JsonFactory $jsonFactory
     * @param SearchToken $searchToken
     * @param ConfigHelper $configHelper
     * @param UiConfigHelper $uiConfig
     * @param StoreManagerInterface $storeManager
     */
    public function __construct(
        JsonFactory $jsonFactory,
        SearchToken $searchToken,
        ConfigHelper $configHelper,
        UiConfigHelper $uiConfig,
        StoreManagerInterface $storeManager
    ) {
        $this->jsonFactory = $jsonFactory;
        $this->searchToken = $searchToken;
        $this->configHelper = $configHelper;
        $this->uiConfig = $uiConfig;
        $this->storeManager = $storeManager;
    }

    /**
     * @return Json
     */
    public function execute()
    {
        $result = $this->jsonFactory->create();
        $result->setHeader('Cache-Control', 'no-store, no-cache, must-revalidate', true);
        $result->setHeader('Pragma', 'no-cache', true);

        $storeId = $this->storeManager->getStore()->getId();

        if (!$this->configHelper->isActive() || !$this->uiConfig->isUiEnabled($storeId)) {
            return $result->setHttpResponseCode(404)->setData(['error' => 'disabled']);
        }

        try {
            return $result->setData($this->searchToken->create($storeId));
        } catch (LocalizedException $e) {
            return $result->setHttpResponseCode(503)->setData(['error' => 'unavailable']);
        }
    }
}
