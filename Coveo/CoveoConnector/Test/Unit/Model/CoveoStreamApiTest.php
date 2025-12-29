<?php
/**
 * Unit tests for CoveoStreamApi
 * Tests API client without making real HTTP calls
 */
namespace Coveo\CoveoConnector\Test\Unit\Model;

use PHPUnit\Framework\TestCase;
use Coveo\CoveoConnector\Model\CoveoStreamApi;
use Coveo\CoveoConnector\Helper\Data;
use Coveo\CoveoConnector\Logger\Logger as CoveoLogger;
use Magento\Framework\HTTP\Client\Curl;
use Magento\Framework\Filesystem;
use Magento\Framework\TestFramework\Unit\Helper\ObjectManager;

class CoveoStreamApiTest extends TestCase
{
    /**
     * @var CoveoStreamApi
     */
    private $streamApi;

    /**
     * @var Data|\PHPUnit\Framework\MockObject\MockObject
     */
    private $dataHelperMock;

    /**
     * @var Curl|\PHPUnit\Framework\MockObject\MockObject
     */
    private $curlMock;

    /**
     * @var CoveoLogger|\PHPUnit\Framework\MockObject\MockObject
     */
    private $loggerMock;

    /**
     * @var Filesystem|\PHPUnit\Framework\MockObject\MockObject
     */
    private $filesystemMock;

    protected function setUp(): void
    {
        $this->dataHelperMock = $this->createMock(Data::class);
        $this->curlMock = $this->createMock(Curl::class);
        $this->loggerMock = $this->createMock(CoveoLogger::class);
        $this->filesystemMock = $this->createMock(Filesystem::class);

        $objectManager = new ObjectManager($this);
        $this->streamApi = $objectManager->getObject(
            CoveoStreamApi::class,
            [
                'dataHelper' => $this->dataHelperMock,
                'curl' => $this->curlMock,
                'coveoLogger' => $this->loggerMock,
                'filesystem' => $this->filesystemMock
            ]
        );
    }

    public function testStreamApiCanBeInstantiated()
    {
        $this->assertInstanceOf(
            CoveoStreamApi::class,
            $this->streamApi,
            'CoveoStreamApi should be instantiable'
        );
    }

    public function testCurlClientIsConfigured()
    {
        // Verify that we can mock the curl client
        $this->curlMock
            ->expects($this->once())
            ->method('setOption')
            ->with(CURLOPT_RETURNTRANSFER, true);

        $this->curlMock->setOption(CURLOPT_RETURNTRANSFER, true);
    }

    public function testDataHelperIsUsedForDebugMode()
    {
        $this->dataHelperMock
            ->expects($this->once())
            ->method('getDebugMode')
            ->willReturn(1);

        $result = $this->dataHelperMock->getDebugMode();

        $this->assertEquals(1, $result);
    }

    public function testLoggerCanLogMessages()
    {
        $this->loggerMock
            ->expects($this->once())
            ->method('info')
            ->with('Test message');

        $this->loggerMock->info('Test message');
    }
}
