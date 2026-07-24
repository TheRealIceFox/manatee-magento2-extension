<?php

declare(strict_types=1);

namespace Manatee\BitcoinPayments\Tests\Unit;

use Manatee\BitcoinPayments\Model\PaymentStatusTransition;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\TestCase;

final class PaymentStatusTransitionTest extends TestCase
{
    #[DataProvider('transitionProvider')]
    public function testEvaluatesPaymentStatusTransition(
        string $currentStatus,
        string $nextStatus,
        bool $expected
    ): void {
        self::assertSame(
            $expected,
            (new PaymentStatusTransition())->canTransition($currentStatus, $nextStatus)
        );
    }

    public static function transitionProvider(): array
    {
        return [
            'pending to detected' => ['pending', 'detected', true],
            'pending directly to confirmed' => ['pending', 'confirmed', true],
            'detected to confirmed' => ['detected', 'confirmed', true],
            'repeated detected event' => ['detected', 'detected', true],
            'confirmed cannot regress to detected' => ['confirmed', 'detected', false],
            'confirmed cannot be cancelled' => ['confirmed', 'cancelled', false],
            'cancelled cannot become detected' => ['cancelled', 'detected', false],
            'expired cannot become confirmed' => ['expired', 'confirmed', false],
            'unknown incoming status' => ['pending', 'unknown', false],
        ];
    }
}
