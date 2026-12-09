<?php

declare(strict_types=1);

namespace Sample;

enum WebhookResult: string
{
    case Applied = 'applied';
    case Duplicate = 'duplicate';
    case Ignored = 'ignored';
    case InvalidSignature = 'invalid_signature';
    case Rejected = 'rejected';
}
