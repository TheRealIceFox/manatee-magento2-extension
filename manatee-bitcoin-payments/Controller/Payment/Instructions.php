<?php

declare(strict_types=1);

namespace Manatee\BitcoinPayments\Controller\Payment;

use Manatee\BitcoinPayments\Model\PaymentAsset;
use Magento\Checkout\Model\Session as CheckoutSession;
use Magento\Framework\App\Action\HttpGetActionInterface;
use Magento\Framework\Controller\Result\Redirect;
use Magento\Framework\Controller\Result\RedirectFactory;
use Magento\Framework\View\Result\Page;
use Magento\Framework\View\Result\PageFactory;
use Magento\Sales\Model\OrderFactory;

class Instructions implements HttpGetActionInterface
{
    public function __construct(
        private readonly CheckoutSession $checkoutSession,
        private readonly OrderFactory $orderFactory,
        private readonly PageFactory $pageFactory,
        private readonly RedirectFactory $redirectFactory
    ) {
    }

    public function execute(): Page|Redirect
    {
        $incrementId = trim((string) $this->checkoutSession->getLastRealOrderId());
        $order = $incrementId !== '' ? $this->orderFactory->create()->loadByIncrementId($incrementId) : null;
        if ($order === null || !(int) $order->getId() || !PaymentAsset::isMethodCode((string) $order->getPayment()?->getMethod())) {
            return $this->redirectFactory->create()->setPath('checkout/cart');
        }

        $page = $this->pageFactory->create();
        $asset = PaymentAsset::fromMethodCode((string) $order->getPayment()?->getMethod());
        $page->getConfig()->getTitle()->set(__('Complete your %1 payment', PaymentAsset::label($asset)));
        return $page;
    }
}
