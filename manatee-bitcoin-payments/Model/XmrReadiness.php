<?php

declare(strict_types=1);

namespace Manatee\BitcoinPayments\Model;

use Magento\Framework\App\CacheInterface;
use Magento\Store\Model\StoreManagerInterface;
use Psr\Log\LoggerInterface;

final class XmrReadiness
{
    private const CACHE_TTL = 60;

    public function __construct(
        private readonly ApiClient $apiClient,
        private readonly Config $config,
        private readonly CacheInterface $cache,
        private readonly StoreManagerInterface $storeManager,
        private readonly LoggerInterface $logger
    ) {
    }

    public function isReady(?int $storeId = null): bool
    {
        $storeId ??= (int) $this->storeManager->getStore()->getId();
        try {
            $cacheKey = 'manatee_xmr_ready_' . hash('sha256', implode('|', [
                $storeId,
                $this->config->getEnvironment($storeId, PaymentAsset::XMR),
                $this->config->getApiBaseUrl($storeId, PaymentAsset::XMR),
                $this->config->getApiKey($storeId, PaymentAsset::XMR),
            ]));
            $cached = $this->cache->load($cacheKey);
            if ($cached === '1' || $cached === '0') {
                return $cached === '1';
            }

            $status = $this->apiClient->getXmrReceiveWalletStatus($storeId);
            $ready = $status['configured'] && $status['ready']
                && $status['network'] === $this->config->getEnvironment($storeId, PaymentAsset::XMR);
            $this->cache->save($ready ? '1' : '0', $cacheKey, [], self::CACHE_TTL);
            return $ready;
        } catch (\Throwable $exception) {
            $this->logger->warning('Could not verify Manatee XMR receive-wallet readiness.', [
                'store_id' => $storeId,
                'exception_class' => $exception::class,
            ]);
            if (isset($cacheKey)) {
                try {
                    $this->cache->save('0', $cacheKey, [], self::CACHE_TTL);
                } catch (\Throwable) {
                    // Fail closed even when the cache is unavailable.
                }
            }
            return false;
        }
    }
}
