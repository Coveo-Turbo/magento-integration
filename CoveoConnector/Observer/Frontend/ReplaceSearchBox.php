<?php
/**
 * Removes Magento's default search box (and, if enabled, the category product list)
 * when the Coveo UI is on.
 *
 * @category: Magento
 * @package: Coveo/CoveoConnector
 * @author: Perficient and Coveo
 */

namespace Coveo\CoveoConnector\Observer\Frontend;

use Coveo\CoveoConnector\ViewModel\Ui;
use Magento\Framework\Event\Observer;
use Magento\Framework\Event\ObserverInterface;

class ReplaceSearchBox implements ObserverInterface
{
    /**
     * @var Ui
     */
    private $ui;

    /**
     * @param Ui $ui
     */
    public function __construct(Ui $ui)
    {
        $this->ui = $ui;
    }

    /**
     * @param Observer $observer
     * @return void
     */
    public function execute(Observer $observer)
    {
        if (!$this->ui->isEnabled()) {
            return;
        }
        $layout = $observer->getEvent()->getLayout();
        if (!$layout) {
            return;
        }
        if ($layout->hasElement('top.search')) {
            $layout->unsetElement('top.search');
        }
        // On category pages the Coveo listing brings its own products and facets.
        if ($this->ui->isListingEnabled() && $layout->hasElement('coveoui.listing')) {
            foreach (['category.products', 'catalog.leftnav'] as $name) {
                if ($layout->hasElement($name)) {
                    $layout->unsetElement($name);
                }
            }
        }
    }
}
