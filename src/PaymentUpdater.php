<?php

declare(strict_types=1);

namespace Sample;

/**
 * Single place where a payment status is changed. Used by both the webhook handler
 * and the reconciler, so the rules (amount check, forward-only transition) never diverge.
 */
final readonly class PaymentUpdater
{
    public function __construct(private PaymentRepository $payments)
    {
    }

    public function apply(string $orderId, PaymentStatus $next, int $amountMinor): WebhookResult
    {
        $payment = $this->payments->find($orderId);
        if ($payment === null || $payment['amount_minor'] !== $amountMinor) {
            return WebhookResult::Rejected;
        }

        if (!$payment['status']->canTransitionTo($next)) {
            return WebhookResult::Ignored;
        }

        // Conditional UPDATE (WHERE status = current) protects against a concurrent writer.
        return $this->payments->updateStatus($orderId, $payment['status'], $next)
            ? WebhookResult::Applied
            : WebhookResult::Ignored;
    }
}
