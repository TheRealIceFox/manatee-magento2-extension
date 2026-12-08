<?php

declare(strict_types=1);

namespace Manatee\BitcoinPayments\Model;

final class WebhookValidator
{
    private const ALLOWED_TYPES = [
        'payment.detected',
        'payment.confirmed',
        'payment.expired',
        'payment.failed',
        'payment.cancelled',
    ];

    private const MAX_AGE_SECONDS = 300;

    public function validate(array $headers, string $rawBody, string $secret, ?int $now = null): array
    {
        if ($secret === '') {
            throw new WebhookException('webhook secret is not configured', 401);
        }

        $timestamp = trim((string) ($headers['x-manatee-timestamp'] ?? ''));
        $signature = trim((string) ($headers['x-manatee-signature'] ?? ''));
        if (!ctype_digit($timestamp) || !$this->isSignatureValid($signature, $timestamp . '.' . $rawBody, $secret)) {
            throw new WebhookException('invalid signature', 401);
        }

        $receivedAt = $now ?? time();
        if (abs($receivedAt - (int) $timestamp) > self::MAX_AGE_SECONDS) {
            throw new WebhookException('expired signature', 401);
        }

        $event = json_decode($rawBody, true);
        if (!is_array($event) || json_last_error() !== JSON_ERROR_NONE) {
            throw new WebhookException('invalid JSON', 400);
        }

        $eventId = trim((string) ($headers['x-manatee-event-id'] ?? ''));
        $type = trim((string) ($headers['x-manatee-event-type'] ?? ($event['type'] ?? '')));
        if ($eventId === '' || $type === '' || strlen($eventId) > 128 || strlen($type) > 64) {
            throw new WebhookException('missing event headers', 400);
        }
        if (isset($event['type']) && (!is_string($event['type']) || $event['type'] !== $type)) {
            throw new WebhookException('event type mismatch', 400);
        }

        if (!in_array($type, self::ALLOWED_TYPES, true)) {
            return ['ignored' => true, 'event_id' => $eventId, 'type' => $type, 'data' => []];
        }

        $data = $event['data'] ?? null;
        if (!is_array($data)
            || empty($data['payment_id'])
            || !is_string($data['payment_id'])
            || strlen($data['payment_id']) > 64
        ) {
            throw new WebhookException('missing payment data', 400);
        }
        $status = substr($type, strlen('payment.'));
        if (isset($data['status']) && $data['status'] !== $status) {
            throw new WebhookException('payment status mismatch', 400);
        }

        return [
            'ignored' => false,
            'event_id' => $eventId,
            'type' => $type,
            'data' => $data,
        ];
    }

    private function isSignatureValid(string $signature, string $payload, string $secret): bool
    {
        if (!str_starts_with($signature, 'sha256=')) {
            return false;
        }

        $provided = strtolower(substr($signature, 7));
        if (strlen($provided) !== 64 || !ctype_xdigit($provided)) {
            return false;
        }

        return hash_equals(hash_hmac('sha256', $payload, $secret), $provided);
    }
}
