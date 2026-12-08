<?php

declare(strict_types=1);

namespace Manatee\BitcoinPayments\Model;

use Manatee\BitcoinPayments\Model\Payment\Bitcoin;
use Manatee\BitcoinPayments\Model\PaymentAsset;
use Magento\Payment\Model\InfoInterface;
use Magento\Sales\Model\Order;
use Psr\Log\LoggerInterface;

final class PaymentCancellation
{
    public function __construct(
        private readonly ApiClient $apiClient,
        private readonly PaymentStorage $storage,
        private readonly LoggerInterface $logger
    ) {
    }

    public function cancel(InfoInterface $payment): void
    {
        $paymentId = trim((string) $payment->getAdditionalInformation(Bitcoin::INFO_PAYMENT_ID));
        $order = $payment->getOrder();
        $status = (string) $payment->getAdditionalInformation(Bitcoin::INFO_STATUS);
        if ($paymentId === '' || !$order instanceof Order || in_array($status, ['expired', 'failed', 'cancelled'], true)) {
            return;
        }
        if (in_array($status, ['detected', 'confirmed'], true)) {
            $order->addCommentToStatusHistory(
                (string) __('The Manatee payment is already in progress. Review the cancelled order and payment manually.')
            );
            return;
        }

        try {
            $asset = PaymentAsset::fromMethodCode((string) $payment->getMethod());
            $this->apiClient->cancelPayment($paymentId, (int) $order->getStoreId(), $asset);
            $payment->setAdditionalInformation(Bitcoin::INFO_STATUS, 'cancelled');
            $this->storage->updateStatus($paymentId, 'cancelled', null, null);
        } catch (\Throwable $exception) {
            $this->logger->warning('Could not cancel the Manatee payment while cancelling the order.', [
                'order_increment_id' => (string) $order->getIncrementId(),
                'payment_id' => $paymentId,
                'exception_class' => $exception::class,
            ]);
            $order->addCommentToStatusHistory(
                (string) __('The Manatee payment could not be cancelled automatically. Review it in the Manatee dashboard.')
            );
        }
    }
}
