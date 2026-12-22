<?php

declare(strict_types=1);

/** One outbound request. Only GET and POST are supported. */
final readonly class HttpRequest
{
    /**
     * @param array<string, string> $headers Header name => value.
     * @param string|null $body Sent as given; set the Content-Type header to match.
     * @param int $maxRedirects 0 returns a redirect response as it is; GET requests only otherwise.
     * @param list<string>|null $allowedHosts Hosts the URL and every redirect hop may use; null allows any host.
     */
    public function __construct(
        public string $url,
        public string $method = 'GET',
        public array $headers = [],
        public ?string $body = null,
        public int $timeoutSeconds = 10,
        public int $connectTimeoutSeconds = 10,
        public int $maxRedirects = 0,
        public ?array $allowedHosts = null,
    ) {
        if ($method !== 'GET' && $method !== 'POST') {
            throw new \InvalidArgumentException('Unsupported HTTP method: ' . $method);
        }
    }

    public function withUrl(string $url): self
    {
        return new self(
            $url,
            $this->method,
            $this->headers,
            $this->body,
            $this->timeoutSeconds,
            $this->connectTimeoutSeconds,
            $this->maxRedirects,
            $this->allowedHosts,
        );
    }
}
