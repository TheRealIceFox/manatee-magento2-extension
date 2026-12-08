<?php

declare(strict_types=1);

namespace Manatee\BitcoinPayments\Tests\Unit;

use Manatee\BitcoinPayments\Model\WebhookException;
use Manatee\BitcoinPayments\Model\WebhookValidator;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\TestCase;

final class WebhookValidatorTest extends TestCase
{
    private const SECRET = 'local-webhook-secret';
    private const NOW = 1_800_000_000;

    public function testAcceptsValidTimestampedEvent(): void
    {
        $body = json_encode([
            'type' => 'payment.confirmed',
            'data' => ['payment_id' => 'pay_123', 'confirmations' => 2],
        ], JSON_THROW_ON_ERROR);

        $event = (new WebhookValidator())->validate($this->headers($body), $body, self::SECRET, self::NOW);

        self::assertFalse($event['ignored']);
        self::assertSame('event_123', $event['event_id']);
        self::assertSame('payment.confirmed', $event['type']);
        self::assertSame('pay_123', $event['data']['payment_id']);
    }

    public function testPreservesSignedXmrWebhookFields(): void
    {
        $body = json_encode([
            'type' => 'payment.confirmed',
            'data' => [
                'payment_id' => 'pay_xmr_1',
                'asset' => 'xmr',
                'network' => 'stagenet',
                'amount_atomic' => '9007199254740993',
                'received_atomic' => '9007199254740993',
                'atomic_unit' => 'piconero',
                'confirmations' => 12,
                'required_confirmations' => 10,
                'txid' => 'xmr_tx_1',
            ],
        ], JSON_THROW_ON_ERROR);

        $event = (new WebhookValidator())->validate($this->headers($body), $body, self::SECRET, self::NOW);

        self::assertSame('xmr', $event['data']['asset']);
        self::assertSame('9007199254740993', $event['data']['amount_atomic']);
        self::assertSame('piconero', $event['data']['atomic_unit']);
    }

    public function testIgnoresUnknownButAuthenticEvent(): void
    {
        $body = json_encode(['type' => 'payment.future', 'data' => []], JSON_THROW_ON_ERROR);
        $headers = $this->headers($body);
        $headers['x-manatee-event-type'] = 'payment.future';

        $event = (new WebhookValidator())->validate($headers, $body, self::SECRET, self::NOW);

        self::assertTrue($event['ignored']);
    }

    public function testRejectsSignedHeaderAndBodyTypeMismatch(): void
    {
        $body = '{"type":"payment.failed","data":{"payment_id":"pay_123"}}';
        $this->expectException(WebhookException::class);
        $this->expectExceptionMessage('event type mismatch');

        (new WebhookValidator())->validate($this->headers($body), $body, self::SECRET, self::NOW);
    }

    public function testRejectsStatusThatDisagreesWithEventType(): void
    {
        $body = '{"type":"payment.confirmed","data":{"payment_id":"pay_123","status":"pending"}}';
        $this->expectException(WebhookException::class);
        $this->expectExceptionMessage('payment status mismatch');

        (new WebhookValidator())->validate($this->headers($body), $body, self::SECRET, self::NOW);
    }

    #[DataProvider('invalidWebhookProvider')]
    public function testRejectsInvalidWebhook(array $headers, string $body, string $secret, int $now, int $expectedStatus): void
    {
        try {
            (new WebhookValidator())->validate($headers, $body, $secret, $now);
            self::fail('Expected webhook validation to fail.');
        } catch (WebhookException $exception) {
            self::assertSame($expectedStatus, $exception->getHttpStatus());
        }
    }

    public static function invalidWebhookProvider(): array
    {
        $body = '{"type":"payment.confirmed","data":{"payment_id":"pay_123"}}';
        $validSignature = 'sha256=' . hash_hmac('sha256', self::NOW . '.' . $body, self::SECRET);

        return [
            'empty secret' => [[], $body, '', self::NOW, 401],
            'invalid signature' => [[
                'x-manatee-timestamp' => (string) self::NOW,
                'x-manatee-signature' => 'sha256=' . str_repeat('0', 64),
            ], $body, self::SECRET, self::NOW, 401],
            'stale timestamp' => [[
                'x-manatee-event-id' => 'event_123',
                'x-manatee-event-type' => 'payment.confirmed',
                'x-manatee-timestamp' => (string) self::NOW,
                'x-manatee-signature' => $validSignature,
            ], $body, self::SECRET, self::NOW + 301, 401],
            'invalid json' => [[
                'x-manatee-event-id' => 'event_123',
                'x-manatee-event-type' => 'payment.confirmed',
                'x-manatee-timestamp' => (string) self::NOW,
                'x-manatee-signature' => 'sha256=' . hash_hmac('sha256', self::NOW . '.{', self::SECRET),
            ], '{', self::SECRET, self::NOW, 400],
        ];
    }

    private function headers(string $body): array
    {
        return [
            'x-manatee-event-id' => 'event_123',
            'x-manatee-event-type' => 'payment.confirmed',
            'x-manatee-timestamp' => (string) self::NOW,
            'x-manatee-signature' => 'sha256=' . hash_hmac('sha256', self::NOW . '.' . $body, self::SECRET),
        ];
    }
}
