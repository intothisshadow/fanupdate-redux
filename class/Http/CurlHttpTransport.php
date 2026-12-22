<?php

declare(strict_types=1);

final class CurlHttpTransport implements HttpTransportInterface
{
    /** @param bool $allowPlainHttp Lets tests talk to a local server; HttpClient still refuses non-HTTPS URLs. */
    public function __construct(private readonly bool $allowPlainHttp = false)
    {
    }

    public function send(HttpRequest $request, ?string $destPath = null): HttpResponse
    {
        $ch = curl_init($request->url);
        if ($ch === false) {
            throw new HttpException('Could not initialise a cURL handle.');
        }

        $headers = [];
        $status  = 0;
        $body    = '';
        $bytes   = 0;
        $out     = null;
        $failure = null;

        $headerLines = [];
        foreach ($request->headers as $name => $value) {
            $headerLines[] = $name . ': ' . $value;
        }

        $options = [
            CURLOPT_FOLLOWLOCATION => false,
            CURLOPT_HTTPHEADER     => $headerLines,
            CURLOPT_TIMEOUT        => $request->timeoutSeconds,
            CURLOPT_CONNECTTIMEOUT => $request->connectTimeoutSeconds,
            CURLOPT_PROTOCOLS      => $this->allowPlainHttp ? CURLPROTO_HTTPS | CURLPROTO_HTTP : CURLPROTO_HTTPS,
            CURLOPT_SSL_VERIFYPEER => true,
            CURLOPT_SSL_VERIFYHOST => 2,
            CURLOPT_HEADERFUNCTION => static function ($ch, string $line) use (&$headers, &$status): int {
                if (preg_match('#^HTTP/\S+\s+(\d{3})#', $line, $m)) {
                    $status  = (int) $m[1];
                    $headers = [];
                } elseif (str_contains($line, ':')) {
                    [$name, $value] = explode(':', $line, 2);
                    $headers[strtolower(trim($name))] = trim($value);
                }

                return strlen($line);
            },
            CURLOPT_WRITEFUNCTION  => static function ($ch, string $chunk) use (&$status, &$body, &$bytes, &$out, &$failure, $destPath): int {
                if ($destPath === null) {
                    $body .= $chunk;

                    return strlen($chunk);
                }

                if ($status < 200 || $status >= 300) {
                    return strlen($chunk); // Nothing worth keeping from an error page.
                }

                if ($out === null) {
                    $out = HttpDownloadFile::open($destPath);
                    if ($out === false) {
                        $failure = 'Could not open the destination file for writing.';

                        return 0;
                    }
                }

                $written = fwrite($out, $chunk);
                if ($written === false || $written < strlen($chunk)) {
                    $failure = 'Could not write the downloaded data to disk.';

                    return 0;
                }
                $bytes += $written;

                return $written;
            },
        ];

        if ($request->method === 'POST') {
            $options[CURLOPT_POST]       = true;
            $options[CURLOPT_POSTFIELDS] = $request->body ?? '';
        }

        curl_setopt_array($ch, $options);

        $ok    = curl_exec($ch);
        $error = curl_error($ch);

        if (is_resource($out)) {
            fclose($out);
        }

        if ($failure !== null) {
            throw new HttpException($failure);
        }

        if ($ok === false) {
            throw new HttpException($error !== '' ? $error : 'The request failed.');
        }

        return new HttpResponse($status, $body, $headers, $bytes);
    }
}
