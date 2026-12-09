<?php

declare(strict_types=1);

namespace Sample;

/** Fallback for callbacks that never arrived: polls the provider for stale pending payments. */
final readonly class Reconciler
{
    public function __construct(
        private PaymentRepository $payments,
        private PaymentUpdater $updater,
        private ProviderClient $provider,
    ) {
    }

    /** @return array<string, WebhookResult> */
    public function run(int $now, int $olderThanSeconds = 600): array
    {
        $results = [];
        foreach ($this->payments->pendingOlderThan($now - $olderThanSeconds) as $orderId) {
            $remote = $this->provider->fetchStatus($orderId);
            $results[$orderId] = $this->updater->apply($orderId, $remote->status, $remote->amountMinor);
        }

        return $results;
    }
}
