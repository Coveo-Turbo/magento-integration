<?php
/**
 * Backend model of the Dictionary Fields setting.
 *
 * The setting stores Magento attribute codes (price, special_price). Earlier versions stored
 * prefixed names (cat_price). This model turns old values into codes when the setting is
 * loaded and saved, so no data patch is needed and the field prefix can change freely.
 *
 * @category: Magento
 * @package: Coveo/CoveoConnector
 * @author: Perficient and Coveo
 */

namespace Coveo\CoveoConnector\Model\Config\Backend;

use Magento\Framework\App\Config\Value;

class DictionaryFields extends Value
{
    const FIELD_PREFIX_PATH = 'coveoconnector/general/field_prefix';

    /**
     * Show old prefixed values as selected in the admin.
     *
     * @return $this
     */
    protected function _afterLoad()
    {
        $this->setValue($this->normalize($this->getValue()));
        return parent::_afterLoad();
    }

    /**
     * Save attribute codes.
     *
     * @return $this
     */
    public function beforeSave()
    {
        $this->setValue($this->normalize($this->getValue()));
        return parent::beforeSave();
    }

    /**
     * @param string|array|null $value Comma separated string or a list
     * @return string Comma separated attribute codes
     */
    public function normalize($value): string
    {
        $items = is_array($value) ? $value : explode(',', (string)$value);
        $codes = [];
        foreach ($items as $item) {
            $code = $this->toCode((string)$item);
            if ($code !== '') {
                $codes[$code] = $code;
            }
        }
        return implode(',', $codes);
    }

    /**
     * Strip the configured prefix, then ec_, then cat_ (one of them, if something remains).
     *
     * @param string $item
     * @return string
     */
    public function toCode(string $item): string
    {
        $item = trim($item);
        $configured = strtolower(trim((string)$this->_config->getValue(self::FIELD_PREFIX_PATH)));
        foreach (array_unique([$configured, 'ec_', 'cat_']) as $prefix) {
            if ($prefix !== '' && strpos($item, $prefix) === 0 && strlen($item) > strlen($prefix)) {
                return substr($item, strlen($prefix));
            }
        }
        return $item;
    }
}
