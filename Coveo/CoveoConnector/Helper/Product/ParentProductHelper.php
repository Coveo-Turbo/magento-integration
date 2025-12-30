<?php
/**
 * Coveo Connector Parent Product Helper.
 *
 * @category: Magento
 * @package: Coveo/CoveoConnector
 * @copyright: Copyright © 2022 Magento, Inc. All rights reserved.
 * See COPYING.txt for license details.
 * @author: Perficient and Coveo
 * @keywords: Module Coveo_CoveoConnector
 */

namespace Coveo\CoveoConnector\Helper\Product;

use Magento\ConfigurableProduct\Model\Product\Type\Configurable;
use Magento\Bundle\Model\Product\Type as BundleType;
use Magento\GroupedProduct\Model\Product\Type\Grouped;
use Magento\GroupedProduct\Model\ResourceModel\Product\Link;
use Coveo\CoveoConnector\Logger\Logger as CoveoLogger;

/**
 * Class ParentProductHelper
 * Handles parent product ID lookups for configurable, bundle, and grouped products
 * @package Coveo\CoveoConnector\Helper\Product
 */
class ParentProductHelper
{
    /**
     * @var Configurable
     */
    protected $configurable;

    /**
     * @var BundleType
     */
    protected $typeBundle;

    /**
     * @var Grouped
     */
    protected $grouped;

    /**
     * @var CoveoLogger
     */
    protected $coveoLogger;

    /**
     * @param Configurable $configurable
     * @param BundleType $typeBundle
     * @param Grouped $grouped
     * @param CoveoLogger $coveoLogger
     */
    public function __construct(
        Configurable $configurable,
        BundleType $typeBundle,
        Grouped $grouped,
        CoveoLogger $coveoLogger
    ) {
        $this->configurable = $configurable;
        $this->typeBundle = $typeBundle;
        $this->grouped = $grouped;
        $this->coveoLogger = $coveoLogger;
    }

    /**
     * Get Configurable Parent Id By Child
     *
     * @param int $productId
     * @param callable|null $sendEmailCallback Optional callback for error notifications
     * @return array|null
     */
    public function getConfigurableParentIds($productId, $sendEmailCallback = null)
    {
        try {
            $productIDS = $this->configurable->getParentIdsByChild($productId);
            return $productIDS;
        } catch (\Exception $e) {
            $this->coveoLogger->error($e->getMessage());
            if ($sendEmailCallback !== null) {
                $sendEmailCallback($e->getMessage(), 'error', null);
            }
        }
        return null;
    }

    /**
     * Get Bundle Parent Ids By Child
     *
     * @param int $productId
     * @param callable|null $sendEmailCallback Optional callback for error notifications
     * @return array|null
     */
    public function getBundleParentIds($productId, $sendEmailCallback = null)
    {
        try {
            $productIDS = $this->typeBundle->getParentIdsByChild($productId);
            return $productIDS;
        } catch (\Exception $e) {
            $this->coveoLogger->error($e->getMessage());
            if ($sendEmailCallback !== null) {
                $sendEmailCallback($e->getMessage(), 'error', null);
            }
        }
        return null;
    }

    /**
     * Get Grouped Parent Ids By Child
     *
     * @param int $productId
     * @param callable|null $sendEmailCallback Optional callback for error notifications
     * @return array|null
     */
    public function getGroupedParentIds($productId, $sendEmailCallback = null)
    {
        try {
            $productIDS = $this->grouped->getParentIdsByChild($productId, Link::LINK_TYPE_GROUPED);
            return $productIDS;
        } catch (\Exception $e) {
            $this->coveoLogger->error($e->getMessage());
            if ($sendEmailCallback !== null) {
                $sendEmailCallback($e->getMessage(), 'error', null);
            }
        }
        return null;
    }

    /**
     * Get all parent product IDs for a child product (configurable, bundle, or grouped)
     *
     * @param int $productId
     * @param callable|null $sendEmailCallback Optional callback for error notifications
     * @return array Array of parent product IDs (may be empty)
     */
    public function getAllParentIds($productId, $sendEmailCallback = null)
    {
        $parentIds = [];
        
        // Check configurable parents
        $configurableParents = $this->getConfigurableParentIds($productId, $sendEmailCallback);
        if (!empty($configurableParents)) {
            $parentIds = array_merge($parentIds, $configurableParents);
        }
        
        // Check bundle parents
        $bundleParents = $this->getBundleParentIds($productId, $sendEmailCallback);
        if (!empty($bundleParents)) {
            $parentIds = array_merge($parentIds, $bundleParents);
        }
        
        // Check grouped parents
        $groupedParents = $this->getGroupedParentIds($productId, $sendEmailCallback);
        if (!empty($groupedParents)) {
            $parentIds = array_merge($parentIds, $groupedParents);
        }
        
        return array_unique($parentIds);
    }

    /**
     * Check if a product is a child of any composite product type
     *
     * @param int $productId
     * @return bool
     */
    public function isChildProduct($productId)
    {
        $parentIds = $this->getAllParentIds($productId);
        return !empty($parentIds);
    }
}
