<?php
/**
 * Coveo Connector Category Filter Helper.
 *
 * @category: Magento
 * @package: Coveo/CoveoConnector
 * @copyright: Copyright © 2022 Magento, Inc. All rights reserved.
 * See COPYING.txt for license details.
 * @author: Perficient and Coveo
 * @keywords: Module Coveo_CoveoConnector
 */

namespace Coveo\CoveoConnector\Helper\Category;

use Magento\Framework\App\Config\ScopeConfigInterface;
use Magento\Catalog\Model\Category;

/**
 * Class CategoryFilterHelper
 * Handles category filtering configuration for Coveo connector
 * @package Coveo\CoveoConnector\Helper\Category
 */
class CategoryFilterHelper
{
    const XML_PATH_CATEGORY_FILTER_ENABLED = 'coveoconnector/category_filter_tab/category_filter_enabled';
    const XML_PATH_CATEGORY_FILTER_ATTRIBUTE = 'coveoconnector/category_filter_tab/category_filter_attribute';
    const XML_PATH_CATEGORY_FILTER_ACTION = 'coveoconnector/category_filter_tab/category_filter_action';
    const XML_PATH_CATEGORY_FILTER_CONDITION = 'coveoconnector/category_filter_tab/category_filter_condition';

    /**
     * @var ScopeConfigInterface
     */
    protected $scopeConfig;

    /**
     * @param ScopeConfigInterface $scopeConfig
     */
    public function __construct(
        ScopeConfigInterface $scopeConfig
    ) {
        $this->scopeConfig = $scopeConfig;
    }

    /**
     * Check if category filtering is enabled
     *
     * @return bool
     */
    public function isCategoryFilterEnabled()
    {
        return (bool)$this->scopeConfig->getValue(
            self::XML_PATH_CATEGORY_FILTER_ENABLED,
            ScopeConfigInterface::SCOPE_TYPE_DEFAULT
        );
    }

    /**
     * Get the category attribute to filter by
     *
     * @return string|null
     */
    public function getCategoryFilterAttribute()
    {
        return $this->scopeConfig->getValue(
            self::XML_PATH_CATEGORY_FILTER_ATTRIBUTE,
            ScopeConfigInterface::SCOPE_TYPE_DEFAULT
        );
    }

    /**
     * Get the category filter action (include or exclude)
     *
     * @return string|null Returns 'include' or 'exclude'
     */
    public function getCategoryFilterAction()
    {
        return $this->scopeConfig->getValue(
            self::XML_PATH_CATEGORY_FILTER_ACTION,
            ScopeConfigInterface::SCOPE_TYPE_DEFAULT
        );
    }

    /**
     * Get the category filter condition value
     * Returns: '1' or '0' representing the attribute value to match
     *
     * @return string|null
     */
    public function getCategoryFilterCondition()
    {
        return $this->scopeConfig->getValue(
            self::XML_PATH_CATEGORY_FILTER_CONDITION,
            ScopeConfigInterface::SCOPE_TYPE_DEFAULT
        );
    }

    /**
     * Check if a category should be included based on the configured filter rules
     *
     * Note: This method assumes the category has the filter attribute loaded.
     * Categories from collections with addAttributeToSelect('*') will have all attributes.
     * Categories loaded via CategoryRepository::get() also load all attributes for the store context.
     * If the filter attribute is not loaded (returns null), the category will be treated as
     * not matching the condition (attribute value = false/0).
     *
     * @param \Magento\Catalog\Model\Category $category
     * @return bool True if category should be included, false if it should be excluded
     */
    public function shouldIncludeCategory($category)
    {
        // If filtering is disabled, include all categories (that pass is_active check elsewhere)
        if (!$this->isCategoryFilterEnabled()) {
            return true;
        }

        $filterAction = $this->getCategoryFilterAction();
        $filterAttribute = $this->getCategoryFilterAttribute();
        $filterCondition = $this->getCategoryFilterCondition();

        // If not fully configured, include all
        // Note: Using explicit null/empty string checks instead of empty() to avoid treating '0' as empty
        // $filterCondition can be '0' (No) or '1' (Yes), both are valid - only null/empty means not configured
        if ($filterAction === null || $filterAction === '' || 
            $filterAttribute === null || $filterAttribute === '' || 
            $filterCondition === null || $filterCondition === '') {
            return true;
        }

        // Get the attribute value from the category
        // Note: If attribute is not loaded, getData() returns null which is treated as false/0
        $attributeValue = $category->getData($filterAttribute);
        
        // Normalize to boolean-like comparison using strict type checking
        // Accepts: 1, '1', true as truthy values; all others (null, '', 0, '0', false) as falsy
        $isValueTrue = in_array($attributeValue, [1, '1', true], true);
        $isTargetTrue = ($filterCondition === '1');
        
        // Check if the category's attribute value matches the target condition
        $matchesCondition = ($isValueTrue === $isTargetTrue);

        // Apply the action
        if ($filterAction === 'include') {
            // Include only if value matches target
            return $matchesCondition;
        } elseif ($filterAction === 'exclude') {
            // Exclude if value matches target (so include if it doesn't match)
            return !$matchesCondition;
        }

        return true; // Default to include
    }
}
