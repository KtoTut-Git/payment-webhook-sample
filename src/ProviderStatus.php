<?php

declare(strict_types=1);

namespace Sample;

final readonly class ProviderStatus
{
    public function __construct(public PaymentStatus $status, public int $amountMinor)
    {
    }
}
