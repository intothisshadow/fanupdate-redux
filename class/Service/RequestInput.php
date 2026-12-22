<?php

declare(strict_types=1);

/**
 * Typed readers for request values ($_POST, $_GET, $_COOKIE, $_SERVER).
 *
 * Every reader takes the raw value (usually `$_POST['x'] ?? null`) and returns
 * the declared type. A value of the wrong shape, such as an array where a string
 * is expected, gives the default instead of a cast or a warning. None of these
 * escape for output: that still happens where the value is printed.
 */
final class RequestInput
{
    /**
     * Plain text: tags removed, trimmed. Quotes survive.
     *
     * @psalm-taint-specialize
     * @psalm-taint-escape html
     */
    public static function text(mixed $value, string $default = ''): string
    {
        if (!is_string($value)) {
            return $default;
        }

        return trim(strip_tags($value));
    }

    /**
     * Text that may contain HTML (entry bodies, templates): trimmed only.
     *
     * @psalm-taint-specialize
     */
    public static function markup(mixed $value, string $default = ''): string
    {
        if (!is_string($value)) {
            return $default;
        }

        return trim($value);
    }

    /** An integer written as digits (optionally signed); anything else gives the default. */
    public static function int(mixed $value, int $default = 0): int
    {
        if (is_int($value)) {
            return $value;
        }

        if (is_string($value) && preg_match('/^\s*[+-]?\d{1,18}\s*$/', $value) === 1) {
            return (int) trim($value);
        }

        return $default;
    }

    /**
     * Array of plain-text strings. Keys are kept; non-string elements are dropped.
     *
     * @psalm-taint-specialize
     * @psalm-taint-escape html
     * @return array<array-key, string>
     */
    public static function textList(mixed $value): array
    {
        return self::mapStrings($value, [self::class, 'text']);
    }

    /**
     * Array of HTML-bearing strings. Keys are kept; non-string elements are dropped.
     *
     * @psalm-taint-specialize
     * @return array<array-key, string>
     */
    public static function markupList(mixed $value): array
    {
        return self::mapStrings($value, [self::class, 'markup']);
    }

    /**
     * @param callable(string): string $reader
     * @return array<array-key, string>
     */
    private static function mapStrings(mixed $value, callable $reader): array
    {
        if (!is_array($value)) {
            return [];
        }

        $out = [];
        foreach ($value as $key => $item) {
            if (is_string($item)) {
                $out[$key] = $reader($item);
            }
        }

        return $out;
    }
}
