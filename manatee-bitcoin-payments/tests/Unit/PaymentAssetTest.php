<?php

declare(strict_types=1);

namespace Manatee\BitcoinPayments\Tests\Unit;

use Manatee\BitcoinPayments\Model\PaymentAsset;
use PHPUnit\Framework\TestCase;

final class PaymentAssetTest extends TestCase
{
    public function testMapsAllCheckoutMethodsToDistinctAssets(): void
    {
        self::assertSame(PaymentAsset::BTC, PaymentAsset::fromMethodCode(PaymentAsset::BTC_METHOD_CODE));
        self::assertSame(PaymentAsset::BCH, PaymentAsset::fromMethodCode(PaymentAsset::BCH_METHOD_CODE));
        self::assertSame(PaymentAsset::XMR, PaymentAsset::fromMethodCode(PaymentAsset::XMR_METHOD_CODE));
        self::assertSame('Monero', PaymentAsset::label(PaymentAsset::XMR));
    }
}
