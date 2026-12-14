<?php
/**
 * Coveo Commerce API calls for listing pages (Merchandising Hub).
 * GET  /rest/organizations/{org}/commerce/v2/listings/pages           (getAll_1, Merchandising Hub - View)
 * POST /rest/organizations/{org}/commerce/v2/listings/pages/bulk-create (bulkCreate_1, Edit, max 100)
 * PUT  /rest/organizations/{org}/commerce/v2/listings/pages/bulk-update (bulkUpdate_1, Edit, max 100)
 * POST /rest/organizations/{org}/commerce/v2/listings/pages/bulk-delete (bulkDelete, Edit, max 100)
 *
 * @category: Magento
 * @package: Coveo/CoveoConnector
 * @author: Perficient and Coveo
 */

namespace Coveo\CoveoConnector\Model\Listing;

use Coveo\CoveoConnector\Logger\Logger as CoveoLogger;
use Magento\Framework\Exception\LocalizedException;
use Magento\Framework\HTTP\Client\Curl;
use Magento\Framework\Serialize\Serializer\Json;

class ListingPageApi
{
    const BATCH_SIZE = 100;
    const PAGE_SIZE = 1000;

    /**
     * @var Curl
     */
    private $curl;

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
     * @param Json $json
     * @param CoveoLogger $logger
     */
    public function __construct(Curl $curl, Json $json, CoveoLogger $logger)
    {
        $this->curl = $curl;
        $this->json = $json;
        $this->logger = $logger;
    }

    /**
     * All listing pages of a tracking ID.
     *
     * @param string $baseUrl Platform URL, for example https://platform.cloud.coveo.com
     * @param string $orgId
     * @param string $apiKey
     * @param string $trackingId
     * @return array
     * @throws LocalizedException
     */
    public function getAll(string $baseUrl, string $orgId, string $apiKey, string $trackingId): array
    {
        $pages = [];
        $page = 0;
        do {
            $url = $this->endpoint($baseUrl, $orgId) . '?' . http_build_query([
                'trackingId' => $trackingId,
                'page' => $page,
                'perPage' => self::PAGE_SIZE,
            ]);
            $data = $this->send('GET', $url, $apiKey);
            foreach ($data['items'] ?? [] as $item) {
                $pages[] = $item;
            }
            $page++;
        } while ($page < (int)($data['totalPages'] ?? 0));
        return $pages;
    }

    /**
     * @param string $baseUrl
     * @param string $orgId
     * @param string $apiKey
     * @param array $pages
     * @return void
     * @throws LocalizedException
     */
    public function bulkCreate(string $baseUrl, string $orgId, string $apiKey, array $pages): void
    {
        foreach (array_chunk($pages, self::BATCH_SIZE) as $chunk) {
            $this->send('POST', $this->endpoint($baseUrl, $orgId) . '/bulk-create', $apiKey, $chunk);
        }
    }

    /**
     * @param string $baseUrl
     * @param string $orgId
     * @param string $apiKey
     * @param array $pages Each with its id
     * @return void
     * @throws LocalizedException
     */
    public function bulkUpdate(string $baseUrl, string $orgId, string $apiKey, array $pages): void
    {
        foreach (array_chunk($pages, self::BATCH_SIZE) as $chunk) {
            $this->send('PUT', $this->endpoint($baseUrl, $orgId) . '/bulk-update', $apiKey, $chunk);
        }
    }

    /**
     * @param string $baseUrl
     * @param string $orgId
     * @param string $apiKey
     * @param string[] $ids
     * @return void
     * @throws LocalizedException
     */
    public function bulkDelete(string $baseUrl, string $orgId, string $apiKey, array $ids): void
    {
        foreach (array_chunk(array_values($ids), self::BATCH_SIZE) as $chunk) {
            $this->send('POST', $this->endpoint($baseUrl, $orgId) . '/bulk-delete', $apiKey, $chunk);
        }
    }

    /**
     * @param string $baseUrl
     * @param string $orgId
     * @return string
     */
    private function endpoint(string $baseUrl, string $orgId): string
    {
        return rtrim($baseUrl, '/') . '/rest/organizations/' . rawurlencode($orgId)
            . '/commerce/v2/listings/pages';
    }

    /**
     * @param string $method
     * @param string $url
     * @param string $apiKey
     * @param array|null $body
     * @return array
     * @throws LocalizedException
     */
    private function send(string $method, string $url, string $apiKey, ?array $body = null): array
    {
        // The Curl client is shared: reset the method and send every header.
        $this->curl->setOption(CURLOPT_CUSTOMREQUEST, $method === 'PUT' ? 'PUT' : null);
        $this->curl->setOption(CURLOPT_TIMEOUT, 60);
        $this->curl->setHeaders([
            'Authorization' => 'Bearer ' . $apiKey,
            'Content-Type' => 'application/json',
            'Accept' => 'application/json',
        ]);

        if ($method === 'GET') {
            $this->curl->get($url);
        } else {
            $this->curl->post($url, $this->json->serialize($body ?? []));
        }
        $this->curl->setOption(CURLOPT_CUSTOMREQUEST, null);

        $status = (int)$this->curl->getStatus();
        $raw = (string)$this->curl->getBody();
        if ($status < 200 || $status >= 300) {
            $error = $this->errorCode($raw);
            $this->logger->error("Coveo listing pages {$method} failed: HTTP {$status} {$error}");
            throw new LocalizedException(__('Coveo listing pages request failed: HTTP %1 %2', $status, $error));
        }
        if ($raw === '') {
            return [];
        }
        $data = $this->json->unserialize($raw);
        return is_array($data) ? $data : [];
    }

    /**
     * Error code and message from a Coveo error body (never the request).
     *
     * @param string $raw
     * @return string
     */
    private function errorCode(string $raw): string
    {
        try {
            $data = $this->json->unserialize($raw);
        } catch (\InvalidArgumentException $e) {
            return '';
        }
        if (!is_array($data)) {
            return '';
        }
        return trim(($data['errorCode'] ?? '') . ' ' . mb_substr((string)($data['message'] ?? ''), 0, 300));
    }
}
