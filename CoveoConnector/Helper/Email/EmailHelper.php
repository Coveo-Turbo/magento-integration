<?php
/**
 * Email Helper for Coveo Connector
 * Handles sending notification emails for sync operations
 *
 * @category: Magento
 * @package: Coveo/CoveoConnector
 * @copyright: Copyright © 2022 Magento, Inc. All rights reserved.
 * @author: Perficient and Coveo
 * @keywords: Module Coveo_CoveoConnector
 */

namespace Coveo\CoveoConnector\Helper\Email;

use Coveo\CoveoConnector\Helper\Config\ConfigHelper;
use Coveo\CoveoConnector\Logger\Logger as CoveoLogger;
use Magento\Framework\Mail\Template\TransportBuilder;
use Magento\Framework\Translate\Inline\StateInterface;
use Magento\Store\Model\StoreManagerInterface;
use Magento\Store\Model\ScopeInterface;

/**
 * Class EmailHelper
 * @package Coveo\CoveoConnector\Helper\Email
 */
class EmailHelper
{
    /**
     * @var ConfigHelper
     */
    protected $configHelper;

    /**
     * @var TransportBuilder
     */
    protected $transportBuilder;

    /**
     * @var StateInterface
     */
    protected $inlineTranslation;

    /**
     * @var CoveoLogger
     */
    protected $coveoLogger;

    /**
     * @var StoreManagerInterface
     */
    protected $storeManager;

    /**
     * Email template variable names
     */
    const STORE = 'store';
    const MESSAGE = 'message';
    const SUCCESS = 'success';
    const ERROR = 'error';
    const EMAIL = 'email';
    const NAME = 'name';

    /**
     * @param ConfigHelper $configHelper
     * @param TransportBuilder $transportBuilder
     * @param StateInterface $inlineTranslation
     * @param CoveoLogger $coveoLogger
     * @param StoreManagerInterface $storeManager
     */
    public function __construct(
        ConfigHelper $configHelper,
        TransportBuilder $transportBuilder,
        StateInterface $inlineTranslation,
        CoveoLogger $coveoLogger,
        StoreManagerInterface $storeManager
    )
    {
        $this->configHelper = $configHelper;
        $this->transportBuilder = $transportBuilder;
        $this->inlineTranslation = $inlineTranslation;
        $this->coveoLogger = $coveoLogger;
        $this->storeManager = $storeManager;
    }

    /**
     * Send email notification for sync operations
     *
     * @param string $message Message content to send
     * @param string $status Status of the operation ('success' or error message)
     * @param \Magento\Store\Api\Data\StoreInterface|null $store Store context for email
     * @return void
     */
    public function sendEmail($message, $status, $store = null)
    {
        try {
            if (!$store) {
                $store = $this->storeManager->getStore();
            }
            
            if ($status == 'success') {
                $success = $status;
                $error = '';
            } else {
                $success = '';
                $error = $status;
            }
            
            $templateOptions = [
                'area' => \Magento\Framework\App\Area::AREA_FRONTEND,
                'store' => $store->getId()
            ];
            
            $templateVars = [
                self::STORE => $store,
                self::MESSAGE => $message,
                self::SUCCESS => $success,
                self::ERROR => $error,
            ];
            
            $senderEmail = $this->configHelper->getSenderEmailAddress();
            $senderName = $this->configHelper->getEmailSenderName();
            $templateId = $this->configHelper->getEmailTemplateId();
            $receiverEmails = $this->configHelper->getReceiverEmailAddress();
            $from = [self::EMAIL => $senderEmail, self::NAME => $senderName];
            
            if (!empty($senderName) && !empty($receiverEmails) && !empty($templateId)) {
                $this->inlineTranslation->suspend();
                $to = explode(",", $receiverEmails);
                $storeScope = ScopeInterface::SCOPE_STORE;
                
                $transport = $this->transportBuilder
                    ->setTemplateIdentifier($templateId, $storeScope)
                    ->setTemplateOptions($templateOptions)
                    ->setTemplateVars($templateVars)
                    ->setFrom($from)
                    ->addTo($to)
                    ->getTransport();
                    
                $transport->sendMessage();
                $this->inlineTranslation->resume();
            }
        } catch (\Exception $e) {
            $this->coveoLogger->error($e->getMessage());
        }
    }
}
