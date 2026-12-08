<?php

declare(strict_types=1);

namespace Manatee\BitcoinPayments\Block\Adminhtml\System\Config;

use Manatee\BitcoinPayments\Model\ApiClient;
use Manatee\BitcoinPayments\Model\Config;
use Manatee\BitcoinPayments\Model\Config\FieldAsset;
use Manatee\BitcoinPayments\Model\UsageSummary;
use Magento\Backend\Block\Template\Context;
use Magento\Config\Block\System\Config\Form\Field;
use Magento\Framework\App\CacheInterface;
use Magento\Framework\Data\Form\Element\AbstractElement;
use Magento\Store\Model\StoreManagerInterface;

final class UsageOverview extends Field
{
    private const CACHE_TTL = 60;

    protected $_template = 'Manatee_BitcoinPayments::system/config/usage_overview.phtml';

    public function __construct(
        Context $context,
        private readonly ApiClient $apiClient,
        private readonly Config $config,
        private readonly CacheInterface $cache,
        private readonly StoreManagerInterface $storeManager,
        array $data = []
    ) {
        parent::__construct($context, $data);
    }

    protected function _getElementHtml(AbstractElement $element): string
    {
        $this->setData('asset', FieldAsset::fromElementId((string) $element->getId()));
        return $this->_toHtml();
    }

    public function getUsageSummary(): ?array
    {
        try {
            $asset = (string) $this->getData('asset');
            $storeId = $this->resolveStoreId();
            $apiKey = $this->config->getApiKey($storeId, $asset);
            if ($apiKey === '') {
                return null;
            }
            $cacheKey = 'manatee_usage_' . hash('sha256', implode('|', [
                $storeId,
                $asset,
                $this->config->getApiBaseUrl($storeId, $asset),
                $apiKey,
            ]));
            $cached = $this->cache->load($cacheKey);
            if ($cached === 'unavailable') {
                return null;
            }
            $usage = is_string($cached) && $cached !== '' ? json_decode($cached, true) : null;
            if (!is_array($usage)) {
                $usage = $this->apiClient->getUsage($storeId, $asset);
                try {
                    $this->cache->save(json_encode($usage, JSON_THROW_ON_ERROR), $cacheKey, [], self::CACHE_TTL);
                } catch (\Throwable) {
                    // A cache failure must not hide a successful usage lookup.
                }
            }

            return UsageSummary::fromApiResponse($usage, $this->config->getEnvironment($storeId, $asset));
        } catch (\Throwable) {
            if (isset($cacheKey)) {
                try {
                    $this->cache->save('unavailable', $cacheKey, [], self::CACHE_TTL);
                } catch (\Throwable) {
                    // The configuration page remains usable when the cache is unavailable.
                }
            }
            return null;
        }
    }

    private function resolveStoreId(): int
    {
        $storeCode = trim((string) $this->getRequest()->getParam('store', ''));
        if ($storeCode !== '') {
            return (int) $this->storeManager->getStore($storeCode)->getId();
        }
        $websiteCode = trim((string) $this->getRequest()->getParam('website', ''));
        if ($websiteCode !== '') {
            $store = $this->storeManager->getWebsite($websiteCode)->getDefaultStore();
            if ($store !== null) {
                return (int) $store->getId();
            }
        }

        return (int) $this->storeManager->getDefaultStoreView()->getId();
    }
}
