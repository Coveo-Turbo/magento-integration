<?php
/**
 * Unit tests for StoreHelper
 */

namespace Coveo\CoveoConnector\Test\Unit\Helper\Config;

use Coveo\CoveoConnector\Helper\Config\StoreHelper;
use Magento\Framework\App\Config\ScopeConfigInterface;
use Magento\Store\Model\StoreManagerInterface;
use Magento\Store\Api\Data\StoreInterface;
use PHPUnit\Framework\TestCase;
use PHPUnit\Framework\MockObject\MockObject;

class StoreHelperTest extends TestCase
{
    /**
     * @var StoreHelper
     */
    private $helper;

    /**
     * @var MockObject|ScopeConfigInterface
     */
    private $scopeConfigMock;

    /**
     * @var MockObject|StoreManagerInterface
     */
    private $storeManagerMock;

    protected function setUp(): void
    {
        $this->scopeConfigMock = $this->createMock(ScopeConfigInterface::class);
        $this->storeManagerMock = $this->createMock(StoreManagerInterface::class);

        $this->helper = new StoreHelper(
            $this->scopeConfigMock,
            $this->storeManagerMock
        );
    }

    /**
     * Test getPrimaryStoreId returns configured store ID
     */
    public function testGetPrimaryStoreIdReturnsConfiguredValue(): void
    {
        $this->scopeConfigMock->expects($this->once())
            ->method('getValue')
            ->with(
                StoreHelper::XML_PATH_PRIMARY_STORE_VIEW,
                ScopeConfigInterface::SCOPE_TYPE_DEFAULT
            )
            ->willReturn('5');

        $result = $this->helper->getPrimaryStoreId();
        $this->assertEquals(5, $result);
    }

    /**
     * Test getPrimaryStoreId returns first store when not configured
     */
    public function testGetPrimaryStoreIdReturnsFirstStoreWhenNotConfigured(): void
    {
        $this->scopeConfigMock->expects($this->once())
            ->method('getValue')
            ->with(
                StoreHelper::XML_PATH_PRIMARY_STORE_VIEW,
                ScopeConfigInterface::SCOPE_TYPE_DEFAULT
            )
            ->willReturn(null);

        $store1 = $this->createMock(StoreInterface::class);
        $store1->method('getId')->willReturn(3);

        $store2 = $this->createMock(StoreInterface::class);
        $store2->method('getId')->willReturn(7);

        $this->storeManagerMock->expects($this->once())
            ->method('getStores')
            ->willReturn([$store1, $store2]);

        $result = $this->helper->getPrimaryStoreId();
        $this->assertEquals(3, $result);
    }

    /**
     * Test getPrimaryStoreId returns null when no stores exist
     */
    public function testGetPrimaryStoreIdReturnsNullWhenNoStores(): void
    {
        $this->scopeConfigMock->expects($this->once())
            ->method('getValue')
            ->willReturn(null);

        $this->storeManagerMock->expects($this->once())
            ->method('getStores')
            ->willReturn([]);

        $result = $this->helper->getPrimaryStoreId();
        $this->assertNull($result);
    }

    /**
     * Test getSyncEnabledOnly returns true when configured
     */
    public function testGetSyncEnabledOnlyReturnsTrue(): void
    {
        $this->scopeConfigMock->expects($this->once())
            ->method('getValue')
            ->with(
                StoreHelper::XML_PATH_SYNC_ENABLED_ONLY,
                ScopeConfigInterface::SCOPE_TYPE_DEFAULT
            )
            ->willReturn('1');

        $result = $this->helper->getSyncEnabledOnly();
        $this->assertTrue($result);
    }

    /**
     * Test getSyncEnabledOnly returns false when not configured
     */
    public function testGetSyncEnabledOnlyReturnsFalse(): void
    {
        $this->scopeConfigMock->expects($this->once())
            ->method('getValue')
            ->with(
                StoreHelper::XML_PATH_SYNC_ENABLED_ONLY,
                ScopeConfigInterface::SCOPE_TYPE_DEFAULT
            )
            ->willReturn(null);

        $result = $this->helper->getSyncEnabledOnly();
        $this->assertFalse($result);
    }

    /**
     * Test getUseProductVariants returns true when configured
     */
    public function testGetUseProductVariantsReturnsTrue(): void
    {
        $this->scopeConfigMock->expects($this->once())
            ->method('getValue')
            ->with(
                StoreHelper::XML_PATH_USE_PRODUCT_VARIANTS,
                ScopeConfigInterface::SCOPE_TYPE_DEFAULT
            )
            ->willReturn('1');

        $result = $this->helper->getUseProductVariants();
        $this->assertTrue($result);
    }

    /**
     * Test getUseProductVariants returns false when not configured
     */
    public function testGetUseProductVariantsReturnsFalse(): void
    {
        $this->scopeConfigMock->expects($this->once())
            ->method('getValue')
            ->with(
                StoreHelper::XML_PATH_USE_PRODUCT_VARIANTS,
                ScopeConfigInterface::SCOPE_TYPE_DEFAULT
            )
            ->willReturn(null);

        $result = $this->helper->getUseProductVariants();
        $this->assertFalse($result);
    }

    /**
     * Test getUseProductVariants casts string 0 to false
     */
    public function testGetUseProductVariantsCastsStringZeroToFalse(): void
    {
        $this->scopeConfigMock->expects($this->once())
            ->method('getValue')
            ->willReturn('0');

        $result = $this->helper->getUseProductVariants();
        $this->assertFalse($result);
    }
}
