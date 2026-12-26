<?php

namespace App\Enums;

enum GenerationStatus: string
{
    case Queued = 'queued';
    case Processing = 'processing';
    case Succeeded = 'succeeded';
    case Failed = 'failed';

    /** A final status never changes again, whatever arrives later. */
    public function isFinal(): bool
    {
        return $this === self::Succeeded || $this === self::Failed;
    }

    /** @return list<self> */
    public static function active(): array
    {
        return [self::Queued, self::Processing];
    }
}
