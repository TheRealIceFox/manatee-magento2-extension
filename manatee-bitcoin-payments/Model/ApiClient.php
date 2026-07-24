<?php

declare(strict_types=1);

namespace Manatee\BitcoinPayments\Model;

use Magento\Framework\HTTP\Client\Curl;
use Magento\Framework\HTTP\Client\CurlFactory;
use Magento\Framework\Serialize\Serializer\Json;
use Psr\Log\LoggerInterface;
use RuntimeException;

final class ApiClient
{
    public function __construct(
        private readonly Config $config,
        private readonly CurlFactory $curlFactory,
        private readonly Json $json,
        private readonly LoggerInterface $logger
    ) {
    }

    public function createPayment(array $payload, string $idempotencyKey, int $storeId): array
    {
        $data = $this->request(
            'POST',
            '/v1/btc/payments',
            $storeId,
            $payload,
            ['Idempotency-Key' => $idempotencyKey]
        );

        if (empty($data['id'])
            || !is_string($data['id'])
            || strlen($data['id']) > 64
            || empty($data['address'])
            || !is_string($data['address'])
            || strlen($data['address']) > 128
            || !isset($data['amount_sats'])
            || !is_numeric($data['amount_sats'])
            || (int) $data['amount_sats'] <= 0
        ) {
            throw new RuntimeException('Manatee API response did not include required payment fields.');
        }

        return $data;
    }

    public function getPayment(string $paymentId, int $storeId): array
    {
        return $this->request('GET', '/v1/btc/payments/' . rawurlencode($paymentId), $storeId);
    }

    public function cancelPayment(string $paymentId, int $storeId): array
    {
        return $this->request('POST', '/v1/btc/payments/' . rawurlencode($paymentId) . '/cancel', $storeId, []);
    }

    public function testConnection(int $storeId): void
    {
        $this->request('GET', '/v1/usage', $storeId);
    }

    private function request(
        string $method,
        string $path,
        int $storeId,
        ?array $payload = null,
        array $extraHeaders = []
    ): array {
        $this->config->assertApiReady($storeId);
        $baseUrl = $this->config->getApiBaseUrl($storeId);
        $apiKey = $this->config->getApiKey($storeId);
        $client = $this->curlFactory->create();
        $client->setTimeout(20);
        $client->addHeader('Authorization', 'Bearer ' . $apiKey);
        $client->addHeader('Accept', 'application/json');
        foreach ($extraHeaders as $name => $value) {
            $client->addHeader((string) $name, (string) $value);
        }

        try {
            if ($method === 'POST') {
                $client->addHeader('Content-Type', 'application/json');
                $client->post($baseUrl . $path, $this->json->serialize($payload ?? []));
            } else {
                $client->get($baseUrl . $path);
            }
        } catch (\Throwable $exception) {
            $this->logger->error('Manatee API transport error.', [
                'endpoint_path' => $path,
                'exception_class' => $exception::class,
            ]);
            throw new RuntimeException('Manatee API request failed.', 0, $exception);
        }

        $status = $client->getStatus();
        $body = $client->getBody();
        $decoded = $this->decode($body);

        if ($status < 200 || $status >= 300) {
            $this->logger->error('Manatee API returned an unsuccessful response.', [
                'endpoint_path' => $path,
                'status_code' => $status,
                'error_code' => $this->stringValue($decoded, 'error'),
                'limit' => $this->stringValue($decoded, 'limit'),
            ]);
            throw new ApiException(
                $status,
                $this->stringValue($decoded, 'error'),
                $this->stringValue($decoded, 'limit'),
                $this->integerValue($decoded, 'current'),
                $this->integerValue($decoded, 'allowed')
            );
        }

        if ($decoded === null) {
            throw new RuntimeException('Manatee API returned invalid JSON.');
        }

        if ($this->config->isDebugEnabled($storeId)) {
            $this->logger->debug('Manatee API request succeeded.', [
                'endpoint_path' => $path,
                'status_code' => $status,
                'store_id' => $storeId,
            ]);
        }

        return $decoded;
    }

    private function decode(string $body): ?array
    {
        try {
            $decoded = $this->json->unserialize($body);
            return is_array($decoded) ? $decoded : null;
        } catch (\InvalidArgumentException) {
            return null;
        }
    }

    private function stringValue(?array $data, string $key): string
    {
        return is_array($data) && isset($data[$key]) && is_string($data[$key]) ? $data[$key] : '';
    }

    private function integerValue(?array $data, string $key): ?int
    {
        return is_array($data) && isset($data[$key]) && is_numeric($data[$key]) ? (int) $data[$key] : null;
    }
}
