<?php

declare(strict_types=1);

namespace Manatee\BitcoinPayments\Model;

use RuntimeException;

final class XmrWalletStatus
{
    public static function validate(array $status): array
    {
        if (($status['asset'] ?? null) !== PaymentAsset::XMR
            || !in_array($status['network'] ?? null, ['mainnet', 'stagenet', 'regtest'], true)
            || !is_bool($status['configured'] ?? null)
            || !is_bool($status['ready'] ?? null)
        ) {
            throw new RuntimeException('Manatee API returned invalid XMR receive-wallet status.');
        }

        return $status;
    }
}
