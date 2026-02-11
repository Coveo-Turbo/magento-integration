<?php
/**
 * EmailHelper Unit Test
 */

namespace Coveo\CoveoConnector\Test\Unit\Helper\Email;

use Coveo\CoveoConnector\Helper\Email\EmailHelper;
use Coveo\CoveoConnector\Helper\Config\ConfigHelper;
use Coveo\CoveoConnector\Logger\Logger as CoveoLogger;
use Magento\Framework\Mail\Template\TransportBuilder;
use Magento\Framework\Translate\Inline\StateInterface;
use Magento\Store\Model\StoreManagerInterface;
use Magento\Store\Api\Data\StoreInterface;
use PHPUnit\Framework\TestCase;

class EmailHelperTest extends TestCase
{
    /**
     * @var EmailHelper
     */
    private $emailHelper;

    /**
     * @var ConfigHelper|\PHPUnit\Framework\MockObject\MockObject
     */
    private $configHelperMock;

    /**
     * @var TransportBuilder|\PHPUnit\Framework\MockObject\MockObject
     */
    private $transportBuilderMock;

    /**
     * @var StateInterface|\PHPUnit\Framework\MockObject\MockObject
     */
    private $inlineTranslationMock;

    /**
     * @var CoveoLogger|\PHPUnit\Framework\MockObject\MockObject
     */
    private $coveoLoggerMock;

    /**
     * @var StoreManagerInterface|\PHPUnit\Framework\MockObject\MockObject
     */
    private $storeManagerMock;

    protected function setUp(): void
    {
        $this->configHelperMock = $this->createMock(ConfigHelper::class);
        $this->transportBuilderMock = $this->createMock(TransportBuilder::class);
        $this->inlineTranslationMock = $this->createMock(StateInterface::class);
        $this->coveoLoggerMock = $this->createMock(CoveoLogger::class);
        $this->storeManagerMock = $this->createMock(StoreManagerInterface::class);

        $this->emailHelper = new EmailHelper(
            $this->configHelperMock,
            $this->transportBuilderMock,
            $this->inlineTranslationMock,
            $this->coveoLoggerMock,
            $this->storeManagerMock
        );
    }

    public function testConstantsAreDefined(): void
    {
        $this->assertEquals('store', EmailHelper::STORE);
        $this->assertEquals('message', EmailHelper::MESSAGE);
        $this->assertEquals('success', EmailHelper::SUCCESS);
        $this->assertEquals('error', EmailHelper::ERROR);
        $this->assertEquals('email', EmailHelper::EMAIL);
        $this->assertEquals('name', EmailHelper::NAME);
    }

    public function testSendEmailLogsExceptionOnFailure(): void
    {
        $this->storeManagerMock->expects($this->once())
            ->method('getStore')
            ->willThrowException(new \Exception('Test exception'));

        // Exception should be logged
        $this->coveoLoggerMock->expects($this->once())
            ->method('error')
            ->with('Test exception');

        $this->emailHelper->sendEmail('Test message', 'error');
    }

    public function testSendEmailSkipsWhenNoSenderName(): void
    {
        $storeMock = $this->createMock(StoreInterface::class);
        $storeMock->method('getId')->willReturn(1);
        
        $this->storeManagerMock->expects($this->once())
            ->method('getStore')
            ->willReturn($storeMock);

        $this->configHelperMock->method('getSenderEmailAddress')->willReturn('sender@test.com');
        $this->configHelperMock->method('getEmailSenderName')->willReturn(''); // empty
        $this->configHelperMock->method('getEmailTemplateId')->willReturn('template_id');
        $this->configHelperMock->method('getReceiverEmailAddress')->willReturn('receiver@test.com');

        // Transport builder should not be used when sender name is empty
        $this->transportBuilderMock->expects($this->never())
            ->method('setTemplateIdentifier');

        $this->emailHelper->sendEmail('Test message', 'success');
    }

    public function testSendEmailSkipsWhenNoReceiverEmail(): void
    {
        $storeMock = $this->createMock(StoreInterface::class);
        $storeMock->method('getId')->willReturn(1);
        
        $this->storeManagerMock->expects($this->once())
            ->method('getStore')
            ->willReturn($storeMock);

        $this->configHelperMock->method('getSenderEmailAddress')->willReturn('sender@test.com');
        $this->configHelperMock->method('getEmailSenderName')->willReturn('Sender Name');
        $this->configHelperMock->method('getEmailTemplateId')->willReturn('template_id');
        $this->configHelperMock->method('getReceiverEmailAddress')->willReturn(''); // empty

        // Transport builder should not be used when receiver is empty
        $this->transportBuilderMock->expects($this->never())
            ->method('setTemplateIdentifier');

        $this->emailHelper->sendEmail('Test message', 'error');
    }
}
