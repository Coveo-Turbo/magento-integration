<?php
/**
 * UiConfigHelper Unit Test
 */

namespace Coveo\CoveoConnector\Test\Unit\Helper\Config;

use Coveo\CoveoConnector\Helper\Config\UiConfigHelper;
use Magento\Framework\App\Config\ScopeConfigInterface;
use Magento\Framework\Encryption\EncryptorInterface;
use PHPUnit\Framework\TestCase;

class UiConfigHelperTest extends TestCase
{
    private function build(array $values): UiConfigHelper
    {
        $scopeConfig = $this->createMock(ScopeConfigInterface::class);
        $scopeConfig->method('getValue')->willReturnCallback(
            function ($path) use ($values) {
                return $values[$path] ?? null;
            }
        );
        $encryptor = $this->createMock(EncryptorInterface::class);
        $encryptor->method('decrypt')->willReturnCallback(
            function ($v) {
                return 'dec:' . $v;
            }
        );
        return new UiConfigHelper($scopeConfig, $encryptor);
    }

    public function testUiDisabledByDefault(): void
    {
        $this->assertFalse($this->build([])->isUiEnabled());
    }

    public function testUiEnabled(): void
    {
        $helper = $this->build([UiConfigHelper::XML_PATH_UI_ENABLE => '1']);
        $this->assertTrue($helper->isUiEnabled());
    }

    public function testSearchApiKeyIsDecrypted(): void
    {
        $helper = $this->build([UiConfigHelper::XML_PATH_UI_SEARCH_API_KEY => 'abc']);
        $this->assertSame('dec:abc', $helper->getSearchApiKey());
    }

    public function testSearchApiKeyEmpty(): void
    {
        $this->assertSame('', $this->build([])->getSearchApiKey());
    }

    public function testSampleModeUsesPublicSampleOrg(): void
    {
        $helper = $this->build([
            UiConfigHelper::XML_PATH_UI_SAMPLE_MODE => '1',
            UiConfigHelper::XML_PATH_ORGANIZATION_ID => 'realorg',
            UiConfigHelper::XML_PATH_UI_TRACKING_ID => 'real-site',
        ]);
        $this->assertTrue($helper->isSampleMode());
        $this->assertSame('searchuisamples', $helper->getUiOrganizationId());
        $this->assertSame('sports-ui-samples', $helper->getUiTrackingId());
    }

    public function testRealModeUsesConfiguredOrg(): void
    {
        $helper = $this->build([
            UiConfigHelper::XML_PATH_ORGANIZATION_ID => ' realorg ',
            UiConfigHelper::XML_PATH_UI_TRACKING_ID => 'real-site',
        ]);
        $this->assertFalse($helper->isSampleMode());
        $this->assertSame('realorg', $helper->getUiOrganizationId());
        $this->assertSame('real-site', $helper->getUiTrackingId());
    }

    public function testListingDisabledByDefaultAndEnabled(): void
    {
        $this->assertFalse($this->build([])->isListingEnabled());
        $on = $this->build([UiConfigHelper::XML_PATH_UI_LISTING => '1']);
        $this->assertTrue($on->isListingEnabled());
    }

    public function testContextOverridesAreNormalisedAndValidated(): void
    {
        $helper = $this->build([
            UiConfigHelper::XML_PATH_UI_LANGUAGE => ' EN ',
            UiConfigHelper::XML_PATH_UI_COUNTRY => 'us',
            UiConfigHelper::XML_PATH_UI_CURRENCY => 'usd',
        ]);
        $this->assertSame('en', $helper->getContextLanguage());
        $this->assertSame('US', $helper->getContextCountry());
        $this->assertSame('USD', $helper->getContextCurrency());
    }

    public function testBadOrEmptyContextOverridesGiveEmpty(): void
    {
        $helper = $this->build([
            UiConfigHelper::XML_PATH_UI_LANGUAGE => 'english',
            UiConfigHelper::XML_PATH_UI_COUNTRY => 'U1',
            UiConfigHelper::XML_PATH_UI_CURRENCY => '',
        ]);
        $this->assertSame('', $helper->getContextLanguage());
        $this->assertSame('', $helper->getContextCountry());
        $this->assertSame('', $helper->getContextCurrency());
    }

    public function testAtomicVersionDefault(): void
    {
        $this->assertSame('v3', $this->build([])->getAtomicVersion());
    }

    public function testTokenLifetimeDefaultAndBounds(): void
    {
        $path = UiConfigHelper::XML_PATH_UI_TOKEN_LIFETIME;
        $this->assertSame(86400, $this->build([])->getTokenLifetime());
        $this->assertSame(900, $this->build([$path => '5'])->getTokenLifetime());
        $this->assertSame(86400, $this->build([$path => '999999'])->getTokenLifetime());
        $this->assertSame(1200, $this->build([$path => '1200'])->getTokenLifetime());
    }

    public function testSearchHubAndTrackingIdAreTrimmed(): void
    {
        $helper = $this->build([
            UiConfigHelper::XML_PATH_UI_SEARCH_HUB => ' hub ',
            UiConfigHelper::XML_PATH_UI_TRACKING_ID => ' site ',
        ]);
        $this->assertSame('hub', $helper->getSearchHub());
        $this->assertSame('site', $helper->getTrackingId());
    }
}
