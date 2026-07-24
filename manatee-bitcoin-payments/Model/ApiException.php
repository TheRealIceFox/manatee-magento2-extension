<?php

declare(strict_types=1);

namespace Manatee\BitcoinPayments\Model;

use RuntimeException;

final class ApiException extends RuntimeException
{
    public function __construct(
        private readonly int $statusCode,
        private readonly string $errorCode = '',
        private readonly string $limit = '',
        private readonly ?int $current = null,
        private readonly ?int $allowed = null
    ) {
        parent::__construct('Manatee API request failed with HTTP ' . $statusCode . '.');
    }

    public function isActiveWebhookLimit(): bool
    {
        return $this->statusCode === 429
            && $this->errorCode === 'plan_limit_exceeded'
            && $this->limit === 'active_webhooks';
    }

    public function getCurrent(): ?int
    {
        return $this->current;
    }

    public function getAllowed(): ?int
    {
        return $this->allowed;
    }
}
