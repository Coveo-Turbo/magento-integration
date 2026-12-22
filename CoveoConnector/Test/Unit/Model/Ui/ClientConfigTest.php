<?php
/**
 * ClientConfig Unit Test
 */

namespace Coveo\CoveoConnector\Test\Unit\Model\Ui;

use Coveo\CoveoConnector\Helper\Config\UiConfigHelper;
use Coveo\CoveoConnector\Model\Ui\ClientConfig;
use Magento\Framework\App\Config\ScopeConfigInterface;
use Magento\Store\Api\Data\StoreInterface;
use Magento\Store\Model\StoreManagerInterface;
use PHPUnit\Framework\TestCase;

class ClientConfigTest extends TestCase
{
    private function build(bool $sample, array $scope = [], array $context = []): ClientConfig
    {
        $ui = $this->createMock(UiConfigHelper::class);
        $ui->method('isSampleMode')->willReturn($sample);
        $ui->method('getUiOrganizationId')->willReturn($sample ? 'searchuisamples' : 'myorg');
        $ui->method('getUiTrackingId')->willReturn($sample ? 'sports-ui-samples' : 'site');
        $ui->method('getContextLanguage')->willReturn($context['language'] ?? '');
        $ui->method('getContextCountry')->willReturn($context['country'] ?? '');
        $ui->method('getContextCurrency')->willReturn($context['currency'] ?? '');

        $store = $this->getMockBuilder(\Magento\Store\Model\Store::class)
            ->disableOriginalConstructor()
            ->onlyMethods(['getId', 'getUrl', 'getCurrentCurrencyCode'])
            ->getMock();
        $store->method('getId')->willReturn(1);
        $store->method('getCurrentCurrencyCode')->willReturn('cad');
        $store->method('getUrl')->willReturnCallback(function ($path) {
            return 'https://shop.test/' . $path;
        });
        $storeManager = $this->createMock(StoreManagerInterface::class);
        $storeManager->method('getStore')->willReturn($store);

        $scopeConfig = $this->createMock(ScopeConfigInterface::class);
        $scopeConfig->method('getValue')->willReturnCallback(function ($path) use ($scope) {
            return $scope[$path] ?? null;
        });

        return new ClientConfig($ui, $storeManager, $scopeConfig);
    }

    public function testSampleModeUsesUsEnglish(): void
    {
        $config = $this->build(true)->build('https://shop.test/coveoui/search', true);

        $this->assertSame('searchuisamples', $config['organizationId']);
        $this->assertSame('en', $config['context']['language']);
        $this->assertSame('USD', $config['context']['currency']);
        $this->assertTrue($config['firstRequest']);
        $this->assertSame('https://shop.test/coveoui/token', $config['tokenUrl']);
    }

    public function testSampleModeUsesSampleViewUrls(): void
    {
        $model = $this->build(true);
        $this->assertSame(
            ClientConfig::SAMPLE_LISTING_URL,
            $model->build('https://shop.test/cat', true, 'product-listing')['context']['view']['url']
        );
        $this->assertSame(
            ClientConfig::SAMPLE_SEARCH_URL,
            $model->build('https://shop.test/coveoui/search', true)['context']['view']['url']
        );
    }

    public function testStoreLocaleAndCurrency(): void
    {
        $config = $this->build(false, [
            'general/locale/code' => 'fr_CA',
            'general/country/default' => 'ca',
        ])->build('https://shop.test/', false);

        $this->assertSame('fr', $config['context']['language']);
        $this->assertSame('CA', $config['context']['country']);
        $this->assertSame('CAD', $config['context']['currency']);
        $this->assertSame('https://shop.test/', $config['context']['view']['url']);
        $this->assertFalse($config['firstRequest']);
    }

    public function testSettingsOverrideStoreLanguageCountryAndCurrency(): void
    {
        $config = $this->build(
            false,
            ['general/locale/code' => 'fr_CA', 'general/country/default' => 'CA'],
            ['language' => 'en', 'country' => 'US', 'currency' => 'USD']
        )->build('https://shop.test/', false);

        $this->assertSame(['language' => 'en', 'country' => 'US', 'currency' => 'USD'],
            array_diff_key($config['context'], ['view' => 1]));
    }

    public function testPartialOverrideKeepsOtherStoreValues(): void
    {
        $config = $this->build(
            false,
            ['general/locale/code' => 'fr_CA', 'general/country/default' => 'CA'],
            ['currency' => 'USD']
        )->build('https://shop.test/', false);

        $this->assertSame('fr', $config['context']['language']);
        $this->assertSame('CA', $config['context']['country']);
        $this->assertSame('USD', $config['context']['currency']);
    }

    public function testConfigNeverContainsAnApiKey(): void
    {
        $json = json_encode($this->build(false)->build('https://shop.test/', false));
        $this->assertStringNotContainsString('apiKey', $json);
        $this->assertStringNotContainsString('accessToken', $json);
    }

    public function testSearchPageUrl(): void
    {
        $this->assertSame('https://shop.test/coveoui/search', $this->build(false)->getSearchPageUrl());
    }
}
