<?php
/**
 * Conditional SharedCatalog Collection Factory
 * 
 * @category: Magento
 * @package: Coveo/CoveoConnector
 */

namespace Coveo\CoveoConnector\Model;

use Magento\Framework\ObjectManagerInterface;

/**
 * Factory for SharedCatalog collection that works with both Community and Commerce editions
 */
class SharedCatalogCollectionFactory
{
    /**
     * @var ObjectManagerInterface
     */
    private $objectManager;

    /**
     * @param ObjectManagerInterface $objectManager
     */
    public function __construct(ObjectManagerInterface $objectManager)
    {
        $this->objectManager = $objectManager;
    }

    /**
     * Create SharedCatalog collection if B2B module is available
     *
     * @return object|null
     */
    public function create()
    {
        // Check if SharedCatalog collection factory exists (B2B module installed)
        $factoryClass = 'Magento\SharedCatalog\Ui\DataProvider\Collection\SharedCatalogFactory';
        
        if (class_exists($factoryClass)) {
            $factory = $this->objectManager->get($factoryClass);
            return $factory->create();
        }
        
        return null;
    }
}