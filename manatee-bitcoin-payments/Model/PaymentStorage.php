<?php

declare(strict_types=1);

namespace Manatee\BitcoinPayments\Model;

use DateTimeImmutable;
use Magento\Framework\App\ResourceConnection;
use RuntimeException;

final class PaymentStorage
{
    private const PAYMENT_TABLE = 'manatee_payment';
    private const EVENT_TABLE = 'manatee_webhook_event';

    public function __construct(
        private readonly ResourceConnection $resource,
        private readonly PaymentStatusTransition $statusTransition
    ) {
    }

    public function saveIntent(int $orderId, int $storeId, array $intent, string $environment): void
    {
        $paymentId = (string) $intent['id'];
        $existing = $this->getByOrderId($orderId);
        if ($existing !== null) {
            $this->assertSamePayment($existing, $paymentId);
            return;
        }

        $connection = $this->resource->getConnection();
        try {
            $connection->insert($this->resource->getTableName(self::PAYMENT_TABLE), [
                'payment_id' => $paymentId,
                'order_id' => $orderId,
                'store_id' => $storeId,
                'status' => (string) ($intent['status'] ?? 'pending'),
                'asset' => PaymentAsset::normalize((string) ($intent['asset'] ?? PaymentAsset::BTC)),
                'network' => isset($intent['network']) ? (string) $intent['network'] : null,
                'address' => (string) $intent['address'],
                'amount_sats' => isset($intent['amount_sats']) ? (int) $intent['amount_sats'] : null,
                'amount_atomic' => isset($intent['amount_atomic']) ? (string) $intent['amount_atomic'] : null,
                'atomic_unit' => isset($intent['atomic_unit']) ? (string) $intent['atomic_unit'] : null,
                'fiat_amount' => isset($intent['fiat_amount']) ? (string) $intent['fiat_amount'] : null,
                'fiat_currency' => isset($intent['fiat_currency']) ? (string) $intent['fiat_currency'] : null,
                'environment' => $environment,
                'expires_at' => $this->databaseDate($intent['expires_at'] ?? null),
            ]);
        } catch (\Throwable $exception) {
            $existing = $this->getByOrderId($orderId);
            if ($existing === null) {
                throw $exception;
            }
            $this->assertSamePayment($existing, $paymentId);
        }
    }

    public function getByOrderId(int $orderId): ?array
    {
        return $this->fetchOne('order_id', $orderId);
    }

    public function getByPaymentId(string $paymentId): ?array
    {
        return $this->fetchOne('payment_id', $paymentId);
    }

    public function updateStatus(
        string $paymentId,
        string $status,
        ?string $txid,
        ?int $confirmations
    ): void {
        $data = ['status' => $status];
        if ($txid !== null && $txid !== '') {
            $data['txid'] = $txid;
        }
        if ($confirmations !== null) {
            $data['confirmations'] = max(0, $confirmations);
        }

        $allowedCurrentStatuses = $this->statusTransition->allowedCurrentStatuses($status);
        if ($allowedCurrentStatuses === []) {
            return;
        }

        $connection = $this->resource->getConnection();
        $connection->update(
            $this->resource->getTableName(self::PAYMENT_TABLE),
            $data,
            [
                'payment_id = ?' => $paymentId,
                'status IN (?)' => $allowedCurrentStatuses,
            ]
        );
    }

    public function claimEvent(string $eventId, string $paymentId): bool
    {
        $connection = $this->resource->getConnection();
        $table = $this->resource->getTableName(self::EVENT_TABLE);

        try {
            $connection->insert($table, [
                'event_id' => $eventId,
                'payment_id' => $paymentId,
                'status' => 'processing',
            ]);
            return true;
        } catch (\Throwable $exception) {
            $existing = $connection->fetchRow(
                $connection->select()->from($table, ['event_id', 'status', 'updated_at'])->where('event_id = ?', $eventId)
            );
            if (!is_array($existing) || $existing === []) {
                throw $exception;
            }

            if ($existing['status'] !== 'processing') {
                return false;
            }

            $leaseExpiredBefore = gmdate('Y-m-d H:i:s', time() - 600);
            $updated = $connection->update(
                $table,
                ['updated_at' => gmdate('Y-m-d H:i:s')],
                [
                    'event_id = ?' => $eventId,
                    'status = ?' => 'processing',
                    'updated_at < ?' => $leaseExpiredBefore,
                ]
            );

            return $updated === 1;
        }
    }

    public function markEventProcessed(string $eventId): void
    {
        $connection = $this->resource->getConnection();
        $connection->update(
            $this->resource->getTableName(self::EVENT_TABLE),
            ['status' => 'processed', 'processed_at' => gmdate('Y-m-d H:i:s')],
            ['event_id = ?' => $eventId]
        );
    }

    public function releaseEvent(string $eventId): void
    {
        $connection = $this->resource->getConnection();
        $connection->delete(
            $this->resource->getTableName(self::EVENT_TABLE),
            ['event_id = ?' => $eventId, 'status = ?' => 'processing']
        );
    }

    private function fetchOne(string $field, int|string $value): ?array
    {
        $connection = $this->resource->getConnection();
        $row = $connection->fetchRow(
            $connection->select()
                ->from($this->resource->getTableName(self::PAYMENT_TABLE))
                ->where($field . ' = ?', $value)
                ->limit(1)
        );

        return is_array($row) && $row !== [] ? $row : null;
    }

    private function assertSamePayment(array $existing, string $paymentId): void
    {
        if (!hash_equals((string) $existing['payment_id'], $paymentId)) {
            throw new RuntimeException('A different Manatee payment is already bound to this order.');
        }
    }

    private function databaseDate(mixed $value): ?string
    {
        if (!is_string($value) || trim($value) === '') {
            return null;
        }

        try {
            return (new DateTimeImmutable($value))->setTimezone(new \DateTimeZone('UTC'))->format('Y-m-d H:i:s');
        } catch (\Throwable) {
            return null;
        }
    }
}
