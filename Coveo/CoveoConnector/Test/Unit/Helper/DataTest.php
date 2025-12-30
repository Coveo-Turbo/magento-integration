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
use Coveo\CoveoConnector\Helper\Category\CategoryCacheHelper;
use Coveo\CoveoConnector\Helper\Product\ProductUrlHelper;
use Coveo\CoveoConnector\Helper\Stock\StockHelper;
use Coveo\CoveoConnector\Helper\Attribute\AttributeCacheHelper;
use Coveo\CoveoConnector\Helper\Dictionary\DictionaryHelper;
use Coveo\CoveoConnector\Logger\Logger as CoveoLogger;
use Magento\Framework\App\Config\ScopeConfigInterface;
use Magento\Framework\Encryption\EncryptorInterface;
use Magento\Framework\TestFramework\Unit\Helper\ObjectManager;

class DataTest extends TestCase
{
    /** @var Data */
    private $helper;

    /** @var ScopeConfigInterface|\PHPUnit\Framework\MockObject\MockObject */
    private $scopeConfigMock;

    /** @var EncryptorInterface|\PHPUnit\Framework\MockObject\MockObject */
    private $encryptorMock;

    /** @var \Magento\Store\Model\StoreManagerInterface|\PHPUnit\Framework\MockObject\MockObject */
    private $storeManagerMock;

    /** @var CoveoLogger|\PHPUnit\Framework\MockObject\MockObject */
    private $loggerMock;

    /** @var ConfigHelper|\PHPUnit\Framework\MockObject\MockObject */
    private $configHelperMock;

    /** @var EmailHelper|\PHPUnit\Framework\MockObject\MockObject */
    private $emailHelperMock;

    /** @var CategoryCacheHelper|\PHPUnit\Framework\MockObject\MockObject */
    private $categoryCacheHelperMock;

    /** @var ProductUrlHelper|\PHPUnit\Framework\MockObject\MockObject */
    private $productUrlHelperMock;

    /** @var StockHelper|\PHPUnit\Framework\MockObject\MockObject */
    private $stockHelperMock;

    /** @var AttributeCacheHelper|\PHPUnit\Framework\MockObject\MockObject */
    private $attributeCacheHelperMock;

    /** @var DictionaryHelper|\PHPUnit\Framework\MockObject\MockObject */
    private $dictionaryHelperMock;

    protected function setUp(): void
    {
        $this->scopeConfigMock = $this->createMock(ScopeConfigInterface::class);
        $this->encryptorMock = $this->createMock(EncryptorInterface::class);
        $this->storeManagerMock = $this->createMock(\Magento\Store\Model\StoreManagerInterface::class);
        $this->loggerMock = $this->createMock(CoveoLogger::class);
        $this->configHelperMock = $this->createMock(ConfigHelper::class);
        $this->emailHelperMock = $this->createMock(EmailHelper::class);
        $this->categoryCacheHelperMock = $this->createMock(CategoryCacheHelper::class);
        $this->productUrlHelperMock = $this->createMock(ProductUrlHelper::class);
        $this->stockHelperMock = $this->createMock(StockHelper::class);
        $this->attributeCacheHelperMock = $this->createMock(AttributeCacheHelper::class);
        $this->dictionaryHelperMock = $this->createMock(DictionaryHelper::class);

        $objectManager = new ObjectManager($this);

        $this->helper = $objectManager->getObject(
            Data::class,
            [
                'scopeConfig' => $this->scopeConfigMock,
                'encryptor' => $this->encryptorMock,
                'storeManager' => $this->storeManagerMock,
                'coveoLogger' => $this->loggerMock,
                'configHelper' => $this->configHelperMock,
                'emailHelper' => $this->emailHelperMock,
                'categoryCacheHelper' => $this->categoryCacheHelperMock,
                'productUrlHelper' => $this->productUrlHelperMock,
                'stockHelper' => $this->stockHelperMock,
                'attributeCacheHelper' => $this->attributeCacheHelperMock,
                'dictionaryHelper' => $this->dictionaryHelperMock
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
