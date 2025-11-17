<?php
namespace Coveo\CoveoConnector\Test\Unit\Model;

use PHPUnit\Framework\TestCase;
use Coveo\CoveoConnector\Model\CoveoStreamApi;
use Coveo\CoveoConnector\Helper\Data;
use Coveo\CoveoConnector\Logger\Logger as CoveoLogger;
use Magento\Framework\HTTP\LaminasClientFactory;

class CoveoStreamApiTest extends TestCase
{
    public function testGetOpenStreamReturnsBody()
    {
        $apiUrl = 'https://api.example.com/';
        $apiKey = 'key';
        $orgId = 'org';
        $sourceId = 'src';

        // Mock Data helper
        $dataHelper = $this->createMock(Data::class);
        $dataHelper->method('getDebugMode')->willReturn(0);

        // Mock Logger
        $logger = $this->createMock(CoveoLogger::class);

        // Mock Laminas client and response
        $responseMock = $this->getMockBuilder(\stdClass::class)
            ->setMethods(['getBody'])
            ->getMock();
        $responseMock->method('getBody')->willReturn('{"streamId":"abc"}');

        $clientMock = $this->getMockBuilder(\stdClass::class)
            ->setMethods(['setUri','setOptions','setHeaders','setMethod','setRawBody','send'])
            ->getMock();
        $clientMock->expects($this->once())->method('setUri')->with($apiUrl . 'organizations/' . $orgId . '/sources/' . $sourceId . '/stream/open');
        $clientMock->expects($this->once())->method('setOptions');
        $clientMock->expects($this->once())->method('setHeaders');
        $clientMock->expects($this->once())->method('setMethod')->with('POST');
        $clientMock->expects($this->once())->method('setRawBody');
        $clientMock->method('send')->willReturn($responseMock);

        // Mock LaminasClientFactory
        $factoryMock = $this->createMock(LaminasClientFactory::class);
        $factoryMock->method('create')->willReturn($clientMock);

        $model = new CoveoStreamApi($dataHelper, $factoryMock, $logger);

        $result = $model->getOpenStream($apiUrl, $apiKey, $orgId, $sourceId);

        $this->assertEquals('{"streamId":"abc"}', $result);
    }
}
