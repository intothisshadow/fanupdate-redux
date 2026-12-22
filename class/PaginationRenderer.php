<?php

declare(strict_types=1);

/**
 * Renders the Previous / 1 2 3 … / All / Next links for a PaginatedResult.
 * The request URI and query string are passed in so the output is testable
 * without superglobals.
 */
final class PaginationRenderer
{
    /**
     * @param array<int|string, mixed> $query The request's query parameters ($_GET).
     */
    public function render(
        PaginatedResult $result,
        string $requestUri,
        array $query,
        bool $doNums = true,
        string $nextName = 'Next',
        string $prevName = 'Previous'
    ): string {
        if ($result->pageCount <= 1) {
            return '';
        }

        $page     = $result->page;
        $cleanUri = htmlspecialchars(fu_local_path(RequestInput::text($requestUri)));

        if ($page === 1 && empty($query['p'])) {
            $cleanUri .= empty($query) ? '?p=1' : '&amp;p=1';
        }

        $cleanUri = str_replace('&amp;nopage=1', '', $cleanUri);
        $out      = '';

        if ($result->hasPrevious()) {
            $out .= '<a href="' . $this->pageUrl($cleanUri, 'p=' . ($page - 1)) . '" class="prev">' . $prevName . '</a> ';
        }

        if ($doNums) {
            $out .= $this->renderNumbers($result, $cleanUri);
        }

        if ($result->hasNext()) {
            $out .= '<a href="' . $this->pageUrl($cleanUri, 'p=' . ($page + 1)) . '" class="next">' . $nextName . '</a>';
        }

        return $out;
    }

    private function renderNumbers(PaginatedResult $result, string $cleanUri): string
    {
        $page     = $result->page;
        $lastPage = $result->pageCount;
        $out      = $result->hasPrevious() ? '&middot; ' : '';
        $sep      = '';

        for ($i = 1; $i <= $lastPage; $i++) {
            $nearStart = $i < 4;
            $nearEnd   = $i > ($lastPage - 3);
            $nearCur   = ($i < $page + 3 && $i > $page - 3);

            if (!$nearStart && !$nearEnd && !$nearCur) {
                $sep = ' ... ';
                continue;
            }

            $out .= $sep;
            $sep  = '';
            $out .= $page === $i
                ? '<strong class="here">' . $i . '</strong> '
                : '<a href="' . $this->pageUrl($cleanUri, 'p=' . $i) . '">' . $i . '</a> ';
        }

        $out .= '&middot; <a href="' . $this->pageUrl($cleanUri, 'nopage=1') . '">All</a> ';

        if ($result->hasNext()) {
            $out .= '&middot; ';
        }

        return $out;
    }

    /** Swaps the existing p=N parameter in the (already escaped) URI for $replacement. */
    private function pageUrl(string $cleanUri, string $replacement): string
    {
        return (string) preg_replace('/(\?|&amp;)p=[0-9]+/', '$1' . $replacement, $cleanUri);
    }
}
