<?php

namespace Signifyd\Connect\Plugin\Adyen\Payment\Gateway\Http\Client;

use Adyen\Payment\Gateway\Http\Client\TransactionPayment as AdyenTransactionPayment;
use Magento\Quote\Model\QuoteFactory;
use Magento\Quote\Model\ResourceModel\Quote as QuoteResourceModel;
use Signifyd\Connect\Logger\Logger;
use Signifyd\Connect\Model\CasedataFactory;
use Signifyd\Connect\Model\Payment\AdyenCc\GatewayErrorCodeMapper;
use Signifyd\Connect\Model\ResourceModel\Casedata as CasedataResourceModel;
use Signifyd\Connect\Model\TransactionIntegration;

class TransactionPayment
{
    /**
     * @var Logger
     */
    public $logger;

    /**
     * @var CasedataFactory
     */
    public $casedataFactory;

    /**
     * @var CasedataResourceModel
     */
    public $casedataResourceModel;

    /**
     * @var QuoteFactory
     */
    public $quoteFactory;

    /**
     * @var QuoteResourceModel
     */
    public $quoteResourceModel;

    /**
     * @var GatewayErrorCodeMapper
     */
    public $gatewayErrorCodeMapper;

    /**
     * @var TransactionIntegration
     */
    public $transactionIntegration;

    /**
     * TransactionPayment construct.
     *
     * @param Logger $logger
     * @param CasedataFactory $casedataFactory
     * @param CasedataResourceModel $casedataResourceModel
     * @param QuoteFactory $quoteFactory
     * @param QuoteResourceModel $quoteResourceModel
     * @param GatewayErrorCodeMapper $gatewayErrorCodeMapper
     * @param TransactionIntegration $transactionIntegration
     */
    public function __construct(
        Logger $logger,
        CasedataFactory $casedataFactory,
        CasedataResourceModel $casedataResourceModel,
        QuoteFactory $quoteFactory,
        QuoteResourceModel $quoteResourceModel,
        GatewayErrorCodeMapper $gatewayErrorCodeMapper,
        TransactionIntegration $transactionIntegration
    ) {
        $this->logger = $logger;
        $this->casedataFactory = $casedataFactory;
        $this->casedataResourceModel = $casedataResourceModel;
        $this->quoteFactory = $quoteFactory;
        $this->quoteResourceModel = $quoteResourceModel;
        $this->gatewayErrorCodeMapper = $gatewayErrorCodeMapper;
        $this->transactionIntegration = $transactionIntegration;
    }

    /**
     * After place request method.
     *
     * @param AdyenTransactionPayment $subject
     * @param mixed $response
     * @return mixed
     */
    public function afterPlaceRequest(AdyenTransactionPayment $subject, $response)
    {
        try {
            if (isset($response[0]['merchantReference']) &&
                isset($response[0]['resultCode']) &&
                isset($response[0]['refusalReason'])
            ) {
                $orderIncrement = $response[0]['merchantReference'];
                $resultCode = $response[0]['resultCode'];
                $reason = $response[0]['refusalReason'];

                /** @var \Signifyd\Connect\Model\Casedata $case */
                $case = $this->casedataFactory->create();
                $this->casedataResourceModel->load($case, $orderIncrement, 'order_increment');

                if ($case->isEmpty() === false && $resultCode === "Refused") {
                    $this->logger->info(
                        "collecting Adyen pre-authorization transaction data for case " . $case->getCode(),
                        ['entity' => $case]
                    );

                    $adyenData = [];

                    if (isset($response[0]['additionalData'])) {
                        $adyenData['cardLast4'] = $response[0]['additionalData']['cardSummary'] ?? null;

                        if (isset($response[0]['additionalData']['expiryDate'])) {
                            $expiryDate = $response[0]['additionalData']['expiryDate'];
                            $expiryDateArray = explode('/', $expiryDate);
                            $adyenData['cardExpiryMonth'] = $expiryDateArray[0];
                            $adyenData['cardExpiryYear'] = $expiryDateArray[1];
                        }
                    }

                    $quote = $this->quoteFactory->create();
                    $this->quoteResourceModel->load($quote, $case->getQuoteId());

                    $this->transactionIntegration->setGatewayRefusedReason(
                        ($this->gatewayErrorCodeMapper)($reason)
                    );
                    $this->transactionIntegration->submitToTransactionApi($adyenData, $quote);
                }
            }
        } catch (\Exception $e) {
            $this->logger->info("Failed to sent transaction: " .  $e->getMessage());
        } catch (\Error $e) {
            $this->logger->info("Failed to sent transaction: " .  $e->getMessage());
        }

        return $response;
    }
}
