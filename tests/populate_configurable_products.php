<?php
/**
 * Magento Configurable Product Population Script
 * 
 * Creates configurable products with simple product variants
 * 
 * Usage:
 * php populate_configurable_products.php <count> [variants_per_product]
 * 
 * Examples:
 * php populate_configurable_products.php 5          # Add 5 configurable products with 3 variants each
 * php populate_configurable_products.php 10 2       # Add 10 configurable products with 2 variants each
 */

use Magento\Framework\App\Bootstrap;
use Magento\Catalog\Api\ProductRepositoryInterface;
use Magento\Catalog\Api\Data\ProductInterfaceFactory;
use Magento\Catalog\Model\Product\Attribute\Source\Status;
use Magento\Catalog\Model\Product\Type;
use Magento\Catalog\Model\Product\Visibility;
use Magento\Framework\App\State;
use Magento\Store\Model\StoreManagerInterface;
use Magento\ConfigurableProduct\Helper\Product\Options\Factory;
use Magento\ConfigurableProduct\Model\Product\Type\Configurable;

// Try to find bootstrap.php
$possiblePaths = [
    __DIR__ . '/app/bootstrap.php',
    __DIR__ . '/../../app/bootstrap.php',
    __DIR__ . '/../../../app/bootstrap.php',
];

$bootstrapPath = null;
foreach ($possiblePaths as $path) {
    if (file_exists($path)) {
        $bootstrapPath = $path;
        break;
    }
}

if (!$bootstrapPath) {
    echo "Error: Could not find Magento bootstrap.php\n";
    exit(1);
}

require $bootstrapPath;

$bootstrap = Bootstrap::create(BP, $_SERVER);
$objectManager = $bootstrap->getObjectManager();

// Set area code
$state = $objectManager->get(State::class);
try {
    $state->setAreaCode('adminhtml');
} catch (\Exception $e) {
    // Area code already set
}

// Get services
$productRepository = $objectManager->get(ProductRepositoryInterface::class);
$productFactory = $objectManager->get(ProductInterfaceFactory::class);
$storeManager = $objectManager->get(StoreManagerInterface::class);
$eavConfig = $objectManager->get(\Magento\Eav\Model\Config::class);
$productAction = $objectManager->get(\Magento\Catalog\Model\Product\Action::class);

// Parse arguments
if ($argc < 2) {
    echo "Usage: php populate_configurable_products.php <count> [variants_per_product]\n";
    echo "Examples:\n";
    echo "  php populate_configurable_products.php 5      # 5 configurables with 3 variants each\n";
    echo "  php populate_configurable_products.php 10 2   # 10 configurables with 2 variants each\n";
    exit(1);
}

$configurableCount = (int)$argv[1];
$variantsPerProduct = isset($argv[2]) ? (int)$argv[2] : 3;

if ($configurableCount <= 0 || $variantsPerProduct <= 0) {
    echo "Error: Counts must be positive integers\n";
    exit(1);
}

echo "========================================\n";
echo "Configurable Product Population Script\n";
echo "========================================\n";
echo "Configurable products to create: {$configurableCount}\n";
echo "Variants per product: {$variantsPerProduct}\n";
echo "Total products (including variants): " . ($configurableCount * ($variantsPerProduct + 1)) . "\n";
echo "========================================\n\n";

// Get color attribute for configurable products
$colorAttribute = $eavConfig->getAttribute('catalog_product', 'color');
if (!$colorAttribute || !$colorAttribute->getId()) {
    echo "Error: 'color' attribute not found. Please run create_configurable_attributes.php first.\n";
    exit(1);
}

echo "Color attribute ID: " . $colorAttribute->getId() . "\n";

// Get attribute options
$colorOptions = [];
$attributeOptions = $colorAttribute->getSource()->getAllOptions();
foreach ($attributeOptions as $option) {
    if ($option['value']) {
        $colorOptions[] = [
            'label' => $option['label'],
            'value' => $option['value']
        ];
    }
}

echo "Available color options: " . count($colorOptions) . "\n";
foreach ($colorOptions as $opt) {
    echo "  - {$opt['label']} (value: {$opt['value']})\n";
}

if (empty($colorOptions)) {
    echo "Error: No color options found. Please check the color attribute configuration.\n";
    exit(1);
}
echo "\n";

// Get default attribute set
$attributeSetId = $eavConfig->getEntityType('catalog_product')->getDefaultAttributeSetId();

// Get default website and store
$websiteId = $storeManager->getWebsite()->getId();
$storeId = $storeManager->getStore()->getId();

$startTime = time();
$successCount = 0;
$errorCount = 0;

for ($i = 1; $i <= $configurableCount; $i++) {
    echo "Creating configurable product {$i}/{$configurableCount}...\n";
    
    try {
        // Find next available product ID
        $connection = $objectManager->get(\Magento\Framework\App\ResourceConnection::class)->getConnection();
        $maxId = $connection->fetchOne("SELECT MAX(entity_id) FROM catalog_product_entity");
        $baseId = $maxId + 1;
        
        // Create configurable product SKU and name
        $configurableSku = sprintf('CONFIG-PROD-%04d', $i);
        $configurableName = sprintf('Configurable Product %d', $i);
        
        // Create simple product variants first
        $variantIds = [];
        $variantSkus = [];
        
        for ($v = 0; $v < $variantsPerProduct; $v++) {
            $variantOption = $colorOptions[$v % count($colorOptions)];
            $variantSku = $configurableSku . '-' . strtoupper(substr($variantOption['label'], 0, 3));
            $variantName = $configurableName . ' - ' . $variantOption['label'];
            
            echo "  Creating variant: {$variantSku} (color: {$variantOption['label']})...\n";
            
            $variantProduct = $productFactory->create();
            $variantProduct->setSku($variantSku);
            $variantProduct->setName($variantName);
            $variantProduct->setAttributeSetId($attributeSetId);
            $variantProduct->setStatus(Status::STATUS_ENABLED);
            $variantProduct->setVisibility(Visibility::VISIBILITY_NOT_VISIBLE);
            $variantProduct->setTypeId(Type::TYPE_SIMPLE);
            $variantProduct->setPrice(rand(20, 100) + (rand(0, 99) / 100));
            $variantProduct->setWeight(rand(1, 10) / 10);
            $variantProduct->setWebsiteIds([$websiteId]);
            
            // IMPORTANT: Set color BEFORE first save using setData
            $variantProduct->setData('color', $variantOption['value']);
            
            $variantProduct->setStockData([
                'use_config_manage_stock' => 1,
                'qty' => rand(10, 100),
                'is_in_stock' => 1,
            ]);
            
            $savedVariant = $productRepository->save($variantProduct);
            
            $variantIds[] = $savedVariant->getId();
            $variantSkus[] = $variantSku;
            
            echo "  ✓ Created variant: {$variantSku} (ID: {$savedVariant->getId()}, color: {$variantOption['value']})\n";
        }
        
        // Create configurable product
        echo "  Creating configurable parent...\n";
        
        $configurableProduct = $productFactory->create();
        $configurableProduct->setSku($configurableSku);
        $configurableProduct->setName($configurableName);
        // Generate unique URL key with random suffix to avoid conflicts
        $urlKey = strtolower($configurableSku) . '-' . substr(md5(microtime(true) . $i), 0, 8);
        $configurableProduct->setUrlKey($urlKey);
        $configurableProduct->setAttributeSetId($attributeSetId);
        $configurableProduct->setStatus(Status::STATUS_ENABLED);
        $configurableProduct->setVisibility(Visibility::VISIBILITY_BOTH);
        $configurableProduct->setTypeId(Configurable::TYPE_CODE);
        $configurableProduct->setPrice(rand(20, 100) + (rand(0, 99) / 100));
        $configurableProduct->setWeight(rand(1, 10) / 10);
        $configurableProduct->setWebsiteIds([$websiteId]);
        $configurableProduct->setStockData([
            'use_config_manage_stock' => 1,
            'is_in_stock' => 1,
        ]);
        
        $savedConfigurable = $productRepository->save($configurableProduct);
        
        // Link variants to configurable product using proper API
        $configurableProduct = $productRepository->get($configurableSku);
        
        // Get configurable attributes option IDs
        $configurableAttributesData = [
            [
                'attribute_id' => $colorAttribute->getId(),
                'attribute_code' => $colorAttribute->getAttributeCode(),
                'label' => 'Color',
                'position' => 0,
                'values' => []
            ]
        ];
        
        // Build values array for each color option used
        $usedColors = [];
        for ($v = 0; $v < $variantsPerProduct; $v++) {
            $variantOption = $colorOptions[$v % count($colorOptions)];
            if (!in_array($variantOption['value'], $usedColors)) {
                $usedColors[] = $variantOption['value'];
                $configurableAttributesData[0]['values'][] = [
                    'value_index' => $variantOption['value']
                ];
            }
        }
        
        $configurableProduct->getTypeInstance()->setUsedProductAttributeIds(
            [$colorAttribute->getId()],
            $configurableProduct
        );
        
        $configurableProduct->setCanSaveConfigurableAttributes(true);
        $configurableProduct->setConfigurableAttributesData($configurableAttributesData);
        
        // Associate child products
        $configurableProduct->setAssociatedProductIds($variantIds);
        
        $productRepository->save($configurableProduct);
        
        echo "✓ Created configurable: {$configurableSku} with " . count($variantIds) . " variants\n\n";
        $successCount++;
        
    } catch (\Exception $e) {
        echo "✗ Error creating configurable product {$i}: " . $e->getMessage() . "\n\n";
        $errorCount++;
    }
    
    // Progress update every 5 products
    if ($i % 5 == 0) {
        $elapsed = time() - $startTime;
        $rate = $i / max($elapsed, 1);
        $remaining = ($configurableCount - $i) / max($rate, 0.1);
        echo "Progress: {$i}/{$configurableCount} | Elapsed: {$elapsed}s | Est. remaining: " . round($remaining) . "s\n\n";
    }
}

$totalTime = time() - $startTime;

echo "\n========================================\n";
echo "Summary\n";
echo "========================================\n";
echo "Configurable products created: {$successCount}\n";
echo "Errors: {$errorCount}\n";
echo "Total time: {$totalTime} seconds\n";
echo "========================================\n";

if ($successCount > 0) {
    echo "\nReindexing...\n";
    $indexerFactory = $objectManager->get(\Magento\Indexer\Model\IndexerFactory::class);
    $indexerIds = [
        'catalog_product_attribute',
        'catalog_product_price',
        'cataloginventory_stock',
        'catalog_product_flat',
    ];
    
    foreach ($indexerIds as $indexerId) {
        try {
            $indexer = $indexerFactory->create();
            $indexer->load($indexerId);
            $indexer->reindexAll();
            echo "✓ Reindexed: {$indexerId}\n";
        } catch (\Exception $e) {
            echo "✗ Failed to reindex {$indexerId}: " . $e->getMessage() . "\n";
        }
    }
}

echo "\nDone!\n";
