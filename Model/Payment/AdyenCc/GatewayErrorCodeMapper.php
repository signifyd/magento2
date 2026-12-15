<?php

namespace Signifyd\Connect\Model\Payment\AdyenCc;

/**
 * Maps an Adyen refusal reason to the gatewayErrorCode enum accepted by the Signifyd
 * Transaction API.
 */
class GatewayErrorCodeMapper
{
    /**
     * @var array
     */
    public const REFUSAL_REASON_MAP = [
        'Expired Card' => 'EXPIRED_CARD',
        'Invalid Card Number' => 'INCORRECT_NUMBER',
        'Not enough balance' => 'INSUFFICIENT_FUNDS',
        'Acquirer Fraud' => 'FRAUD_DECLINE',
        'FRAUD' => 'FRAUD_DECLINE',
        'FRAUD-CANCELLED' => 'FRAUD_DECLINE',
        'Issuer Suspected Fraud' => 'FRAUD_DECLINE',
        'CVC Declined' => 'INVALID_CVC',
        'Restricted Card' => 'RESTRICTED_CARD',
    ];

    /**
     * Translates an Adyen refusal reason into a Signifyd gatewayErrorCode.
     *
     * @param mixed $refusalReason
     * @return string
     */
    public function __invoke($refusalReason)
    {
        if (is_string($refusalReason) && isset(self::REFUSAL_REASON_MAP[$refusalReason])) {
            return self::REFUSAL_REASON_MAP[$refusalReason];
        }

        return 'CARD_DECLINED';
    }
}
