<?php

declare(strict_types=1);

/*****************************************************************************
 * FanUpdate — HttpStream
 *
 * Shared helpers for the stream-wrapper HTTP fallback used when the curl
 * extension is missing.
 *
 * Response headers are read from the stream's metadata: PHP 8.5 deprecates
 * $http_response_header, and its replacement only exists from PHP 8.4.
 *
 * This program is free software: you can redistribute it and/or modify
 * it under the terms of the GNU General Public License as published by
 * the Free Software Foundation, either version 3 of the License, or
 * any later version.
 ******************************************************************************/

final class HttpStream
{
    /**
     * Reads a whole response. Null means no response could be read at all.
     * Set 'ignore_errors' in $context to receive non-2xx responses.
     *
     * @param resource $context
     * @return array{status: int, body: string}|null
     */
    public static function fetch(string $url, $context): ?array
    {
        // The warning is redundant: every caller reports the failure itself.
        $stream = @fopen($url, 'rb', false, $context);
        if ($stream === false) {
            return null;
        }

        $status = self::status(self::headers($stream));
        $body   = stream_get_contents($stream);
        fclose($stream);

        return $body === false ? null : ['status' => $status, 'body' => $body];
    }

    /**
     * Header lines of every response received, redirects included.
     *
     * @param resource $stream
     * @return list<string>
     */
    public static function headers($stream): array
    {
        $lines = stream_get_meta_data($stream)['wrapper_data'] ?? null;

        return is_array($lines) ? array_values(array_filter($lines, 'is_string')) : [];
    }

    /**
     * Status code of the final response, or 0 if there is no status line.
     *
     * @param list<string> $headers
     */
    public static function status(array $headers): int
    {
        $status = 0;
        foreach ($headers as $header) {
            if (preg_match('#^HTTP/\S+\s+(\d{3})#', $header, $m)) {
                $status = (int) $m[1];
            }
        }

        return $status;
    }

    /** @param list<string> $headers */
    public static function location(array $headers): ?string
    {
        $location = null;
        foreach ($headers as $header) {
            if (preg_match('#^Location:\s*(.+)$#i', $header, $m)) {
                $location = trim($m[1]);
            }
        }

        return $location === '' ? null : $location;
    }
}
