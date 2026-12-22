<?php

declare(strict_types=1);

/** Outcome of the most recent update check. The backing values are what is stored in the update state. */
enum UpdateCheckStatus: string
{
    case Never = 'never';
    case Ok    = 'ok';
    case Error = 'error';

    /** State saved by any earlier version: a missing or unrecognised value means no check has run. */
    public static function fromStored(mixed $value): self
    {
        return is_string($value) ? (self::tryFrom($value) ?? self::Never) : self::Never;
    }
}
