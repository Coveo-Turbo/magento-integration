<?php
/**
 * Unit tests for Helper\Data
 * Tests configuration retrieval and utility methods
 */
namespace Coveo\CoveoConnector\Test\Unit\Helper;

use PHPUnit\Framework\TestCase;
use Coveo\CoveoConnector\Helper\Data;
use Coveo\CoveoConnector\Logger\Logger as CoveoLogger;
use Magento\Framework\App\Config\ScopeConfigInterface;
use Magento\Framework\Encryption\EncryptorInterface;
use Magento\Framework\TestFramework\Unit\Helper\ObjectManager;

class DataTest extends TestCase
{
    /**
     * @var Data
     */
    private $helper;

    /**
     * @var ScopeConfigInterface|\PHPUnit\Framework\MockObject\MockObject
     */
    private $scopeConfigMock;

    /**
     * @var EncryptorInterface|\PHPUnit\Framework\MockObject\MockObject
     */
    private $encryptorMock;

    /**
     * @var \Magento\Store\Model\StoreManagerInterface|\PHPUnit\Framework\MockObject\MockObject
     */
    private $storeManagerMock;

    /**
     * @var \Magento\Framework\Mail\Template\TransportBuilder|\PHPUnit\Framework\MockObject\MockObject
     */
    private $transportBuilderMock;

    /**
     * @var \Magento\Framework\Translate\Inline\StateInterface|\PHPUnit\Framework\MockObject\MockObject
     */
    private $inlineTranslationMock;

    /**
     * @var CoveoLogger|\PHPUnit\Framework\MockObject\MockObject
     */
    private $loggerMock;

    protected function setUp(): void
    {
        $this->scopeConfigMock = $this->createMock(ScopeConfigInterface::class);
        $this->encryptorMock = $this->createMock(EncryptorInterface::class);
        $this->storeManagerMock = $this->createMock(\Magento\Store\Model\StoreManagerInterface::class);
        $this->transportBuilderMock = $this->createMock(\Magento\Framework\Mail\Template\TransportBuilder::class);
        $this->inlineTranslationMock = $this->createMock(\Magento\Framework\Translate\Inline\StateInterface::class);
        $this->loggerMock = $this->createMock(CoveoLogger::class);

        $objectManager = new ObjectManager($this);

        // Create helper with minimal required dependencies
        // Helpers are explicitly set to null to test fallback behavior
        $this->helper = $objectManager->getObject(
            Data::class,
            [
                'scopeConfig' => $this->scopeConfigMock,
                'encryptor' => $this->encryptorMock,
                'storeManager' => $this->storeManagerMock,
                'transportBuilder' => $this->transportBuilderMock,
                'inlineTranslation' => $this->inlineTranslationMock,
                'coveoLogger' => $this->loggerMock,
                'categoryFilterHelper' => null,
                'categoryCacheHelper' => null,
                'dictionaryHelper' => null,
                'stockHelper' => null,
                'attributeCacheHelper' => null,
                'parentProductHelper' => null,
                'productUrlHelper' => null,
                'productCollectionHelper' => null
            ]
        );
    }

    public function testIsActiveReturnsTrueWhenConfigured()
    {
        $this->scopeConfigMock
            ->expects($this->once())
            ->method('getValue')
            ->with(Data::XML_PATH_ENABLE)
            ->willReturn('1');

        $result = $this->helper->isActive();

        $this->assertEquals('1', $result);
    }

    public function testIsActiveReturnsFalseWhenNotConfigured()
    {
        $this->scopeConfigMock
            ->expects($this->once())
            ->method('getValue')
            ->with(Data::XML_PATH_ENABLE)
            ->willReturn('0');

        $result = $this->helper->isActive();

        $this->assertEquals('0', $result);
    }

    public function testGetPlatformUrlReturnsConfigValue()
    {
        $expectedUrl = 'https://api.cloud.coveo.com/push/v1/';

        $this->scopeConfigMock
            ->expects($this->once())
            ->method('getValue')
            ->with(Data::XML_PATH_PLATFORM_URL)
            ->willReturn($expectedUrl);

        $result = $this->helper->getPlatformUrl();

        $this->assertEquals($expectedUrl, $result);
    }

    public function testGetDebugModeReturnsConfigValue()
    {
        $this->scopeConfigMock
            ->expects($this->once())
            ->method('getValue')
            ->with(Data::XML_PATH_DEBUG_MODE)
            ->willReturn('1');

        $result = $this->helper->getDebugMode();

        $this->assertEquals('1', $result);
    }

    public function testGetTestProductLimitReturnsZeroWhenNotSet()
    {
        $this->scopeConfigMock
            ->expects($this->once())
            ->method('getValue')
            ->with(Data::XML_PATH_TEST_PRODUCT_LIMIT)
            ->willReturn(null);

        $result = $this->helper->getTestProductLimit();

        $this->assertNull($result);
    }

    public function testGetTestProductLimitReturnsConfiguredValue()
    {
        $this->scopeConfigMock
            ->expects($this->once())
            ->method('getValue')
            ->with(Data::XML_PATH_TEST_PRODUCT_LIMIT)
            ->willReturn('100');

        $result = $this->helper->getTestProductLimit();

        $this->assertEquals(100, $result);
    }

    /**
     * Test getApiKey returns decrypted API key
     */
    public function testGetApiKeyReturnsDecryptedValue()
    {
        $encryptedKey = 'encrypted_api_key_value';
        $decryptedKey = 'xx1234-5678-api-key';

        $this->scopeConfigMock
            ->expects($this->once())
            ->method('getValue')
            ->with(Data::XML_PATH_API_KEY)
            ->willReturn($encryptedKey);

        $this->encryptorMock
            ->expects($this->once())
            ->method('decrypt')
            ->with($encryptedKey)
            ->willReturn($decryptedKey);

        $result = $this->helper->getApiKey();

        $this->assertEquals($decryptedKey, $result);
    }

    /**
     * Test getOrganizationId returns config value
     */
    public function testGetOrganizationIdReturnsConfigValue()
    {
        $expectedOrgId = 'myorganizationid123';

        $this->scopeConfigMock
            ->expects($this->once())
            ->method('getValue')
            ->with(Data::XML_PATH_ORGANIZATION_ID)
            ->willReturn($expectedOrgId);

        $result = $this->helper->getOrganizationId();

        $this->assertEquals($expectedOrgId, $result);
    }

    /**
     * Test getSourceId returns config value
     */
    public function testGetSourceIdReturnsConfigValue()
    {
        $expectedSourceId = 'my-source-id-abc123';

        $this->scopeConfigMock
            ->expects($this->once())
            ->method('getValue')
            ->with(Data::XML_PATH_SOURCE_ID)
            ->willReturn($expectedSourceId);

        $result = $this->helper->getSourceId();

        $this->assertEquals($expectedSourceId, $result);
    }

    /**
     * Test getCategoryApiUrl returns config value
     */
    public function testGetCategoryApiUrlReturnsConfigValue()
    {
        $expectedUrl = 'https://api.cloud.coveo.com/push/v1/';

        $this->scopeConfigMock
            ->expects($this->once())
            ->method('getValue')
            ->with(Data::XML_PATH_CATEGORY_API_KEY)
            ->willReturn($expectedUrl);

        $result = $this->helper->getCategoryApiUrl();

        $this->assertEquals($expectedUrl, $result);
    }

    /**
     * Test getFullSyncStoreLevelBatch returns config value
     */
    public function testGetFullSyncStoreLevelBatchReturnsConfigValue()
    {
        $expectedBatchSize = 100;

        $this->scopeConfigMock
            ->expects($this->once())
            ->method('getValue')
            ->with(Data::XML_PATH_FULL_SYNC_STORE_LEVEL_BATCH)
            ->willReturn($expectedBatchSize);

        $result = $this->helper->getFullSyncStoreLevelBatch();

        $this->assertEquals($expectedBatchSize, $result);
    }

    /**
     * Test getDeltaSyncStoreLevelBatch returns config value
     */
    public function testGetDeltaSyncStoreLevelBatchReturnsConfigValue()
    {
        $expectedBatchSize = 50;

        $this->scopeConfigMock
            ->expects($this->once())
            ->method('getValue')
            ->with(Data::XML_PATH_DELTA_SYNC_STORE_LEVEL_BATCH)
            ->willReturn($expectedBatchSize);

        $result = $this->helper->getDeltaSyncStoreLevelBatch();

        $this->assertEquals($expectedBatchSize, $result);
    }

    /**
     * Test getEnableEmailDelta returns config value
     */
    public function testGetEnableEmailDeltaReturnsConfigValue()
    {
        $this->scopeConfigMock
            ->expects($this->once())
            ->method('getValue')
            ->with(Data::XML_PATH_ENABLE_EMAIL_DELTA)
            ->willReturn('1');

        $result = $this->helper->getEnableEmailDelta();

        $this->assertEquals('1', $result);
    }

    /**
     * Test getEmailTemplateId returns config value
     */
    public function testGetEmailTemplateIdReturnsConfigValue()
    {
        $expectedTemplateId = 'coveo_template_1';

        $this->scopeConfigMock
            ->expects($this->once())
            ->method('getValue')
            ->with(Data::XML_PATH_EMAIL_TEMPLATE)
            ->willReturn($expectedTemplateId);

        $result = $this->helper->getEmailTemplateId();

        $this->assertEquals($expectedTemplateId, $result);
    }

    /**
     * Test getEmailSenderName returns config value
     */
    public function testGetEmailSenderNameReturnsConfigValue()
    {
        $expectedName = 'Coveo Sync Service';

        $this->scopeConfigMock
            ->expects($this->once())
            ->method('getValue')
            ->with(Data::XML_PATH_EMAIL_SENDER_NAME)
            ->willReturn($expectedName);

        $result = $this->helper->getEmailSenderName();

        $this->assertEquals($expectedName, $result);
    }

    /**
     * Test getSenderEmailAddress returns config value
     */
    public function testGetSenderEmailAddressReturnsConfigValue()
    {
        $expectedEmail = 'coveo@example.com';

        $this->scopeConfigMock
            ->expects($this->once())
            ->method('getValue')
            ->with(Data::XML_PATH_EMAIL_SENDER_EMAIL)
            ->willReturn($expectedEmail);

        $result = $this->helper->getSenderEmailAddress();

        $this->assertEquals($expectedEmail, $result);
    }

    /**
     * Test getReceiverEmailAddress returns config value
     */
    public function testGetReceiverEmailAddressReturnsConfigValue()
    {
        $expectedEmail = 'admin@example.com,support@example.com';

        $this->scopeConfigMock
            ->expects($this->once())
            ->method('getValue')
            ->with(Data::XML_PATH_EMAIL_RECEIVER_EMAIL)
            ->willReturn($expectedEmail);

        $result = $this->helper->getReceiverEmailAddress();

        $this->assertEquals($expectedEmail, $result);
    }

    /**
     * Test getPrimaryStoreId returns configured store
     */
    public function testGetPrimaryStoreIdReturnsConfiguredStore()
    {
        $expectedStoreId = 2;

        $this->scopeConfigMock
            ->expects($this->once())
            ->method('getValue')
            ->with(Data::XML_PATH_PRIMARY_STORE_VIEW)
            ->willReturn($expectedStoreId);

        $result = $this->helper->getPrimaryStoreId();

        $this->assertEquals($expectedStoreId, $result);
    }

    /**
     * Test getPrimaryStoreId returns first available store when not configured
     * Note: StoreManager::getStores() excludes admin store (ID 0) by default
     */
    public function testGetPrimaryStoreIdReturnsFirstStoreWhenNotConfigured()
    {
        $this->scopeConfigMock
            ->expects($this->once())
            ->method('getValue')
            ->with(Data::XML_PATH_PRIMARY_STORE_VIEW)
            ->willReturn(null);

        $storeMock = $this->createMock(\Magento\Store\Api\Data\StoreInterface::class);
        $storeMock->method('getId')->willReturn(1);

        $this->storeManagerMock
            ->expects($this->once())
            ->method('getStores')
            ->willReturn([$storeMock]);

        $result = $this->helper->getPrimaryStoreId();

        $this->assertEquals(1, $result);
    }

    /**
     * Test getSendEmail skips sending when config incomplete
     */
    public function testGetSendEmailSkipsWhenConfigIncomplete()
    {
        $storeMock = $this->createMock(\Magento\Store\Api\Data\StoreInterface::class);
        $storeMock->method('getId')->willReturn(1);

        $this->storeManagerMock
            ->expects($this->once())
            ->method('getStore')
            ->willReturn($storeMock);

        // Missing sender name (returns empty)
        $this->scopeConfigMock
            ->method('getValue')
            ->willReturnMap([
                [Data::XML_PATH_EMAIL_SENDER_EMAIL, \Magento\Store\Model\ScopeInterface::SCOPE_STORE, null, 'sender@example.com'],
                [Data::XML_PATH_EMAIL_SENDER_NAME, \Magento\Store\Model\ScopeInterface::SCOPE_STORE, null, ''],
                [Data::XML_PATH_EMAIL_TEMPLATE, \Magento\Store\Model\ScopeInterface::SCOPE_STORE, null, 'template_id'],
                [Data::XML_PATH_EMAIL_RECEIVER_EMAIL, \Magento\Store\Model\ScopeInterface::SCOPE_STORE, null, 'receiver@example.com']
            ]);

        // Transport builder should never be called
        $this->transportBuilderMock
            ->expects($this->never())
            ->method('setTemplateIdentifier');

        $this->helper->getSendEmail('Test message', Data::ERROR, null);
    }

    /**
     * Test getSendEmail sends error email when fully configured
     */
    public function testGetSendEmailSendsErrorEmailWhenConfigured()
    {
        $message = 'Sync failed: Connection timeout';
        $storeMock = $this->createMock(\Magento\Store\Api\Data\StoreInterface::class);
        $storeMock->method('getId')->willReturn(1);

        $this->storeManagerMock
            ->expects($this->once())
            ->method('getStore')
            ->willReturn($storeMock);

        $this->scopeConfigMock
            ->method('getValue')
            ->willReturnMap([
                [Data::XML_PATH_EMAIL_SENDER_EMAIL, \Magento\Store\Model\ScopeInterface::SCOPE_STORE, null, 'sender@example.com'],
                [Data::XML_PATH_EMAIL_SENDER_NAME, \Magento\Store\Model\ScopeInterface::SCOPE_STORE, null, 'Coveo Sync'],
                [Data::XML_PATH_EMAIL_TEMPLATE, \Magento\Store\Model\ScopeInterface::SCOPE_STORE, null, 'coveo_template'],
                [Data::XML_PATH_EMAIL_RECEIVER_EMAIL, \Magento\Store\Model\ScopeInterface::SCOPE_STORE, null, 'admin@example.com,support@example.com']
            ]);

        $transportMock = $this->createMock(\Magento\Framework\Mail\TransportInterface::class);
        $transportMock->expects($this->once())->method('sendMessage');

        $this->transportBuilderMock
            ->expects($this->once())
            ->method('setTemplateIdentifier')
            ->willReturnSelf();

        $this->transportBuilderMock
            ->expects($this->once())
            ->method('setTemplateOptions')
            ->willReturnSelf();

        $this->transportBuilderMock
            ->expects($this->once())
            ->method('setTemplateVars')
            ->willReturnSelf();

        $this->transportBuilderMock
            ->expects($this->once())
            ->method('setFrom')
            ->with(['email' => 'sender@example.com', 'name' => 'Coveo Sync'])
            ->willReturnSelf();

        $this->transportBuilderMock
            ->expects($this->once())
            ->method('addTo')
            ->with(['admin@example.com', 'support@example.com'])
            ->willReturnSelf();

        $this->transportBuilderMock
            ->expects($this->once())
            ->method('getTransport')
            ->willReturn($transportMock);

        $this->inlineTranslationMock
            ->expects($this->once())
            ->method('suspend');

        $this->inlineTranslationMock
            ->expects($this->once())
            ->method('resume');

        $this->helper->getSendEmail($message, Data::ERROR, null);
    }

    /**
     * Test getSendEmail handles exception gracefully
     */
    public function testGetSendEmailHandlesException()
    {
        $this->storeManagerMock
            ->method('getStore')
            ->willThrowException(new \Exception('Store not found'));

        $this->loggerMock
            ->expects($this->once())
            ->method('error')
            ->with($this->stringContains('Store not found'));

        // Should not throw exception
        $this->helper->getSendEmail('Test message', Data::ERROR, null);
    }
}
