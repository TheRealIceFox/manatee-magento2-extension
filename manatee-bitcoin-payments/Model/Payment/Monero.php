<?php

declare(strict_types=1);

namespace Manatee\BitcoinPayments\Model\Payment;

use Manatee\BitcoinPayments\Model\PaymentAsset;

final class Monero extends Bitcoin
{
    protected $_code = PaymentAsset::XMR_METHOD_CODE;
}
