<?php
/**
 * Config for Category Attribute selection
 *
 * @category: Magento
 * @package: Coveo/CoveoConnector
 * @copyright: Copyright © 2022 Magento, Inc. All rights reserved.
 * See COPYING.txt for license details.
 * @license: Magento Enterprise Edition (MEE) license
 * @author: Perficient and Coveo
 * @keywords: Module Coveo_CoveoConnector
 */

namespace Coveo\CoveoConnector\Model\Config\Source;

use Magento\Framework\Data\OptionSourceInterface;
use Magento\Eav\Model\Config as EavConfig;
use Coveo\CoveoConnector\Logger\Logger as CoveoLogger;

/**
 * Class CategoryAttributes
 * Provides list of category attributes for filtering configuration
 * @package Coveo\CoveoConnector\Model\Config\Source
 */
class CategoryAttributes implements OptionSourceInterface
{
    /**
     * @var EavConfig
     */
    protected $eavConfig;

    /**
     * @var CoveoLogger
     */
    protected $coveoLogger;

    /**
     * Commonly used category attributes for filtering - shown first
     * Note: is_active is NOT included because it's always enforced by addIsActiveFilter()
     * @var array
     */
    protected $recommendedAttributes = [
        'include_in_menu' => 'Include in Menu (include_in_menu)',
        'am_exclude_from_filter' => 'Exclude from Category Filter (am_exclude_from_filter)',
        'is_anchor' => 'Anchor (is_anchor)'
    ];

    /**
     * Constructor
     *
     * @param EavConfig $eavConfig
     * @param CoveoLogger $coveoLogger
     */
    public function __construct(
        EavConfig $eavConfig,
        CoveoLogger $coveoLogger
    ) {
        $this->eavConfig = $eavConfig;
        $this->coveoLogger = $coveoLogger;
    }

    /**
     * Get Option as array
     *
     * @return array
     */
    public function toOptionArray()
    {
        $options = [];

        // Add recommended attributes first (with friendly labels)
        $options[] = [
            'value' => '',
            'label' => __('── Common Attributes ──'),
            'disabled' => true
        ];
        
        foreach ($this->recommendedAttributes as $code => $label) {
            // Check if attribute exists
            try {
                $attribute = $this->eavConfig->getAttribute('catalog_category', $code);
                if ($attribute && $attribute->getId()) {
                    $options[] = [
                        'value' => $code,
                        'label' => __($label)
                    ];
                }
            } catch (\Magento\Framework\Exception\LocalizedException $e) {
                // Attribute doesn't exist or can't be loaded, log and skip
                $this->coveoLogger->debug(
                    'Category attribute "' . $code . '" not available: ' . $e->getMessage()
                );
                continue;
            }
        }

        // Add separator and all other boolean/select attributes
        $options[] = [
            'value' => '',
            'label' => __('── All Category Attributes ──'),
            'disabled' => true
        ];

        try {
            $entityType = $this->eavConfig->getEntityType('catalog_category');
            $attributes = $entityType->getAttributeCollection();
            
            foreach ($attributes as $attribute) {
                $code = $attribute->getAttributeCode();
                
                // Skip if already in recommended list
                if (isset($this->recommendedAttributes[$code])) {
                    continue;
                }
                
                // Only include attributes that make sense for filtering (boolean, select types)
                $frontendInput = $attribute->getFrontendInput();
                if (in_array($frontendInput, ['boolean', 'select', 'multiselect'])) {
                    $label = $attribute->getFrontendLabel() ?: $code;
                    $options[] = [
                        'value' => $code,
                        'label' => $label . ' (' . $code . ')'
                    ];
                }
            }
        } catch (\Exception $e) {
            // Log the exception so administrators can diagnose why attributes aren't loading
            $this->coveoLogger->error(
                'Failed to load category attributes for filter configuration: ' . $e->getMessage()
            );
        }

        return $options;
    }
}
