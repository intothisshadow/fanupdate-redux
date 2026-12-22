<?php

declare(strict_types=1);

/**
 * Transport for servers without the curl extension; needs allow_url_fopen.
 *
 * Response headers come from the stream's metadata: PHP 8.5 deprecates
 * $http_response_header, and its replacement only exists from PHP 8.4.
 */
final class StreamHttpTransport implements HttpTransportInterface
{
    public function send(HttpRequest $request, ?string $destPath = null): HttpResponse
    {
        $headerLines = [];
        foreach ($request->headers as $name => $value) {
            $headerLines[] = $name . ': ' . $value;
        }

        $http = [
            'method'           => $request->method,
            'header'           => implode("\r\n", $headerLines),
            'timeout'          => $request->timeoutSeconds,
            'ignore_errors'    => true,
            'follow_location'  => 0,
            'protocol_version' => 1.1,
        ];
        if ($request->body !== null) {
            $http['content'] = $request->body;
        }

        $context = stream_context_create([
            'http' => $http,
            'ssl'  => ['verify_peer' => true, 'verify_peer_name' => true],
        ]);

        $reason = '';
        set_error_handler(static function (int $severity, string $message) use (&$reason): bool {
            $reason = $message;

            return true;
        });
        try {
            $stream = fopen($request->url, 'rb', false, $context);
        } finally {
            restore_error_handler();
        }

        if ($stream === false) {
            throw new HttpException(
                'Could not connect (allow_url_fopen may be disabled and the curl extension is not installed)'
                . ($reason !== '' ? ': ' . $reason : '.')
            );
        }

        [$status, $headers] = $this->parseHeaders($stream);

        $body  = '';
        $bytes = 0;

        if ($destPath !== null) {
            if ($status >= 200 && $status < 300) {
                $bytes = $this->saveTo($stream, $destPath);
            }
        } else {
            $read = stream_get_contents($stream);
            $body = $read === false ? '' : $read;
        }

        $timedOut = stream_get_meta_data($stream)['timed_out'];
        fclose($stream);

        if ($timedOut) {
            throw new HttpException('The request timed out.');
        }

        return new HttpResponse($status, $body, $headers, $bytes);
    }

    /** @param resource $stream */
    private function saveTo($stream, string $destPath): int
    {
        $out = HttpDownloadFile::open($destPath);
        if ($out === false) {
            fclose($stream);
            throw new HttpException('Could not open the destination file for writing.');
        }

        $bytes = stream_copy_to_stream($stream, $out);
        fclose($out);

        return $bytes === false ? 0 : $bytes;
    }

    /**
     * @param resource $stream
     * @return array{0: int, 1: array<string, string>} Status and headers of the final response.
     */
    private function parseHeaders($stream): array
    {
        $lines  = stream_get_meta_data($stream)['wrapper_data'] ?? null;
        $status = 0;
        $headers = [];

        foreach (is_array($lines) ? $lines : [] as $line) {
            if (!is_string($line)) {
                continue;
            }
            if (preg_match('#^HTTP/\S+\s+(\d{3})#', $line, $m)) {
                $status  = (int) $m[1];
                $headers = [];
            } elseif (str_contains($line, ':')) {
                [$name, $value] = explode(':', $line, 2);
                $headers[strtolower(trim($name))] = trim($value);
            }
        }

        return [$status, $headers];
    }
}
