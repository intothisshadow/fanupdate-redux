<?php

declare(strict_types=1);

/** Opens a download target without letting PHP print or log its own warning; callers report the failure. */
final class HttpDownloadFile
{
    /** @return resource|false */
    public static function open(string $path)
    {
        set_error_handler(static fn (): bool => true);
        try {
            return fopen($path, 'wb');
        } finally {
            restore_error_handler();
        }
    }
}
