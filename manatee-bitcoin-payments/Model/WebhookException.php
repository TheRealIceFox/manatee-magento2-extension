<?php

declare(strict_types=1);

namespace Manatee\BitcoinPayments\Model;

use RuntimeException;

final class WebhookException extends RuntimeException
{
    public function __construct(string $reason, private readonly int $httpStatus)
    {
        parent::__construct($reason);
    }

    public function getHttpStatus(): int
    {
        return $this->httpStatus;
    }
}
