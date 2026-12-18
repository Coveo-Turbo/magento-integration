<?php
/**
 * SearchToken Unit Test
 */

namespace Coveo\CoveoConnector\Test\Unit\Model;

use Coveo\CoveoConnector\Helper\Config\ConfigHelper;
use Coveo\CoveoConnector\Helper\Config\UiConfigHelper;
use Coveo\CoveoConnector\Logger\Logger as CoveoLogger;
use Coveo\CoveoConnector\Model\SearchToken;
use Magento\Framework\Exception\LocalizedException;
use Magento\Framework\HTTP\Client\Curl;
use Magento\Framework\Serialize\Serializer\Json;
use PHPUnit\Framework\MockObject\MockObject;
use PHPUnit\Framework\TestCase;

class SearchTokenTest extends TestCase
{
    /** @var Curl|MockObject */
    private $curl;
    /** @var ConfigHelper|MockObject */
    private $config;
    /** @var UiConfigHelper|MockObject */
    private $ui;
    /** @var SearchToken */
    private $model;

    protected function setUp(): void
    {
        $this->curl = $this->createMock(Curl::class);
        $this->config = $this->createMock(ConfigHelper::class);
        $this->ui = $this->createMock(UiConfigHelper::class);
        $this->model = new SearchToken(
            $this->curl,
            $this->config,
            $this->ui,
            new Json(),
            $this->createMock(CoveoLogger::class)
        );
    }

    private function configured(): void
    {
        $this->config->method('getPlatformUrl')->willReturn('https://platform.cloud.coveo.com/');
        $this->config->method('getOrganizationId')->willReturn('myorg');
        $this->ui->method('getSearchApiKey')->willReturn('secret');
        $this->ui->method('getTokenLifetime')->willReturn(600);
        $this->ui->method('getSearchHub')->willReturn('hub');
    }

    public function testReturnsToken(): void
    {
        $this->configured();
        $this->curl->expects($this->once())->method('post')->with(
            'https://platform.cloud.coveo.com/rest/search/v2/token?organizationId=myorg',
            '{"userIds":[{"name":"anonymous","provider":"Email Security Provider","type":"User"}],"validFor":600000,"searchHub":"hub"}'
        );
        $this->curl->method('getStatus')->willReturn(200);
        $this->curl->method('getBody')->willReturn('{"token":"eyJ.abc"}');

        $this->assertSame(['token' => 'eyJ.abc', 'expiresIn' => 600], $this->model->create(1));
    }

    public function testSampleModeReturnsPublicTokenWithoutCallingCoveo(): void
    {
        $this->ui->method('isSampleMode')->willReturn(true);
        $this->curl->expects($this->never())->method('post');

        $result = $this->model->create(1);

        $this->assertSame(UiConfigHelper::SAMPLE_ACCESS_TOKEN, $result['token']);
    }

    public function testThrowsWhenNotConfigured(): void
    {
        $this->config->method('getPlatformUrl')->willReturn('');
        $this->expectException(LocalizedException::class);
        $this->model->create(1);
    }

    public function testThrowsOnHttpError(): void
    {
        $this->configured();
        $this->curl->method('getStatus')->willReturn(401);
        $this->curl->method('getBody')->willReturn('{"message":"nope"}');
        $this->expectException(LocalizedException::class);
        $this->model->create(1);
    }

    public function testThrowsWhenTokenMissing(): void
    {
        $this->configured();
        $this->curl->method('getStatus')->willReturn(200);
        $this->curl->method('getBody')->willReturn('{}');
        $this->expectException(LocalizedException::class);
        $this->model->create(1);
    }
}
