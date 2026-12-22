<?php

declare(strict_types=1);

/** What happened to one table during a schema change. */
final readonly class MigrationResult
{
    public function __construct(
        public string $table,
        public bool $ok,
        public string $message,
    ) {
    }
}
