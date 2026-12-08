<?php

declare(strict_types=1);

namespace Manatee\BitcoinPayments\Controller\Webhook;

use Manatee\BitcoinPayments\Model\Config;
use Manatee\BitcoinPayments\Model\PaymentStateService;
use Manatee\BitcoinPayments\Model\PaymentStatusTransition;
use Manatee\BitcoinPayments\Model\PaymentStorage;
use Manatee\BitcoinPayments\Model\PaymentAsset;
use Manatee\BitcoinPayments\Model\WebhookException;
use Manatee\BitcoinPayments\Model\WebhookScope;
use Manatee\BitcoinPayments\Model\WebhookValidator;
use Magento\Framework\App\Action\HttpPostActionInterface;
use Magento\Framework\App\CsrfAwareActionInterface;
use Magento\Framework\App\RequestInterface;
use Magento\Framework\App\Request\InvalidRequestException;
use Magento\Framework\Controller\Result\Json;
use Magento\Framework\Controller\Result\JsonFactory;
use Magento\Framework\Lock\LockManagerInterface;
use Magento\Sales\Api\OrderRepositoryInterface;
use Magento\Sales\Model\Order;
use Psr\Log\LoggerInterface;

class Index implements HttpPostActionInterface, CsrfAwareActionInterface
{
    public function __construct(
        private readonly RequestInterface $request,
        private readonly JsonFactory $jsonFactory,
        private readonly Config $config,
        private readonly WebhookValidator $validator,
        private readonly PaymentStorage $storage,
        private readonly OrderRepositoryInterface $orderRepository,
        private readonly PaymentStateService $stateService,
        private readonly PaymentStatusTransition $statusTransition,
        private readonly LockManagerInterface $lockManager,
        private readonly LoggerInterface $logger
    ) {
    }

    public function execute(): Json
    {
        $result = $this->jsonFactory->create();
        $storeId = (int) $this->request->getParam('store', 0);
        if ($storeId <= 0) {
            return $result->setHttpResponseCode(400)->setData(['message' => 'missing store']);
        }

        try {
            $rawBody = (string) $this->request->getContent();
            $untrustedAsset = $this->untrustedAsset($rawBody);
            $event = $this->validator->validate(
                $this->headers(),
                $rawBody,
                $this->config->getWebhookSecret($storeId, $untrustedAsset ?? PaymentAsset::BTC)
            );
        } catch (WebhookException $exception) {
            return $result->setHttpResponseCode($exception->getHttpStatus())->setData(['message' => $exception->getMessage()]);
        } catch (\Throwable $exception) {
            $this->logger->error('Manatee webhook configuration failure.', ['exception_class' => $exception::class]);
            return $result->setHttpResponseCode(500)->setData(['message' => 'webhook configuration failure']);
        }

        if ($event['ignored']) {
            return $result->setData(['message' => 'ignored']);
        }

        $paymentId = (string) $event['data']['payment_id'];
        $lockName = 'manatee_payment_' . substr(hash('sha256', $paymentId), 0, 32);
        try {
            if (!$this->lockManager->lock($lockName, 0)) {
                return $result->setHttpResponseCode(503)->setData(['message' => 'payment update is busy']);
            }
        } catch (\Throwable $exception) {
            $this->logger->error('Manatee webhook payment lock failed.', ['exception_class' => $exception::class]);
            return $result->setHttpResponseCode(503)->setData(['message' => 'payment update is busy']);
        }

        try {
            return $this->processEvent($result, $event, $storeId);
        } finally {
            try {
                $this->lockManager->unlock($lockName);
            } catch (\Throwable $exception) {
                $this->logger->error('Manatee webhook payment unlock failed.', ['exception_class' => $exception::class]);
            }
        }
    }

    private function processEvent(Json $result, array $event, int $storeId): Json
    {
        $eventId = (string) $event['event_id'];
        $paymentId = (string) $event['data']['payment_id'];
        try {
            if (!$this->storage->claimEvent($eventId, $paymentId)) {
                return $result->setData(['message' => 'duplicate']);
            }
        } catch (\Throwable $exception) {
            $this->logger->error('Manatee webhook event claim failed.', [
                'event_id' => $eventId,
                'exception_class' => $exception::class,
            ]);
            return $result->setHttpResponseCode(500)->setData(['message' => 'event claim failed']);
        }

        try {
            $mapping = $this->storage->getByPaymentId($paymentId);
            if ($mapping === null) {
                $this->storage->releaseEvent($eventId);
                return $result->setHttpResponseCode(404)->setData(['message' => 'payment not found']);
            }
            if ((int) $mapping['store_id'] !== $storeId) {
                $this->storage->releaseEvent($eventId);
                return $result->setHttpResponseCode(409)->setData(['message' => 'store mismatch']);
            }

            $order = $this->orderRepository->get((int) $mapping['order_id']);
            if (!$order instanceof Order || $order->getPayment() === null || !PaymentAsset::isMethodCode((string) $order->getPayment()->getMethod())) {
                $this->storage->releaseEvent($eventId);
                return $result->setHttpResponseCode(409)->setData(['message' => 'order payment mismatch']);
            }

            try {
                $storedAsset = WebhookScope::assetForOrder($mapping, (string) $order->getPayment()?->getMethod(), $event['data']);
            } catch (\RuntimeException) {
                $this->storage->releaseEvent($eventId);
                return $result->setHttpResponseCode(409)->setData(['message' => 'asset or network mismatch']);
            }

            $nextStatus = str_replace('payment.', '', (string) $event['type']);
            if (!$this->statusTransition->canTransition((string) $mapping['status'], $nextStatus)) {
                $this->storage->markEventProcessed($eventId);
                if ($this->config->isDebugEnabled($storeId, $storedAsset)) {
                    $this->logger->debug('Stale Manatee webhook ignored.', [
                        'event_id' => $eventId,
                        'payment_id' => $paymentId,
                        'current_status' => (string) $mapping['status'],
                        'event_status' => $nextStatus,
                        'store_id' => $storeId,
                    ]);
                }

                return $result->setData(['message' => 'stale event ignored']);
            }

            $this->stateService->apply($order, (string) $event['type'], $event['data']);
            $this->storage->updateStatus(
                $paymentId,
                $nextStatus,
                isset($event['data']['txid']) ? (string) $event['data']['txid'] : null,
                isset($event['data']['confirmations']) ? (int) $event['data']['confirmations'] : null
            );
            $this->storage->markEventProcessed($eventId);
            if ($this->config->isDebugEnabled($storeId, $storedAsset)) {
                $this->logger->debug('Manatee webhook processed.', [
                    'event_id' => $eventId,
                    'payment_id' => $paymentId,
                    'event_type' => (string) $event['type'],
                    'store_id' => $storeId,
                ]);
            }

            return $result->setData(['message' => 'processed']);
        } catch (\Throwable $exception) {
            $this->storage->releaseEvent($eventId);
            $this->logger->error('Manatee webhook processing failed.', [
                'event_id' => $eventId,
                'payment_id' => $paymentId,
                'exception_class' => $exception::class,
            ]);
            return $result->setHttpResponseCode(500)->setData(['message' => 'processing failed']);
        }
    }

    public function createCsrfValidationException(RequestInterface $request): ?InvalidRequestException
    {
        return null;
    }

    public function validateForCsrf(RequestInterface $request): ?bool
    {
        return true;
    }

    private function headers(): array
    {
        return [
            'x-manatee-event-id' => (string) $this->request->getHeader('X-Manatee-Event-Id'),
            'x-manatee-event-type' => (string) $this->request->getHeader('X-Manatee-Event-Type'),
            'x-manatee-timestamp' => (string) $this->request->getHeader('X-Manatee-Timestamp'),
            'x-manatee-signature' => (string) $this->request->getHeader('X-Manatee-Signature'),
        ];
    }

    private function untrustedAsset(string $rawBody): ?string
    {
        try {
            $payload = json_decode($rawBody, true, 512, JSON_THROW_ON_ERROR);
        } catch (\JsonException) {
            return null;
        }

        return is_array($payload) && is_array($payload['data'] ?? null) && is_string($payload['data']['asset'] ?? null)
            ? $this->validAsset($payload['data']['asset'])
            : null;
    }

    private function validAsset(string $asset): ?string
    {
        try {
            return PaymentAsset::normalize($asset);
        } catch (\InvalidArgumentException) {
            return null;
        }
    }
}
