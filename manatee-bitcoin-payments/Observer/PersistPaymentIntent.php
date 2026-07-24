<?php

declare(strict_types=1);

namespace Manatee\BitcoinPayments\Observer;

use Manatee\BitcoinPayments\Model\Config;
use Manatee\BitcoinPayments\Model\Payment\Bitcoin;
use Manatee\BitcoinPayments\Model\PaymentStorage;
use Magento\Framework\Event\Observer;
use Magento\Framework\Event\ObserverInterface;
use Magento\Sales\Model\Order;

final class PersistPaymentIntent implements ObserverInterface
{
    public function __construct(private readonly PaymentStorage $storage)
    {
    }

    public function execute(Observer $observer): void
    {
        $order = $observer->getEvent()->getOrder();
        if (!$order instanceof Order || (int) $order->getEntityId() <= 0) {
            return;
        }

        $payment = $order->getPayment();
        if ($payment === null || $payment->getMethod() !== Config::METHOD_CODE) {
            return;
        }

        $paymentId = trim((string) $payment->getAdditionalInformation(Bitcoin::INFO_PAYMENT_ID));
        $address = trim((string) $payment->getAdditionalInformation(Bitcoin::INFO_ADDRESS));
        $amountSats = (int) $payment->getAdditionalInformation(Bitcoin::INFO_AMOUNT_SATS);
        if ($paymentId === '' || $address === '' || $amountSats <= 0) {
            throw new \RuntimeException('Manatee payment metadata is incomplete.');
        }

        $this->storage->saveIntent(
            (int) $order->getEntityId(),
            (int) $order->getStoreId(),
            [
                'id' => $paymentId,
                'status' => (string) $payment->getAdditionalInformation(Bitcoin::INFO_STATUS),
                'address' => $address,
                'amount_sats' => $amountSats,
                'expires_at' => (string) $payment->getAdditionalInformation(Bitcoin::INFO_EXPIRES_AT),
                'fiat_amount' => (string) $payment->getAdditionalInformation(Bitcoin::INFO_FIAT_AMOUNT),
                'fiat_currency' => (string) $payment->getAdditionalInformation(Bitcoin::INFO_FIAT_CURRENCY),
            ],
            (string) $payment->getAdditionalInformation(Bitcoin::INFO_ENVIRONMENT)
        );
    }
}
