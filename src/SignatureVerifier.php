<?php

declare(strict_types=1);

namespace Sample;

final readonly class SignatureVerifier
{
    public function __construct(
        private string $secret,
        private int $toleranceSeconds = 300,
    ) {
    }

    public function sign(string $body, int $timestamp): string
    {
        return hash_hmac('sha256', $timestamp . '.' . $body, $this->secret);
    }

    public function isValid(string $body, string $signature, int $timestamp, int $now): bool
    {
        if (abs($now - $timestamp) > $this->toleranceSeconds) {
            return false;
        }

        return hash_equals($this->sign($body, $timestamp), $signature);
    }
}
