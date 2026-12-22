<?php

/*****************************************************************************
 * FanUpdate — CommentService
 *
 * Business logic for managing comments: adding/updating/deleting a comment
 * and running the filtered/paginated listing. Depends on
 * CommentRepositoryInterface (constructor injection), not a concrete
 * repository or the FanUpdate singleton, so it can be unit tested with a
 * fake/mock repository. Deliberately does NOT construct FanUpdate_Comment
 * domain objects (abstracts, gravatars, formatted dates) — that
 * presentation logic depends on FanUpdate/blog_page context and stays in
 * the admin page.
 *
 * This program is free software: you can redistribute it and/or modify
 * it under the terms of the GNU General Public License as published by
 * the Free Software Foundation, either version 3 of the License, or
 * any later version.
 ******************************************************************************/

declare(strict_types=1);

class CommentService
{
    /** `approved` value for a visible comment (0 is pending, 2 is spam). */
    public const STATUS_APPROVED = 1;

    public function __construct(
        private readonly CommentRepositoryInterface $comments,
    ) {
    }

    /**
     * @param array{name:string,email:string,url:string,comment:string,entry_id:int,date:string,approved:int} $clean
     */
    public function addComment(array $clean): bool
    {
        return $this->comments->insert($clean);
    }

    /**
     * @param array{name:string,email:string,url:string,comment:string,entry_id:int,date:string,approved:int} $clean
     */
    public function updateComment(int $commentId, array $clean): bool
    {
        return $this->comments->update($commentId, $clean);
    }

    public function deleteComment(int $commentId): bool
    {
        return $this->comments->delete($commentId);
    }

    /**
     * Mark comments approved (also used to take comments out of spam).
     *
     * @param int[] $commentIds
     * @return int Comments whose status changed.
     */
    public function approveComments(array $commentIds): int
    {
        return $this->comments->setApproved($commentIds, self::STATUS_APPROVED);
    }

    /**
     * @param int[] $commentIds
     * @return int Comments deleted.
     */
    public function deleteComments(array $commentIds): int
    {
        return $this->comments->deleteMany($commentIds);
    }

    /**
     * Existing comments among the ids, for the bulk-delete confirmation view.
     *
     * @param int[] $commentIds
     * @return array<int, array<string, mixed>>
     */
    public function getBulkDeleteConfirmation(array $commentIds): array
    {
        return $this->comments->findByIds($commentIds);
    }

    /**
     * @return array<string, mixed>|null The comment row, or null when it doesn't exist.
     */
    public function getCommentForEdit(int $commentId): ?array
    {
        return $this->comments->findById($commentId);
    }

    /**
     * @return array<string, mixed>|null The comment row, or null when it doesn't exist.
     */
    public function getDeleteConfirmation(int $commentId): ?array
    {
        return $this->comments->findById($commentId);
    }

    /**
     * One page of the filtered comment listing.
     *
     * @param 'pending'|'spam'|'' $show
     */
    public function search(
        string $show,
        string $searchTerm,
        int $perPage,
        int $page = 1,
        bool $showAll = false
    ): PaginatedResult {
        return $this->comments->search($show, $searchTerm, $perPage, $page, $showAll);
    }
}
