<?php
/**
 * Reads the "Listing Page Sync (Merchandising Hub)" settings.
 *
 * @category: Magento
 * @package: Coveo/CoveoConnector
 * @author: Perficient and Coveo
 */

namespace Coveo\CoveoConnector\Helper\Config;

use Magento\Framework\App\Config\ScopeConfigInterface;
use Magento\Framework\Encryption\EncryptorInterface;
use Magento\Store\Model\ScopeInterface;

class ListingSyncConfigHelper
{
    const XML_PATH_ENABLE = 'coveoconnector/listing_sync_tab/enable_listing_sync';
    const XML_PATH_API_KEY = 'coveoconnector/listing_sync_tab/merch_api_key';
    const XML_PATH_CATEGORY_FIELD = 'coveoconnector/listing_sync_tab/category_field';
    const XML_PATH_NAME_PREFIX = 'coveoconnector/listing_sync_tab/name_prefix';
    const XML_PATH_DELETE_ORPHANS = 'coveoconnector/listing_sync_tab/delete_orphans';

    const DEFAULT_CATEGORY_FIELD = 'ec_category';
    const DEFAULT_NAME_PREFIX = 'Magento';

    /**
     * @var ScopeConfigInterface
     */
    private $scopeConfig;

    /**
     * @var EncryptorInterface
     */
    private $encryptor;

    /**
     * @param ScopeConfigInterface $scopeConfig
     * @param EncryptorInterface $encryptor
     */
    public function __construct(ScopeConfigInterface $scopeConfig, EncryptorInterface $encryptor)
    {
        $this->scopeConfig = $scopeConfig;
        $this->encryptor = $encryptor;
    }

    /**
     * @param int|string|null $storeId
     * @return bool
     */
    public function isEnabled($storeId = null): bool
    {
        return (bool)$this->getValue(self::XML_PATH_ENABLE, $storeId);
    }

    /**
     * @param int|string|null $storeId
     * @return string
     */
    public function getApiKey($storeId = null): string
    {
        $value = (string)$this->getValue(self::XML_PATH_API_KEY, $storeId);
        return $value === '' ? '' : (string)$this->encryptor->decrypt($value);
    }

    /**
     * Coveo field names are lower case letters, digits and underscores.
     *
     * @param int|string|null $storeId
     * @return string
     */
    public function getCategoryField($storeId = null): string
    {
        $field = strtolower(trim((string)$this->getValue(self::XML_PATH_CATEGORY_FIELD, $storeId)));
        return preg_match('/^[a-z][a-z0-9_]*$/', $field) ? $field : self::DEFAULT_CATEGORY_FIELD;
    }

    /**
     * @param int|string|null $storeId
     * @return string
     */
    public function getNamePrefix($storeId = null): string
    {
        $prefix = trim((string)$this->getValue(self::XML_PATH_NAME_PREFIX, $storeId));
        return $prefix === '' ? self::DEFAULT_NAME_PREFIX : $prefix;
    }

    /**
     * @param int|string|null $storeId
     * @return bool
     */
    public function shouldDeleteOrphans($storeId = null): bool
    {
        return (bool)$this->getValue(self::XML_PATH_DELETE_ORPHANS, $storeId);
    }

    /**
     * @param string $path
     * @param int|string|null $storeId
     * @return mixed
     */
    private function getValue(string $path, $storeId)
    {
        return $this->scopeConfig->getValue($path, ScopeInterface::SCOPE_STORE, $storeId);
    }
}
