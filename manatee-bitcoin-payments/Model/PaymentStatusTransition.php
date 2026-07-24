<?php

declare(strict_types=1);

namespace Manatee\BitcoinPayments\Model;

final class PaymentStatusTransition
{
    private const ALLOWED_CURRENT_STATUSES = [
        'detected' => ['pending', 'detected'],
        'confirmed' => ['pending', 'detected', 'confirmed'],
        'expired' => ['pending', 'expired'],
        'failed' => ['pending', 'detected', 'failed'],
        'cancelled' => ['pending', 'cancelled'],
    ];

    public function canTransition(string $currentStatus, string $nextStatus): bool
    {
        return in_array($currentStatus, $this->allowedCurrentStatuses($nextStatus), true);
    }

    public function allowedCurrentStatuses(string $nextStatus): array
    {
        return self::ALLOWED_CURRENT_STATUSES[$nextStatus] ?? [];
    }
}
