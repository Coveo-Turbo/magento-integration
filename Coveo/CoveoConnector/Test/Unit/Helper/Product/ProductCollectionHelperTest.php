<?php
/**
 * ProductCollectionHelper Unit Test
 */

namespace Coveo\CoveoConnector\Test\Unit\Helper\Product;

use Coveo\CoveoConnector\Helper\Product\ProductCollectionHelper;
use Coveo\CoveoConnector\Helper\Config\ConfigHelper;
use Coveo\CoveoConnector\Logger\Logger as CoveoLogger;
use Magento\Catalog\Model\ResourceModel\Product\CollectionFactory as ProductCollectionFactory;
use Magento\Framework\App\Config\ScopeConfigInterface;
use Magento\Store\Model\ScopeInterface;
use PHPUnit\Framework\TestCase;

class ProductCollectionHelperTest extends TestCase
{
    /**
     * @var ProductCollectionHelper
     */
    private $productCollectionHelper;

    /**
     * @var ProductCollectionFactory|\PHPUnit\Framework\MockObject\MockObject
     */
    private $productCollectionFactoryMock;

    /**
     * @var ScopeConfigInterface|\PHPUnit\Framework\MockObject\MockObject
     */
    private $scopeConfigMock;

    /**
     * @var CoveoLogger|\PHPUnit\Framework\MockObject\MockObject
     */
    private $coveoLoggerMock;

    /**
     * @var ConfigHelper|\PHPUnit\Framework\MockObject\MockObject
     */
    private $configHelperMock;

    protected function setUp(): void
    {
        $this->productCollectionFactoryMock = $this->createMock(ProductCollectionFactory::class);
        $this->scopeConfigMock = $this->createMock(ScopeConfigInterface::class);
        $this->coveoLoggerMock = $this->createMock(CoveoLogger::class);
        $this->configHelperMock = $this->createMock(ConfigHelper::class);

        $this->productCollectionHelper = new ProductCollectionHelper(
            $this->productCollectionFactoryMock,
            $this->scopeConfigMock,
            $this->coveoLoggerMock,
            $this->configHelperMock
        );
    }

    public function testGetSyncEnabledOnlyReturnsTrue(): void
    {
        $this->scopeConfigMock->expects($this->once())
            ->method('getValue')
            ->with(ProductCollectionHelper::XML_PATH_SYNC_ENABLED_ONLY, ScopeInterface::SCOPE_STORE)
            ->willReturn('1');

        $this->assertTrue($this->productCollectionHelper->getSyncEnabledOnly());
    }

    public function testGetSyncEnabledOnlyReturnsFalse(): void
    {
        $this->scopeConfigMock->expects($this->once())
            ->method('getValue')
            ->with(ProductCollectionHelper::XML_PATH_SYNC_ENABLED_ONLY, ScopeInterface::SCOPE_STORE)
            ->willReturn('0');

        $this->assertFalse($this->productCollectionHelper->getSyncEnabledOnly());
    }

    public function testConstructorSetsConfigHelper(): void
    {
        // This test verifies that the ConfigHelper is properly injected
        // The actual helper uses configHelper->getDebugMode() internally
        $this->configHelperMock->expects($this->never())
            ->method('getDebugMode');
        
        // Constructor should have been called in setUp
        $this->assertInstanceOf(ProductCollectionHelper::class, $this->productCollectionHelper);
    }

    /**
     * Test getProductsBySkuArray returns null for empty array
     */
    public function testGetProductsBySkuArrayReturnsNullForEmptyArray(): void
    {
        $result = $this->productCollectionHelper->getProductsBySkuArray([]);
        $this->assertNull($result);
    }

    /**
     * Test getProductsBySkuArray creates collection with SKU filter
     */
    public function testGetProductsBySkuArrayCreatesCollectionWithSkuFilter(): void
    {
        $skus = ['SKU1', 'SKU2', 'SKU3'];
        
        // Create mock collection
        $collectionMock = $this->createMock(\Magento\Catalog\Model\ResourceModel\Product\Collection::class);
        
        // Create mock resource and connection for staging table check
        $resourceMock = $this->createMock(\Magento\Catalog\Model\ResourceModel\Product::class);
        $connectionMock = $this->createMock(\Magento\Framework\DB\Adapter\AdapterInterface::class);
        $selectMock = $this->createMock(\Magento\Framework\DB\Select::class);
        
        $collectionMock->method('getResource')->willReturn($resourceMock);
        $resourceMock->method('getConnection')->willReturn($connectionMock);
        $resourceMock->method('getEntityTable')->willReturn('catalog_product_entity');
        $connectionMock->method('tableColumnExists')->willReturn(false);
        $collectionMock->method('getSelect')->willReturn($selectMock);
        
        // Expect collection factory to create collection
        $this->productCollectionFactoryMock->expects($this->once())
            ->method('create')
            ->willReturn($collectionMock);
        
        // Expect SKU filter to be applied
        $collectionMock->expects($this->once())
            ->method('addFieldToFilter')
            ->with(ProductCollectionHelper::SKU, ['in' => $skus])
            ->willReturnSelf();
        
        $collectionMock->expects($this->once())
            ->method('addAttributeToSelect')
            ->with('*')
            ->willReturnSelf();
        
        // Should NOT filter by status when getSyncEnabledOnly returns false
        $this->scopeConfigMock->method('getValue')
            ->willReturn('0');
        
        $result = $this->productCollectionHelper->getProductsBySkuArray($skus);
        
        $this->assertSame($collectionMock, $result);
    }

    /**
     * Test getProductsBySkuArray applies store filter when storeId provided
     */
    public function testGetProductsBySkuArrayAppliesStoreFilter(): void
    {
        $skus = ['SKU1'];
        $storeId = 2;
        
        $collectionMock = $this->createMock(\Magento\Catalog\Model\ResourceModel\Product\Collection::class);
        $resourceMock = $this->createMock(\Magento\Catalog\Model\ResourceModel\Product::class);
        $connectionMock = $this->createMock(\Magento\Framework\DB\Adapter\AdapterInterface::class);
        $selectMock = $this->createMock(\Magento\Framework\DB\Select::class);
        
        $collectionMock->method('getResource')->willReturn($resourceMock);
        $resourceMock->method('getConnection')->willReturn($connectionMock);
        $resourceMock->method('getEntityTable')->willReturn('catalog_product_entity');
        $connectionMock->method('tableColumnExists')->willReturn(false);
        $collectionMock->method('getSelect')->willReturn($selectMock);
        
        $this->productCollectionFactoryMock->method('create')->willReturn($collectionMock);
        $collectionMock->method('addFieldToFilter')->willReturnSelf();
        $collectionMock->method('addAttributeToSelect')->willReturnSelf();
        
        // Expect store filter to be applied
        $collectionMock->expects($this->once())
            ->method('addStoreFilter')
            ->with($storeId)
            ->willReturnSelf();
        
        $this->scopeConfigMock->method('getValue')->willReturn('0');
        
        $result = $this->productCollectionHelper->getProductsBySkuArray($skus, $storeId);
        
        $this->assertSame($collectionMock, $result);
    }

    /**
     * Test getProductsBySkuArray applies enabled filter when configured
     */
    public function testGetProductsBySkuArrayAppliesEnabledFilter(): void
    {
        $skus = ['SKU1'];
        
        $collectionMock = $this->createMock(\Magento\Catalog\Model\ResourceModel\Product\Collection::class);
        $resourceMock = $this->createMock(\Magento\Catalog\Model\ResourceModel\Product::class);
        $connectionMock = $this->createMock(\Magento\Framework\DB\Adapter\AdapterInterface::class);
        $selectMock = $this->createMock(\Magento\Framework\DB\Select::class);
        
        $collectionMock->method('getResource')->willReturn($resourceMock);
        $resourceMock->method('getConnection')->willReturn($connectionMock);
        $resourceMock->method('getEntityTable')->willReturn('catalog_product_entity');
        $connectionMock->method('tableColumnExists')->willReturn(false);
        $collectionMock->method('getSelect')->willReturn($selectMock);
        
        $this->productCollectionFactoryMock->method('create')->willReturn($collectionMock);
        $collectionMock->method('addFieldToFilter')->willReturnSelf();
        $collectionMock->method('addAttributeToSelect')->willReturnSelf();
        $collectionMock->method('addStoreFilter')->willReturnSelf();
        
        // Configure to sync enabled only
        $this->scopeConfigMock->method('getValue')
            ->with(ProductCollectionHelper::XML_PATH_SYNC_ENABLED_ONLY, ScopeInterface::SCOPE_STORE)
            ->willReturn('1');
        
        // Expect enabled status filter
        $collectionMock->expects($this->once())
            ->method('addAttributeToFilter')
            ->with('status', \Magento\Catalog\Model\Product\Attribute\Source\Status::STATUS_ENABLED)
            ->willReturnSelf();
        
        $result = $this->productCollectionHelper->getProductsBySkuArray($skus);
        
        $this->assertSame($collectionMock, $result);
    }

    /**
     * Test getProductsBySkuArray applies staging filter when column exists
     */
    public function testGetProductsBySkuArrayAppliesStagingFilter(): void
    {
        $skus = ['SKU1'];
        
        $collectionMock = $this->createMock(\Magento\Catalog\Model\ResourceModel\Product\Collection::class);
        $resourceMock = $this->createMock(\Magento\Catalog\Model\ResourceModel\Product::class);
        $connectionMock = $this->createMock(\Magento\Framework\DB\Adapter\AdapterInterface::class);
        $selectMock = $this->createMock(\Magento\Framework\DB\Select::class);
        
        $collectionMock->method('getResource')->willReturn($resourceMock);
        $resourceMock->method('getConnection')->willReturn($connectionMock);
        $resourceMock->method('getEntityTable')->willReturn('catalog_product_entity');
        
        // Simulate Commerce Cloud with updated_in column
        $connectionMock->method('tableColumnExists')
            ->with('catalog_product_entity', 'updated_in')
            ->willReturn(true);
        
        $collectionMock->method('getSelect')->willReturn($selectMock);
        
        $this->productCollectionFactoryMock->method('create')->willReturn($collectionMock);
        $collectionMock->method('addFieldToFilter')->willReturnSelf();
        $collectionMock->method('addAttributeToSelect')->willReturnSelf();
        
        $this->scopeConfigMock->method('getValue')->willReturn('0');
        
        // Expect staging filter to be applied
        $selectMock->expects($this->once())
            ->method('where')
            ->with('e.updated_in = ?', 2147483647)
            ->willReturnSelf();
        
        $result = $this->productCollectionHelper->getProductsBySkuArray($skus);
        
        $this->assertSame($collectionMock, $result);
    }

    /**
     * Test getProductsBySkuArray handles exception and returns null
     */
    public function testGetProductsBySkuArrayHandlesException(): void
    {
        $skus = ['SKU1'];
        
        $this->productCollectionFactoryMock->method('create')
            ->willThrowException(new \Exception('Database error'));
        
        // Expect error to be logged
        $this->coveoLoggerMock->expects($this->once())
            ->method('error')
            ->with('Database error');
        
        $result = $this->productCollectionHelper->getProductsBySkuArray($skus);
        
        $this->assertNull($result);
    }

    /**
     * Test getProductsBySkuArray calls error callback on exception
     */
    public function testGetProductsBySkuArrayCallsErrorCallback(): void
    {
        $skus = ['SKU1'];
        $callbackCalled = false;
        $callbackMessage = '';
        
        $sendEmailCallback = function ($message, $type, $extra) use (&$callbackCalled, &$callbackMessage) {
            $callbackCalled = true;
            $callbackMessage = $message;
        };
        
        $this->productCollectionFactoryMock->method('create')
            ->willThrowException(new \Exception('Connection failed'));
        
        $result = $this->productCollectionHelper->getProductsBySkuArray($skus, null, $sendEmailCallback);
        
        $this->assertNull($result);
        $this->assertTrue($callbackCalled);
        $this->assertEquals('Connection failed', $callbackMessage);
    }
}
