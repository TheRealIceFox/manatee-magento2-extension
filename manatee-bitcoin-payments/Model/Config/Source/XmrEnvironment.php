<?php

declare(strict_types=1);

namespace Manatee\BitcoinPayments\Model\Config\Source;

use Magento\Framework\Data\OptionSourceInterface;

final class XmrEnvironment implements OptionSourceInterface
{
    public function toOptionArray(): array
    {
        return [
            ['value' => 'stagenet', 'label' => __('Stagenet')],
            ['value' => 'regtest', 'label' => __('Regtest (local development only)')],
            ['value' => 'mainnet', 'label' => __('Mainnet (explicit production credentials required)')],
        ];
    }
}
