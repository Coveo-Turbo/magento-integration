<?php
/**
 * Magento Product Population Script
 * 
 * Usage:
 * php populate_products.php <target_total_count>
 * 
 * Examples:
 * php populate_products.php 100     # Add products up to 100 total
 * php populate_products.php 1000    # Add products up to 1000 total
 * php populate_products.php 10000   # Add products up to 10000 total
 * php populate_products.php 100000  # Add products up to 100000 total
 */

use Magento\Framework\App\Bootstrap;
use Magento\Catalog\Api\ProductRepositoryInterface;
use Magento\Catalog\Api\Data\ProductInterfaceFactory;
use Magento\Catalog\Model\Product\Attribute\Source\Status;
use Magento\Catalog\Model\Product\Type;
use Magento\Catalog\Model\Product\Visibility;
use Magento\Framework\App\State;
use Magento\Store\Model\StoreManagerInterface;
use Magento\Catalog\Model\ResourceModel\Product\CollectionFactory as ProductCollectionFactory;

// Try to find bootstrap.php - handle different Magento root locations
$possiblePaths = [
    __DIR__ . '/app/bootstrap.php',           // Script in Magento root
    __DIR__ . '/../../app/bootstrap.php',     // Script in subdirectory
    __DIR__ . '/../../../app/bootstrap.php',  // Script in deeper subdirectory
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
    echo "Please run this script from the Magento root directory.\n";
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
$productCollectionFactory = $objectManager->get(ProductCollectionFactory::class);

// Parse arguments
if ($argc < 2) {
    echo "Usage: php populate_products.php <target_total_count>\n";
    echo "Examples:\n";
    echo "  php populate_products.php 100\n";
    echo "  php populate_products.php 1000\n";
    echo "  php populate_products.php 10000\n";
    echo "  php populate_products.php 100000\n";
    exit(1);
}

$targetTotal = (int)$argv[1];

if ($targetTotal <= 0) {
    echo "Error: Target count must be a positive integer\n";
    exit(1);
}

// Count existing products
$collection = $productCollectionFactory->create();
$currentCount = $collection->getSize();

echo "========================================\n";
echo "Magento Product Population Script\n";
echo "========================================\n";
echo "Current products: {$currentCount}\n";
echo "Target total: {$targetTotal}\n";

if ($currentCount >= $targetTotal) {
    echo "Target already reached or exceeded. No products will be added.\n";
    exit(0);
}

$productsToCreate = $targetTotal - $currentCount;
echo "Products to create: {$productsToCreate}\n";
echo "========================================\n\n";

// Confirm action
if ($productsToCreate > 1000) {
    echo "WARNING: You are about to create {$productsToCreate} products.\n";
    echo "This operation may take a significant amount of time.\n";
    echo "Press Ctrl+C to cancel or wait 5 seconds to continue...\n";
    sleep(5);
}

// Get default attribute set
$eavConfig = $objectManager->get(\Magento\Eav\Model\Config::class);
$attributeSetId = $eavConfig->getEntityType('catalog_product')->getDefaultAttributeSetId();

// Get default website and store
$websiteId = $storeManager->getWebsite()->getId();
$storeId = $storeManager->getStore()->getId();

// Batch configuration
$batchSize = 100;
$totalBatches = ceil($productsToCreate / $batchSize);

echo "Creating products in batches of {$batchSize}...\n\n";

$startTime = time();
$successCount = 0;
$errorCount = 0;
$lastProgressUpdate = 0;

for ($batch = 0; $batch < $totalBatches; $batch++) {
    $batchStartTime = time();
    $productsInThisBatch = min($batchSize, $productsToCreate - ($batch * $batchSize));
    
    for ($i = 0; $i < $productsInThisBatch; $i++) {
        $productIndex = $currentCount + ($batch * $batchSize) + $i + 1;
        
        try {
            // Generate unique SKU and name
            $sku = sprintf('TEST-PRODUCT-%08d', $productIndex);
            $name = sprintf('Test Product %d', $productIndex);
            // Generate unique URL key with random suffix to avoid conflicts
            $urlKey = strtolower($sku) . '-' . substr(md5(microtime(true) . $productIndex), 0, 8);
            
            // Create product
            $product = $productFactory->create();
            $product->setSku($sku);
            $product->setName($name);
            $product->setUrlKey($urlKey);
            $product->setAttributeSetId($attributeSetId);
            $product->setStatus(Status::STATUS_ENABLED);
            $product->setVisibility(Visibility::VISIBILITY_BOTH);
            $product->setTypeId(Type::TYPE_SIMPLE);
            $product->setPrice(rand(10, 500) + (rand(0, 99) / 100));
            $product->setWeight(rand(1, 20) / 10);
            
            // Set stock data
            $product->setStockData([
                'use_config_manage_stock' => 1,
                'manage_stock' => 1,
                'is_in_stock' => 1,
                'qty' => rand(0, 1000)
            ]);
            
            // Set description
            $product->setDescription("This is a test product created for Coveo connector testing. Product number: {$productIndex}");
            $product->setShortDescription("Test product {$productIndex}");
            
            // Set website
            $product->setWebsiteIds([$websiteId]);
            
            // Save product
            $productRepository->save($product);
            $successCount++;
            
            // Show progress
            $totalCreated = ($batch * $batchSize) + $i + 1;
            $percentComplete = round(($totalCreated / $productsToCreate) * 100, 1);
            
            // Update progress every 1% or every 100 products, whichever is less frequent
            if ($percentComplete >= $lastProgressUpdate + 1 || $totalCreated % 100 == 0 || $totalCreated == $productsToCreate) {
                $elapsed = time() - $startTime;
                $rate = $totalCreated / max($elapsed, 1);
                $remaining = $productsToCreate - $totalCreated;
                $eta = $remaining / max($rate, 0.1);
                
                echo sprintf(
                    "\rProgress: %d/%d (%.1f%%) | Rate: %.1f/sec | ETA: %s | Errors: %d",
                    $totalCreated,
                    $productsToCreate,
                    $percentComplete,
                    $rate,
                    formatTime($eta),
                    $errorCount
                );
                
                $lastProgressUpdate = floor($percentComplete);
            }
            
        } catch (\Exception $e) {
            $errorCount++;
            if ($errorCount <= 10) {
                echo "\nError creating product {$sku}: " . $e->getMessage() . "\n";
            }
        }
    }
    
    // Clean memory after each batch
    if ($batch % 10 == 0 && $batch > 0) {
        gc_collect_cycles();
    }
}

echo "\n\n========================================\n";
echo "Product Creation Complete\n";
echo "========================================\n";
echo "Successfully created: {$successCount} products\n";
echo "Errors encountered: {$errorCount}\n";
echo "Total time: " . formatTime(time() - $startTime) . "\n";
echo "Average rate: " . round($successCount / max(time() - $startTime, 1), 2) . " products/sec\n";
echo "========================================\n\n";

// Verify final count
$finalCollection = $productCollectionFactory->create();
$finalCount = $finalCollection->getSize();
echo "Final product count in catalog: {$finalCount}\n";

/**
 * Format seconds into human-readable time
 */
function formatTime($seconds) {
    $seconds = (int)$seconds;
    $hours = (int)floor($seconds / 3600);
    $minutes = (int)floor(($seconds % 3600) / 60);
    $secs = (int)($seconds % 60);
    
    if ($hours > 0) {
        return sprintf("%dh %dm %ds", $hours, $minutes, $secs);
    } elseif ($minutes > 0) {
        return sprintf("%dm %ds", $minutes, $secs);
    } else {
        return sprintf("%ds", $secs);
    }
}
