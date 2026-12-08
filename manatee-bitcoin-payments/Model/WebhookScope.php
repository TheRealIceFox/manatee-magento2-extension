<?php

declare(strict_types=1);

namespace Manatee\BitcoinPayments\Model;

use RuntimeException;

final class WebhookScope
{
    public static function assetForOrder(array $mapping, string $methodCode, array $data): string
    {
        try {
            $storedAsset = PaymentAsset::normalize((string) ($mapping['asset'] ?? PaymentAsset::BTC));
            $methodAsset = PaymentAsset::fromMethodCode($methodCode);
            $eventAsset = isset($data['asset']) && is_string($data['asset'])
                ? PaymentAsset::normalize($data['asset'])
                : null;
        } catch (\InvalidArgumentException) {
            throw new RuntimeException('Invalid payment asset scope.');
        }

        if ($storedAsset !== $methodAsset
            || (array_key_exists('asset', $data) && $eventAsset === null)
            || ($eventAsset !== null && $eventAsset !== $storedAsset)
            || (in_array($storedAsset, [PaymentAsset::BCH, PaymentAsset::XMR], true) && $eventAsset === null)
        ) {
            throw new RuntimeException('Payment asset scope does not match the order.');
        }

        $storedNetwork = (string) ($mapping['network'] ?? '');
        $eventNetwork = is_string($data['network'] ?? null) ? $data['network'] : '';
        if ($storedNetwork !== '' && $storedNetwork !== $eventNetwork) {
            throw new RuntimeException('Payment network scope does not match the order.');
        }

        return $storedAsset;
    }
}
