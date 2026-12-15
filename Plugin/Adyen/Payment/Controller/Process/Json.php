<?php

namespace Signifyd\Connect\Plugin\Adyen\Payment\Controller\Process;

use Adyen\Payment\Controller\Process\Json as AdyenJson;
use Signifyd\Connect\Plugin\Adyen\Payment\Controller\WebhookPlugin;

class Json extends WebhookPlugin
{
    /**
     * Transactions integration for Adyen versions lower than 9.0.0
     *
     * @param AdyenJson $subject
     * @return void|null
     * @throws \Magento\Framework\Exception\AlreadyExistsException
     * @throws \Magento\Framework\Exception\NoSuchEntityException
     * @throws \Signifyd\Core\Exceptions\ApiException
     * @throws \Signifyd\Core\Exceptions\InvalidClassException
     */
    public function beforeExecute(AdyenJson $subject)
    {
        return $this->reportRefusedTransaction();
    }
}
