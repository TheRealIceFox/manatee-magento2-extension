<?php

declare(strict_types=1);

namespace Manatee\BitcoinPayments\Tests\Unit;

use Manatee\BitcoinPayments\Model\UsageSummary;
use PHPUnit\Framework\TestCase;
use RuntimeException;

final class UsageSummaryTest extends TestCase
{
    public function testCalculatesMonthlyAndNetworkCapacity(): void
    {
        $summary = UsageSummary::fromApiResponse([
            'plan' => 'starter',
            'plan_usage' => ['payments_confirmed' => 3],
            'limits' => ['payments_confirmed_monthly' => 10, 'max_active_webhooks' => 4],
            'active_payments_with_webhook' => ['mainnet' => 2],
        ]);

        self::assertSame(7, $summary['remaining']);
        self::assertSame(['mainnet' => 2], $summary['networks']);
        self::assertSame(4, $summary['max_active']);
        self::assertFalse($summary['capacity_exhausted']);
    }

    public function testPreservesUnlimitedActiveWebhookCapacity(): void
    {
        $summary = UsageSummary::fromApiResponse([
            'plan' => 'unlimited',
            'plan_usage' => ['payments_confirmed' => 3],
            'limits' => ['payments_confirmed_monthly' => 10, 'max_active_webhooks' => -1],
            'active_payments_with_webhook' => ['mainnet' => 2],
        ]);

        self::assertNull($summary['max_active']);
        self::assertFalse($summary['capacity_exhausted']);
    }

    public function testFlagsSharedTestCapacityAcrossNetworks(): void
    {
        $summary = UsageSummary::fromApiResponse([
            'plan' => 'starter',
            'plan_usage' => ['payments_confirmed' => 3],
            'limits' => ['payments_confirmed_monthly' => 10, 'max_active_webhooks' => 4],
            'networks' => ['testnet' => [], 'stagenet' => []],
            'active_payments_with_webhook' => ['testnet' => 2, 'stagenet' => 2],
        ]);

        self::assertSame(4, $summary['active_total']);
        self::assertTrue($summary['capacity_exhausted']);
    }

    public function testLiveCapacityUsesOnlyMainnet(): void
    {
        $summary = UsageSummary::fromApiResponse([
            'plan' => 'starter',
            'plan_usage' => ['payments_confirmed' => 3],
            'limits' => ['payments_confirmed_monthly' => 10, 'max_active_webhooks' => 2],
            'active_payments_with_webhook' => ['mainnet' => 1, 'testnet' => 2],
        ], 'live');

        self::assertSame(1, $summary['active_total']);
        self::assertFalse($summary['capacity_exhausted']);
    }

    public function testRejectsIncompleteUsageResponse(): void
    {
        $this->expectException(RuntimeException::class);
        UsageSummary::fromApiResponse(['plan' => 'starter']);
    }
}
