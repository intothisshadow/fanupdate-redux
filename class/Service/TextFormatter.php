<?php

declare(strict_types=1);

/*****************************************************************************
 * FanUpdate — TextFormatter
 *
 * Turns stored entry and comment text into display HTML: automatic
 * paragraphs and line breaks, a small Markdown subset (headings, lists),
 * typographic quotes/dashes, and clickable links.
 *
 * Derived from WordPress's wpautop(), make_clickable() and wptexturize()
 * (2003–2008) and the PHP Markdown list/heading code by Michel Fortin
 * (BSD licence), based on Markdown by John Gruber. See version.php's
 * FU_LIBRARIES and docs/THIRD-PARTY-LICENSES.md for credits.
 *
 * This program is free software: you can redistribute it and/or modify
 * it under the terms of the GNU General Public License as published by
 * the Free Software Foundation, either version 3 of the License, or
 * any later version.
 ******************************************************************************/

final class TextFormatter
{
    private const TAB_WIDTH = 4;

    private const BLOCK_TAGS = '(?:table|thead|tfoot|caption|colgroup|tbody|tr|td|th|div|dl|dd|dt|ul|ol|li|pre|select|form|map|area|blockquote|address|math|style|script|input|p|h[1-6]|hr)';

    /** Nesting depth of the list currently being parsed. */
    private int $listLevel = 0;

    /**
     * Full body pipeline: autop, then texturize, then linkify.
     *
     * @param bool $breaks       Turn single newlines into <br />.
     * @param bool $allowHeading Also parse # / underline-style headings (entries only).
     */
    public function format(string $text, bool $breaks = true, bool $allowHeading = false): string
    {
        return $this->makeClickable($this->texturize($this->autop($text, $breaks, $allowHeading)));
    }

    public function autop(string $text, bool $breaks = true, bool $allowHeading = false): string
    {
        $blocks = self::BLOCK_TAGS;

        $text .= "\n";
        $text = self::sub('|<br />\s*<br />|', "\n\n", $text);
        $text = str_replace("\r\n", "\n", $text);

        if ($allowHeading) {
            $text = $this->doHeaders($text);
        }

        $text = $this->doLists($text);

        $text = self::sub('!(<' . $blocks . '[^>]*>)!', "\n$1", $text);
        $text = self::sub('!(</' . $blocks . '>)!', "$1\n\n", $text);
        $text = str_replace(["\r\n", "\r"], "\n", $text);
        $text = self::sub("/\n\n+/", "\n\n", $text);
        $text = self::sub('/\n?(.+?)(?:\n\s*\n|\z)/s', "<p>$1</p>\n", $text);
        $text = self::sub('|<p>\s*?</p>|', '', $text);
        $text = self::sub('!<p>([^<]+)\s*?(</(?:div|address|form)[^>]*>)!', '<p>$1</p>$2', $text);
        $text = self::sub('!<p>\s*(</?' . $blocks . '[^>]*>)\s*</p>!', '$1', $text);
        $text = self::sub('|<p>(<li.+?)</p>|', '$1', $text);
        $text = self::sub('|<p><blockquote([^>]*)>|i', '<blockquote$1><p>', $text);
        $text = str_replace('</blockquote></p>', '</p></blockquote>', $text);
        $text = self::sub('!<p>\s*(</?' . $blocks . '[^>]*>)!', '$1', $text);
        $text = self::sub('!(</?' . $blocks . '[^>]*>)\s*</p>!', '$1', $text);

        if ($breaks) {
            $text = self::subCallback(
                '/<(script|style).*?<\/\\1>/s',
                static fn (array $m): string => str_replace("\n", '<WPPreserveNewline />', $m[0]),
                $text
            );
            $text = self::sub('|(?<!<br />)\s*\n|', "<br />\n", $text);
            $text = str_replace('<WPPreserveNewline />', "\n", $text);
        }

        $text = self::sub('!(</?' . $blocks . '[^>]*>)\s*<br />!', '$1', $text);
        $text = self::sub('!<br />(\s*</?(?:p|li|div|dl|dd|dt|th|pre|td|ul|ol)[^>]*>)!', '$1', $text);

        if (str_contains($text, '<pre')) {
            $text = self::subCallback('!(<pre.*?>)(.*?)</pre>!is', $this->cleanPre(...), $text);
        }

        return self::sub("|\n</p>$|", '</p>', $text);
    }

    public function makeClickable(string $text): string
    {
        $text = ' ' . $text;

        $text = self::sub(
            [
                // Web and FTP only: "javascript://%0A..." would run script.
                '#([\s>])((?:https?|ftps?)://[\w\#$%&~/.\-;:=,?@\[\]+]+)#is',
                '#([\s>])((www|ftp)\.[\w\#$%&~/.\-;:=,?@\[\]+]+)#is',
            ],
            [
                '$1<a href="$2">$2</a>',
                '$1<a href="http://$2">$2</a>',
            ],
            $text
        );

        $text = self::subCallback(
            '!([\s>])([a-z0-9\-_.]+)(@)([a-zA-Z0-9\-.]+\.[a-z]{2,4})!i',
            static function (array $m): string {
                $obfuscated = antispambot($m[2] . '@' . $m[4]);
                return $m[1] . '<a href="mailto:' . $obfuscated . '">' . $obfuscated . '</a>';
            },
            $text
        );

        $text = self::subCallback(
            '!(mailto:)([a-z0-9\-_.]+)(@)([a-z0-9\-.]+\.[a-z]{2,4})!i',
            static fn (array $m): string => 'mailto:' . antispambot($m[2] . '@' . $m[4]),
            $text
        );

        // Clean up accidental links-within-links
        $text = self::sub('#(<a( [^>]+?>|>))(<a [^>]+?>)([^>]+?)</a></a>#i', '$3$4</a>', $text);

        return trim($text);
    }

    public function texturize(string $text): string
    {
        $next    = true;
        $output  = '';
        $pieces  = preg_split('/(<.*>)/Us', $text, -1, PREG_SPLIT_DELIM_CAPTURE);
        $pieces  = $pieces === false ? [$text] : $pieces;

        $cockney = ["'tain't", "'twere", "'twas", "'tis", "'twill", "'til", "'bout", "'nuff", "'round", "'cause"];
        $cockneyReplace = [
            '&#8217;tain&#8217;t',
            '&#8217;twere',
            '&#8217;twas',
            '&#8217;tis',
            '&#8217;twill',
            '&#8217;til',
            '&#8217;bout',
            '&#8217;nuff',
            '&#8217;round',
            '&#8217;cause',
        ];

        $staticFind = array_merge(
            ['---', ' -- ', ' - ', '--', 'xn&#8211;', '...', '``', "'s", "''", ' (tm)'],
            $cockney
        );
        $staticReplace = array_merge(
            ['&#8212;', '&#8212;', '&#8212;', '&#8212;', 'xn--', '&#8230;', '&#8220;', '&#8217;s', '&#8221;', ' &#8482;'],
            $cockneyReplace
        );

        $dynamicFind = [
            '/\'(\d\d(?:&#8217;|\')?s)/',
            '/(\s|\A|")\'/',
            '/(\d+)"/',
            "/(\d+)'/",
            '/(\S)\'([^\'\s])/',
            '/(\s|\A)"(?!\s)/',
            '/"(\s|\S|\Z)/',
            '/\'([\s.]|\Z)/',
            '/(\d+)x(\d+)/',
        ];
        $dynamicReplace = [
            '&#8217;$1',
            '$1&#8216;',
            '$1&#8243;',
            '$1&#8242;',
            '$1&#8217;$2',
            '$1&#8220;$2',
            '&#8221;$1',
            '&#8217;$1',
            '$1&#215;$2',
        ];

        foreach ($pieces as $piece) {
            if (isset($piece[0]) && $piece[0] !== '<' && $next) {
                $piece = str_replace($staticFind, $staticReplace, $piece);
                $piece = self::sub($dynamicFind, $dynamicReplace, $piece);
            } elseif (
                str_contains($piece, '<code') || str_contains($piece, '<pre')
                || str_contains($piece, '<kbd') || str_contains($piece, '<style')
                || str_contains($piece, '<script')
            ) {
                $next = false;
            } else {
                $next = true;
            }

            $output .= self::sub('/&([^#])(?![a-zA-Z1-4]{1,8};)/', '&amp;$1', $piece);
        }

        $output = str_replace('&#8212;>', '-->', $output); // fix HTML comments

        $output = self::subCallback(
            '!(<h[1-6][^>]*>)(.*)?(&)(.*)?(</h[1-6]>)!',
            static fn (array $m): string => stripslashes($m[1] . fancyamp($m[2] . $m[3] . $m[4]) . $m[5]),
            $output
        );

        return self::sub('!([0-9]+)(st|nd|rd|th)!', '$1<sup>$2</sup>', $output);
    }

    /** @param array<int, string> $matches */
    private function cleanPre(array $matches): string
    {
        $text = $matches[1] . $matches[2] . '</pre>';
        $text = str_replace('<br />', '', $text);

        return str_replace(['<p>', '</p>'], ["\n", ''], $text);
    }

    // ── Markdown subset (headings, lists) ───────────────────────────────────

    private function outdent(string $text): string
    {
        return self::sub('/^(\t|[ ]{1,' . self::TAB_WIDTH . '})/m', '', $text);
    }

    private function doHeaders(string $text): string
    {
        // Setext-style
        $text = self::subCallback(
            '{ ^(.+?)[ ]*\n(=+|-+)[ ]*\n+ }mx',
            static function (array $m): string {
                $level = $m[2][0] === '=' ? 3 : 4;
                return "\n<h{$level}>" . $m[1] . "</h{$level}>\n\n";
            },
            $text
        );

        // atx-style
        return self::subCallback(
            '{
                ^(\#{1,6})  # $1 = string of #\'s
                [ ]*
                (.+?)       # $2 = header text
                [ ]*
                \#*         # optional closing #\'s
                \n+
            }xm',
            static function (array $m): string {
                $level = strlen($m[1]);
                return "\n<h{$level}>" . $m[2] . "</h{$level}>\n\n";
            },
            $text
        );
    }

    private function doLists(string $text): string
    {
        $lessThanTab = self::TAB_WIDTH - 1;

        foreach (['[*+-]', '\d+[.]'] as $marker) {
            $wholeList = '
                (                               # $1 = whole list
                  (                             # $2
                    [ ]{0,' . $lessThanTab . '}
                    (' . $marker . ')           # $3 = first list item marker
                    [ ]+
                  )
                  (?s:.+?)
                  (                             # $4
                      \z
                    |
                      \n{2,}
                      (?=\S)
                      (?!
                        [ ]*
                        ' . $marker . ' [ ]+
                      )
                  )
                )
            ';

            $pattern = $this->listLevel > 0
                ? '{ ^ ' . $wholeList . ' }xm'
                : '{ (?:(?<=\n\n)|\A\n?) ' . $wholeList . ' }x';

            $text = self::subCallback($pattern, $this->processListItems(...), $text);
        }

        return $text;
    }

    /** @param array<int, string> $matches */
    private function processListItems(array $matches): string
    {
        $listStr = $matches[1];
        $marker  = $matches[3] ?? '';
        $tag     = preg_match('/^\d+[.]/', $marker) === 1 ? 'ol' : 'ul';

        $this->listLevel++;
        $listStr = self::sub("/\n{2,}\\z/", "\n", $listStr);
        $listStr = self::subCallback(
            '{
                (\n)?                           # leading line = $1
                (^[ ]*)                         # leading whitespace = $2
                (?:[*+\-]|\d+[.]) [ ]+          # list marker
                ((?s:.+?))                      # list item text = $3
                (?:(\n+(?=\n))|\n)              # trailing blank line = $4
                (?= \n* (\z | \2 (?:[*+\-]|\d+[.]) [ ]+))
            }xm',
            $this->processListItem(...),
            $listStr
        );
        $this->listLevel--;

        return "<{$tag}>\n" . $listStr . "</{$tag}>\n";
    }

    /** @param array<int, string> $matches */
    private function processListItem(array $matches): string
    {
        $item             = $matches[3];
        $leadingLine      = $matches[1];
        $trailingBlankLine = $matches[4] ?? '';

        if ($leadingLine !== '' || $trailingBlankLine !== '' || preg_match('/\n{2,}/', $item) === 1) {
            $item = $this->autop($this->outdent($item) . "\n");
        } else {
            $item = $this->doLists($this->outdent($item));
            $item = self::sub('/\n+$/', '', $item);
        }

        return '<li>' . $item . "</li>\n";
    }

    // ── PCRE helpers ────────────────────────────────────────────────────────

    /**
     * preg_replace() that returns the subject unchanged if PCRE fails
     * (backtrack limit, bad UTF-8) instead of null.
     *
     * @param string|array<int, string> $pattern
     * @param string|array<int, string> $replacement
     */
    private static function sub(string|array $pattern, string|array $replacement, string $subject): string
    {
        return preg_replace($pattern, $replacement, $subject) ?? $subject;
    }

    /** @param callable(array<int, string>): string $callback */
    private static function subCallback(string $pattern, callable $callback, string $subject): string
    {
        return preg_replace_callback($pattern, $callback, $subject) ?? $subject;
    }
}
