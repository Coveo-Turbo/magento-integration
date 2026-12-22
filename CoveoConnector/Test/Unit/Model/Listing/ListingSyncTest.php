<?php
/**
 * ListingSync Unit Test
 */

namespace Coveo\CoveoConnector\Test\Unit\Model\Listing;

use Coveo\CoveoConnector\Helper\Config\ConfigHelper;
use Coveo\CoveoConnector\Helper\Config\ListingSyncConfigHelper;
use Coveo\CoveoConnector\Helper\Config\UiConfigHelper;
use Coveo\CoveoConnector\Logger\Logger as CoveoLogger;
use Coveo\CoveoConnector\Model\Listing\CategoryProvider;
use Coveo\CoveoConnector\Model\Listing\ListingPageApi;
use Coveo\CoveoConnector\Model\Listing\ListingPageBuilder;
use Coveo\CoveoConnector\Model\Listing\ListingSync;
use Magento\Framework\Exception\LocalizedException;
use Magento\Store\Model\StoreManagerInterface;
use PHPUnit\Framework\MockObject\MockObject;
use PHPUnit\Framework\TestCase;

class ListingSyncTest extends TestCase
{
    /** @var CategoryProvider|MockObject */
    private $categories;
    /** @var ListingPageApi|MockObject */
    private $api;
    /** @var ListingSyncConfigHelper|MockObject */
    private $syncConfig;
    /** @var UiConfigHelper|MockObject */
    private $uiConfig;
    /** @var ListingPageBuilder */
    private $builder;
    /** @var ListingSync */
    private $sync;

    protected function setUp(): void
    {
        $this->categories = $this->createMock(CategoryProvider::class);
        $this->api = $this->createMock(ListingPageApi::class);
        $this->syncConfig = $this->createMock(ListingSyncConfigHelper::class);
        $this->uiConfig = $this->createMock(UiConfigHelper::class);
        $this->builder = new ListingPageBuilder();

        $config = $this->createMock(ConfigHelper::class);
        $config->method('getPlatformUrl')->willReturn('https://platform.cloud.coveo.com');
        $config->method('getOrganizationId')->willReturn('myorg');

        $store = $this->getMockBuilder(\Magento\Store\Model\Store::class)
            ->disableOriginalConstructor()->onlyMethods(['getCode'])->getMock();
        $store->method('getCode')->willReturn('default');
        $storeManager = $this->createMock(StoreManagerInterface::class);
        $storeManager->method('getStore')->willReturn($store);

        $this->sync = new ListingSync(
            $this->categories,
            $this->builder,
            $this->api,
            $config,
            $this->uiConfig,
            $this->syncConfig,
            $storeManager,
            $this->createMock(CoveoLogger::class)
        );
    }

    private function enable(bool $deleteOrphans = false): void
    {
        $this->syncConfig->method('isEnabled')->willReturn(true);
        $this->syncConfig->method('getApiKey')->willReturn('key');
        $this->syncConfig->method('getCategoryField')->willReturn('ec_category');
        $this->syncConfig->method('getNamePrefix')->willReturn('Magento');
        $this->syncConfig->method('shouldDeleteOrphans')->willReturn($deleteOrphans);
        $this->uiConfig->method('getTrackingId')->willReturn('site');
    }

    private function category(int $id, string $path, string $url): array
    {
        return ['id' => $id, 'name' => $path, 'path' => $path, 'url' => $url];
    }

    private function existing(int $id, string $path, string $url, string $coveoId): array
    {
        $page = $this->builder->build($this->category($id, $path, $url), 'Magento', 'default', 'site', 'ec_category');
        return ['id' => $coveoId] + $page;
    }

    public function testPlanCreatesUpdatesKeepsAndIgnoresForeignPages(): void
    {
        $this->enable();
        $this->categories->method('getCategories')->willReturn([
            $this->category(3, 'Air Tools', 'https://s/air-tools'),
            $this->category(4, 'Air Tools|Blasting', 'https://s/air-tools/blasting'),
            $this->category(5, 'Drills', 'https://s/drills'),
        ]);
        $this->api->method('getAll')->willReturn([
            $this->existing(3, 'Air Tools', 'https://s/air-tools', 'c3'),
            $this->existing(4, 'Air Tools|Blasting', 'https://s/old-url', 'c4'),
            ['id' => 'x', 'name' => 'Summer sale', 'patterns' => [], 'pageRules' => []],
            $this->existing(9, 'Gone', 'https://s/gone', 'c9'),
        ]);

        $plan = $this->sync->plan(1);

        $this->assertSame(['Magento [default] Drills (#5)'], array_column($plan['create'], 'name'));
        $this->assertSame(['c4'], array_column($plan['update'], 'id'));
        $this->assertSame(1, $plan['unchanged']);
        $this->assertSame([], $plan['delete'], 'Orphans are kept unless the setting is on');
    }

    public function testPlanDeletesOwnOrphansWhenEnabled(): void
    {
        $this->enable(true);
        $this->categories->method('getCategories')->willReturn([]);
        $this->api->method('getAll')->willReturn([
            $this->existing(9, 'Gone', 'https://s/gone', 'c9'),
            ['id' => 'x', 'name' => 'Summer sale', 'patterns' => [], 'pageRules' => []],
        ]);

        $plan = $this->sync->plan(1);

        $this->assertSame(['c9'], array_column($plan['delete'], 'id'));
    }

    public function testApplySendsEachPart(): void
    {
        $this->enable(true);
        $this->categories->method('getCategories')->willReturn([$this->category(5, 'Drills', 'https://s/drills')]);
        $this->api->method('getAll')->willReturn([$this->existing(9, 'Gone', 'https://s/gone', 'c9')]);
        $plan = $this->sync->plan(1);

        $this->api->expects($this->once())->method('bulkCreate');
        $this->api->expects($this->never())->method('bulkUpdate');
        $this->api->expects($this->once())->method('bulkDelete')
            ->with('https://platform.cloud.coveo.com', 'myorg', 'key', ['c9']);

        $this->sync->apply($plan);
    }

    public function testRefusesWhenDisabled(): void
    {
        $this->syncConfig->method('isEnabled')->willReturn(false);
        $this->expectException(LocalizedException::class);
        $this->sync->plan(1);
    }

    public function testRefusesInSampleMode(): void
    {
        $this->syncConfig->method('isEnabled')->willReturn(true);
        $this->uiConfig->method('isSampleMode')->willReturn(true);
        $this->expectException(LocalizedException::class);
        $this->sync->plan(1);
    }

    public function testRefusesWithoutApiKey(): void
    {
        $this->syncConfig->method('isEnabled')->willReturn(true);
        $this->syncConfig->method('getApiKey')->willReturn('');
        $this->uiConfig->method('getTrackingId')->willReturn('site');
        $this->expectException(LocalizedException::class);
        $this->sync->plan(1);
    }
}
