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
 * The database credentials and table names from blog-config.php.
 *
 * Table names go into SQL unquoted, so they are validated once, here, and
 * nothing read from the options table or a request can replace them.
 * collective_table is the one table name that can also be set in the admin;
 * it is kept here only as the blog-config.php default.
 */
final readonly class ConfigFile
{
    /** Option name => property, for the values this object alone provides. */
    private const OWNED = [
        'dbhost'                    => 'dbHost',
        'dbname'                    => 'dbName',
        'dbuser'                    => 'dbUser',
        'dbpass'                    => 'dbPass',
        'blog_table'                => 'blogTable',
        'catjoin_table'             => 'catjoinTable',
        'comments_table'            => 'commentsTable',
        'options_table'             => 'optionsTable',
        'blacklist_table'           => 'blacklistTable',
        'catoptions_table'          => 'catoptionsTable',
        'smilies_table'             => 'smiliesTable',
        'standalone_category_table' => 'standaloneCategoryTable',
        'media_table'               => 'mediaTable',
        'log_table'                 => 'logTable',
    ];

    public function __construct(
        public string $dbHost,
        public string $dbName,
        public string $dbUser,
        public string $dbPass,
        public string $blogTable,
        public string $collectiveTable,
        public string $catjoinTable,
        public string $commentsTable,
        public string $optionsTable,
        public string $blacklistTable,
        public string $catoptionsTable,
        public string $smiliesTable,
        public string $standaloneCategoryTable = '',
        public string $mediaTable = '',
        public string $logTable = 'blog_log',
    ) {
    }

    /**
     * Builds the object from the $fanupdate array in blog-config.php. Missing
     * values are empty; a table name that is set but not a plain identifier
     * is refused.
     *
     * @param array<array-key, mixed> $config
     * @throws InvalidArgumentException
     */
    public static function fromArray(array $config): self
    {
        $columns = new CollectiveColumns();
        $table   = static function (string $key, string $default = '') use ($config, $columns): string {
            $name = (string) ($config[$key] ?? $default);

            if ($name !== '' && !$columns->isValidTableName($name)) {
                throw new InvalidArgumentException("blog-config.php: \$fanupdate['{$key}'] is not a valid table name.");
            }

            return $name;
        };

        return new self(
            dbHost: (string) ($config['dbhost'] ?? ''),
            dbName: (string) ($config['dbname'] ?? ''),
            dbUser: (string) ($config['dbuser'] ?? ''),
            dbPass: (string) ($config['dbpass'] ?? ''),
            blogTable: $table('blog_table'),
            collectiveTable: $table('collective_table'),
            catjoinTable: $table('catjoin_table'),
            commentsTable: $table('comments_table'),
            optionsTable: $table('options_table'),
            blacklistTable: $table('blacklist_table'),
            catoptionsTable: $table('catoptions_table'),
            smiliesTable: $table('smilies_table'),
            standaloneCategoryTable: $table('standalone_category_table'),
            mediaTable: $table('media_table'),
            logTable: $table('log_table', 'blog_log'),
        );
    }

    /** Whether $option is a value only blog-config.php can provide. */
    public function owns(string $option): bool
    {
        return isset(self::OWNED[$option]);
    }

    /** The value for an owned option, or null when it is not owned or not set. */
    public function get(string $option): ?string
    {
        $property = self::OWNED[$option] ?? null;

        if ($property === null || $this->{$property} === '') {
            return null;
        }

        return $this->{$property};
    }
}
