<?php

declare(strict_types=1);

namespace Manatee\BitcoinPayments\Tests\Unit;

use Manatee\BitcoinPayments\Model\PaymentAsset;
use Manatee\BitcoinPayments\Model\PaymentResponseValidator;
use PHPUnit\Framework\TestCase;
use RuntimeException;

final class PaymentResponseValidatorTest extends TestCase
{
    public function testAcceptsExactXmrAtomicAmountOnlyForConfiguredNetwork(): void
    {
        $response = PaymentResponseValidator::validate([
            'id' => 'pay_xmr_1',
            'asset' => 'xmr',
            'network' => 'stagenet',
            'address' => '5AmoneroAddress',
            'amount_atomic' => '9007199254740993',
            'atomic_unit' => 'piconero',
        ], PaymentAsset::XMR, 'stagenet');

        self::assertSame('9007199254740993', $response['amount_atomic']);
    }

    public function testRejectsXmrResponseForWrongNetwork(): void
    {
        $response = [
            'id' => 'pay_xmr_1',
            'asset' => 'xmr',
            'network' => 'mainnet',
            'address' => '5AmoneroAddress',
            'amount_atomic' => '1000000000000',
            'atomic_unit' => 'piconero',
        ];

        $this->expectException(RuntimeException::class);
        $this->expectExceptionMessage('network');
        PaymentResponseValidator::validate($response, PaymentAsset::XMR, 'stagenet');
    }

    public function testBchRequiresAConfirmedAssetScope(): void
    {
        $this->expectException(RuntimeException::class);
        $this->expectExceptionMessage('asset scope');
        PaymentResponseValidator::validate([
            'id' => 'pay_bch_1',
            'address' => 'bitcoincash:qexample',
            'amount_sats' => 10000,
        ], PaymentAsset::BCH);
    }

    public function testAcceptsScopedBchResponse(): void
    {
        $response = PaymentResponseValidator::validate([
            'id' => 'pay_bch_1',
            'asset' => 'bch',
            'network' => 'mainnet',
            'address' => 'bitcoincash:qexample',
            'amount_sats' => 10000,
        ], PaymentAsset::BCH);

        self::assertSame('bch', $response['asset']);
    }

    public function testRejectsWrongBtcAssetScope(): void
    {
        $this->expectException(RuntimeException::class);
        $this->expectExceptionMessage('asset');
        PaymentResponseValidator::validate([
            'id' => 'pay_1',
            'asset' => 'bch',
            'address' => 'tb1qexample',
            'amount_sats' => 10000,
        ], PaymentAsset::BTC);
    }

    public function testRejectsFractionalSatoshiAmount(): void
    {
        $this->expectException(RuntimeException::class);
        PaymentResponseValidator::validate([
            'id' => 'pay_1',
            'address' => 'tb1qexample',
            'amount_sats' => 1.5,
        ], PaymentAsset::BTC);
    }

    public function testRejectsSatoshiAmountAbovePhpIntegerRange(): void
    {
        $this->expectException(RuntimeException::class);
        PaymentResponseValidator::validate([
            'id' => 'pay_1',
            'address' => 'tb1qexample',
            'amount_sats' => '9223372036854775808',
        ], PaymentAsset::BTC);
    }
}
