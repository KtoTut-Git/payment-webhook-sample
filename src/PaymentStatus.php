<?php

declare(strict_types=1);

namespace Sample;

enum PaymentStatus: string
{
    case Pending = 'pending';
    case Paid = 'paid';
    case Failed = 'failed';

    /** Statuses only move forward: a late "failed" must never overwrite "paid". */
    public function canTransitionTo(self $next): bool
    {
        return $this === self::Pending && $next !== self::Pending;
    }
}
