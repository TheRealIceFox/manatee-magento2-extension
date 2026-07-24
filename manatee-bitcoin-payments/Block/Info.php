<?php

declare(strict_types=1);

namespace Manatee\BitcoinPayments\Block;

use Manatee\BitcoinPayments\Model\Payment\Bitcoin;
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

        $fields = [
            (string) __('Manatee Payment ID') => (string) $info->getAdditionalInformation(Bitcoin::INFO_PAYMENT_ID),
            (string) __('Payment Status') => (string) $info->getAdditionalInformation(Bitcoin::INFO_STATUS),
            (string) __('Amount') => (string) $info->getAdditionalInformation(Bitcoin::INFO_AMOUNT_SATS) . ' sats',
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
