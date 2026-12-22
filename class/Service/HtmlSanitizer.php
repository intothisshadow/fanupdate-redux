<?php

declare(strict_types=1);

/******************************************************************************
 * FanUpdate Redux
 *
 * This program is free software: you can redistribute it and/or modify
 * it under the terms of the GNU General Public License as published by
 * the Free Software Foundation, either version 3 of the License, or
 * any later version.
 ******************************************************************************/

/**
 * Allowlist sanitiser for visitor-written HTML (stored comments).
 *
 * Allowed tags keep no attributes except a link's href, which must be a web,
 * FTP or mailto address (or a relative one). Every other "<" is escaped, so
 * disallowed markup shows as text rather than disappearing or running.
 */
final class HtmlSanitizer
{
    private const ALLOWED_TAGS = [
        'a', 'b', 'strong', 'i', 'em', 'u', 'blockquote', 'code', 'pre', 'br', 'p', 'ul', 'ol', 'li',
    ];

    private const ALLOWED_SCHEMES = ['http', 'https', 'ftp', 'ftps', 'mailto'];

    /**
     * @psalm-taint-escape html
     */
    public function sanitize(string $html): string
    {
        $pieces = preg_split(
            '~(</?[a-z][a-z0-9]*(?:\s[^<>]*)?/?>)~i',
            $html,
            -1,
            PREG_SPLIT_DELIM_CAPTURE
        );

        if ($pieces === false) {
            return htmlspecialchars($html, ENT_QUOTES | ENT_SUBSTITUTE, 'UTF-8');
        }

        $out = '';

        foreach ($pieces as $i => $piece) {
            // Odd indexes are the captured tags; even ones are text between them.
            $out .= $i % 2 === 1
                ? $this->cleanTag($piece)
                : str_replace('<', '&lt;', $piece);
        }

        return $out;
    }

    private function cleanTag(string $tag): string
    {
        if (preg_match('~^<(/?)([a-z][a-z0-9]*)(.*?)/?>$~is', $tag, $m) !== 1) {
            return htmlspecialchars($tag, ENT_QUOTES | ENT_SUBSTITUTE, 'UTF-8');
        }

        [, $closing, $name, $attributes] = $m;
        $name = strtolower($name);

        if (!in_array($name, self::ALLOWED_TAGS, true)) {
            return htmlspecialchars($tag, ENT_QUOTES | ENT_SUBSTITUTE, 'UTF-8');
        }

        if ($closing === '/') {
            return '</' . $name . '>';
        }

        if ($name === 'br') {
            return '<br />';
        }

        if ($name === 'a') {
            return '<a href="' . htmlspecialchars($this->safeHref($attributes), ENT_QUOTES | ENT_SUBSTITUTE, 'UTF-8') . '">';
        }

        return '<' . $name . '>';
    }

    /**
     * @psalm-taint-escape url_scheme
     */
    private function safeHref(string $attributes): string
    {
        if (preg_match('~\shref\s*=\s*(?:"([^"]*)"|\'([^\']*)\'|([^\s"\'>]+))~i', ' ' . $attributes, $m) !== 1) {
            return '#';
        }

        $href = html_entity_decode($m[3] ?? $m[2] ?? $m[1], ENT_QUOTES | ENT_HTML5, 'UTF-8');

        // Browsers ignore control characters and spaces inside a scheme ("java\tscript:").
        $probe = (string) preg_replace('~[\x00-\x20\x7f]+~', '', $href);

        if (preg_match('~^([a-z][a-z0-9+.\-]*):~i', $probe, $scheme) === 1) {
            return in_array(strtolower($scheme[1]), self::ALLOWED_SCHEMES, true) ? $probe : '#';
        }

        return $probe;
    }
}
