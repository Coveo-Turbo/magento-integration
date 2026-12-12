<?php
/**
 * Coveo search results page (Atomic for Commerce).
 * URL: /coveoui/search
 *
 * @category: Magento
 * @package: Coveo/CoveoConnector
 * @author: Perficient and Coveo
 */

namespace Coveo\CoveoConnector\Controller\Search;

use Coveo\CoveoConnector\ViewModel\Ui;
use Magento\Framework\App\Action\HttpGetActionInterface;
use Magento\Framework\Controller\Result\Forward;
use Magento\Framework\Controller\Result\ForwardFactory;
use Magento\Framework\View\Result\Page;
use Magento\Framework\View\Result\PageFactory;

class Index implements HttpGetActionInterface
{
    /**
     * @var PageFactory
     */
    private $pageFactory;

    /**
     * @var ForwardFactory
     */
    private $forwardFactory;

    /**
     * @var Ui
     */
    private $ui;

    /**
     * @param PageFactory $pageFactory
     * @param ForwardFactory $forwardFactory
     * @param Ui $ui
     */
    public function __construct(PageFactory $pageFactory, ForwardFactory $forwardFactory, Ui $ui)
    {
        $this->pageFactory = $pageFactory;
        $this->forwardFactory = $forwardFactory;
        $this->ui = $ui;
    }

    /**
     * @return Page|Forward
     */
    public function execute()
    {
        if (!$this->ui->isEnabled()) {
            return $this->forwardFactory->create()->forward('noroute');
        }
        $page = $this->pageFactory->create();
        $page->getConfig()->getTitle()->set(__('Search'));
        return $page;
    }
}
