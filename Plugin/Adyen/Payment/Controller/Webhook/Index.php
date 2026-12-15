<?php

namespace Signifyd\Connect\Plugin\Adyen\Payment\Controller\Webhook;

use Adyen\Payment\Controller\Webhook\Index as AdyenIndex;
use Signifyd\Connect\Plugin\Adyen\Payment\Controller\WebhookPlugin;

class Index extends WebhookPlugin
{
    /**
     * Transactions integration for Adyen version 9.0.0 or higher
     *
     * @param AdyenIndex $subject
     * @return void|null
     * @throws \Magento\Framework\Exception\AlreadyExistsException
     * @throws \Magento\Framework\Exception\NoSuchEntityException
     * @throws \Signifyd\Core\Exceptions\ApiException
     * @throws \Signifyd\Core\Exceptions\InvalidClassException
     */
    public function beforeExecute(AdyenIndex $subject)
    {
        return $this->reportRefusedTransaction();
    }
}
