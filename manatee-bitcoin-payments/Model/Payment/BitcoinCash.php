<?php

declare(strict_types=1);

namespace Manatee\BitcoinPayments\Model\Payment;

use Manatee\BitcoinPayments\Model\PaymentAsset;

final class BitcoinCash extends Bitcoin
{
    protected $_code = PaymentAsset::BCH_METHOD_CODE;
}
