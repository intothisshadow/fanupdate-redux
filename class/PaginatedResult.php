<?php

declare(strict_types=1);

/**
 * Immutable result of SqlConnection::paginate(): one page of rows plus the
 * numbers needed to render page links.
 */
final readonly class PaginatedResult
{
    /**
     * @param array<int, array<string, mixed>> $rows
     */
    public function __construct(
        public array $rows,
        public int $page,
        public int $perPage,
        public int $total,
        public int $pageCount,
    ) {
    }

    /** A result with no rows, used when a listing query fails. */
    public static function empty(int $perPage = 1): self
    {
        return new self([], 1, max(1, $perPage), 0, 1);
    }

    public function hasPrevious(): bool
    {
        return $this->page > 1;
    }

    public function hasNext(): bool
    {
        return $this->page < $this->pageCount;
    }

    public function isEmpty(): bool
    {
        return $this->total === 0;
    }
}
