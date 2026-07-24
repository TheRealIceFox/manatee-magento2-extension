<?php

declare(strict_types=1);

namespace Manatee\BitcoinPayments\Tests\Unit;

use Manatee\BitcoinPayments\Model\ApiException;
use PHPUnit\Framework\TestCase;

final class ApiExceptionTest extends TestCase
{
    public function testRecognizesActiveWebhookCapacityLimit(): void
    {
        $exception = new ApiException(429, 'plan_limit_exceeded', 'active_webhooks', 3, 3);

        self::assertTrue($exception->isActiveWebhookLimit());
        self::assertSame(3, $exception->getCurrent());
        self::assertSame(3, $exception->getAllowed());
    }

    public function testRejectsOtherPlanLimits(): void
    {
        self::assertFalse(
            (new ApiException(429, 'plan_limit_exceeded', 'confirmed_per_month'))->isActiveWebhookLimit()
        );
        self::assertFalse(
            (new ApiException(400, 'plan_limit_exceeded', 'active_webhooks'))->isActiveWebhookLimit()
        );
    }
}
