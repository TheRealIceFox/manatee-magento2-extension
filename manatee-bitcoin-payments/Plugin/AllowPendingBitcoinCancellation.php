<?php

declare(strict_types=1);

namespace Manatee\BitcoinPayments\Plugin;

use Manatee\BitcoinPayments\Model\Payment\Bitcoin;
use Manatee\BitcoinPayments\Model\PaymentAsset;
use Magento\Sales\Model\Order;

final class AllowPendingBitcoinCancellation
{
    private const CANCELLABLE_PAYMENT_STATUSES = [
        'pending',
        'detected',
        'expired',
        'failed',
        'cancelled',
    ];

    public function afterCanCancel(Order $order, bool $canCancel): bool
    {
        if ($canCancel || !$order->isPaymentReview()) {
            return $canCancel;
        }

        if ($order->isCanceled()
            || in_array($order->getState(), [Order::STATE_COMPLETE, Order::STATE_CLOSED], true)
            || $order->getActionFlag(Order::ACTION_FLAG_CANCEL) === false
            || (float) $order->getTotalPaid() > 0
            || (float) $order->getTotalInvoiced() > 0
        ) {
            return false;
        }

        $payment = $order->getPayment();
        if ($payment === null || !PaymentAsset::isMethodCode((string) $payment->getMethod())) {
            return false;
        }

        $paymentId = trim((string) $payment->getAdditionalInformation(Bitcoin::INFO_PAYMENT_ID));
        $paymentStatus = (string) $payment->getAdditionalInformation(Bitcoin::INFO_STATUS);
        if ($paymentId === '' || !in_array($paymentStatus, self::CANCELLABLE_PAYMENT_STATUSES, true)) {
            return false;
        }

        foreach ($order->getAllItems() as $item) {
            if ((float) $item->getQtyToInvoice() > 0) {
                return true;
            }
        }

        return false;
    }
}
