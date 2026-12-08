<?php

declare(strict_types=1);

namespace Manatee\BitcoinPayments\Tests\Unit;

use Manatee\BitcoinPayments\Model\PaymentAsset;
use Manatee\BitcoinPayments\Model\WebhookScope;
use PHPUnit\Framework\TestCase;
use RuntimeException;

final class WebhookScopeTest extends TestCase
{
    public function testAcceptsMatchingBchAssetAndNetwork(): void
    {
        self::assertSame(PaymentAsset::BCH, WebhookScope::assetForOrder(
            ['asset' => 'bch', 'network' => 'testnet'],
            PaymentAsset::BCH_METHOD_CODE,
            ['asset' => 'bch', 'network' => 'testnet']
        ));
    }

    public function testBchEventCannotUseBtcSecretByOmittingAsset(): void
    {
        $this->expectException(RuntimeException::class);
        WebhookScope::assetForOrder(
            ['asset' => 'bch', 'network' => 'testnet'],
            PaymentAsset::BCH_METHOD_CODE,
            ['network' => 'testnet']
        );
    }

    public function testRejectsMissingStoredNetwork(): void
    {
        $this->expectException(RuntimeException::class);
        WebhookScope::assetForOrder(
            ['asset' => 'xmr', 'network' => 'stagenet'],
            PaymentAsset::XMR_METHOD_CODE,
            ['asset' => 'xmr']
        );
    }
}
