<?php

/*****************************************************************************
 * FanUpdate — CommentRepositoryInterface
 *
 * Data-access contract for blog comments. CommentService (see
 * class/Service/CommentService.php) depends on this interface rather than
 * the concrete CommentRepository, so unit tests can substitute a test
 * double without touching SqlConnection or a real database connection. No
 * business rules or presentation formatting belong here — this is pure
 * data access. Building a FanUpdate_Comment domain object for display
 * (e.g. an abstract/gravatar) stays in the caller.
 *
 * This program is free software: you can redistribute it and/or modify
 * it under the terms of the GNU General Public License as published by
 * the Free Software Foundation, either version 3 of the License, or
 * any later version.
 ******************************************************************************/

declare(strict_types=1);

interface CommentRepositoryInterface
{
    /**
     * @return array<string, mixed>|null The comment row, or null if it doesn't exist.
     */
    public function findById(int $commentId): ?array;

    /**
     * @param array{name:string,email:string,url:string,comment:string,entry_id:int,date:string,approved:int} $data
     */
    public function insert(array $data): bool;

    /**
     * @param array{name:string,email:string,url:string,comment:string,entry_id:int,date:string,approved:int} $data
     */
    public function update(int $commentId, array $data): bool;

    public function delete(int $commentId): bool;

    /**
     * Rows for the given ids that still exist, in any status and in no particular order.
     *
     * @param int[] $commentIds
     * @return array<int, array<string, mixed>>
     */
    public function findByIds(array $commentIds): array;

    /**
     * Set the `approved` status (0 pending, 1 approved, 2 spam) on every given comment.
     *
     * @param int[] $commentIds
     * @return int Comments whose status actually changed.
     */
    public function setApproved(array $commentIds, int $status): int;

    /**
     * @param int[] $commentIds
     * @return int Comments deleted.
     */
    public function deleteMany(array $commentIds): int;

    /**
     * One page of the filtered comment listing, each row joined against the
     * blog table for its entry title.
     *
     * @param 'pending'|'spam'|'' $show
     */
    public function search(
        string $show,
        string $searchTerm,
        int $perPage,
        int $page = 1,
        bool $showAll = false
    ): PaginatedResult;
}
