<?php

declare(strict_types=1);

namespace Manatee\BitcoinPayments\Tests\Unit;

use Manatee\BitcoinPayments\Model\XmrWalletStatus;
use PHPUnit\Framework\TestCase;
use RuntimeException;

final class XmrWalletStatusTest extends TestCase
{
    public function testAcceptsScopedReadiness(): void
    {
        $status = ['asset' => 'xmr', 'network' => 'stagenet', 'configured' => true, 'ready' => true];

        self::assertSame($status, XmrWalletStatus::validate($status));
    }

    public function testRejectsUnscopedReadiness(): void
    {
        $this->expectException(RuntimeException::class);
        XmrWalletStatus::validate(['asset' => 'btc', 'network' => 'stagenet', 'configured' => true, 'ready' => true]);
    }

    public function testRejectsStringBoolean(): void
    {
        $this->expectException(RuntimeException::class);
        XmrWalletStatus::validate(['asset' => 'xmr', 'network' => 'stagenet', 'configured' => 'true', 'ready' => true]);
    }
}
