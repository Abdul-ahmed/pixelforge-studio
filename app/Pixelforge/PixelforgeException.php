<?php

namespace App\Pixelforge;

use RuntimeException;
use Throwable;

final class PixelforgeException extends RuntimeException
{
    public const THROTTLED_LOCALLY = 'throttled_locally';

    public function __construct(
        public readonly string $errorCode,
        string $message,
        public readonly ?int $status = null,
        public readonly int $retryAfter = 0,
        ?Throwable $previous = null,
    ) {
        parent::__construct($message, 0, $previous);
    }

    /** We held the request back ourselves; Pixelforge never saw it. */
    public function wasThrottledLocally(): bool
    {
        return $this->errorCode === self::THROTTLED_LOCALLY;
    }

    /** Trying the same request again may work. */
    public function isRetryable(): bool
    {
        // The daily quota only resets at midnight UTC, so waiting a few seconds won't help.
        if ($this->errorCode === 'daily_limit_exceeded') {
            return false;
        }

        return $this->status === null || $this->status === 429 || $this->status >= 500;
    }

    /** No clear answer (a timeout, a gateway error): the generation may exist anyway. */
    public function outcomeIsUnknown(): bool
    {
        return ! $this->wasThrottledLocally()
            && ($this->status === null || ($this->status >= 500 && $this->errorCode !== 'overloaded'));
    }
}
