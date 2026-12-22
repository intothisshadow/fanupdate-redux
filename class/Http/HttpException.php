<?php

declare(strict_types=1);

/** A request could not be completed: no connection, a refused URL or host, or too many redirects. A non-2xx response is not an exception. */
class HttpException extends \RuntimeException
{
}
