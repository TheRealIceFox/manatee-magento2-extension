<?php

declare(strict_types=1);

namespace Manatee\BitcoinPayments\Model;

use RuntimeException;

final class UsageSummary
{
    public static function fromApiResponse(array $usage, string $environment = 'test'): array
    {
        if (!is_string($usage['plan'] ?? null)
            || !is_array($usage['plan_usage'] ?? null)
            || !is_array($usage['limits'] ?? null)
            || !is_array($usage['active_payments_with_webhook'] ?? null)
        ) {
            throw new RuntimeException('Manatee API returned invalid account usage.');
        }
        $planUsage = $usage['plan_usage'];
        $limits = $usage['limits'];
        $active = $usage['active_payments_with_webhook'];
        $networkUsage = is_array($usage['networks'] ?? null) ? $usage['networks'] : [];
        $confirmed = max(0, (int) ($planUsage['payments_confirmed'] ?? 0));
        $monthlyLimit = max(0, (int) ($limits['payments_confirmed_monthly'] ?? 0));
        $maxActive = (int) ($limits['max_active_webhooks'] ?? 0);
        $networks = [];
        foreach (['mainnet', 'testnet', 'stagenet', 'regtest'] as $network) {
            if (array_key_exists($network, $active) || array_key_exists($network, $networkUsage)) {
                $networks[$network] = max(0, (int) ($active[$network] ?? 0));
            }
        }
        $capacityNetworks = in_array($environment, ['live', 'mainnet'], true)
            ? ['mainnet']
            : ['testnet', 'stagenet', 'regtest'];
        $activeTotal = 0;
        foreach ($capacityNetworks as $network) {
            $activeTotal += $networks[$network] ?? 0;
        }

        return [
            'plan' => $usage['plan'],
            'confirmed' => $confirmed,
            'monthly_limit' => $monthlyLimit,
            'remaining' => max(0, $monthlyLimit - $confirmed),
            'max_active' => $maxActive < 0 ? null : $maxActive,
            'active_total' => $activeTotal,
            'capacity_exhausted' => $maxActive >= 0 && $activeTotal >= $maxActive,
            'networks' => $networks,
        ];
    }
}
