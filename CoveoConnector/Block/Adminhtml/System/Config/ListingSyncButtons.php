<?php
/**
 * "Preview" and "Sync now" buttons in the Listing Page Sync settings.
 *
 * @category: Magento
 * @package: Coveo/CoveoConnector
 * @author: Perficient and Coveo
 */

namespace Coveo\CoveoConnector\Block\Adminhtml\System\Config;

use Magento\Backend\Block\Template\Context;
use Magento\Config\Block\System\Config\Form\Field;
use Magento\Framework\Data\Form\Element\AbstractElement;
use Magento\Store\Model\StoreManagerInterface;

class ListingSyncButtons extends Field
{
    /**
     * @var string
     */
    protected $_template = 'Coveo_CoveoConnector::system/config/listing_sync.phtml';

    /**
     * @var StoreManagerInterface
     */
    private $storeManager;

    /**
     * @param Context $context
     * @param StoreManagerInterface $storeManager
     * @param array $data
     */
    public function __construct(Context $context, StoreManagerInterface $storeManager, array $data = [])
    {
        $this->storeManager = $storeManager;
        parent::__construct($context, $data);
    }

    /**
     * Render the buttons without a scope checkbox.
     *
     * @param AbstractElement $element
     * @return string
     */
    public function render(AbstractElement $element)
    {
        $element->unsScope()->unsCanUseWebsiteValue()->unsCanUseDefaultValue();
        return parent::render($element);
    }

    /**
     * @param AbstractElement $element
     * @return string
     */
    protected function _getElementHtml(AbstractElement $element)
    {
        return $this->_toHtml();
    }

    /**
     * @return string
     */
    public function getSyncUrl(): string
    {
        return $this->getUrl('coveo/listing/sync');
    }

    /**
     * Store view ID of the scope shown in the settings page (0 when not a store view).
     *
     * @return int
     */
    public function getStoreId(): int
    {
        return (int)$this->getRequest()->getParam('store', 0);
    }

    /**
     * @return int
     */
    public function getWebsiteId(): int
    {
        return (int)$this->getRequest()->getParam('website', 0);
    }

    /**
     * Text that tells which store views the buttons act on.
     *
     * @return string
     */
    public function getScopeLabel(): string
    {
        if ($this->getStoreId()) {
            return (string)__('Store view: %1', $this->storeManager->getStore($this->getStoreId())->getName());
        }
        if ($this->getWebsiteId()) {
            $website = $this->storeManager->getWebsite($this->getWebsiteId());
            return (string)__('Default store view of website: %1', $website->getName());
        }
        return (string)__('All store views that have Listing Page Sync enabled');
    }
}
