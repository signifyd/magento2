<?php

namespace Signifyd\Connect\Plugin\Braintree;

use Magento\Quote\Model\QuoteFactory;
use Magento\Quote\Model\ResourceModel\Quote as QuoteResourceModel;
use Signifyd\Connect\Api\CasedataRepositoryInterface;
use Signifyd\Connect\Logger\Logger;
use Signifyd\Connect\Model\TransactionIntegration;

class GeneralResponseValidator
{
    /**
     * @var CasedataRepositoryInterface
     */
    public $casedataRepository;

    /**
     * @var Logger
     */
    public $logger;

    /**
     * @var QuoteFactory
     */
    public $quoteFactory;

    /**
     * @var QuoteResourceModel
     */
    public $quoteResourceModel;

    /**
     * @var TransactionIntegration
     */
    public $transactionIntegration;

    /**
     * GenericResponseValidator constructor.
     *
     * @param CasedataRepositoryInterface $casedataRepository
     * @param Logger $logger
     * @param QuoteFactory $quoteFactory
     * @param QuoteResourceModel $quoteResourceModel
     * @param TransactionIntegration $transactionIntegration
     */
    public function __construct(
        CasedataRepositoryInterface $casedataRepository,
        Logger $logger,
        QuoteFactory $quoteFactory,
        QuoteResourceModel $quoteResourceModel,
        TransactionIntegration $transactionIntegration
    ) {
        $this->casedataRepository = $casedataRepository;
        $this->logger = $logger;
        $this->quoteFactory = $quoteFactory;
        $this->quoteResourceModel = $quoteResourceModel;
        $this->transactionIntegration = $transactionIntegration;
    }

    /**
     * Before validate method.
     *
     * @param mixed $subject
     * @param array $validationSubject
     * @return void|null
     * @throws \Magento\Framework\Exception\AlreadyExistsException
     * @throws \Magento\Framework\Exception\NoSuchEntityException
     * @throws \Signifyd\Core\Exceptions\ApiException
     * @throws \Signifyd\Core\Exceptions\InvalidClassException
     */
    public function beforeValidate($subject, array $validationSubject)
    {
        $this->logger->info("Braintree pre-authorization transaction validator");

        $response = $this->subjectReader->readResponseObject($validationSubject);

        if ($response->success == 1) {
            return;
        }

        if (isset($response->jsonSerialize()['transaction'])) {
            $responseBraintree = $response->jsonSerialize()['transaction']->jsonSerialize();
        } else {
            $responseBraintree = [];
        }

        if (isset($responseBraintree['orderId']) &&
            isset($responseBraintree['cvvResponseCode']) &&
            isset($responseBraintree['avsPostalCodeResponseCode']) &&
            isset($responseBraintree['avsStreetAddressResponseCode'])
        ) {

            if ($responseBraintree['cvvResponseCode'] != 'M') {
                $reason = 'cvv_' . $responseBraintree['cvvResponseCode'];
            } elseif ($responseBraintree['avsPostalCodeResponseCode'] != 'M') {
                $reason = 'avs_postal_' . $responseBraintree['avsPostalCodeResponseCode'];
            } elseif ($responseBraintree['avsStreetAddressResponseCode'] != 'M') {
                $reason = 'avs_street_' . $responseBraintree['avsStreetAddressResponseCode'];
            } else {
                $reason = 'default';
            }

            /** @var \Signifyd\Connect\Model\Casedata $case */
            $case = $this->casedataRepository->getByOrderIncrementId($responseBraintree['orderId']);

            if ($case->isEmpty() === false) {
                switch ($reason) {
                    case "cvv_N":
                        $signifydReason = "INCORRECT_CVC";
                        break;

                    case "cvv_U":
                        $signifydReason = "INVALID_CVC";
                        break;

                    case "avs_postal_N":
                    case "avs_postal_U":
                        $signifydReason = "INCORRECT_ZIP";
                        break;

                    case "avs_street_N":
                    case "avs_street_U":
                        $signifydReason = "INCORRECT_ADDRESS";
                        break;

                    default:
                        $signifydReason = "CARD_DECLINED";
                        break;
                }

                $this->logger->info(
                    "collecting Braintree pre-authorization transaction data for case " . $case->getCode(),
                    ['entity' => $case]
                );

                $braintreeData = [];

                if (isset($responseBraintree['creditCard'])) {
                    $braintreeData['cardLast4'] = $responseBraintree['creditCard']['last4'] ?? null;
                    $braintreeData['cardExpiryMonth'] = $responseBraintree['creditCard']['expirationMonth'] ?? null;
                    $braintreeData['cardExpiryYear'] = $responseBraintree['creditCard']['expirationYear'] ?? null;
                }

                $quote = $this->quoteFactory->create();
                $this->quoteResourceModel->load($quote, $case->getQuoteId());

                $this->transactionIntegration->setGatewayRefusedReason($signifydReason);
                $this->transactionIntegration->submitToTransactionApi($braintreeData, $quote);
            }
        }
    }
}
