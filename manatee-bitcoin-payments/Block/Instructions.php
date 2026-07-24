<?php

declare(strict_types=1);

namespace Manatee\BitcoinPayments\Block;

use Manatee\BitcoinPayments\Model\Config;
use Manatee\BitcoinPayments\Model\Payment\Bitcoin;
use Manatee\BitcoinPayments\Model\PaymentStorage;
use Manatee\BitcoinPayments\Model\QrCode;
use Manatee\BitcoinPayments\Model\StatusToken;
use Magento\Checkout\Model\Session as CheckoutSession;
use Magento\Framework\Serialize\Serializer\Json;
use Magento\Framework\Stdlib\DateTime\TimezoneInterface;
use Magento\Framework\UrlInterface;
use Magento\Framework\View\Element\Template;
use Magento\Sales\Model\Order;
use Magento\Sales\Model\OrderFactory;

final class Instructions extends Template
{
    private ?Order $order = null;
    private ?array $paymentData = null;

    public function __construct(
        Template\Context $context,
        private readonly CheckoutSession $checkoutSession,
        private readonly OrderFactory $orderFactory,
        private readonly PaymentStorage $storage,
        private readonly QrCode $qrCode,
        private readonly Json $json,
        private readonly TimezoneInterface $timezone,
        private readonly UrlInterface $urlBuilder,
        private readonly StatusToken $statusToken,
        array $data = []
    ) {
        parent::__construct($context, $data);
    }

    public function getOrder(): ?Order
    {
        if ($this->order !== null) {
            return $this->order;
        }

        $incrementId = trim((string) $this->checkoutSession->getLastRealOrderId());
        if ($incrementId === '') {
            return null;
        }

        $order = $this->orderFactory->create()->loadByIncrementId($incrementId);
        if (!(int) $order->getId() || $order->getPayment()?->getMethod() !== Config::METHOD_CODE) {
            return null;
        }

        $this->order = $order;
        return $this->order;
    }

    public function getPaymentData(): ?array
    {
        if ($this->paymentData !== null) {
            return $this->paymentData;
        }

        $order = $this->getOrder();
        if ($order === null) {
            return null;
        }

        $stored = $this->storage->getByOrderId((int) $order->getId());
        if ($stored === null) {
            $this->persistFromOrder($order);
            $stored = $this->storage->getByOrderId((int) $order->getId());
        }

        $this->paymentData = $stored;
        return $this->paymentData;
    }

    public function getBitcoinUri(): string
    {
        $payment = $this->getPaymentData();
        if ($payment === null) {
            return '';
        }

        return 'bitcoin:' . $payment['address'] . '?amount=' . $this->getBitcoinAmount();
    }

    public function getBitcoinAmount(): string
    {
        $sats = max(0, (int) ($this->getPaymentData()['amount_sats'] ?? 0));
        return intdiv($sats, 100_000_000) . '.' . str_pad((string) ($sats % 100_000_000), 8, '0', STR_PAD_LEFT);
    }

    public function getQrCode(): string
    {
        return $this->qrCode->svgDataUri($this->getBitcoinUri());
    }

    public function getFormattedExpiry(): string
    {
        $expiresAt = (string) ($this->getPaymentData()['expires_at'] ?? '');
        if ($expiresAt === '') {
            return '';
        }

        try {
            return $this->timezone->formatDateTime(
                new \DateTimeImmutable($expiresAt, new \DateTimeZone('UTC')),
                \IntlDateFormatter::MEDIUM,
                \IntlDateFormatter::SHORT
            );
        } catch (\Throwable) {
            return $expiresAt;
        }
    }

    public function getMageInitJson(): string
    {
        $order = $this->getOrder();
        if ($order === null) {
            return '{}';
        }

        $payment = $this->getPaymentData();
        if ($payment === null) {
            return '{}';
        }

        return $this->json->serialize([
            'Manatee_BitcoinPayments/js/payment-status' => [
                'statusUrl' => $this->urlBuilder->getUrl('manatee/payment/status', [
                    'order_id' => (int) $order->getId(),
                    'token' => $this->statusToken->generate((int) $order->getId(), (string) $payment['payment_id']),
                ]),
                'orderCancelledAfterPayment' => $order->isCanceled()
                    && in_array((string) ($payment['status'] ?? ''), ['detected', 'confirmed'], true),
                'initialStatus' => (string) ($payment['status'] ?? 'pending'),
                'intervalMs' => 5000,
            ],
        ]);
    }

    private function persistFromOrder(Order $order): void
    {
        $payment = $order->getPayment();
        if ($payment === null) {
            return;
        }

        $paymentId = trim((string) $payment->getAdditionalInformation(Bitcoin::INFO_PAYMENT_ID));
        $address = trim((string) $payment->getAdditionalInformation(Bitcoin::INFO_ADDRESS));
        $amountSats = (int) $payment->getAdditionalInformation(Bitcoin::INFO_AMOUNT_SATS);
        if ($paymentId === '' || $address === '' || $amountSats <= 0) {
            return;
        }

        $this->storage->saveIntent(
            (int) $order->getId(),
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
