<?php
/**
 * Coveo Connector data provider add new field for shared catalog
 *
 * @category: Magento
 * @package: Coveo/CoveoConnector
 * @copyright: Copyright © 2022 Magento, Inc. All rights reserved.
 * SSee COPYING.txt for license details.
 * @author: Perficient Developer <prajapati.anantkumar@perficient.com>
 * @keywords: Module Coveo_CoveoConnector
 */

namespace Coveo\CoveoConnector\Ui\DataProvider;

use Magento\Ui\DataProvider\Modifier\PoolInterface as Modifiers;

/**
 * Shared catalog edit form data provider.
 * Note: This class requires Magento Commerce (B2B) SharedCatalog module.
 */
class SharedCatalog extends \Magento\Ui\DataProvider\AbstractDataProvider
{
    /**
     * @var array
     */
    private $loadedData;

    /**
     * @var \Magento\Ui\DataProvider\Modifier\PoolInterface
     */
    private $modifiers;

    /**
     * @var \Coveo\CoveoConnector\Model\SharedCatalogCollectionFactory
     */
    private $collectionFactory;

    /**
     * SharedCatalog constructor.
     *
     * @param string $name
     * @param string $primaryFieldName
     * @param string $requestFieldName
     * @param \Coveo\CoveoConnector\Model\SharedCatalogCollectionFactory $collectionFactory
     * @param Modifiers $modifiers
     * @param array $meta [optional]
     * @param array $data [optional]
     */
    public function __construct(
        $name,
        $primaryFieldName,
        $requestFieldName,
        \Coveo\CoveoConnector\Model\SharedCatalogCollectionFactory $collectionFactory,
        Modifiers $modifiers,
        array $meta = [],
        array $data = []
    )
    {
        parent::__construct($name, $primaryFieldName, $requestFieldName, $meta, $data);
        $this->collectionFactory = $collectionFactory;
        $this->modifiers = $modifiers;
        
        // Create collection using our conditional factory
        $this->collection = $collectionFactory->create();
    }

    /**
     * Prepare shared catalog information.
     *
     * @param \Magento\Framework\Api\Search\DocumentInterface $catalog
     * @return array
     */
    public function getCatalogDetailsData(\Magento\Framework\Api\Search\DocumentInterface $catalog)
    {
        return [
            'name' => $catalog->getName(),
            'description' => $catalog->getDescription(),
            'customer_group_id' => $catalog->getCustomerGroupId(),
            'type' => $catalog->getType(),
            'tax_class_id' => $catalog->getTaxClassId(),
            'created_at' => $catalog->getCreatedAt(),
            'created_by' => $catalog->getCreatedBy(),
            'coveo_api_key' => $catalog->getCoveoApiKey(),
            'coveo_source_id' => $catalog->getCoveoSourceId(),
        ];
    }

    /**
     * {@inheritdoc}
     */
    public function getData()
    {
        if (isset($this->loadedData)) {
            return $this->loadedData;
        }

        // Return empty data if SharedCatalog collection is not available
        if (!$this->collection) {
            return [];
        }

        $items = $this->collection->getItems();

        /** @var \Magento\Framework\Api\Search\DocumentInterface $sharedCatalog */
        foreach ($items as $sharedCatalog) {
            $result['catalog_details'] = $this->getCatalogDetailsData($sharedCatalog);
            
            // Use string constant instead of interface constant for compatibility
            $result['shared_catalog_id'] = $sharedCatalog->getId();
            $this->loadedData[$sharedCatalog->getId()] = $result;
        }

        $data = ['items' => $this->loadedData, 'config' => $this->getConfigData()];
        foreach ($this->modifiers->getModifiersInstances() as $modifier) {
            $data = $modifier->modifyData($data);
        }
        $this->loadedData = $data['items'];
        $this->setConfigData($data['config']);

        return $this->loadedData;
    }
}
