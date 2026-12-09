<?php

declare(strict_types=1);

namespace Sample\Tests;

use PDO;
use PHPUnit\Framework\TestCase;
use Sample\PaymentRepository;
use Sample\PaymentStatus;
use Sample\PaymentUpdater;
use Sample\ProviderClient;
use Sample\ProviderStatus;
use Sample\Reconciler;
use Sample\SignatureVerifier;
use Sample\WebhookHandler;
use Sample\WebhookResult;

final class WebhookFlowTest extends TestCase
{
    private const NOW = 1_700_000_000;

    private PaymentRepository $payments;
    private SignatureVerifier $verifier;
    private WebhookHandler $handler;

    protected function setUp(): void
    {
        $this->payments = new PaymentRepository(new PDO('sqlite::memory:'));
        $this->payments->migrate();
        $this->payments->create('order-1', 1000, self::NOW - 3600);
        $this->verifier = new SignatureVerifier('secret');
        $this->handler = new WebhookHandler($this->verifier, $this->payments, new PaymentUpdater($this->payments));
    }

    private function send(string $eventId, string $status, int $amount = 1000, ?string $signature = null, int $timestamp = self::NOW): WebhookResult
    {
        $body = json_encode(['event_id' => $eventId, 'order_id' => 'order-1', 'status' => $status, 'amount_minor' => $amount], JSON_THROW_ON_ERROR);

        return $this->handler->handle($body, $signature ?? $this->verifier->sign($body, $timestamp), $timestamp, self::NOW);
    }

    private function currentStatus(): PaymentStatus
    {
        $payment = $this->payments->find('order-1');
        self::assertNotNull($payment);

        return $payment['status'];
    }

    public function testValidWebhookMarksPaymentPaid(): void
    {
        self::assertSame(WebhookResult::Applied, $this->send('evt-1', 'paid'));
        self::assertSame(PaymentStatus::Paid, $this->currentStatus());
    }

    public function testInvalidSignatureIsRejectedAndChangesNothing(): void
    {
        self::assertSame(WebhookResult::InvalidSignature, $this->send('evt-1', 'paid', signature: 'forged'));
        self::assertSame(PaymentStatus::Pending, $this->currentStatus());
    }

    public function testExpiredTimestampIsRejected(): void
    {
        self::assertSame(WebhookResult::InvalidSignature, $this->send('evt-1', 'paid', timestamp: self::NOW - 4000));
    }

    public function testDuplicateDeliveryIsProcessedOnce(): void
    {
        self::assertSame(WebhookResult::Applied, $this->send('evt-1', 'paid'));
        self::assertSame(WebhookResult::Duplicate, $this->send('evt-1', 'paid'));
    }

    public function testLateFailedEventCannotOverwritePaid(): void
    {
        $this->send('evt-1', 'paid');

        self::assertSame(WebhookResult::Ignored, $this->send('evt-2', 'failed'));
        self::assertSame(PaymentStatus::Paid, $this->currentStatus());
    }

    public function testAmountMismatchIsRejected(): void
    {
        self::assertSame(WebhookResult::Rejected, $this->send('evt-1', 'paid', amount: 999));
        self::assertSame(PaymentStatus::Pending, $this->currentStatus());
    }

    public function testReconcilerRecoversPaymentWhenCallbackNeverArrived(): void
    {
        $provider = new class implements ProviderClient {
            public function fetchStatus(string $orderId): ProviderStatus
            {
                return new ProviderStatus(PaymentStatus::Paid, 1000);
            }
        };
        $reconciler = new Reconciler($this->payments, new PaymentUpdater($this->payments), $provider);

        $results = $reconciler->run(self::NOW);

        self::assertSame(['order-1' => WebhookResult::Applied], $results);
        self::assertSame(PaymentStatus::Paid, $this->currentStatus());
    }
}
