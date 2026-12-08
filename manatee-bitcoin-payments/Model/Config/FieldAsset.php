<?php

declare(strict_types=1);

namespace Manatee\BitcoinPayments\Model\Config;

use InvalidArgumentException;
use Manatee\BitcoinPayments\Model\PaymentAsset;

final class FieldAsset
{
    public static function fromElementId(string $elementId): string
    {
        return match (true) {
            str_starts_with($elementId, 'payment_manatee_bitcoin_cash_') => PaymentAsset::BCH,
            str_starts_with($elementId, 'payment_manatee_bitcoin_') => PaymentAsset::BTC,
            str_starts_with($elementId, 'payment_manatee_monero_') => PaymentAsset::XMR,
            default => throw new InvalidArgumentException('Unknown Manatee configuration field.'),
        };
    }
}
