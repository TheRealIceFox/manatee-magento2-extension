<?php

declare(strict_types=1);

namespace Manatee\BitcoinPayments\Model;

use Magento\Framework\App\Config\ScopeConfigInterface;
use Magento\Framework\Encryption\EncryptorInterface;
use Magento\Framework\Exception\LocalizedException;
use Magento\Framework\UrlInterface;
use Magento\Store\Model\ScopeInterface;
use Magento\Store\Model\StoreManagerInterface;

final class Config
{
    public const METHOD_CODE = PaymentAsset::BTC_METHOD_CODE;

    public function __construct(
        private readonly ScopeConfigInterface $scopeConfig,
        private readonly EncryptorInterface $encryptor,
        private readonly StoreManagerInterface $storeManager
    ) {
    }

    public function isActive(?int $storeId = null, string $asset = PaymentAsset::BTC): bool
    {
        return $this->getFlag('active', $storeId, $asset);
    }

    public function getTitle(?int $storeId = null, string $asset = PaymentAsset::BTC): string
    {
        return trim($this->getValue('title', $storeId, $asset));
    }

    public function getDescription(?int $storeId = null, string $asset = PaymentAsset::BTC): string
    {
        return trim($this->getValue('description', $storeId, $asset));
    }

    public function getEnvironment(?int $storeId = null, string $asset = PaymentAsset::BTC): string
    {
        $asset = PaymentAsset::normalize($asset);
        if ($asset === PaymentAsset::XMR) {
            return $this->getValue('environment', $storeId, $asset) === 'mainnet' ? 'mainnet' : 'stagenet';
        }

        return $this->getValue('environment', $storeId, $asset) === 'live' ? 'live' : 'test';
    }

    public function getApiBaseUrl(?int $storeId = null, string $asset = PaymentAsset::BTC): string
    {
        $asset = PaymentAsset::normalize($asset);
        return $this->normalizeUrl($this->getValue('api_base_url', $storeId, $asset), $asset === PaymentAsset::XMR ? false : $this->allowsLocalHttp($storeId, $asset));
    }

    public function getApiKey(?int $storeId = null, string $asset = PaymentAsset::BTC): string
    {
        return $this->getSecret('api_key', $storeId, $asset);
    }

    public function getWebhookSecret(?int $storeId = null, string $asset = PaymentAsset::BTC): string
    {
        return $this->getSecret('webhook_secret', $storeId, $asset);
    }

    public function getWebhookUrl(int $storeId, string $asset = PaymentAsset::BTC): string
    {
        $asset = PaymentAsset::normalize($asset);
        $override = trim($this->getValue('webhook_url_override', $storeId, $asset));
        if ($override !== '') {
            return $this->normalizeUrl($override, $asset === PaymentAsset::XMR ? false : $this->allowsLocalHttp($storeId, $asset));
        }

        $store = $this->storeManager->getStore($storeId);
        $baseUrl = rtrim($store->getBaseUrl(UrlInterface::URL_TYPE_LINK), '/');

        return $this->normalizeUrl(
            $baseUrl . '/manatee/webhook/index/store/' . $storeId,
            $asset === PaymentAsset::XMR ? false : $this->allowsLocalHttp($storeId, $asset)
        );
    }

    public function getConfirmationsRequired(?int $storeId = null, string $asset = PaymentAsset::BTC): int
    {
        $asset = PaymentAsset::normalize($asset);
        if ($asset === PaymentAsset::XMR) {
            return max(10, min(60, (int) $this->getValue('confirmations_required', $storeId, $asset)));
        }

        return max(1, min(6, (int) $this->getValue('confirmations_required', $storeId, $asset)));
    }

    public function getExpirySeconds(?int $storeId = null, string $asset = PaymentAsset::BTC): int
    {
        $minutes = max(5, min(1440, (int) $this->getValue('payment_expiry_minutes', $storeId, $asset)));

        return $minutes * 60;
    }

    public function isDebugEnabled(?int $storeId = null, string $asset = PaymentAsset::BTC): bool
    {
        return $this->getFlag('debug', $storeId, $asset);
    }

    public function allowsLocalHttp(?int $storeId = null, string $asset = PaymentAsset::BTC): bool
    {
        return $this->getFlag('allow_local_http', $storeId, $asset);
    }

    public function assertReady(?int $storeId = null, string $asset = PaymentAsset::BTC): void
    {
        $this->assertApiReady($storeId, $asset);

        if ($this->getWebhookSecret($storeId, $asset) === '') {
            throw new LocalizedException(__('The Manatee webhook secret is not configured.'));
        }
    }

    public function assertApiReady(?int $storeId = null, string $asset = PaymentAsset::BTC): void
    {
        if ($this->getApiBaseUrl($storeId, $asset) === '' || $this->getApiKey($storeId, $asset) === '') {
            throw new LocalizedException(__('The Manatee API configuration is incomplete.'));
        }
    }

    private function getValue(string $field, ?int $storeId, string $asset = PaymentAsset::BTC): string
    {
        return (string) $this->scopeConfig->getValue(
            $this->xmlPrefix($asset) . $field,
            ScopeInterface::SCOPE_STORE,
            $storeId
        );
    }

    private function getFlag(string $field, ?int $storeId, string $asset = PaymentAsset::BTC): bool
    {
        return $this->scopeConfig->isSetFlag(
            $this->xmlPrefix($asset) . $field,
            ScopeInterface::SCOPE_STORE,
            $storeId
        );
    }

    private function getSecret(string $field, ?int $storeId, string $asset = PaymentAsset::BTC): string
    {
        $stored = trim($this->getValue($field, $storeId, $asset));
        if ($stored === '') {
            return '';
        }

        try {
            $decrypted = $this->encryptor->decrypt($stored);
            return is_string($decrypted) && $decrypted !== '' ? trim($decrypted) : $stored;
        } catch (\Throwable) {
            return $stored;
        }
    }

    private function normalizeUrl(string $url, bool $allowLocalHttp): string
    {
        $url = rtrim(trim($url), '/');
        if ($url === '' || filter_var($url, FILTER_VALIDATE_URL) === false) {
            throw new LocalizedException(__('The configured Manatee URL is invalid.'));
        }

        $parts = parse_url($url);
        if (!is_array($parts)
            || isset($parts['user'])
            || isset($parts['pass'])
            || isset($parts['query'])
            || isset($parts['fragment'])
        ) {
            throw new LocalizedException(__('The configured Manatee URL must not contain credentials, a query, or a fragment.'));
        }

        $scheme = strtolower((string) ($parts['scheme'] ?? ''));
        $host = strtolower((string) ($parts['host'] ?? ''));
        if ($scheme === 'https') {
            return $url;
        }

        if ($scheme !== 'http' || !$allowLocalHttp || !$this->isLocalHost($host)) {
            throw new LocalizedException(__('Manatee URLs must use HTTPS outside an explicitly enabled local environment.'));
        }

        return $url;
    }

    private function isLocalHost(string $host): bool
    {
        if (in_array($host, ['localhost', '127.0.0.1', '::1', 'host.docker.internal'], true)) {
            return true;
        }

        if (filter_var($host, FILTER_VALIDATE_IP) === false) {
            return str_ends_with($host, '.localhost') || str_ends_with($host, '.test');
        }

        return filter_var(
            $host,
            FILTER_VALIDATE_IP,
            FILTER_FLAG_NO_PRIV_RANGE | FILTER_FLAG_NO_RES_RANGE
        ) === false;
    }

    private function xmlPrefix(string $asset): string
    {
        return 'payment/' . PaymentAsset::methodCode($asset) . '/';
    }
}
