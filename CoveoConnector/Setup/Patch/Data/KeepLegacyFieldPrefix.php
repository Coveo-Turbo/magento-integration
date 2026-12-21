<?php
/**
 * Existing installs keep the cat_ field prefix.
 *
 * The default prefix is now ec_. An install that already has a Coveo source configured has
 * cat_ fields in its index and its saved settings, so it is pinned to cat_ until its owner
 * changes the setting. New installs have no source yet and get ec_.
 *
 * @category: Magento
 * @package: Coveo/CoveoConnector
 * @author: Perficient and Coveo
 */

namespace Coveo\CoveoConnector\Setup\Patch\Data;

use Magento\Framework\Setup\ModuleDataSetupInterface;
use Magento\Framework\Setup\Patch\DataPatchInterface;

class KeepLegacyFieldPrefix implements DataPatchInterface
{
    const PREFIX_PATH = 'coveoconnector/general/field_prefix';
    const SOURCE_PATH = 'coveoconnector/general/source_id';
    const LEGACY_PREFIX = 'cat_';

    /**
     * @var ModuleDataSetupInterface
     */
    private $moduleDataSetup;

    /**
     * @param ModuleDataSetupInterface $moduleDataSetup
     */
    public function __construct(ModuleDataSetupInterface $moduleDataSetup)
    {
        $this->moduleDataSetup = $moduleDataSetup;
    }

    /**
     * @return $this
     */
    public function apply()
    {
        $connection = $this->moduleDataSetup->getConnection();
        $table = $this->moduleDataSetup->getTable('core_config_data');

        $hasSource = (bool)$connection->fetchOne(
            $connection->select()->from($table, 'config_id')
                ->where('path = ?', self::SOURCE_PATH)
                ->where('value IS NOT NULL')
                ->where("value <> ''")
                ->limit(1)
        );
        $hasPrefix = (bool)$connection->fetchOne(
            $connection->select()->from($table, 'config_id')
                ->where('path = ?', self::PREFIX_PATH)
                ->limit(1)
        );

        if ($hasSource && !$hasPrefix) {
            $connection->insert($table, [
                'scope' => 'default',
                'scope_id' => 0,
                'path' => self::PREFIX_PATH,
                'value' => self::LEGACY_PREFIX,
            ]);
        }
        return $this;
    }

    /**
     * @return string[]
     */
    public static function getDependencies()
    {
        return [];
    }

    /**
     * @return string[]
     */
    public function getAliases()
    {
        return [];
    }
}
