<?php

declare(strict_types=1);

namespace Manatee\BitcoinPayments\Observer;

use Manatee\BitcoinPayments\Model\Config;
use Manatee\BitcoinPayments\Model\PaymentCancellation;
use Magento\Framework\Event\Observer;
use Magento\Framework\Event\ObserverInterface;
use Magento\Sales\Model\Order\Payment;

final class CancelPayment implements ObserverInterface
{
    public function __construct(private readonly PaymentCancellation $cancellation)
    {
    }

    public function execute(Observer $observer): void
    {
        $payment = $observer->getEvent()->getPayment();
        if (!$payment instanceof Payment || $payment->getMethod() !== Config::METHOD_CODE) {
            return;
        }

        $this->cancellation->cancel($payment);
    }
}
