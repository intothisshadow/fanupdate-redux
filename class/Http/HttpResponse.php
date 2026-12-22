<?php

declare(strict_types=1);

final readonly class HttpResponse
{
    /**
     * @param array<string, string> $headers Lower-cased name => value of the final response.
     * @param int $bytesWritten Bytes saved to disk by a download; the body is then empty.
     */
    public function __construct(
        public int $status,
        public string $body = '',
        public array $headers = [],
        public int $bytesWritten = 0,
    ) {
    }

    public function isSuccess(): bool
    {
        return $this->status >= 200 && $this->status < 300;
    }

    public function header(string $name): ?string
    {
        return $this->headers[strtolower($name)] ?? null;
    }
}
