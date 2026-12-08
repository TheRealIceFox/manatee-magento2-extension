<?php

declare(strict_types=1);

namespace Manatee\BitcoinPayments\Controller\Adminhtml\Config;

use Manatee\BitcoinPayments\Model\ApiClient;
use Manatee\BitcoinPayments\Model\PaymentAsset;
use Magento\Backend\App\Action;
use Magento\Framework\Controller\Result\Json;
use Magento\Framework\Controller\Result\JsonFactory;
use Magento\Store\Model\StoreManagerInterface;
use Psr\Log\LoggerInterface;

class TestConnection extends Action
{
    public const ADMIN_RESOURCE = 'Manatee_BitcoinPayments::config';

    public function __construct(
        Action\Context $context,
        private readonly JsonFactory $jsonFactory,
        private readonly ApiClient $apiClient,
        private readonly StoreManagerInterface $storeManager,
        private readonly LoggerInterface $logger
    ) {
        parent::__construct($context);
    }

    public function execute(): Json
    {
        $result = $this->jsonFactory->create();
        try {
            $storeId = $this->resolveStoreId();
            $asset = PaymentAsset::normalize((string) $this->getRequest()->getParam('asset', ''));
            $this->apiClient->testConnection($storeId, $asset);
            return $result->setData(['success' => true, 'message' => (string) __('The Manatee API connection succeeded.')]);
        } catch (\Throwable $exception) {
            $this->logger->error('Manatee API connection test failed.', [
                'exception_class' => $exception::class,
            ]);
            return $result->setHttpResponseCode(400)->setData([
                'success' => false,
                'message' => (string) __('The Manatee API connection failed. Check the saved URL and API key.'),
            ]);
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
