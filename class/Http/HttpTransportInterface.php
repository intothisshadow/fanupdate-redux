<?php

declare(strict_types=1);

/** Sends one request and returns the response. It never follows redirects and applies no host policy; HttpClient does both. */
interface HttpTransportInterface
{
    /**
     * @param string|null $destPath When given, a 2xx body is written to this file instead of being returned.
     * @throws HttpException when no response could be read.
     */
    public function send(HttpRequest $request, ?string $destPath = null): HttpResponse;
}
