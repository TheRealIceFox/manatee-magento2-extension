<?php

declare(strict_types=1);

namespace Manatee\BitcoinPayments\Controller\Payment;

use Manatee\BitcoinPayments\Model\PaymentAsset;
use Manatee\BitcoinPayments\Model\PaymentStorage;
use Manatee\BitcoinPayments\Model\StatusToken;
use Magento\Framework\App\Action\HttpGetActionInterface;
use Magento\Framework\App\RequestInterface;
use Magento\Framework\Controller\Result\Json;
use Magento\Framework\Controller\Result\JsonFactory;
use Magento\Framework\UrlInterface;
use Magento\Sales\Api\OrderRepositoryInterface;
use Magento\Sales\Model\Order;

class Status implements HttpGetActionInterface
{
    public function __construct(
        private readonly RequestInterface $request,
        private readonly JsonFactory $jsonFactory,
        private readonly OrderRepositoryInterface $orderRepository,
        private readonly PaymentStorage $storage,
        private readonly UrlInterface $urlBuilder,
        private readonly StatusToken $statusToken
    ) {
    }

    public function execute(): Json
    {
        $result = $this->jsonFactory->create();
        $orderId = (int) $this->request->getParam('order_id', 0);
        $token = trim((string) $this->request->getParam('token', ''));
        if ($orderId <= 0 || $token === '') {
            return $result->setHttpResponseCode(400)->setData(['message' => 'invalid request']);
        }

        $payment = $this->storage->getByOrderId($orderId);
        if ($payment === null || !$this->statusToken->isValid($token, $orderId, (string) $payment['payment_id'])) {
            return $result->setHttpResponseCode(404)->setData(['message' => 'payment not found']);
        }

        try {
            $order = $this->orderRepository->get($orderId);
        } catch (\Throwable) {
            return $result->setHttpResponseCode(404)->setData(['message' => 'order not found']);
        }
        if (!PaymentAsset::isMethodCode((string) $order->getPayment()?->getMethod())) {
            return $result->setHttpResponseCode(404)->setData(['message' => 'order not found']);
        }

        $status = (string) $payment['status'];
        $orderCancelledAfterPayment = $order->getState() === Order::STATE_CANCELED
            && in_array($status, ['detected', 'confirmed'], true);
        $data = [
            'status' => $status,
            'confirmations' => (int) $payment['confirmations'],
            'terminal' => in_array($status, ['confirmed', 'expired', 'failed', 'cancelled'], true),
            'order_cancelled_after_payment' => $orderCancelledAfterPayment,
        ];
        if ($status === 'confirmed' && !$orderCancelledAfterPayment) {
            $data['redirect_url'] = $this->urlBuilder->getUrl('checkout/onepage/success');
        }

        return $result->setHeader('Cache-Control', 'no-store, private')->setData($data);
    }
}
