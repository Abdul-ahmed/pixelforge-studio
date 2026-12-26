<?php

namespace App\Pixelforge;

final class WebhookSignature
{
    private const TOLERANCE_SECONDS = 300;

    /** Check a "t=<timestamp>,v1=<hmac>" header against the raw request body. */
    public static function isValid(string $header, string $rawBody, string $secret): bool
    {
        // Without a secret anyone could compute a matching signature.
        if ($secret === '' || preg_match('/^t=(\d+),v1=([0-9a-f]{64})$/', $header, $parts) !== 1) {
            return false;
        }

        [, $timestamp, $signature] = $parts;

        return hash_equals(hash_hmac('sha256', "{$timestamp}.{$rawBody}", $secret), $signature)
            && abs(now()->getTimestamp() - (int) $timestamp) <= self::TOLERANCE_SECONDS;
    }
}
