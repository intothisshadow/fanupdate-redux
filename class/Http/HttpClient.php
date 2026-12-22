<?php

declare(strict_types=1);

/*****************************************************************************
 * FanUpdate — HttpClient
 *
 * Outbound requests for the update check, downloads, the news feed and the
 * install ping. This class holds the policy: HTTPS only, an optional host
 * allow-list checked on the first request and on every redirect hop, and a
 * redirect limit. A transport (cURL, or streams without the curl extension)
 * does the actual sending.
 *
 * This program is free software: you can redistribute it and/or modify
 * it under the terms of the GNU General Public License as published by
 * the Free Software Foundation, either version 3 of the License, or
 * any later version.
 ******************************************************************************/

require_once __DIR__ . '/HttpDownloadFile.php';
require_once __DIR__ . '/HttpException.php';
require_once __DIR__ . '/HttpRequest.php';
require_once __DIR__ . '/HttpResponse.php';
require_once __DIR__ . '/HttpTransportInterface.php';
require_once __DIR__ . '/HttpClientInterface.php';
require_once __DIR__ . '/CurlHttpTransport.php';
require_once __DIR__ . '/StreamHttpTransport.php';

final class HttpClient implements HttpClientInterface
{
    private const REDIRECT_STATUSES = [301, 302, 303, 307, 308];

    private readonly HttpTransportInterface $transport;

    public function __construct(?HttpTransportInterface $transport = null)
    {
        $this->transport = $transport
            ?? (function_exists('curl_init') ? new CurlHttpTransport() : new StreamHttpTransport());
    }

    public function send(HttpRequest $request): HttpResponse
    {
        return $this->run($request, null);
    }

    public function download(HttpRequest $request, string $destPath): HttpResponse
    {
        return $this->run($request, $destPath);
    }

    private function run(HttpRequest $request, ?string $destPath): HttpResponse
    {
        for ($hop = 0; ; $hop++) {
            $this->assertAllowed($request);

            $response = $this->transport->send($request, $destPath);

            if (
                $request->maxRedirects === 0
                || $request->method !== 'GET'
                || !in_array($response->status, self::REDIRECT_STATUSES, true)
            ) {
                return $response;
            }

            if ($hop >= $request->maxRedirects) {
                throw new HttpException('Too many redirects.');
            }

            $location = $response->header('location');
            if ($location === null || $location === '') {
                throw new HttpException('Redirect response with no Location header.');
            }

            $request = $request->withUrl($this->resolve($request->url, $location));
        }
    }

    private function assertAllowed(HttpRequest $request): void
    {
        $parts = parse_url($request->url);

        if (!is_array($parts) || ($parts['scheme'] ?? '') !== 'https' || empty($parts['host'])) {
            throw new HttpException('Refusing to request a non-HTTPS URL.');
        }

        if ($request->allowedHosts !== null) {
            $allowed = array_map('strtolower', $request->allowedHosts);
            if (!in_array(strtolower($parts['host']), $allowed, true)) {
                throw new HttpException('Refusing to request an unrecognised host: ' . $parts['host']);
            }
        }
    }

    /** Absolute URLs and root-relative paths; anything else is refused rather than guessed at. */
    private function resolve(string $current, string $location): string
    {
        if (str_starts_with($location, '/') && !str_starts_with($location, '//')) {
            $parts = parse_url($current);
            if (is_array($parts) && isset($parts['scheme'], $parts['host'])) {
                return $parts['scheme'] . '://' . $parts['host'] . (isset($parts['port']) ? ':' . $parts['port'] : '') . $location;
            }
        }

        return $location;
    }
}
