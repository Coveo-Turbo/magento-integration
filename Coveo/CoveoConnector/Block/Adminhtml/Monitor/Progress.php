<?php
/**
 * Coveo Connector monitor progress block.
 *
 * @category  Magento
 * @package   Coveo\CoveoConnector
 */

namespace Coveo\CoveoConnector\Block\Adminhtml\Monitor;

use Magento\Backend\Block\Template;
use Magento\Backend\Block\Template\Context;
use Magento\Framework\Component\ComponentRegistrar;
use Magento\Framework\Component\ComponentRegistrarInterface;
use Magento\Framework\Module\ModuleListInterface;

class Progress extends Template
{
    private ModuleListInterface $moduleList;
    private ComponentRegistrarInterface $componentRegistrar;
    private ?string $moduleVersion = null;

    public function __construct(
        Context $context,
        ModuleListInterface $moduleList,
        ComponentRegistrarInterface $componentRegistrar,
        array $data = []
    ) {
        parent::__construct($context, $data);
        $this->moduleList = $moduleList;
        $this->componentRegistrar = $componentRegistrar;
    }

    public function getConnectorVersion(): string
    {
        if ($this->moduleVersion !== null) {
            return $this->moduleVersion;
        }

        $composerPath = $this->componentRegistrar->getPath(ComponentRegistrar::MODULE, 'Coveo_CoveoConnector') . '/composer.json';
        $version = null;
        if ($composerPath && is_readable($composerPath)) {
            $contents = file_get_contents($composerPath);
            $data = json_decode($contents, true);
            $version = isset($data['version']) ? (string) $data['version'] : null;
        }

        if (!$version) {
            $module = $this->moduleList->getOne('Coveo_CoveoConnector');
            $version = $module['setup_version'] ?? 'unknown';
        }

        $this->moduleVersion = $version;
        return $version;
    }
}
