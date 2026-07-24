<?php

declare(strict_types=1);

namespace Manatee\BitcoinPayments\Model;

use Magento\Framework\App\DeploymentConfig;

final class StatusToken
{
    public function __construct(private readonly DeploymentConfig $deploymentConfig)
    {
    }

    public function generate(int $orderId, string $paymentId): string
    {
        return hash_hmac('sha256', $orderId . '.' . $paymentId, $this->getKey());
    }

    public function isValid(string $token, int $orderId, string $paymentId): bool
    {
        return strlen($token) === 64
            && ctype_xdigit($token)
            && hash_equals($this->generate($orderId, $paymentId), strtolower($token));
    }

    private function getKey(): string
    {
        $key = (string) $this->deploymentConfig->get('crypt/key');
        if ($key === '') {
            throw new \RuntimeException('Magento deployment encryption key is unavailable.');
        }

        return $key;
    }
}
