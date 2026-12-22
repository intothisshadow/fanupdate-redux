<?php

declare(strict_types=1);

/** The one way FanUpdate makes outbound requests. HTTPS only, certificates always verified. */
interface HttpClientInterface
{
    /**
     * Returns the response, whatever its status. Follows up to the request's
     * redirect limit, checking every hop against its host list.
     *
     * @throws HttpException on a refused URL or host, a connection failure, or too many redirects.
     */
    public function send(HttpRequest $request): HttpResponse;

    /**
     * Like send(), but a 2xx body is streamed to $destPath so memory stays flat.
     * The file is left untouched for any other status.
     *
     * @throws HttpException as send() does, or when the file cannot be written.
     */
    public function download(HttpRequest $request, string $destPath): HttpResponse;
}
