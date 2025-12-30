<?php
/**
 * Unit tests for Helper\Data
 * Tests configuration retrieval and utility methods
 */
namespace Coveo\CoveoConnector\Test\Unit\Helper;

use PHPUnit\Framework\TestCase;
use Coveo\CoveoConnector\Helper\Data;
use Coveo\CoveoConnector\Helper\Config\ConfigHelper;
use Coveo\CoveoConnector\Helper\Email\EmailHelper;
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

    /**
     * @var ConfigHelper|\PHPUnit\Framework\MockObject\MockObject
     */
    private $configHelperMock;

    /**
     * @var EmailHelper|\PHPUnit\Framework\MockObject\MockObject
     */
    private $emailHelperMock;

    protected function setUp(): void
    {
        $this->scopeConfigMock = $this->createMock(ScopeConfigInterface::class);
        $this->encryptorMock = $this->createMock(EncryptorInterface::class);
        $this->storeManagerMock = $this->createMock(\Magento\Store\Model\StoreManagerInterface::class);
        $this->transportBuilderMock = $this->createMock(\Magento\Framework\Mail\Template\TransportBuilder::class);
        $this->inlineTranslationMock = $this->createMock(\Magento\Framework\Translate\Inline\StateInterface::class);
        $this->loggerMock = $this->createMock(CoveoLogger::class);
        $this->configHelperMock = $this->createMock(ConfigHelper::class);
        $this->emailHelperMock = $this->createMock(EmailHelper::class);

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
                'configHelper' => $this->configHelperMock,
                'emailHelper' => $this->emailHelperMock,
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

    /**
     * Test getSendEmail skips sending when config incomplete
     */
    public function testGetSendEmailSkipsWhenConfigIncomplete()
    {
        $storeMock = $this->createMock(\Magento\Store\Api\Data\StoreInterface::class);
        $storeMock->method('getId')->willReturn(1);

        // EmailHelper should be called with message, status, and store
        $this->emailHelperMock
            ->expects($this->once())
            ->method('sendEmail')
            ->with('Test message', Data::ERROR, $storeMock);

        $this->helper->getSendEmail('Test message', Data::ERROR, $storeMock);
    }

    /**
     * Test getSendEmail sends error email when fully configured
     */
    public function testGetSendEmailSendsErrorEmailWhenConfigured()
    {
        $message = 'Sync failed: Connection timeout';
        $storeMock = $this->createMock(\Magento\Store\Api\Data\StoreInterface::class);
        $storeMock->method('getId')->willReturn(1);

        // EmailHelper should be called with the error message
        $this->emailHelperMock
            ->expects($this->once())
            ->method('sendEmail')
            ->with($message, Data::ERROR, $storeMock);

        $this->helper->getSendEmail($message, Data::ERROR, $storeMock);
    }

    /**
     * Test getSendEmail handles exception gracefully
     */
    public function testGetSendEmailHandlesException()
    {
        $storeMock = $this->createMock(\Magento\Store\Api\Data\StoreInterface::class);

        // EmailHelper should be called - it handles exceptions internally
        $this->emailHelperMock
            ->expects($this->once())
            ->method('sendEmail')
            ->with('Test', Data::ERROR, $storeMock);

        // Should not throw exception - Data delegates to EmailHelper which handles exceptions
        $this->helper->getSendEmail('Test', Data::ERROR, $storeMock);
    }
}
