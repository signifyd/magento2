<?php

namespace Signifyd\Connect\Plugin\Adyen\Payment\Controller;

use Magento\Framework\Serialize\Serializer\Json as JsonSerializer;
use Signifyd\Connect\Api\CasedataRepositoryInterface;
use Signifyd\Connect\Logger\Logger;
use Signifyd\Connect\Model\Payment\AdyenCc\GatewayErrorCodeMapper;
use Signifyd\Connect\Model\TransactionIntegration;
use Magento\Quote\Model\QuoteFactory;
use Magento\Quote\Model\ResourceModel\Quote as QuoteResourceModel;
use Magento\Framework\App\Request\Http as RequestHttp;

/**
 * Shared logic for the Adyen webhook controller plugins. The concrete plugins only
 * provide the beforeExecute() with the type hint matching their Adyen major version.
 */
abstract class WebhookPlugin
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
     * @var JsonSerializer
     */
    public $jsonSerializer;

    /**
     * @var RequestHttp
     */
    public $requestHttp;

    /**
     * @var GatewayErrorCodeMapper
     */
    public $gatewayErrorCodeMapper;

    /**
     * @var TransactionIntegration
     */
    public $transactionIntegration;

    /**
     * WebhookPlugin constructor.
     *
     * @param CasedataRepositoryInterface $casedataRepository
     * @param Logger $logger
     * @param QuoteFactory $quoteFactory
     * @param QuoteResourceModel $quoteResourceModel
     * @param JsonSerializer $jsonSerializer
     * @param RequestHttp $requestHttp
     * @param GatewayErrorCodeMapper $gatewayErrorCodeMapper
     * @param TransactionIntegration $transactionIntegration
     */
    public function __construct(
        CasedataRepositoryInterface $casedataRepository,
        Logger $logger,
        QuoteFactory $quoteFactory,
        QuoteResourceModel $quoteResourceModel,
        JsonSerializer $jsonSerializer,
        RequestHttp $requestHttp,
        GatewayErrorCodeMapper $gatewayErrorCodeMapper,
        TransactionIntegration $transactionIntegration
    ) {
        $this->casedataRepository = $casedataRepository;
        $this->logger = $logger;
        $this->quoteFactory = $quoteFactory;
        $this->quoteResourceModel = $quoteResourceModel;
        $this->jsonSerializer = $jsonSerializer;
        $this->requestHttp = $requestHttp;
        $this->gatewayErrorCodeMapper = $gatewayErrorCodeMapper;
        $this->transactionIntegration = $transactionIntegration;
    }

    /**
     * Reports Adyen refused transactions to Signifyd from the webhook notification.
     *
     * Runs server to server, with no checkout session, so the quote is loaded from
     * the case and passed to submitToTransactionApi().
     *
     * @return void|null
     * @throws \Magento\Framework\Exception\AlreadyExistsException
     * @throws \Magento\Framework\Exception\NoSuchEntityException
     * @throws \Signifyd\Core\Exceptions\ApiException
     * @throws \Signifyd\Core\Exceptions\InvalidClassException
     */
    public function reportRefusedTransaction()
    {
        $notificationItems = $this->jsonSerializer->unserialize($this->requestHttp->getContent());

        if (isset($notificationItems['notificationItems'][0]['NotificationRequestItem']) === false) {
            return null;
        }

        $notificationItem = $notificationItems['notificationItems'][0]['NotificationRequestItem'];

        if (isset($notificationItem['merchantReference']) === false ||
            isset($notificationItem['success']) === false ||
            isset($notificationItem['reason']) === false
        ) {
            return null;
        }

        $orderIncrement = $notificationItem['merchantReference'];
        $isSuccess = $notificationItem['success'];
        $reason = $notificationItem['reason'];

        /** @var \Signifyd\Connect\Model\Casedata $case */
        $case = $this->casedataRepository->getByOrderIncrementId($orderIncrement);

        if ($case->isEmpty() || $isSuccess !== "false") {
            return null;
        }

        $this->logger->info(
            "collecting Adyen pre-authorization transaction data for case " . $case->getCode(),
            ['entity' => $case]
        );

        $adyenData = [];

        if (isset($notificationItem['additionalData'])) {
            $adyenData['cardLast4'] = $notificationItem['additionalData']['cardSummary'] ?? null;

            if (isset($notificationItem['additionalData']['expiryDate'])) {
                $expiryDate = $notificationItem['additionalData']['expiryDate'];
                $expiryDateArray = explode('/', $expiryDate);
                $adyenData['cardExpiryMonth'] = $expiryDateArray[0];
                $adyenData['cardExpiryYear'] = $expiryDateArray[1];
            }
        }

        $quote = $this->quoteFactory->create();
        $this->quoteResourceModel->load($quote, $case->getQuoteId());

        $this->transactionIntegration->setGatewayRefusedReason(($this->gatewayErrorCodeMapper)($reason));
        return $this->transactionIntegration->submitToTransactionApi($adyenData, $quote);
    }
}
