<?php

declare(strict_types=1);

namespace Manatee\BitcoinPayments\Block;

use Manatee\BitcoinPayments\Model\Payment\Bitcoin;
use Manatee\BitcoinPayments\Model\PaymentAsset;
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
        if (!(int) $order->getId() || !PaymentAsset::isMethodCode((string) $order->getPayment()?->getMethod())) {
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

    public function getPaymentUri(): string
    {
        $payment = $this->getPaymentData();
        if ($payment === null) {
            return '';
        }

        $asset = $this->getAsset();
        if ($asset === PaymentAsset::XMR) {
            $amount = $this->getXmrAmount();
            return $amount === '' ? '' : 'monero:' . rawurlencode((string) $payment['address']) . '?tx_amount=' . rawurlencode($amount);
        }

        $amount = $this->getBitcoinAmount();
        if ($asset === PaymentAsset::BCH) {
            $address = strtolower((string) $payment['address']);
            if (!preg_match('/^(bitcoincash|bchtest|bchreg):/', $address)) {
                $address = 'bitcoincash:' . $address;
            }

            return $address . '?amount=' . $amount;
        }

        return 'bitcoin:' . rawurlencode((string) $payment['address']) . '?amount=' . $amount;
    }

    public function getBitcoinAmount(): string
    {
        $sats = max(0, (int) ($this->getPaymentData()['amount_sats'] ?? 0));
        return intdiv($sats, 100_000_000) . '.' . str_pad((string) ($sats % 100_000_000), 8, '0', STR_PAD_LEFT);
    }

    public function getQrCode(): string
    {
        return $this->qrCode->svgDataUri($this->getPaymentUri());
    }

    public function getAsset(): string
    {
        return PaymentAsset::normalize((string) ($this->getPaymentData()['asset'] ?? PaymentAsset::BTC));
    }

    public function getAssetLabel(): string
    {
        return PaymentAsset::label($this->getAsset());
    }

    public function getAmountDisplay(): string
    {
        $payment = $this->getPaymentData();
        if ($payment === null) {
            return '';
        }

        if ($this->getAsset() === PaymentAsset::XMR) {
            $atomic = (string) ($payment['amount_atomic'] ?? '');
            $amount = $this->getXmrAmount();
            return $amount === '' ? '' : $this->groupDigits($atomic) . ' piconero (' . $amount . ' XMR)';
        }

        $sats = max(0, (int) ($payment['amount_sats'] ?? 0));
        $display = number_format($sats) . ' sats';
        return $this->getAsset() === PaymentAsset::BCH ? $display . ' (' . $this->getBitcoinAmount() . ' BCH)' : $display;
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
                'assetLabel' => $this->getAssetLabel(),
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
        $asset = PaymentAsset::fromMethodCode((string) $payment->getMethod());
        $amountSats = (int) $payment->getAdditionalInformation(Bitcoin::INFO_AMOUNT_SATS);
        $amountAtomic = (string) $payment->getAdditionalInformation(Bitcoin::INFO_AMOUNT_ATOMIC);
        if ($paymentId === '' || $address === '' || ($asset === PaymentAsset::XMR ? !preg_match('/^[1-9][0-9]*$/', $amountAtomic) : $amountSats <= 0)) {
            return;
        }

        $this->storage->saveIntent(
            (int) $order->getId(),
            (int) $order->getStoreId(),
            [
                'id' => $paymentId,
                'status' => (string) $payment->getAdditionalInformation(Bitcoin::INFO_STATUS),
                'asset' => $asset,
                'network' => (string) $payment->getAdditionalInformation(Bitcoin::INFO_NETWORK),
                'address' => $address,
                'amount_sats' => $asset === PaymentAsset::XMR ? null : $amountSats,
                'amount_atomic' => $asset === PaymentAsset::XMR ? $amountAtomic : null,
                'atomic_unit' => $asset === PaymentAsset::XMR ? 'piconero' : null,
                'expires_at' => (string) $payment->getAdditionalInformation(Bitcoin::INFO_EXPIRES_AT),
                'fiat_amount' => (string) $payment->getAdditionalInformation(Bitcoin::INFO_FIAT_AMOUNT),
                'fiat_currency' => (string) $payment->getAdditionalInformation(Bitcoin::INFO_FIAT_CURRENCY),
            ],
            (string) $payment->getAdditionalInformation(Bitcoin::INFO_ENVIRONMENT)
        );
    }

    private function getXmrAmount(): string
    {
        $atomic = (string) ($this->getPaymentData()['amount_atomic'] ?? '');
        if (preg_match('/^[1-9][0-9]*$/', $atomic) !== 1) {
            return '';
        }

        $padded = str_pad($atomic, 13, '0', STR_PAD_LEFT);
        return substr($padded, 0, -12) . '.' . substr($padded, -12);
    }

    private function groupDigits(string $digits): string
    {
        return preg_replace('/\B(?=(?:\d{3})+(?!\d))/', ',', $digits) ?? $digits;
    }
}
