<?php
/**
 * ConfigHelper Unit Test
 */

namespace Coveo\CoveoConnector\Test\Unit\Helper\Config;

use Coveo\CoveoConnector\Helper\Config\ConfigHelper;
use Magento\Framework\App\Config\ScopeConfigInterface;
use Magento\Framework\Encryption\EncryptorInterface;
use Magento\Store\Model\ScopeInterface;
use Magento\Store\Model\StoreManagerInterface;
use PHPUnit\Framework\TestCase;

class ConfigHelperTest extends TestCase
{
    /**
     * @var ConfigHelper
     */
    private $configHelper;

    /**
     * @var ScopeConfigInterface|\PHPUnit\Framework\MockObject\MockObject
     */
    private $scopeConfigMock;

    /**
     * @var EncryptorInterface|\PHPUnit\Framework\MockObject\MockObject
     */
    private $encryptorMock;

    /**
     * @var StoreManagerInterface|\PHPUnit\Framework\MockObject\MockObject
     */
    private $storeManagerMock;

    protected function setUp(): void
    {
        $this->scopeConfigMock = $this->createMock(ScopeConfigInterface::class);
        $this->encryptorMock = $this->createMock(EncryptorInterface::class);
        $this->storeManagerMock = $this->createMock(StoreManagerInterface::class);

        $this->configHelper = new ConfigHelper(
            $this->scopeConfigMock,
            $this->encryptorMock,
            $this->storeManagerMock
        );
    }

    public function testIsActiveReturnsTrue(): void
    {
        $this->scopeConfigMock->expects($this->once())
            ->method('getValue')
            ->with(ConfigHelper::XML_PATH_ENABLE, ScopeInterface::SCOPE_STORE)
            ->willReturn('1');

        $this->assertTrue((bool)$this->configHelper->isActive());
    }

    public function testIsActiveReturnsFalse(): void
    {
        $this->scopeConfigMock->expects($this->once())
            ->method('getValue')
            ->with(ConfigHelper::XML_PATH_ENABLE, ScopeInterface::SCOPE_STORE)
            ->willReturn('0');

        $this->assertFalse((bool)$this->configHelper->isActive());
    }

    public function testGetDebugModeReturnsTrue(): void
    {
        $this->scopeConfigMock->expects($this->once())
            ->method('getValue')
            ->with(ConfigHelper::XML_PATH_DEBUG_MODE, ScopeInterface::SCOPE_STORE)
            ->willReturn('1');

        $this->assertEquals('1', $this->configHelper->getDebugMode());
    }

    public function testGetDebugModeReturnsFalse(): void
    {
        $this->scopeConfigMock->expects($this->once())
            ->method('getValue')
            ->with(ConfigHelper::XML_PATH_DEBUG_MODE, ScopeInterface::SCOPE_STORE)
            ->willReturn('0');

        $this->assertEquals('0', $this->configHelper->getDebugMode());
    }

    public function testGetApiKey(): void
    {
        $encryptedKey = 'encrypted_api_key';
        $decryptedKey = 'decrypted_api_key';

        // getApiKey uses default scope (no scope parameter)
        $this->scopeConfigMock->expects($this->once())
            ->method('getValue')
            ->with(ConfigHelper::XML_PATH_API_KEY)
            ->willReturn($encryptedKey);

        $this->encryptorMock->expects($this->once())
            ->method('decrypt')
            ->with($encryptedKey)
            ->willReturn($decryptedKey);

        $this->assertEquals($decryptedKey, $this->configHelper->getApiKey());
    }

    public function testGetOrganizationId(): void
    {
        $orgId = 'test-org-id';

        // getOrganizationId uses SCOPE_STORE
        $this->scopeConfigMock->expects($this->once())
            ->method('getValue')
            ->with(ConfigHelper::XML_PATH_ORGANIZATION_ID, ScopeInterface::SCOPE_STORE, null)
            ->willReturn($orgId);

        $this->assertEquals($orgId, $this->configHelper->getOrganizationId());
    }

    public function testGetSourceId(): void
    {
        $sourceId = 'test-source-id';

        // getSourceId uses default scope (no scope parameter)
        $this->scopeConfigMock->expects($this->once())
            ->method('getValue')
            ->with(ConfigHelper::XML_PATH_SOURCE_ID)
            ->willReturn($sourceId);

        $this->assertEquals($sourceId, $this->configHelper->getSourceId());
    }

    public function testGetTestProductLimitReturnsValue(): void
    {
        $this->scopeConfigMock->expects($this->once())
            ->method('getValue')
            ->with(ConfigHelper::XML_PATH_TEST_PRODUCT_LIMIT, ScopeConfigInterface::SCOPE_TYPE_DEFAULT)
            ->willReturn('100');

        $this->assertEquals(100, $this->configHelper->getTestProductLimit());
    }

    public function testGetTestProductLimitReturnsNullWhenEmpty(): void
    {
        $this->scopeConfigMock->expects($this->once())
            ->method('getValue')
            ->with(ConfigHelper::XML_PATH_TEST_PRODUCT_LIMIT, ScopeConfigInterface::SCOPE_TYPE_DEFAULT)
            ->willReturn(null);

        $this->assertNull($this->configHelper->getTestProductLimit());
    }

    public function testGetPrimaryStoreId(): void
    {
        $storeId = '1';

        $this->scopeConfigMock->expects($this->once())
            ->method('getValue')
            ->with(ConfigHelper::XML_PATH_PRIMARY_STORE_VIEW, ScopeConfigInterface::SCOPE_TYPE_DEFAULT)
            ->willReturn($storeId);

        $this->assertEquals($storeId, $this->configHelper->getPrimaryStoreId());
    }

    public function testGetProductAttributes(): void
    {
        $attributes = 'name,sku,price,description';

        $this->scopeConfigMock->expects($this->once())
            ->method('getValue')
            ->with(ConfigHelper::XML_PATH_PRODUCT_ATTRIBUTE_CODE, ScopeInterface::SCOPE_STORE, null)
            ->willReturn($attributes);

        $this->assertEquals($attributes, $this->configHelper->getProductAttributes());
    }

    public function testGetCategoryApiUrl(): void
    {
        $apiUrl = 'https://api.coveo.com/';

        $this->scopeConfigMock->expects($this->once())
            ->method('getValue')
            ->with(ConfigHelper::XML_PATH_CATEGORY_API_KEY, ScopeInterface::SCOPE_STORE, null)
            ->willReturn($apiUrl);

        $this->assertEquals($apiUrl, $this->configHelper->getCategoryApiUrl());
    }

    public function testGetFullSyncBatch(): void
    {
        $batchSize = '500';

        $this->scopeConfigMock->expects($this->once())
            ->method('getValue')
            ->with(ConfigHelper::XML_PATH_FULL_SYNC_BATCH, ScopeInterface::SCOPE_STORE, null)
            ->willReturn($batchSize);

        $this->assertSame(500, $this->configHelper->getFullSyncBatch());
    }

    public function testGetFullSyncBatchDefaultsTo500WhenNull(): void
    {
        $this->scopeConfigMock->expects($this->once())
            ->method('getValue')
            ->with(ConfigHelper::XML_PATH_FULL_SYNC_BATCH, ScopeInterface::SCOPE_STORE, null)
            ->willReturn(null);

        $this->assertSame(500, $this->configHelper->getFullSyncBatch());
    }

    public function testGetDeltaSyncBatch(): void
    {
        $batchSize = '500';

        $this->scopeConfigMock->expects($this->once())
            ->method('getValue')
            ->with(ConfigHelper::XML_PATH_DELTA_SYNC_BATCH, ScopeInterface::SCOPE_STORE, null)
            ->willReturn($batchSize);

        $this->assertSame(500, $this->configHelper->getDeltaSyncBatch());
    }

    public function testGetDeltaSyncBatchDefaultsTo500WhenNull(): void
    {
        $this->scopeConfigMock->expects($this->once())
            ->method('getValue')
            ->with(ConfigHelper::XML_PATH_DELTA_SYNC_BATCH, ScopeInterface::SCOPE_STORE, null)
            ->willReturn(null);

        $this->assertSame(500, $this->configHelper->getDeltaSyncBatch());
    }

    public function testGetUseProductVariantsReturnsTrue(): void
    {
        $this->scopeConfigMock->expects($this->once())
            ->method('getValue')
            ->with(ConfigHelper::XML_PATH_USE_PRODUCT_VARIANTS, ScopeConfigInterface::SCOPE_TYPE_DEFAULT)
            ->willReturn('1');

        $this->assertTrue($this->configHelper->getUseProductVariants());
    }

    public function testFieldPrefixDefaultsToEc(): void
    {
        $this->scopeConfigMock->method('getValue')->willReturn(null);
        $this->assertSame('ec_', $this->configHelper->getFieldPrefix());
    }

    public function testFieldPrefixUsesConfiguredValue(): void
    {
        $this->scopeConfigMock->expects($this->once())
            ->method('getValue')
            ->with(ConfigHelper::XML_PATH_FIELD_PREFIX, ScopeConfigInterface::SCOPE_TYPE_DEFAULT)
            ->willReturn(' CAT_ ');

        $this->assertSame('cat_', $this->configHelper->getFieldPrefix());
    }

    /**
     * @dataProvider invalidPrefixProvider
     */
    public function testInvalidFieldPrefixFallsBackToEc(string $value): void
    {
        $this->scopeConfigMock->method('getValue')->willReturn($value);
        $this->assertSame('ec_', $this->configHelper->getFieldPrefix());
    }

    public function invalidPrefixProvider(): array
    {
        return [
            'no trailing underscore' => ['ec'],
            'starts with digit' => ['1ec_'],
            'space' => ['my prefix_'],
            'empty' => [''],
            'only underscore' => ['_'],
        ];
    }
}
