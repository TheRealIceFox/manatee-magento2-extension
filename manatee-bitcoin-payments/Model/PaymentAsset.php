<?php

declare(strict_types=1);

namespace Manatee\BitcoinPayments\Model;

use InvalidArgumentException;

final class PaymentAsset
{
    public const BTC = 'btc';
    public const BCH = 'bch';
    public const XMR = 'xmr';

    public const BTC_METHOD_CODE = 'manatee_bitcoin';
    public const BCH_METHOD_CODE = 'manatee_bitcoin_cash';
    public const XMR_METHOD_CODE = 'manatee_monero';

    /** @return list<string> */
    public static function all(): array
    {
        return [self::BTC, self::BCH, self::XMR];
    }

    public static function normalize(string $asset): string
    {
        $asset = strtolower(trim($asset));
        if (!in_array($asset, self::all(), true)) {
            throw new InvalidArgumentException('Unsupported Manatee payment asset.');
        }

        return $asset;
    }

    public static function fromMethodCode(string $methodCode): string
    {
        return match ($methodCode) {
            self::BCH_METHOD_CODE => self::BCH,
            self::XMR_METHOD_CODE => self::XMR,
            default => self::BTC,
        };
    }

    public static function methodCode(string $asset): string
    {
        return match (self::normalize($asset)) {
            self::BCH => self::BCH_METHOD_CODE,
            self::XMR => self::XMR_METHOD_CODE,
            default => self::BTC_METHOD_CODE,
        };
    }

    public static function label(string $asset): string
    {
        return match (self::normalize($asset)) {
            self::BCH => 'Bitcoin Cash',
            self::XMR => 'Monero',
            default => 'Bitcoin',
        };
    }

    public static function isMethodCode(string $methodCode): bool
    {
        return in_array($methodCode, [self::BTC_METHOD_CODE, self::BCH_METHOD_CODE, self::XMR_METHOD_CODE], true);
    }
}
