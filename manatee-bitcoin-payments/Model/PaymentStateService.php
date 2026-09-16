<?php

declare(strict_types=1);

namespace Manatee\BitcoinPayments\Model;

use Manatee\BitcoinPayments\Model\Payment\Bitcoin;
use Magento\Framework\DB\TransactionFactory;
use Magento\Sales\Api\OrderRepositoryInterface;
use Magento\Sales\Model\Order;
use Magento\Sales\Model\Order\Invoice;
use Magento\Sales\Model\Order\Payment\Transaction as PaymentTransaction;
use Magento\Sales\Model\Service\InvoiceService;
use RuntimeException;

final class PaymentStateService
{
    public function __construct(
        private readonly OrderRepositoryInterface $orderRepository,
        private readonly InvoiceService $invoiceService,
        private readonly TransactionFactory $transactionFactory
    ) {
    }

    public function apply(Order $order, string $eventType, array $data): void
    {
        $status = str_replace('payment.', '', $eventType);
        $payment = $order->getPayment();
        if ($payment !== null) {
            $payment->setAdditionalInformation(Bitcoin::INFO_STATUS, $status);
            if (!empty($data['txid'])) {
                $payment->setTransactionId((string) $data['txid']);
                $payment->setLastTransId((string) $data['txid']);
            }
        }

        match ($eventType) {
            'payment.detected' => $this->markDetected($order, $data),
            'payment.confirmed' => $this->markConfirmed($order, $data),
            'payment.expired', 'payment.failed', 'payment.cancelled' => $this->markTerminal($order, $status),
            default => null,
        };
    }

    private function markDetected(Order $order, array $data): void
    {
        if ($this->isPaid($order) || $order->isCanceled()) {
            return;
        }

        $confirmations = max(0, (int) ($data['confirmations'] ?? 0));
        $order->setState(Order::STATE_PENDING_PAYMENT);
        $order->setStatus(Order::STATE_PENDING_PAYMENT);
        $order->addCommentToStatusHistory(
            (string) __('%1 transaction detected by Manatee (%2 confirmations).', $this->assetLabel($order), $confirmations)
        );
        $this->orderRepository->save($order);
    }

    private function markConfirmed(Order $order, array $data): void
    {
        if ($this->isPaid($order)) {
            $this->orderRepository->save($order);
            return;
        }

        if ($order->isCanceled() || in_array($order->getState(), [Order::STATE_CLOSED, Order::STATE_COMPLETE], true)) {
            $order->addCommentToStatusHistory(
                (string) __('%1 payment confirmed after the order reached a terminal state. Manual review is required.', $this->assetLabel($order))
            );
            $this->orderRepository->save($order);
            return;
        }

        if (!$order->canInvoice()) {
            throw new RuntimeException('Confirmed Manatee order cannot be invoiced.');
        }

        $invoice = $this->invoiceService->prepareInvoice($order);
        if ((float) $invoice->getGrandTotal() <= 0) {
            throw new RuntimeException('Confirmed Manatee order produced an empty invoice.');
        }

        $invoice->setRequestedCaptureCase(Invoice::NOT_CAPTURE);
        $invoice->register();
        $invoice->pay();
        $payment = $order->getPayment();
        if ($payment === null) {
            throw new RuntimeException('Confirmed Manatee order has no payment entity.');
        }
        $transactionId = trim((string) ($data['txid'] ?? ''));
        if ($transactionId === '') {
            $transactionId = (string) $payment->getAdditionalInformation(Bitcoin::INFO_PAYMENT_ID);
        }
        $payment->setTransactionId($transactionId);
        $payment->setIsTransactionPending(false);
        $payment->setIsTransactionClosed(true);
        $captureTransaction = $payment->addTransaction(PaymentTransaction::TYPE_CAPTURE, $invoice, true);
        $order->setState(Order::STATE_PROCESSING);
        $order->setStatus(Order::STATE_PROCESSING);
        $order->setIsInProcess(true);
        $order->addCommentToStatusHistory(
            (string) __('%1 payment confirmed by Manatee (%2 confirmations).', $this->assetLabel($order), max(0, (int) ($data['confirmations'] ?? 0)))
        );

        $this->transactionFactory->create()
            ->addObject($invoice)
            ->addObject($payment)
            ->addObject($captureTransaction)
            ->addObject($order)
            ->save();
    }

    private function markTerminal(Order $order, string $status): void
    {
        if ($this->isPaid($order)) {
            return;
        }

        if ($order->canCancel()) {
            $order->cancel();
        }
        $order->addCommentToStatusHistory((string) __('%1 payment marked %2 by Manatee.', $this->assetLabel($order), $status));
        $this->orderRepository->save($order);
    }

    private function isPaid(Order $order): bool
    {
        return (float) $order->getTotalPaid() >= (float) $order->getGrandTotal()
            || in_array($order->getState(), [Order::STATE_PROCESSING, Order::STATE_COMPLETE, Order::STATE_CLOSED], true);
    }

    private function assetLabel(Order $order): string
    {
        return PaymentAsset::label(PaymentAsset::fromMethodCode((string) $order->getPayment()?->getMethod()));
    }
}
