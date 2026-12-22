<?php

declare(strict_types=1);

/*****************************************************************************
 * FanUpdate
 * Copyright (c) Jenny Ferenc
 * Copyright (c) 2020 by Ekaterina (contributor) http://scripts.robotess.net
 *
 * Shared utility functions: input sanitization/validation, text parsing and
 * formatting (WordPress-derived helpers), and a modified subset of PHP
 * Markdown.
 *
 * This program is free software: you can redistribute it and/or modify
 * it under the terms of the GNU General Public License as published by
 * the Free Software Foundation, either version 3 of the License, or
 * any later version.
 ******************************************************************************/
require_once(__DIR__ . '/version.php');
require_once(__DIR__ . '/class/LoginRateLimiter.php');
require_once(__DIR__ . '/class/CommentRateLimiter.php');
require_once(__DIR__ . '/class/SqlConnection.php');
require_once(__DIR__ . '/class/PaginatedResult.php');
require_once(__DIR__ . '/class/PaginationRenderer.php');
require_once(__DIR__ . '/class/Service/CollectiveScriptNormalizer.php');
require_once(__DIR__ . '/class/Service/CollectiveColumns.php');
require_once(__DIR__ . '/class/Service/TextFormatter.php');
require_once(__DIR__ . '/class/Service/HtmlSanitizer.php');
require_once(__DIR__ . '/class/FanUpdate.php');
require_once(__DIR__ . '/class/FanUpdate_Post.php');
require_once(__DIR__ . '/class/FanUpdate_Comment.php');
require_once(__DIR__ . '/class/Repository/CategoryRepositoryInterface.php');
require_once(__DIR__ . '/class/Repository/CategoryRepository.php');
require_once(__DIR__ . '/class/Repository/UpgradeRepositoryInterface.php');
require_once(__DIR__ . '/class/Repository/UpgradeRepository.php');
require_once(__DIR__ . '/class/Service/SchemaMigrator.php');
require_once(__DIR__ . '/class/Service/UpgradeRunner.php');
require_once(__DIR__ . '/class/Service/LogService.php');
require_once(__DIR__ . '/class/Service/ErrorLogService.php');

// _____________________________________________ BOOLEAN (Y/N) OPTIONS

/** Option keys rendered as on/off toggles; shared by admin/options.php and install.php. */
const FU_YN_OPTION_KEYS = [
    'comments_on',
    'email_new_comments',
    'comment_moderation',
    'captcha_on',
    'gravatar_on',
    'points_scoring',
    'ajax_comments',
    'log_anonymize_ips',
];

/** Whether $optkey renders as a toggle; also honours the legacy "y or n" description convention. */
function fu_is_yn_option(string $optkey, string $desc): bool
{
    return in_array($optkey, FU_YN_OPTION_KEYS, true) || stripos($desc, 'y or n') !== false;
}

/** Display label for an option key, e.g. 'comments_on' -> 'Comments on'. */
function fu_option_label(string $key): string
{
    return ucfirst(str_replace('_', ' ', $key));
}

// _____________________________________________ TIMEZONE OPTION
// Stores an IANA identifier (not a fixed offset) so daylight saving is handled.

/** The option key rendered as a timezone dropdown. */
const FU_TIMEZONE_OPTION_KEY = 'timezone';

/** Fallback used whenever no timezone is configured, or the stored value is invalid. */
const FU_DEFAULT_TIMEZONE = 'UTC';

/**
 * IANA identifiers grouped by region for <optgroup> rendering; those with
 * no '/' (e.g. UTC) go under 'Other'.
 *
 * @return array<string, array<int, string>>
 */
function fu_timezone_identifiers_grouped(): array
{
    $groups = [];

    foreach (DateTimeZone::listIdentifiers() as $tz) {
        $region = str_contains($tz, '/') ? substr($tz, 0, (int) strpos($tz, '/')) : 'Other';
        $groups[$region][] = $tz;
    }

    ksort($groups);

    return $groups;
}

/** Display label such as "Europe/Helsinki (UTC+02:00)", using the current DST offset. Never stored. */
function fu_timezone_label(string $tz): string
{
    try {
        $offsetSeconds = (new DateTimeZone($tz))->getOffset(new DateTime('now', new DateTimeZone('UTC')));
    } catch (Exception) {
        return $tz;
    }

    $sign   = $offsetSeconds < 0 ? '-' : '+';
    $abs    = abs($offsetSeconds);
    $hours  = intdiv($abs, 3600);
    $mins   = intdiv($abs % 3600, 60);
    $offset = sprintf('%s%02d:%02d', $sign, $hours, $mins);

    return $tz . ' (UTC' . $offset . ')';
}

/** Whether $tz is a real IANA timezone identifier PHP's DateTimeZone accepts. */
function fu_is_valid_timezone(string $tz): bool
{
    return in_array($tz, DateTimeZone::listIdentifiers(), true);
}

/** $tz when it is a valid IANA identifier, otherwise FU_DEFAULT_TIMEZONE. */
function fu_resolve_timezone(mixed $tz): string
{
    return is_string($tz) && fu_is_valid_timezone($tz) ? $tz : FU_DEFAULT_TIMEZONE;
}

/** Formats a stored UTC datetime string in $tz; returns '' when it cannot be parsed. */
function fu_format_utc_in_timezone(string $utcDatetime, string $tz, string $format = 'Y-m-d H:i:s'): string
{
    try {
        $dt = new DateTime($utcDatetime, new DateTimeZone('UTC'));
    } catch (Exception) {
        return '';
    }

    return $dt->setTimezone(new DateTimeZone(fu_resolve_timezone($tz)))->format($format);
}

/**
 * Representative IANA zone per legacy whole-hour 'timezone_offset', for the
 * one-time migration only. A fixed offset is ambiguous, so this is a guess.
 *
 * @var array<int, string>
 */
const FU_LEGACY_OFFSET_TIMEZONE_MAP = [
    -12 => 'Etc/GMT+12',
    -11 => 'Pacific/Midway',
    -10 => 'Pacific/Honolulu',
    -9  => 'America/Anchorage',
    -8  => 'America/Los_Angeles',
    -7  => 'America/Denver',
    -6  => 'America/Chicago',
    -5  => 'America/New_York',
    -4  => 'America/Halifax',
    -3  => 'America/Sao_Paulo',
    -2  => 'Atlantic/South_Georgia',
    -1  => 'Atlantic/Azores',
    0   => 'UTC',
    1   => 'Europe/Berlin',
    2   => 'Europe/Helsinki',
    3   => 'Europe/Moscow',
    4   => 'Asia/Dubai',
    5   => 'Asia/Karachi',
    6   => 'Asia/Dhaka',
    7   => 'Asia/Bangkok',
    8   => 'Asia/Shanghai',
    9   => 'Asia/Tokyo',
    10  => 'Australia/Sydney',
    11  => 'Pacific/Noumea',
    12  => 'Pacific/Auckland',
    13  => 'Pacific/Tongatapu',
    14  => 'Pacific/Kiritimati',
];

/** Maps a legacy hour offset (possibly fractional, rounded) to an IANA zone, else FU_DEFAULT_TIMEZONE. */
function fu_migrate_legacy_timezone_offset(float $offsetHours): string
{
    $rounded = (int) round($offsetHours);

    return FU_LEGACY_OFFSET_TIMEZONE_MAP[$rounded] ?? FU_DEFAULT_TIMEZONE;
}

// _____________________________________________ DATE FORMAT OPTION
// Rendered as a preset <select> plus a "Custom" free-text fallback, since any
// string is a valid date() format.

/** The option key that renders as a date-format preset dropdown instead of a plain text field. */
const FU_DATE_FORMAT_OPTION_KEY = 'date_format';

/** Sentinel <select> value that unlocks the free-text "Custom" input. */
const FU_DATE_FORMAT_CUSTOM_VALUE = '__custom__';

/**
 * Common date() formats for the dropdown; anything else works via "Custom".
 *
 * @return array<int, string>
 */
function fu_date_format_presets(): array
{
    return [
        'M j, Y',
        'F j, Y',
        'l, F j, Y',
        'Y-m-d',
        'm/d/Y',
        'd/m/Y',
        'd.m.Y',
        'j F Y',
        'M j, Y g:i A',
        'Y-m-d H:i',
    ];
}

/** Preview of $format applied to now, e.g. 'M j, Y' -> 'Aug 13, 2026'. */
function fu_date_format_example(string $format): string
{
    return (new DateTime())->format($format);
}

/** Dropdown option label combining the raw format string with a live example. */
function fu_date_format_option_label(string $format): string
{
    return $format . ' (' . fu_date_format_example($format) . ')';
}

/** Whether $format is one of the curated presets fu_date_format_presets() returns. */
function fu_is_known_date_format_preset(string $format): bool
{
    return in_array($format, fu_date_format_presets(), true);
}

// _____________________________________________ ERROR REPORTING

/** Directory for the file-based error log; FU_ERROR_LOG_DIR overrides it (e.g. in tests). */
function fu_error_log_directory(): string
{
    return defined('FU_ERROR_LOG_DIR') ? (string) FU_ERROR_LOG_DIR : __DIR__ . '/data/logs';
}

/** Appends a PHP error to the error log; never throws and never recurses into the handler. */
function fu_log_php_error(string $level, string $message, string $file, int $line): void
{
    static $logging = false;

    if ($logging) {
        return;
    }

    $logging = true;
    try {
        (new ErrorLogService(fu_error_log_directory(), __DIR__))->record($level, $message, $file, $line);
    } catch (\Throwable) {
        // Logging must never break the request being logged.
    } finally {
        $logging = false;
    }
}

function fu_php_error_level(int $errno): string
{
    return match ($errno) {
        E_USER_ERROR, E_RECOVERABLE_ERROR => 'error',
        E_WARNING, E_USER_WARNING => 'warning',
        E_DEPRECATED, E_USER_DEPRECATED => 'deprecated',
        default => 'notice',
    };
}

/** Whether an error was raised by SqlConnection (query and connection failures). */
function fu_is_database_error(string $errfile): bool
{
    return str_ends_with(str_replace('\\', '/', $errfile), '/class/SqlConnection.php');
}

/** True where the person reading the page needs the real error text, such as the installer. */
function fu_show_error_details(): bool
{
    return defined('FU_SHOW_ERROR_DETAILS') && FU_SHOW_ERROR_DETAILS === true;
}

function myErrorHandler(int $errno, string $errstr, string $errfile, int $errline): bool
{
    // PHP 8+ makes @ narrow error_reporting() to fatal-class errors rather
    // than zeroing it, so a `=== 0` test no longer detects suppression.
    if (!(error_reporting() & $errno)) {
        return false;
    }

    // "Table doesn't exist" warnings are expected during install/version detection.
    $expectedMissingTable = str_contains($errstr, "doesn't exist") || str_contains($errstr, 'does not exist');
    if (!$expectedMissingTable) {
        fu_log_php_error(fu_php_error_level($errno), $errstr, $errfile, $errline);
    }

    // Database messages quote the server's text and the SQL; the log keeps them, visitors don't see them.
    $genericDatabaseMessage = fu_is_database_error($errfile) && !fu_show_error_details();
    if ($genericDatabaseMessage) {
        $errstr = $errno === E_USER_ERROR
            ? 'The database is unavailable. Please try again later.'
            : 'A database error occurred. Please try again later.';
    }

    // Messages can quote request or database text.
    $errstr = htmlspecialchars($errstr, ENT_NOQUOTES, 'UTF-8');

    switch ($errno) {
        case E_USER_ERROR:
            echo '<p class="error"><strong>ERROR:</strong> ' . $errstr . "</p>\n";
            exit(1);

        case E_WARNING:
        case E_USER_WARNING:
            // Must not render above the page header on a fresh install.
            if ($expectedMissingTable) {
                return true;
            }
            // One generic notice per request, however many queries fail.
            static $genericShown = false;
            if ($genericDatabaseMessage) {
                if ($genericShown) {
                    return true;
                }
                $genericShown = true;
            }
            echo '<p class="error"><strong>WARNING:</strong> ' . $errstr . '</p>' . "\n";
            break;

        case E_NOTICE:
        case E_USER_NOTICE:
            // Suppressed by default
            break;
    }

    return true; // suppress PHP internal handler
}

set_error_handler('myErrorHandler');

/**
 * Logs an uncaught exception, then re-throws it so PHP's own handling
 * (display_errors / host error log) is unchanged.
 */
function fu_uncaught_exception_handler(\Throwable $e): void
{
    fu_log_php_error('exception', get_class($e) . ': ' . $e->getMessage(), $e->getFile(), $e->getLine());

    // restore_exception_handler() here re-enters this handler endlessly on PHP 8.3+.
    set_exception_handler(null);
    throw $e;
}

set_exception_handler('fu_uncaught_exception_handler');


// _____________________________________________ VALIDATION

/**
 * Not an output escaper: quotes survive. Only the values of an array are
 * cleaned, never its keys.
 *
 * @psalm-taint-specialize
 * @psalm-taint-escape ($allowtags is true ? null : 'html')
 */
function clean_input(mixed $str, bool $allowtags = false): mixed
{
    if (is_array($str)) {
        array_walk($str, 'clean_walk', $allowtags);
        return $str;
    }

    $str = stripslashes((string) $str);

    if (!$allowtags) {
        $str = strip_tags($str);
    }

    return trim($str);
}

function clean_walk(mixed &$item, mixed $key, bool $allowtags): void
{
    $item = clean_input($item, $allowtags);
}

/**
 * A search term that is safe for MATCH ... AGAINST (? IN BOOLEAN MODE): words,
 * numbers, underscores and apostrophes only, so operator characters (+ - ( ) " ...)
 * from visitors cannot cause an SQL syntax error. Non-string input (?q[]=x) gives ''.
 *
 * @psalm-taint-specialize
 * @psalm-taint-escape html
 */
function fu_fulltext_search_term(mixed $raw): string
{
    if (!is_string($raw)) {
        return '';
    }

    $term = (string) preg_replace('/[^\p{L}\p{N}_\' ]+/u', ' ', (string) clean_input($raw));

    return trim((string) preg_replace('/\s+/u', ' ', $term));
}

function is_email(string $email): bool
{
    return (bool) preg_match('!^([_a-z0-9-]+)(\.[_a-z0-9-]+)*@([a-z0-9-]+)(\.[a-z0-9-]+)*(\.[a-z]{2,4})$!i', $email);
}

function is_url(string $url): bool
{
    return (bool) preg_match('!^[\w]+?://[\w\#$%&~/.\-;:=,?@\[\]+]+$!', $url);
}


// _____________________________________________ SECURITY

/**
 * A visitor-supplied "return to" URL if it stays on this site, otherwise ''.
 * Accepts relative paths, plus http(s) URLs on the host and port of one of
 * $siteUrls. Spaces and non-ASCII bytes come back percent-encoded. The result
 * is not HTML-escaped.
 *
 * @param list<string> $siteUrls
 * @psalm-taint-specialize
 * @psalm-taint-escape redirect
 * @psalm-taint-escape header
 * @psalm-taint-escape url_scheme
 * @psalm-taint-escape url_component
 * @psalm-taint-escape url_path
 */
function fu_safe_return_url(string $url, array $siteUrls): string
{
    $url = trim($url, ' ');

    // Browsers drop tabs and newlines inside URLs and read "\" as "/".
    if (preg_match('/[\x00-\x1F\x7F\\\\]/', $url) || str_starts_with($url, '//')) {
        return '';
    }

    if (preg_match('/^[a-z][a-z0-9+.\-]*:/i', $url)) {
        $origin = fu_url_origin($url);
        if ($origin === null || !in_array($origin, array_map('fu_url_origin', $siteUrls), true)) {
            return '';
        }
    }

    return (string) preg_replace_callback(
        '/[^\x21-\x7E]/',
        static fn (array $match): string => rawurlencode($match[0]),
        $url
    );
}

/**
 * A request path (PHP_SELF, REQUEST_URI) that cannot point off the site: a
 * leading "//host" is collapsed to "/". The result is not HTML-escaped.
 *
 * Not marked as a redirect escape: an absolute URL passes through, so this is
 * only safe for server-supplied request paths.
 *
 * @psalm-taint-specialize
 * @psalm-taint-escape header
 */
function fu_local_path(string $path): string
{
    // Browsers drop tabs and newlines inside URLs and read "\" as "/".
    $path = (string) preg_replace('/[\x00-\x1F\x7F]+/', '', $path);

    return (string) preg_replace('!^ *[/\\\\][ /\\\\]*!', '/', $path);
}

/** The 1-based page requested via ?p=; anything non-numeric or below 1 counts as page 1. */
function fu_request_page(): int
{
    $page = $_GET['p'] ?? 1;

    return is_scalar($page) ? max(1, (int) $page) : 1;
}

/** Whether the request asked for the whole listing on one page (?nopage). */
function fu_request_show_all(): bool
{
    return isset($_GET['nopage']);
}

/** "1 comment", "3 comments": a count with its regular plural noun. */
function fu_count_label(int $count, string $noun): string
{
    return $count . ' ' . $noun . ($count === 1 ? '' : 's');
}

/** Page links for $result, built from the current request. */
function fu_pagination_links(
    PaginatedResult $result,
    bool $doNums = true,
    string $nextName = 'Next',
    string $prevName = 'Previous'
): string {
    return (new PaginationRenderer())->render(
        $result,
        (string) ($_SERVER['REQUEST_URI'] ?? ''),
        $_GET,
        $doNums,
        $nextName,
        $prevName
    );
}

/** "host" or "host:port" of an http(s) URL; null if it has another form or carries credentials. */
function fu_url_origin(string $url): ?string
{
    if (!preg_match('!^(https?)://([^/?#@:\[\]]+|\[[0-9a-f:.]+\])(?::(\d*))?(?=[/?#]|$)!i', $url, $match)) {
        return null;
    }

    $port        = $match[3] ?? '';
    $defaultPort = strtolower($match[1]) === 'https' ? '443' : '80';

    return strtolower($match[2]) . ($port === '' || $port === $defaultPort ? '' : ':' . $port);
}

/**
 * Whether install.php is still under $installPath. Its self-deletion can
 * fail silently, and a leftover copy is a security risk, so the admin
 * notices use this to keep warning until it is gone.
 */
function fu_install_script_exists(string $installPath): bool
{
    $installPath = rtrim($installPath, '/');

    if ($installPath === '') {
        return false;
    }

    return is_file($installPath . '/install.php');
}

/** A CategoryRepository for the configured tables; standalone categories only get their own table in hybrid mode. */
function fu_category_repository(FanUpdate $fu): CategoryRepository
{
    $standaloneTable = $fu->hasCollectiveScript() ? (string) $fu->getOpt('standalone_category_table') : '';

    return new CategoryRepository(
        $fu->db,
        (string) $fu->getOpt('collective_table'),
        (string) $fu->getOpt('catjoin_table'),
        (string) $fu->getOpt('catoptions_table'),
        (string) $fu->getOpt('col_id'),
        (string) $fu->getOpt('col_subj'),
        $standaloneTable !== '' ? $standaloneTable : null,
        $fu->showCollectiveCategories()
    );
}

/**
 * Names the category archive rows and orders them by name, unnamed ones
 * (shown as "Whole Collective") first.
 *
 * @param array<int, array<string, mixed>> $rows  Rows with a cat_id.
 * @param array<int, string>               $names Name keyed by category ID.
 * @return list<array<string, mixed>>
 */
function fu_sort_archive_categories(array $rows, array $names): array
{
    $sortKey = static fn (array $row): string => mb_strtolower($names[(int) $row['cat_id']] ?? '');

    usort($rows, static fn (array $a, array $b): int => strcmp($sortKey($a), $sortKey($b)));

    return array_map(static function (array $row) use ($names): array {
        $name            = $names[(int) $row['cat_id']] ?? '';
        $row['cat_name'] = $name !== '' ? $name : 'Whole Collective';

        return $row;
    }, $rows);
}

/**
 * Builds the SchemaMigrator + UpgradeRunner used to check for and run
 * pending migrations, so every caller constructs them identically. Legacy
 * values come from the raw blog-config.php globals ($fanupdate/$coltable)
 * to keep UpgradeRunner decoupled from the FanUpdate singleton.
 */
function fu_build_upgrade_runner(FanUpdate $fu): UpgradeRunner
{
    global $fanupdate, $coltable;

    $collectiveScriptConfigured = $fu->hasCollectiveScript();
    $standaloneCategoryTableOpt = (string) $fu->getOpt('standalone_category_table');
    $mediaTableOpt              = (string) $fu->getOpt('media_table');
    $logTableOpt                = (string) $fu->getOpt('log_table');

    $schemaMigrator = new SchemaMigrator(
        $fu->db,
        (string) $fu->getOpt('blog_table'),
        (string) $fu->getOpt('comments_table'),
        (string) $fu->getOpt('collective_table'),
        (string) $fu->getOpt('catjoin_table'),
        (string) $fu->getOpt('options_table'),
        (string) $fu->getOpt('blacklist_table'),
        (string) $fu->getOpt('catoptions_table'),
        (string) $fu->getOpt('smilies_table'),
        (string) $fu->getOpt('col_subj'),
        $collectiveScriptConfigured,
        $standaloneCategoryTableOpt !== '' ? $standaloneCategoryTableOpt : null,
        $mediaTableOpt !== '' ? $mediaTableOpt : null,
        $logTableOpt !== '' ? $logTableOpt : null
    );

    $legacyCollectiveScript = (string) ($fanupdate['collective_script'] ?? 'n');
    if ($legacyCollectiveScript === '') {
        $legacyCollectiveScript = 'n';
    }
    $legacyColId   = (string) ($coltable[$legacyCollectiveScript]['id']      ?? '');
    $legacyColSubj = (string) ($coltable[$legacyCollectiveScript]['subject'] ?? '');
    $legacyCollectiveTable = (string) ($fanupdate['collective_table'] ?? '');

    return new UpgradeRunner(
        new UpgradeRepository($fu->db, (string) $fu->getOpt('options_table')),
        $schemaMigrator,
        $legacyCollectiveScript,
        $legacyColId !== '' ? $legacyColId : null,
        $legacyColSubj !== '' ? $legacyColSubj : null,
        $legacyCollectiveTable !== '' ? $legacyCollectiveTable : null
    );
}

/**
 * Whether a table exists, accepting a schema-qualified "other_db.table"
 * reference (SHOW TABLES only sees the current database, so that form uses
 * information_schema). The DB user needs privileges on the other schema.
 */
function fu_table_exists(SqlConnection $db, string $tableRef): bool
{
    if (!str_contains($tableRef, '.')) {
        return (bool) $db->GetFirstCell("SHOW TABLES LIKE '" . $tableRef . "'");
    }

    [$schema, $table] = explode('.', $tableRef, 2);

    return $db->fetchColumn(
        'SELECT 1 FROM information_schema.TABLES WHERE TABLE_SCHEMA = ? AND TABLE_NAME = ? LIMIT 1',
        [$schema, $table]
    ) !== false;
}


// _____________________________________________ TEXT PARSING

function truncate_wc(string $phrase, int $max_words): string
{
    $phrase_array = preg_split('/[\n ]/', $phrase);
    if (is_array($phrase_array) && count($phrase_array) > $max_words && $max_words > 0) {
        $phrase = implode(' ', array_slice($phrase_array, 0, $max_words)) . '&#8230;';
    }
    return $phrase;
}

function fancyamp(string $text): string
{
    return str_replace(
        [' & ', ' &amp; '],
        [' &amp; ', ' <span class="amp">&amp;</span> '],
        $text
    );
}

// ── WordPress-derived text functions (modified) ─────────────────────────────

function zeroise(int $number, int $threshold): string
{
    return sprintf('%0' . $threshold . 's', $number);
}

function antispambot(string $emailaddy, int $mailto = 0): string
{
    $emailNOSPAMaddy = '';
    for ($i = 0, $iMax = strlen($emailaddy); $i < $iMax; ++$i) {
        $j = random_int(0, 1 + $mailto); // random_int replaces the deprecated srand/rand pattern
        if ($j === 0) {
            $emailNOSPAMaddy .= '&#' . ord($emailaddy[$i]) . ';';
        } elseif ($j === 1) {
            $emailNOSPAMaddy .= $emailaddy[$i];
        } else {
            $emailNOSPAMaddy .= '%' . zeroise((int) dechex(ord($emailaddy[$i])), 2);
        }
    }
    return str_replace('@', '&#64;', $emailNOSPAMaddy);
}

// Thin wrappers over TextFormatter, kept for custom pages that call them directly.
// wpautop() is the full pipeline (autop + texturize + linkify), not just autop.

function make_clickable(string $ret): string
{
    return (new TextFormatter())->makeClickable($ret);
}

function wptexturize(string $text): string
{
    return (new TextFormatter())->texturize($text);
}

function wpautop(string $pee, bool $br = true, bool $allowHeading = false): string
{
    return (new TextFormatter())->format($pee, $br, $allowHeading);
}

