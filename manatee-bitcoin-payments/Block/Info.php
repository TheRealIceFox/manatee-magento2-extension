<?php

declare(strict_types=1);

namespace Manatee\BitcoinPayments\Block;

use Manatee\BitcoinPayments\Model\Payment\Bitcoin;
use Manatee\BitcoinPayments\Model\PaymentAsset;
use Magento\Framework\DataObject;

final class Info extends \Magento\Payment\Block\Info
{
    protected function _prepareSpecificInformation($transport = null): DataObject
    {
        $transport = parent::_prepareSpecificInformation($transport);
        $info = $this->getInfo();
        if ($info === null) {
            return $transport;
        }

        $asset = PaymentAsset::fromMethodCode((string) $info->getMethod());
        $amount = $asset === PaymentAsset::XMR
            ? (string) $info->getAdditionalInformation(Bitcoin::INFO_AMOUNT_ATOMIC) . ' piconero'
            : (string) $info->getAdditionalInformation(Bitcoin::INFO_AMOUNT_SATS) . ($asset === PaymentAsset::BCH ? ' sats (BCH)' : ' sats');
        $fields = [
            (string) __('Asset') => PaymentAsset::label($asset),
            (string) __('Manatee Payment ID') => (string) $info->getAdditionalInformation(Bitcoin::INFO_PAYMENT_ID),
            (string) __('Payment Status') => (string) $info->getAdditionalInformation(Bitcoin::INFO_STATUS),
            (string) __('Amount') => $amount,
            (string) __('Environment') => (string) $info->getAdditionalInformation(Bitcoin::INFO_ENVIRONMENT),
        ];
        foreach ($fields as $label => $value) {
            if ($value !== '' && $value !== ' sats') {
                $transport->setData($label, $value);
            }
        }

        return $transport;
    }
}
