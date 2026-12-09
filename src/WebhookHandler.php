<?php

declare(strict_types=1);

namespace Sample;

use Throwable;

final readonly class WebhookHandler
{
    public function __construct(
        private SignatureVerifier $verifier,
        private PaymentRepository $payments,
        private PaymentUpdater $updater,
    ) {
    }

    public function handle(string $body, string $signature, int $timestamp, int $now): WebhookResult
    {
        if (!$this->verifier->isValid($body, $signature, $timestamp, $now)) {
            return WebhookResult::InvalidSignature;
        }

        $data = json_decode($body, true);
        if (
            !is_array($data)
            || !is_string($data['event_id'] ?? null)
            || !is_string($data['order_id'] ?? null)
            || !is_string($data['status'] ?? null)
            || !is_int($data['amount_minor'] ?? null)
        ) {
            return WebhookResult::Rejected;
        }

        $status = PaymentStatus::tryFrom($data['status']);
        if ($status === null) {
            return WebhookResult::Rejected;
        }

        $this->payments->begin();
        try {
            // Idempotency: the event id is unique, a repeated delivery stops here.
            if (!$this->payments->registerEvent($data['event_id'], $now)) {
                $this->payments->commit();

                return WebhookResult::Duplicate;
            }

            $result = $this->updater->apply($data['order_id'], $status, $data['amount_minor']);
            $this->payments->commit();

            return $result;
        } catch (Throwable $e) {
            $this->payments->rollBack();
            throw $e;
        }
    }
}
