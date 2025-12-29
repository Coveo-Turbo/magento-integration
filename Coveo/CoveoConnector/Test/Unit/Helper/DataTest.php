<?php
/**
 * Unit tests for Helper\Data
 * Tests configuration retrieval and utility methods
 */
namespace Coveo\CoveoConnector\Test\Unit\Helper;

use PHPUnit\Framework\TestCase;
use Coveo\CoveoConnector\Helper\Data;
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

    protected function setUp(): void
    {
        $this->scopeConfigMock = $this->createMock(ScopeConfigInterface::class);
        $this->encryptorMock = $this->createMock(EncryptorInterface::class);

        $objectManager = new ObjectManager($this);
        
        // Create helper with minimal required dependencies
        $this->helper = $objectManager->getObject(
            Data::class,
            [
                'scopeConfig' => $this->scopeConfigMock,
                'encryptor' => $this->encryptorMock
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

        $this->assertTrue((bool)$result);
    }

    public function testIsActiveReturnsFalseWhenNotConfigured()
    {
        $this->scopeConfigMock
            ->expects($this->once())
            ->method('getValue')
            ->with(Data::XML_PATH_ENABLE)
            ->willReturn('0');

        $result = $this->helper->isActive();

        $this->assertFalse((bool)$result);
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

        $this->assertEquals(0, $result);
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
}
