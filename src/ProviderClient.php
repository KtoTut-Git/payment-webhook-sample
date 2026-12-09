<?php

declare(strict_types=1);

namespace Sample;

interface ProviderClient
{
    /** Asks the payment provider API for the current status and amount of an order. */
    public function fetchStatus(string $orderId): ProviderStatus;
}
