<?php
/**
 * Create Configurable Product Attributes
 * 
 * Creates color and size attributes for configurable products
 * 
 * Usage:
 * php create_configurable_attributes.php
 */

use Magento\Framework\App\Bootstrap;
use Magento\Framework\App\State;
use Magento\Eav\Setup\EavSetup;
use Magento\Eav\Setup\EavSetupFactory;
use Magento\Eav\Model\Entity\Attribute\ScopedAttributeInterface;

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

echo "========================================\n";
echo "Creating Configurable Attributes\n";
echo "========================================\n\n";

// Get EAV setup
$eavSetupFactory = $objectManager->get(EavSetupFactory::class);
$eavSetup = $eavSetupFactory->create();

// Create Color attribute
echo "Creating 'color' attribute...\n";
try {
    // Check if attribute exists
    $colorAttr = $eavSetup->getAttribute(\Magento\Catalog\Model\Product::ENTITY, 'color');
    
    if ($colorAttr) {
        echo "✓ Color attribute already exists (ID: {$colorAttr['attribute_id']})\n";
        echo "  Adding/updating options...\n";
        
        // Add options to existing attribute
        $eavSetup->addAttributeOption([
            'attribute_id' => $colorAttr['attribute_id'],
            'values' => [
                'Red',
                'Blue',
                'Green',
                'Black',
                'White',
                'Yellow',
                'Orange',
                'Purple',
            ],
        ]);
        
        // Ensure it's configurable
        $eavSetup->updateAttribute(
            \Magento\Catalog\Model\Product::ENTITY,
            'color',
            'is_configurable',
            true
        );
        
        echo "  ✓ Options added\n";
    } else {
        $eavSetup->addAttribute(
            \Magento\Catalog\Model\Product::ENTITY,
            'color',
            [
                'type' => 'int',
                'label' => 'Color',
                'input' => 'select',
                'source' => \Magento\Eav\Model\Entity\Attribute\Source\Table::class,
                'required' => false,
                'sort_order' => 50,
                'global' => ScopedAttributeInterface::SCOPE_GLOBAL,
                'used_in_product_listing' => true,
                'visible_on_front' => true,
                'user_defined' => true,
                'searchable' => true,
                'filterable' => true,
                'comparable' => true,
                'visible_in_advanced_search' => true,
                'is_used_in_grid' => true,
                'is_visible_in_grid' => false,
                'is_filterable_in_grid' => true,
                'option' => [
                    'values' => [
                        'Red',
                        'Blue',
                        'Green',
                        'Black',
                        'White',
                        'Yellow',
                        'Orange',
                        'Purple',
                    ],
                ],
            ]
        );
        
        // Make it usable for configurable products
        $eavSetup->updateAttribute(
            \Magento\Catalog\Model\Product::ENTITY,
            'color',
            'is_configurable',
            true
        );
        
        echo "✓ Color attribute created successfully\n";
    }
} catch (\Exception $e) {
    echo "✗ Error creating color attribute: " . $e->getMessage() . "\n";
}

// Create Size attribute
echo "\nCreating 'size' attribute...\n";
try {
    // Check if attribute exists
    $sizeAttr = $eavSetup->getAttribute(\Magento\Catalog\Model\Product::ENTITY, 'size');
    
    if ($sizeAttr) {
        echo "✓ Size attribute already exists (ID: {$sizeAttr['attribute_id']})\n";
    } else {
        $eavSetup->addAttribute(
            \Magento\Catalog\Model\Product::ENTITY,
            'size',
            [
                'type' => 'int',
                'label' => 'Size',
                'input' => 'select',
                'source' => \Magento\Eav\Model\Entity\Attribute\Source\Table::class,
                'required' => false,
                'sort_order' => 51,
                'global' => ScopedAttributeInterface::SCOPE_GLOBAL,
                'used_in_product_listing' => true,
                'visible_on_front' => true,
                'user_defined' => true,
                'searchable' => true,
                'filterable' => true,
                'comparable' => true,
                'visible_in_advanced_search' => true,
                'is_used_in_grid' => true,
                'is_visible_in_grid' => false,
                'is_filterable_in_grid' => true,
                'option' => [
                    'values' => [
                        'XS',
                        'S',
                        'M',
                        'L',
                        'XL',
                        'XXL',
                    ],
                ],
            ]
        );
        
        // Make it usable for configurable products
        $eavSetup->updateAttribute(
            \Magento\Catalog\Model\Product::ENTITY,
            'size',
            'is_configurable',
            true
        );
        
        echo "✓ Size attribute created successfully\n";
    }
} catch (\Exception $e) {
    echo "✗ Error creating size attribute: " . $e->getMessage() . "\n";
}

echo "\n========================================\n";
echo "Clearing cache...\n";
echo "========================================\n";

try {
    $cacheTypeList = $objectManager->get(\Magento\Framework\App\Cache\TypeListInterface::class);
    $cacheFrontendPool = $objectManager->get(\Magento\Framework\App\Cache\Frontend\Pool::class);
    
    $types = ['config', 'eav', 'full_page'];
    foreach ($types as $type) {
        $cacheTypeList->cleanType($type);
    }
    
    foreach ($cacheFrontendPool as $cacheFrontend) {
        $cacheFrontend->getBackend()->clean();
    }
    
    echo "✓ Cache cleared\n";
} catch (\Exception $e) {
    echo "✗ Error clearing cache: " . $e->getMessage() . "\n";
}

echo "\n========================================\n";
echo "Done!\n";
echo "========================================\n";
echo "\nYou can now create configurable products using 'color' and 'size' attributes.\n\n";
