<?php

declare(strict_types=1);

namespace Manatee\BitcoinPayments\Model\Config\Source;

use Magento\Framework\Data\OptionSourceInterface;

final class Environment implements OptionSourceInterface
{
    public function toOptionArray(): array
    {
        return [
            ['value' => 'test', 'label' => __('Test (Testnet4)')],
            ['value' => 'live', 'label' => __('Live (Mainnet)')],
        ];
    }
}
