<?php

declare(strict_types=1);

namespace Manatee\BitcoinPayments\Tests\Unit;

use Manatee\BitcoinPayments\Model\Config\FieldAsset;
use Manatee\BitcoinPayments\Model\PaymentAsset;
use PHPUnit\Framework\TestCase;

final class FieldAssetTest extends TestCase
{
    public function testMapsConfigurationFieldsToAssets(): void
    {
        self::assertSame(PaymentAsset::BTC, FieldAsset::fromElementId('payment_manatee_bitcoin_usage_overview'));
        self::assertSame(PaymentAsset::BCH, FieldAsset::fromElementId('payment_manatee_bitcoin_cash_usage_overview'));
        self::assertSame(PaymentAsset::XMR, FieldAsset::fromElementId('payment_manatee_monero_usage_overview'));
    }
}
