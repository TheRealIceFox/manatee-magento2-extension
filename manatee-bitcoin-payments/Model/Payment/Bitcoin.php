<?php

declare(strict_types=1);

namespace Manatee\BitcoinPayments\Model\Payment;

use Manatee\BitcoinPayments\Block\Info;
use Manatee\BitcoinPayments\Model\ApiClient;
use Manatee\BitcoinPayments\Model\ApiException;
use Manatee\BitcoinPayments\Model\Config;
use Manatee\BitcoinPayments\Model\PaymentAsset;
use Manatee\BitcoinPayments\Model\PaymentCancellation;
use Manatee\BitcoinPayments\Model\XmrReadiness;
use Magento\Directory\Helper\Data as DirectoryHelper;
use Magento\Framework\Api\AttributeValueFactory;
use Magento\Framework\Api\ExtensionAttributesFactory;
use Magento\Framework\App\Config\ScopeConfigInterface;
use Magento\Framework\Exception\LocalizedException;
use Magento\Framework\Model\Context;
use Magento\Framework\Registry;
use Magento\Framework\UrlInterface;
use Magento\Payment\Helper\Data as PaymentData;
use Magento\Payment\Model\InfoInterface;
use Magento\Payment\Model\Method\AbstractMethod;
use Magento\Payment\Model\Method\Logger as PaymentLogger;
use Psr\Log\LoggerInterface;

class Bitcoin extends AbstractMethod
{
    public const INFO_PAYMENT_ID = 'manatee_payment_id';
    public const INFO_STATUS = 'manatee_status';
    public const INFO_ADDRESS = 'manatee_address';
    public const INFO_AMOUNT_SATS = 'manatee_amount_sats';
    public const INFO_EXPIRES_AT = 'manatee_expires_at';
    public const INFO_FIAT_AMOUNT = 'manatee_fiat_amount';
    public const INFO_FIAT_CURRENCY = 'manatee_fiat_currency';
    public const INFO_ENVIRONMENT = 'manatee_environment';
    public const INFO_ASSET = 'manatee_asset';
    public const INFO_NETWORK = 'manatee_network';
    public const INFO_AMOUNT_ATOMIC = 'manatee_amount_atomic';
    public const INFO_ATOMIC_UNIT = 'manatee_atomic_unit';

    protected $_code = Config::METHOD_CODE;
    protected $_isOffline = false;
    protected $_canOrder = true;
    protected $_canAuthorize = false;
    protected $_canCapture = false;
    protected $_canRefund = false;
    protected $_canVoid = false;
    protected $_canUseInternal = false;
    protected $_canUseCheckout = true;
    protected $_infoBlockType = Info::class;

    public function __construct(
        Context $context,
        Registry $registry,
        ExtensionAttributesFactory $extensionFactory,
        AttributeValueFactory $customAttributeFactory,
        PaymentData $paymentData,
        ScopeConfigInterface $scopeConfig,
        PaymentLogger $paymentLogger,
        private readonly ApiClient $apiClient,
        private readonly Config $manateeConfig,
        private readonly PaymentCancellation $paymentCancellation,
        private readonly XmrReadiness $xmrReadiness,
        private readonly UrlInterface $urlBuilder,
        private readonly LoggerInterface $manateeLogger,
        ?\Magento\Framework\Model\ResourceModel\AbstractResource $resource = null,
        ?\Magento\Framework\Data\Collection\AbstractDb $resourceCollection = null,
        array $data = [],
        ?DirectoryHelper $directory = null
    ) {
        parent::__construct(
            $context,
            $registry,
            $extensionFactory,
            $customAttributeFactory,
            $paymentData,
            $scopeConfig,
            $paymentLogger,
            $resource,
            $resourceCollection,
            $data,
            $directory
        );
    }

    public function order(InfoInterface $payment, $amount)
    {
        parent::order($payment, $amount);
        $order = $payment->getOrder();
        if ($order === null || trim((string) $order->getIncrementId()) === '') {
            throw new LocalizedException(__('The Magento order is not ready for payment.'));
        }

        $storeId = (int) $order->getStoreId();
        $asset = PaymentAsset::fromMethodCode((string) $this->getCode());
        $this->manateeConfig->assertReady($storeId, $asset);
        $fiatAmount = number_format((float) $order->getGrandTotal(), 2, '.', '');
        $fiatCurrency = strtoupper((string) $order->getOrderCurrencyCode());
        if ((float) $fiatAmount <= 0 || preg_match('/^[A-Z]{3}$/', $fiatCurrency) !== 1) {
            throw new LocalizedException(__('The order amount or currency is not valid for crypto payment.'));
        }

        $incrementId = (string) $order->getIncrementId();
        $payload = [
            'fiat_amount' => $fiatAmount,
            'fiat_currency' => $fiatCurrency,
            'webhook_url' => $this->manateeConfig->getWebhookUrl($storeId, $asset),
            'required_confirmations' => $this->manateeConfig->getConfirmationsRequired($storeId, $asset),
            'expires_in' => $this->manateeConfig->getExpirySeconds($storeId, $asset),
            'description' => 'Magento order ' . $incrementId,
            'reference' => 'magento_order_' . $incrementId,
        ];

        try {
            $intent = $this->apiClient->createPayment(
                $payload,
                'manatee_magento_order_' . $incrementId,
                $storeId,
                $asset,
            );
        } catch (ApiException $exception) {
            if ($exception->isActiveWebhookLimit()) {
                $this->manateeLogger->warning('Manatee active payment capacity reached.', [
                    'order_increment_id' => $incrementId,
                    'current' => $exception->getCurrent(),
                    'allowed' => $exception->getAllowed(),
                ]);
                throw new LocalizedException(
                    __('Crypto checkout is temporarily at capacity. Please try again shortly or choose another payment method.')
                );
            }

            throw new LocalizedException(
                __('Crypto payment could not be started. Please choose another payment method or try again.')
            );
        } catch (\Throwable $exception) {
            $this->manateeLogger->error('Could not create a Manatee payment.', [
                'order_increment_id' => $incrementId,
                'exception_class' => $exception::class,
            ]);
            throw new LocalizedException(
                __('Crypto payment could not be started. Please choose another payment method or try again.')
            );
        }

        $payment->setTransactionId((string) $intent['id']);
        $payment->setIsTransactionPending(true);
        $payment->setIsTransactionClosed(false);
        $payment->setAdditionalInformation(self::INFO_PAYMENT_ID, (string) $intent['id']);
        $payment->setAdditionalInformation(self::INFO_STATUS, (string) ($intent['status'] ?? 'pending'));
        $payment->setAdditionalInformation(self::INFO_ADDRESS, (string) $intent['address']);
        $payment->setAdditionalInformation(self::INFO_AMOUNT_SATS, $asset === PaymentAsset::XMR ? null : (int) $intent['amount_sats']);
        $payment->setAdditionalInformation(self::INFO_AMOUNT_ATOMIC, $asset === PaymentAsset::XMR ? (string) $intent['amount_atomic'] : null);
        $payment->setAdditionalInformation(self::INFO_ATOMIC_UNIT, $asset === PaymentAsset::XMR ? 'piconero' : null);
        $payment->setAdditionalInformation(self::INFO_ASSET, $asset);
        $payment->setAdditionalInformation(self::INFO_NETWORK, isset($intent['network']) ? (string) $intent['network'] : null);
        $payment->setAdditionalInformation(self::INFO_EXPIRES_AT, (string) ($intent['expires_at'] ?? ''));
        $payment->setAdditionalInformation(self::INFO_FIAT_AMOUNT, (string) ($intent['fiat_amount'] ?? $fiatAmount));
        $payment->setAdditionalInformation(self::INFO_FIAT_CURRENCY, (string) ($intent['fiat_currency'] ?? $fiatCurrency));
        $payment->setAdditionalInformation(self::INFO_ENVIRONMENT, $this->manateeConfig->getEnvironment($storeId, $asset));

        return $this;
    }

    public function cancel(InfoInterface $payment)
    {
        $this->paymentCancellation->cancel($payment);
        return $this;
    }

    public function isAvailable(?\Magento\Quote\Api\Data\CartInterface $quote = null)
    {
        if (!parent::isAvailable($quote)) {
            return false;
        }

        try {
            $storeId = $quote !== null ? (int) $quote->getStoreId() : null;
            $asset = PaymentAsset::fromMethodCode((string) $this->getCode());
            $this->manateeConfig->assertReady($storeId, $asset);
            if ($asset === PaymentAsset::XMR && !$this->xmrReadiness->isReady($storeId)) {
                return false;
            }
            return true;
        } catch (\Throwable) {
            return false;
        }
    }

    public function getOrderPlaceRedirectUrl()
    {
        return $this->urlBuilder->getUrl('manatee/payment/instructions');
    }
}
