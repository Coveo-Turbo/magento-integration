<?php
/**
 * Reads the active categories of a store view with their name path and storefront URL.
 *
 * @category: Magento
 * @package: Coveo/CoveoConnector
 * @author: Perficient and Coveo
 */

namespace Coveo\CoveoConnector\Model\Listing;

use Coveo\CoveoConnector\Helper\Category\CategoryFilterHelper;
use Magento\Catalog\Model\ResourceModel\Category\CollectionFactory;
use Magento\Framework\App\Area;
use Magento\Store\Model\App\Emulation;
use Magento\Store\Model\StoreManagerInterface;

class CategoryProvider
{
    /**
     * @var CollectionFactory
     */
    private $collectionFactory;

    /**
     * @var StoreManagerInterface
     */
    private $storeManager;

    /**
     * @var Emulation
     */
    private $emulation;

    /**
     * @var CategoryFilterHelper
     */
    private $categoryFilter;

    /**
     * @param CollectionFactory $collectionFactory
     * @param StoreManagerInterface $storeManager
     * @param Emulation $emulation
     * @param CategoryFilterHelper $categoryFilter
     */
    public function __construct(
        CollectionFactory $collectionFactory,
        StoreManagerInterface $storeManager,
        Emulation $emulation,
        CategoryFilterHelper $categoryFilter
    ) {
        $this->collectionFactory = $collectionFactory;
        $this->storeManager = $storeManager;
        $this->emulation = $emulation;
        $this->categoryFilter = $categoryFilter;
    }

    /**
     * Categories under the store's root, as the product sync sees them.
     * The path uses names joined with "|" like ec_category. Like the product sync
     * (CategoryCacheHelper), it skips the IDs 0, 1 and 2 only. A store root with another
     * ID keeps its name as the first part of the path.
     * A category is skipped when it or a parent is inactive or excluded by the category filter.
     *
     * @param int $storeId
     * @return array<int, array{id: int, name: string, path: string, url: string}>
     */
    public function getCategories(int $storeId): array
    {
        $rootId = (int)$this->storeManager->getStore($storeId)->getRootCategoryId();

        $env = $this->emulation->startEnvironmentEmulation($storeId, Area::AREA_FRONTEND, true);
        try {
            $collection = $this->collectionFactory->create();
            $collection->setStoreId($storeId);
            $collection->addAttributeToSelect('*');
            // The store root is loaded too: the product sync puts its name in the path
            // when the root ID is not 2, and the listing rules must use the same path.
            $collection->addFieldToFilter('path', [
                ['like' => '1/' . $rootId],
                ['like' => '1/' . $rootId . '/%'],
            ]);
            $collection->addIsActiveFilter();
            $collection->addUrlRewriteToResult();
            $collection->setOrder('level', 'ASC');

            $byId = [];
            foreach ($collection as $category) {
                $byId[(int)$category->getId()] = [
                    'name' => (string)$category->getName(),
                    'url' => (string)strtok((string)$category->getUrl(), '?#'),
                    'path' => (string)$category->getPath(),
                    'included' => (bool)$this->categoryFilter->shouldIncludeCategory($category),
                ];
            }
        } finally {
            $this->emulation->stopEnvironmentEmulation($env);
        }

        return $this->buildPaths($byId, $rootId);
    }

    /**
     * @param array $byId
     * @param int $rootId
     * @return array
     */
    public function buildPaths(array $byId, int $rootId): array
    {
        $result = [];
        foreach ($byId as $id => $category) {
            // The store root itself is not a page.
            if ($id === $rootId) {
                continue;
            }
            $names = [];
            $ok = true;
            foreach (explode('/', $category['path']) as $pathId) {
                $pathId = (int)$pathId;
                // Same IDs the product sync skips (CategoryCacheHelper)
                if ($pathId <= 2) {
                    continue;
                }
                // A missing parent is inactive or outside the store: skip the child too.
                if (!isset($byId[$pathId]) || !$byId[$pathId]['included']) {
                    $ok = false;
                    break;
                }
                $names[] = $byId[$pathId]['name'];
            }
            if (!$ok || $category['url'] === '' || $names === []) {
                continue;
            }
            $result[] = [
                'id' => $id,
                'name' => $category['name'],
                'path' => implode('|', $names),
                'url' => $category['url'],
            ];
        }
        return $result;
    }
}
