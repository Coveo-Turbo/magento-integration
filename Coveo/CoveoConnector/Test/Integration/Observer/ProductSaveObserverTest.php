<?php
/**
 * Integration tests for Product Save Observer
 * Tests that product save events trigger sync table updates
 */
namespace Coveo\CoveoConnector\Test\Integration\Observer;

use Magento\TestFramework\Helper\Bootstrap;
use PHPUnit\Framework\TestCase;
use Magento\Catalog\Model\ProductFactory;
use Magento\Catalog\Api\ProductRepositoryInterface;
use Magento\Framework\App\ResourceConnection;
use Magento\Catalog\Model\Product\Type;
use Magento\Catalog\Model\Product\Attribute\Source\Status;
use Magento\Catalog\Model\Product\Visibility;

class ProductSaveObserverTest extends TestCase
{
    /**
     * @var ProductFactory
     */
    private $productFactory;

    /**
     * @var ProductRepositoryInterface
     */
    private $productRepository;

    /**
     * @var ResourceConnection
     */
    private $resourceConnection;

    /**
     * @var \Magento\Framework\DB\Adapter\AdapterInterface
     */
    private $connection;

    /**
     * @var array
     */
    private $createdProductIds = [];

    protected function setUp(): void
    {
        $objectManager = Bootstrap::getObjectManager();
        $this->productFactory = $objectManager->get(ProductFactory::class);
        $this->productRepository = $objectManager->get(ProductRepositoryInterface::class);
        $this->resourceConnection = $objectManager->get(ResourceConnection::class);
        $this->connection = $this->resourceConnection->getConnection();
    }

    protected function tearDown(): void
    {
        // Clean up created products
        foreach ($this->createdProductIds as $productId) {
            try {
                $this->productRepository->deleteById($productId);
            } catch (\Exception $e) {
                // Product already deleted or doesn't exist
            }
        }

        // Clean up sync table test records by SKU prefix
        $this->connection->delete(
            $this->resourceConnection->getTableName('coveo_record_sync'),
            ['product_sku LIKE ?' => 'TEST-SKU-%']
        );

        $this->createdProductIds = [];
    }

    public function testProductSaveCreatesSyncRecord()
    {
        // Create a test product
        $product = $this->productFactory->create();
        $product->setTypeId(Type::TYPE_SIMPLE)
            ->setAttributeSetId(4)
            ->setWebsiteIds([1])
            ->setName('Test Product for Sync ' . time())
            ->setSku('TEST-SKU-SYNC-' . time())
            ->setPrice(99.99)
            ->setStatus(Status::STATUS_ENABLED)
            ->setVisibility(Visibility::VISIBILITY_BOTH)
            ->setStockData(['use_config_manage_stock' => 1, 'qty' => 100, 'is_in_stock' => 1]);

        $product = $this->productRepository->save($product);
        $this->createdProductIds[] = $product->getId();

        // Check if sync record was created (observers execute synchronously)
        $select = $this->connection->select()
            ->from($this->resourceConnection->getTableName('coveo_record_sync'))
            ->where('product_sku = ?', $product->getSku())
            ->order('timestamp DESC')
            ->limit(1);

        $syncRecord = $this->connection->fetchRow($select);

        $this->assertNotEmpty($syncRecord, 'Sync record should be created after product save');
        $this->assertEquals($product->getSku(), $syncRecord['product_sku']);
        $this->assertTrue(
            in_array($syncRecord['action'], ['U', 'I']),
            'Action should be U (update) or I (insert), got: ' . $syncRecord['action']
        );
    }

    public function testProductUpdateCreatesSyncRecord()
    {
        // Create a test product
        $product = $this->productFactory->create();
        $product->setTypeId(Type::TYPE_SIMPLE)
            ->setAttributeSetId(4)
            ->setWebsiteIds([1])
            ->setName('Test Product Update ' . time())
            ->setSku('TEST-SKU-UPDATE-' . time())
            ->setPrice(49.99)
            ->setStatus(Status::STATUS_ENABLED)
            ->setVisibility(Visibility::VISIBILITY_BOTH)
            ->setStockData(['use_config_manage_stock' => 1, 'qty' => 50, 'is_in_stock' => 1]);

        $product = $this->productRepository->save($product);
        $this->createdProductIds[] = $product->getId();

        sleep(1);

        // Get initial record count
        $select = $this->connection->select()
            ->from($this->resourceConnection->getTableName('coveo_record_sync'), ['COUNT(*)'])
            ->where('product_sku = ?', $product->getSku());
        $initialCount = $this->connection->fetchOne($select);

        // Update the product
        $product->setPrice(59.99);
        $this->productRepository->save($product);

        sleep(1);

        // Check if new sync record was created
        $select = $this->connection->select()
            ->from($this->resourceConnection->getTableName('coveo_record_sync'), ['COUNT(*)'])
            ->where('product_sku = ?', $product->getSku());
        $updatedCount = $this->connection->fetchOne($select);

        $this->assertGreaterThan(
            $initialCount,
            $updatedCount,
            'New sync record should be created after product update'
        );
    }

    public function testProductDisableCreatesSyncRecord()
    {
        // Create an enabled product
        $product = $this->productFactory->create();
        $product->setTypeId(Type::TYPE_SIMPLE)
            ->setAttributeSetId(4)
            ->setWebsiteIds([1])
            ->setName('Test Product Disable ' . time())
            ->setSku('TEST-SKU-DISABLE-' . time())
            ->setPrice(79.99)
            ->setStatus(Status::STATUS_ENABLED)
            ->setVisibility(Visibility::VISIBILITY_BOTH)
            ->setStockData(['use_config_manage_stock' => 1, 'qty' => 75, 'is_in_stock' => 1]);

        $product = $this->productRepository->save($product);
        $this->createdProductIds[] = $product->getId();

        sleep(1);

        // Disable the product
        $product->setStatus(Status::STATUS_DISABLED);
        $this->productRepository->save($product);

        // Check if sync record was created
        $select = $this->connection->select()
            ->from($this->resourceConnection->getTableName('coveo_record_sync'))
            ->where('product_sku = ?', $product->getSku())
            ->order('timestamp DESC')
            ->limit(1);

        $syncRecord = $this->connection->fetchRow($select);

        $this->assertNotEmpty($syncRecord, 'Sync record should be created after product disable');
        // Action could be 'U' (update) or 'D' (delete) depending on configuration
        $this->assertTrue(
            in_array($syncRecord['action'], ['U', 'D']),
            'Action should be U (update) or D (delete), got: ' . $syncRecord['action']
        );
    }
}
