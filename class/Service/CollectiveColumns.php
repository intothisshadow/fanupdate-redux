<?php

declare(strict_types=1);

/*****************************************************************************
 * FanUpdate — CollectiveColumns
 *
 * Defaults and validation for the collective table and its key and name columns
 * (the collective_table/col_id/col_subj options). Identifiers can't be bound as
 * query parameters, so only a usable one may reach SQL.
 *
 * This program is free software: you can redistribute it and/or modify
 * it under the terms of the GNU General Public License as published by
 * the Free Software Foundation, either version 3 of the License, or
 * any later version.
 ******************************************************************************/

final class CollectiveColumns
{
    private const DEFAULTS = [
        'none'         => ['id' => 'fl_id',     'subject' => 'fl_subject'],
        'enthusiast'   => ['id' => 'listingid', 'subject' => 'subject'],
        'fanatically'  => ['id' => 'id',        'subject' => 'subject'],
        'listingadmin' => ['id' => 'id',        'subject' => 'subject'],
    ];

    /** An unquoted MySQL identifier (not all digits), or a backtick-quoted one. */
    public function isValidName(string $name): bool
    {
        return preg_match('/^(?:(?!\d+$)[A-Za-z0-9_$]+|`[^`\x00]+`)$/D', $name) === 1;
    }

    /** A table name, optionally qualified as database.table; quotes are never allowed. */
    public function isValidTableName(string $name): bool
    {
        $part = '(?:(?!\d+(?:\.|$))[A-Za-z0-9_$]+|`[^`\'\\\\\x00]+`)';

        return preg_match('/^' . $part . '(?:\.' . $part . ')?$/D', $name) === 1;
    }

    /** $name if usable, otherwise the script's default key column. */
    public function idColumn(string $script, string $name): string
    {
        return $this->isValidName($name) ? $name : $this->defaultsFor($script)['id'];
    }

    /** $name if usable, otherwise the script's default name column. */
    public function subjectColumn(string $script, string $name): string
    {
        return $this->isValidName($name) ? $name : $this->defaultsFor($script)['subject'];
    }

    /**
     * Custom scripts get the standalone names, as install.php does.
     *
     * @return array{id: string, subject: string}
     */
    private function defaultsFor(string $script): array
    {
        return self::DEFAULTS[$script] ?? self::DEFAULTS['none'];
    }
}
