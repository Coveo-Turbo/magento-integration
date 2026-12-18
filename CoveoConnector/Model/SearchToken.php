<?php
/**
 * Creates short-lived Coveo search tokens for the storefront UI.
 *
 * @category: Magento
 * @package: Coveo/CoveoConnector
 * @author: Perficient and Coveo
 */

namespace Coveo\CoveoConnector\Model;

use Coveo\CoveoConnector\Helper\Config\ConfigHelper;
use Coveo\CoveoConnector\Helper\Config\UiConfigHelper;
use Coveo\CoveoConnector\Logger\Logger as CoveoLogger;
use Magento\Framework\Exception\LocalizedException;
use Magento\Framework\HTTP\Client\Curl;
use Magento\Framework\Serialize\Serializer\Json;

/**
 * Calls the Coveo Search token endpoint. The API key stays on the server.
 */
class SearchToken
{
    /**
     * @var Curl
     */
    private $curl;

    /**
     * @var ConfigHelper
     */
    private $configHelper;

    /**
     * @var UiConfigHelper
     */
    private $uiConfig;

    /**
     * @var Json
     */
    private $json;

    /**
     * @var CoveoLogger
     */
    private $logger;

    /**
     * @param Curl $curl
     * @param ConfigHelper $configHelper
     * @param UiConfigHelper $uiConfig
     * @param Json $json
     * @param CoveoLogger $logger
     */
    public function __construct(
        Curl $curl,
        ConfigHelper $configHelper,
        UiConfigHelper $uiConfig,
        Json $json,
        CoveoLogger $logger
    ) {
        $this->curl = $curl;
        $this->configHelper = $configHelper;
        $this->uiConfig = $uiConfig;
        $this->json = $json;
        $this->logger = $logger;
    }

    /**
     * Create a search token for a store view.
     *
     * @param int|string $storeId
     * @return array{token: string, expiresIn: int}
     * @throws LocalizedException
     */
    public function create($storeId): array
    {
        if ($this->uiConfig->isSampleMode($storeId)) {
            return ['token' => UiConfigHelper::SAMPLE_ACCESS_TOKEN, 'expiresIn' => 0];
        }

        $platformUrl = rtrim((string)$this->configHelper->getPlatformUrl($storeId), '/');
        $orgId = (string)$this->configHelper->getOrganizationId($storeId);
        $apiKey = $this->uiConfig->getSearchApiKey($storeId);

        if ($platformUrl === '' || $orgId === '' || $apiKey === '') {
            throw new LocalizedException(__('Coveo storefront UI is not fully configured.'));
        }

        $lifetime = $this->uiConfig->getTokenLifetime($storeId);
        // userIds is required by the API. Shoppers are anonymous: no identity is impersonated.
        $payload = [
            'userIds' => [['name' => 'anonymous', 'provider' => 'Email Security Provider', 'type' => 'User']],
            'validFor' => $lifetime * 1000,
        ];
        $hub = $this->uiConfig->getSearchHub($storeId);
        if ($hub !== '') {
            $payload['searchHub'] = $hub;
        }

        $url = $platformUrl . '/rest/search/v2/token?organizationId=' . rawurlencode($orgId);

        // The Curl client is shared, so send every header explicitly.
        $this->curl->setOption(CURLOPT_CUSTOMREQUEST, null);
        $this->curl->setOption(CURLOPT_TIMEOUT, 10);
        $this->curl->setHeaders([
            'Authorization' => 'Bearer ' . $apiKey,
            'Content-Type' => 'application/json',
            'Accept' => 'application/json',
        ]);
        $this->curl->post($url, $this->json->serialize($payload));

        $status = $this->curl->getStatus();
        $body = $this->curl->getBody();

        if ($status < 200 || $status >= 300) {
            // Log the status and Coveo's error text only, never the request or the key.
            $this->logger->error('Coveo search token request failed with HTTP ' . $status . $this->errorText($body));
            throw new LocalizedException(__('Could not get a Coveo search token.'));
        }

        $data = $this->json->unserialize($body);
        if (empty($data['token']) || !is_string($data['token'])) {
            $this->logger->error('Coveo search token response had no token.');
            throw new LocalizedException(__('Could not get a Coveo search token.'));
        }

        return ['token' => $data['token'], 'expiresIn' => $lifetime];
    }

    /**
     * Error code and message from a Coveo error body, for the log.
     *
     * @param string $body
     * @return string
     */
    private function errorText(string $body): string
    {
        try {
            $data = $this->json->unserialize($body);
        } catch (\InvalidArgumentException $e) {
            return '';
        }
        if (!is_array($data)) {
            return '';
        }
        $text = trim(($data['errorCode'] ?? '') . ' ' . mb_substr((string)($data['message'] ?? ''), 0, 300));
        return $text === '' ? '' : ': ' . $text;
    }
}
