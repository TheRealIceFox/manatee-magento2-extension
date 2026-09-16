<?php

declare(strict_types=1);

namespace Manatee\BitcoinPayments\Model;

use RuntimeException;

final class PaymentResponseValidator
{
    /** @return array<string, mixed> */
    public static function validate(array $data, string $asset, ?string $expectedNetwork = null): array
    {
        $asset = PaymentAsset::normalize($asset);
        $amountField = $asset === PaymentAsset::XMR ? 'amount_atomic' : 'amount_sats';
        $validAmount = $asset === PaymentAsset::XMR
            ? isset($data[$amountField]) && is_string($data[$amountField]) && preg_match('/^[1-9][0-9]*$/', $data[$amountField]) === 1
            : isset($data[$amountField]) && is_numeric($data[$amountField]) && (int) $data[$amountField] > 0;

        if (empty($data['id']) || !is_string($data['id']) || strlen($data['id']) > 64
            || empty($data['address']) || !is_string($data['address']) || strlen($data['address']) > 128
            || !$validAmount
        ) {
            throw new RuntimeException('Manatee API response did not include required payment fields.');
        }

        if (in_array($asset, [PaymentAsset::BCH, PaymentAsset::XMR], true)
            && (($data['asset'] ?? null) !== $asset || !is_string($data['network'] ?? null))
        ) {
            throw new RuntimeException('Manatee API response did not include the requested asset scope.');
        }

        if ($asset === PaymentAsset::XMR
            && ($data['atomic_unit'] ?? null) !== 'piconero'
        ) {
            throw new RuntimeException('Manatee API response did not include a piconero amount.');
        }

        if ($expectedNetwork !== null && ($data['network'] ?? null) !== $expectedNetwork) {
            throw new RuntimeException('Manatee API response network does not match the configured payment network.');
        }

        return $data;
    }
}
