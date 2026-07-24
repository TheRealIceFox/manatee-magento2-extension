<?php

declare(strict_types=1);

namespace Manatee\BitcoinPayments\Model;

use Magento\Checkout\Model\ConfigProviderInterface;
use Magento\Framework\UrlInterface;
use Magento\Store\Model\StoreManagerInterface;

final class CheckoutConfigProvider implements ConfigProviderInterface
{
    public function __construct(
        private readonly Config $config,
        private readonly StoreManagerInterface $storeManager,
        private readonly UrlInterface $urlBuilder
    ) {
    }

    public function getConfig(): array
    {
        $storeId = (int) $this->storeManager->getStore()->getId();

        return [
            'payment' => [
                Config::METHOD_CODE => [
                    'title' => $this->config->getTitle($storeId),
                    'description' => $this->config->getDescription($storeId),
                    'environment' => $this->config->getEnvironment($storeId),
                    'instructionsUrl' => $this->urlBuilder->getUrl('manatee/payment/instructions'),
                ],
            ],
        ];
    }
}
