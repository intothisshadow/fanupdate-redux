# History — Completed Work Archive

This file archives completed `TODO.md` items once they have shipped in a
release. See `docs/CHANGELOG.md` for the full user-facing description of
each change, and `PHP Test Suite/TEST_LOG.md` for verified test runs.

---

## [Redux 2.10.0] — December 22, 2026 — PHP 8.2 Dropped, One HTTP Client & Safer Comments

## FP-36. Admin Update Manager: Email Notifications

**Status:** Complete — shipped in Redux 2.10.0

### Background

Remaining items from the Admin Update Manager's original "Future
Enhancements" wishlist (the update-check/download/backup/install/rollback
pipeline itself is complete — see `docs/HISTORY.md`'s "Redux 2.2.0"/"Redux
2.3.0" entries). "Automatic background update checks" — also on the
original list — is already implemented
(`UpdateManager::runAutomaticCheckIfDue()`, called from `admin/index.php`'s
Dashboard load on every page view) and isn't repeated here.

### Approach

- [x] Email notifications: opt-in setting under Update settings; one email per new version to the administrator address (`UpdateEmailNotifier`, `UpdateManager::notifyIfNewRelease()`). The other wishlist items (automatic updates, delta updates, webhooks, update scheduling) were declined — see `DECISIONS.md`.

### Testing

- [x] `UpdateEmailNotificationTest` covers message content, address/header-injection safety, once-per-version gating, retry after a failed send, and the default-off setting.

------

## FP-47. Typed Pagination: Replace `ExecutePaginate()` with `paginate(): PaginatedResult` (Redux 3.0)

**Status:** Complete — shipped in Redux 2.10.0

Implemented 2026-12-02: `class/PaginatedResult.php`, `class/PaginationRenderer.php`, `SqlConnection::paginate()`, and `fu_request_page()` / `fu_request_show_all()` / `fu_pagination_links()` in `functions.php`; documented in `docs/DATABASE.md`. A page past the end is clamped to the last page. Deferred to Redux 3.0 on purpose: this redesigns part of `SqlConnection`'s public
API and breaks every caller, so it is not a quick fix. Also recorded in `V3.md`.

### Background

`SqlConnection::ExecutePaginate(string $Sql, int $max_results, array $params): void`
works by side effect: it reads `$_GET['p']`/`$_GET['nopage']`, stores the page,
total and per-page count on the shared `SqlConnection` singleton, runs the `LIMIT`
query, and callers then pull rows with `ReadRecordPaginate()` and read the totals
back from the singleton to render page links. Consequences:

- Only one paginated result can be live at a time; a second `ExecutePaginate()`
  (or any other `Execute()`) on the same connection overwrites the first.
- Repositories can't return what they fetched — `BlogRepository::search()`,
  `CommentRepository`, and `MediaRepository::listPage()` return `void` and the
  page/admin script has to know to read the rows back from `$fu->db`, which
  couples every caller to the singleton (see the `FanUpdate::instance()` /
  `SqlConnection::instance()` note in `TODO-security.md`).
- The request (`$_GET`) is read inside the database class, so pagination can't be
  unit-tested without superglobals.

Current callers: `BlogRepository`, `CommentRepository`, `MediaRepository`,
`FanUpdate` (public entry listing), and the row-reading loops in `admin/blog.php`,
`admin/comment.php`, and `admin/media.php` (two).

### Goal

A pure, typed API: `paginate(string $sql, int $perPage, int $page, array $params = []): PaginatedResult`,
where `PaginatedResult` is an immutable value object holding the rows, current page,
per-page count, total, and page count. The page number is passed in by the caller
(read from `$_GET` at the edge, in the page script), not read inside `SqlConnection`.

### Approach

- [x] Add `PaginatedResult` (readonly value object: `rows`, `page`, `perPage`, `total`,
  `pageCount`, plus `hasPrevious()`/`hasNext()`).
- [x] Add `SqlConnection::paginate()` reusing the existing `COUNT(*)` subquery logic
  (ORDER BY stripped, GROUP BY safe) and the `nopage` "show all" behaviour as an
  explicit argument.
- [x] Clamp out-of-range and non-positive page numbers instead of querying a negative
  `LIMIT` offset.
- [x] Change the repository interfaces (`BlogRepositoryInterface`,
  `CommentRepositoryInterface`, `MediaRepositoryInterface`) to return
  `PaginatedResult`, and update their services.
- [x] Update `FanUpdate`'s public listing and the admin pages (`blog.php`,
  `comment.php`, `media.php`) to iterate `$result->rows` and render page links from
  the value object.
- [x] Remove `ExecutePaginate()`, `ReadRecordPaginate()`, and the pagination state
  properties from `SqlConnection` once nothing references them.

### Testing

- [x] Unit tests for `PaginatedResult` and `paginate()` (first/middle/last/out-of-range
  page, `perPage` larger than the total, empty result, GROUP BY query, show-all).
- [x] Update the repository/service tests that currently assert `ExecutePaginate()`
  calls.
- [x] Live-verify entry list, comment list, and Media gallery pagination (including a
  page past the end) on the dev install, and that public blog paging is unchanged.

**Compatibility note:** breaks any third-party code or custom page that calls
`ExecutePaginate()`/`ReadRecordPaginate()` directly, which is why this belongs in a
major version with a CHANGELOG "Breaking changes" entry.

------

## FP-51. PHP 8.5 Deprecation: `PDO::MYSQL_ATTR_USE_BUFFERED_QUERY` in `SqlConnection`

**Status:** Complete — shipped in Redux 2.10.0

Code shipped in Redux 2.9.0 (completed items are in `docs/HISTORY.md`). Reported 2026-11-13 from the live site (PHP 8.5): Admin → Logs → Errors shows `Constant PDO::MYSQL_ATTR_USE_BUFFERED_QUERY is deprecated since 8.5, use Pdo\Mysql::ATTR_USE_BUFFERED_QUERY instead` at `class/SqlConnection.php:145`, repeated on every database connection (108 entries stored at the time of the report).

### Background

PHP 8.5 deprecates the driver-specific `PDO::MYSQL_ATTR_*` constants in favour of the `Pdo\Mysql` class constants. `Pdo\Mysql` only exists from PHP 8.4, and this project must still run cleanly on 8.2 and 8.3, so the constant can't simply be swapped. The deprecation fires when the constant is *evaluated*, so the version choice has to be made before the constant is referenced.

### Testing

- [x] Live-verify on the dev install: PHP 8.6-FPM, fixed `SqlConnection.php` deployed, no deprecation entries in Admin → Logs → Errors after many connections (checked 2026-12-02).
- [x] After deploying, clear the Errors log on the live site (PHP 8.5) and confirm no new entries (checked 2026-12-09: error reporting includes `E_DEPRECATED`, web SAPI on 8.5, less-common pages exercised, no deprecation entries).

------

## FP-63. The `ajax_comments` Option Has No Effect

**Status:** Complete — shipped in Redux 2.10.0

### Background

Found 2026-12-01 while fixing FP-59. The option is seeded by `install.php` ("Use ajax commenting? Turn off if you have problems.") and shown as a toggle under Admin → Options, but nothing reads it: the comment form always loads `fanupdate-comment-submit.js`.

### Goal

Turning the option off makes the comment form submit as a normal page request.

### Approach

- [x] Load the AJAX comment script only when `ajax_comments` is on, treating a missing option as on (`FanUpdate::usesAjaxComments()`).
- [x] Add a `docs/CHANGELOG.md` entry, and check the README (no README mention to change).

### Testing

- [x] Regression test (`AjaxCommentsOptionTest`) for the option on, off and missing, plus a check that the script tag is conditional in the form markup.
- [x] Live-verify on the dev install with the option off (script tag gone and form still present with the option off; back with it on; option restored to on).

------

## FP-64. Node.js Tests Skipped in the Docker Test Matrix

**Status:** Complete — shipped in Redux 2.10.0

### Background

Found 2026-12-01. The test images in `PHP Test Suite/docker/Dockerfile.test` have no Node.js, so the four `AjaxCommentSubmitTest` cases that run the comment script are skipped on every PHP version and run only on the host.

### Goal

The matrix runs the comment script tests too.

### Approach

- [x] Install Node.js in the test images.

### Testing

- [x] Run the full matrix: no Node.js skips on any version (1 skip left on each: the root-permissions case).

------

## FP-72. Public Search: SQL Errors Shown to Visitors and `?q[]=` Crash

**Status:** Complete — shipped in Redux 2.10.0

### Background

Found 2026-12-02 while checking the dev Errors log. A search made only of boolean-mode operators (`+`, `a +`) reached `MATCH ... AGAINST (? IN BOOLEAN MODE)` as typed, so MySQL raised a syntax error and the page printed the raw error and query to the visitor. `?q[]=x` made the search term an array and `htmlspecialchars()` threw a `TypeError` (HTTP 500).

### Approach

- [x] `fu_fulltext_search_term()` in `functions.php`: letters, numbers, underscores and apostrophes only; non-string input gives an empty term.
- [x] `show-blog.php`, `show-cat.php` and `admin/blog.php` use it; an empty term on the public pages matches nothing (`AND 1 = 0`).
- [x] `docs/CHANGELOG.md` entry; README has no search section to change.

### Testing

- [x] `FulltextSearchTermTest`; live-verified on the dev install (no warnings, no 500, no new Errors log entries).

------

## FP-73. Error Log: Collapse Repeated Errors

**Status:** Complete — shipped in Redux 2.10.0

### Background

Raised 2026-12-02 after the FP-72 search errors: the error log rotates at 512 KB, so one error repeated by many visitors (the 108 PHP 8.5 deprecation entries from FP-51 are the example) could push every other entry out of the file.

### Approach

- [x] `ErrorLogService::record()` merges an error identical to the previous one (level, message, file, line) into that entry: `count` goes up and `time` moves to the latest occurrence. The merge happens under the same file lock as the append. Only consecutive repeats merge.
- [x] The Errors tab shows "repeated N times" next to the message.
- [x] `docs/CHANGELOG.md` entry; README only mentions the viewer in general terms.

### Testing

- [x] `ErrorLogServiceTest` cases for merging, differing and interleaved errors, earlier entries left intact, a maximum-size entry, a malformed last line, and a 500-repeat flood staying under 1 KB; live-verified on the dev install as `www-data` (three requests became one entry).

------

## FP-74. Psalm Taint Analysis (Pilot)

**Status:** Complete — shipped in Redux 2.10.0

### Background

Proposed 2026-12-02. PHPStan (level 6) finds type and compatibility problems but does not follow user input to the places it can do harm. Psalm's taint analysis does: it tracks values from sources (`$_GET`, `$_POST`, `$_COOKIE`, `$_FILES`) to sinks (`echo`, `PDO` queries, `include`, file functions) and reports any path that skips a recognised escaper. That backs up the "escape all output / prepared statements everywhere" rules in `CLAUDE.md` mechanically, and would catch an escaper dropped during the legacy-to-typed refactors (FP-47, FP-48).

Psalm 7.15 (November 2026) adds checks that fit this codebase: it reads PDO queries so a value stored by an INSERT/UPDATE and echoed from a later SELECT is reported as stored XSS (comments and entries are exactly this), it checks that an escaper matches its context (for example `htmlspecialchars()` in an unquoted attribute), and it reports unvalidated `Location` redirects (relevant to `fu_safe_return_url()`).

This is a pilot on FanUpdate Redux only. If it finds real bugs, the same setup is rolled out to the other projects (separate tickets there). If the output is mostly noise after annotation, stop and record the decision in `DECISIONS.md`.

### Goal

A repeatable `composer taint` run in `PHP Test Suite/` that reports only new taint findings, with this project's own escape helpers and query wrapper annotated so results are trustworthy.

### Approach

- [x] Install Psalm 7.15 or later (7.14 completed PHP 8.6 support, per the 7.15 release article), and confirm `composer install` and a taint run work on each PHP version in the matrix (8.2–8.6) in the Docker images; the article states no runtime support for 8.2–8.5, so check those instead of assuming. Set `phpVersion` in `psalm.xml` to 8.2 so Psalm flags anything newer than the project's floor.
- [x] Add `vimeo/psalm` to `require-dev` in `PHP Test Suite/composer.json`, with a `psalm.xml` beside `phpstan.neon` (same `paths` and `excludePaths`, including `class/Parsedown.php`). Nothing is added inside `fanupdate-redux/` besides annotations.
- [x] Add `composer taint` (`psalm --taint-analysis`) and `composer taint-baseline` scripts, mirroring `stan` and `stan-baseline`. Taint analysis stays out of the default `composer test` run.
- [x] Annotate the project's own security boundaries so Psalm knows them: `clean_input()` and the HTML-escaping used for output (`@psalm-taint-escape html` / `sql` as appropriate), `fu_safe_return_url()`, `fu_fulltext_search_term()`, `fu_local_path()`, and the `SqlConnection` methods `query()`, `fetch()`, `fetchAll()`, `fetchColumn()`, `paginate()` (`@psalm-taint-sink sql` on the SQL-string parameter only, never on bound `$params`).
- [x] Run it, triage every finding as a real bug, a missing annotation, or a false positive. Fix real bugs in this ticket or open a ticket per bug (security-sensitive ones go in `TODO-security.md`); suppress false positives with a comment saying why.
- [x] Generate the baseline for anything deliberately left, so only new findings fail.

*Implementation notes (2026-12-04):*

- *Psalm 7.27.0 installed. It needs PHP 8.2.27 or later on the 8.2 line, so `config.platform.php` went from `8.2` to `8.2.27`.*
- *`psalm.xml` also analyses the root PHP files, which `phpstan.neon` leaves out: public input arrives there.*
- *Annotations differ from the list above where it would have overstated safety: `clean_input()` is not an SQL or quote escaper; `fu_local_path()` is only a header escape, since an absolute URL passes through it. HTML escaping is plain `htmlspecialchars()`, which Psalm already knows. The legacy `SqlConnection` methods are annotated too, plus `FanUpdate::getOpt()` for SQL identifiers.*
- *One real bug fixed (admin SQL injection via `collective_table`); recorded in `TODO-security.md`.*
- *Clear one-off false positives are suppressed inline; the other 590 findings are in `psalm-baseline.xml`, triaged by group rather than one by one (table in `TESTING.md`).*
- *Pilot verdict: worth keeping, but noisy for stored XSS because table names are built at run time. Rolling it out to other projects is not yet ticketed.*

### Testing

- [x] Add a deliberately tainted fixture (unescaped `$_GET` echoed, `$_GET` concatenated into SQL) outside `fanupdate-redux/` and confirm `composer taint` reports both, proving the sources and sinks are wired up.
- [x] Run the full PHPUnit suite and `composer stan` to confirm the annotations changed nothing at runtime or in PHPStan's result.
- [x] Document how to run it and what to do with a finding in `TESTING.md` (internal tooling: not in `docs/CHANGELOG.md` or any README, per `CLAUDE.md`).

------

## FP-75. Separate Config-File Settings from Editable Options

**Status:** Complete — shipped in Redux 2.10.0

### Background

Found during FP-74. `FanUpdate` keeps database options and the settings from `blog-config.php` (table names, database credentials) in one untyped array, so an option row could replace a table name. FP-74 closed that with `FanUpdate::isConfigFileOnly()` and name validation for `collective_table`; the shared array is still the cause. `SchemaMigrator` also takes 14 constructor arguments, mostly table names, and is built in both `functions.php` and `install.php`.

### Goal

Config-file values live in a readonly, typed object that nothing from the database or a request can change. Editable options stay separate.

### Approach

- [x] Add a readonly value object for the config-file values, validating table names (`CollectiveColumns::isValidTableName()`) when it is built. Done 2026-12-22: `class/Service/ConfigFile.php` (`final readonly`); a set but invalid table name throws `InvalidArgumentException` naming the setting.
- [x] Read table names and database settings from it, keeping `getOpt()` working for callers not yet moved. Existing `blog-config.php` files must work unchanged. `getOpt()` serves these keys from the object, `addOpt()` ignores them, and the constructor strips them from `_cfg`. Side fix: a database password of `yes`/`no`/`y`/`n` is no longer turned into a boolean.
- [x] Keep `collective_table` as the one table name that can be set in the admin, still validated after loading. It stays in `_cfg`; `resolveCollectiveScriptConfig()` falls back to the object's value when the stored one is unusable.
- [x] Pass the object to `SchemaMigrator` in place of the individual table-name arguments. The constructor is now `(db, ConfigFile, collectiveTable, colSubj, collectiveScriptConfigured)`, down from 14 arguments; the two call sites (`functions.php`, `install.php`) are updated.
- [x] Remove `isConfigFileOnly()` and any Psalm annotations or baseline entries that are no longer needed. `isConfigFileOnly()` is gone; the `getOpt()` taint annotations stay because they are still true (and now enforced), and no baseline entry referred to it.

### Testing

- [x] Unit tests for the value object (valid and invalid names) and a regression test that an option row cannot replace a config-file value. `Unit/Service/ConfigFileTest.php` (14 tests) and `Unit/FanUpdateConfigFileTest.php` (6 tests); `SchemaMigratorTest` and four other tests (plus the `RunsCommentScript` stub) that set table names with `addOpt()` were moved to the new object.
- [x] Run PHPUnit, `composer stan`, `composer taint` and the Docker matrix, and live-verify on the dev install in standalone and collective-script modes. Live (2026-12-22): public pages, feeds and 10 admin pages load without errors in standalone and in Enthusiast mode (`enthusiast_preview.owned`); with `blog_table`, `options_table` and `dbname` rows planted in the options table the site still showed all entries; the temporary rows and option changes were reverted. Docker matrix: see `TEST_LOG.md`.

------

## FP-76. One Injectable HTTP Client for All Outbound Requests

**Status:** Complete — shipped in Redux 2.10.0

Implemented 2026-12-22: `class/Http/` (`HttpClient` policy layer over `CurlHttpTransport` / `StreamHttpTransport`, typed `HttpRequest` / `HttpResponse`, `HttpException`); `class/HttpStream.php` removed. The install ping decision: it still has its own repository, settings and endpoint and does not depend on the updater, but it now shares the neutral HTTP client. The news feed no longer follows redirects on the stream fallback (matching the cURL path).

### Background

`DownloadManager`, `GitHubUpdateProvider`, `NewsFeedFetcher` and `InstallPingService` each build their own requests, with a cURL path and a stream-wrapper path. Both PHP 8.5 deprecations (`curl_close()`, `$http_response_header`) had to be fixed across them. `class/HttpStream.php` only shares the stream-side response handling.

The header of `InstallPingService` (and a comment in `version.php`) says the install ping deliberately has its own transport and shares no handlers with the updater. It already uses `HttpStream`.

### Goal

One client with a typed response handles TLS verification, timeouts, redirects and the cURL/stream choice.

### Approach

- [x] Decide whether the install ping's independence rule still applies. If it does, leave `InstallPingService` out; either way make its header and the `version.php` comment match the code.
- [x] Add a client interface and typed response that cover GET, POST, streaming to a file, and per-hop host allow-listing for redirects.
- [x] Move the services onto it one at a time, keeping their injectable test transports or replacing them with a fake client, with no change in HTTPS-only or allow-list behaviour.
- [x] Remove `HttpStream` if the client absorbs it, and re-triage the SSRF and file entries in `psalm-baseline.xml`.

### Testing

- [x] Unit tests for both transports against a local server: status, body, redirects, refused hosts, timeouts and connection failure.
- [x] Live-verify the update check, a download, the news feed and the install ping on the dev install.

------

## FP-77. Typed Request Input in Place of `clean_input()`

**Status:** Complete — shipped in Redux 2.10.0

Implemented 2026-12-22: `class/Service/RequestInput.php` (`text`, `markup`, `int`, `textList`, `markupList`); `clean_input()` and `clean_walk()` removed. The legacy login-password fallback keeps its own inline copy of the old filter, because older installs hashed passwords that way. Backslashes are no longer stripped from input, and an empty username on Admin → Account now reports "cannot be empty" (the old order made that message unreachable).

### Background

`clean_input()` strips tags but is not an output escaper (quotes survive), and it cleans array values but not keys. Its name suggests more safety than it gives. About 50 lines call or mention it, across the admin pages, `install.php`, `process.php`, `reset-password.php` and `FanUpdate`.

### Goal

Request values are read through helpers that return a declared type, and escaping happens at output.

### Approach

- [x] Audit each call: expected type, where the value ends up, and whether any stored data or output relies on tags being stripped.
- [x] Add typed readers (string, int, bool, list) that reject unexpected shapes, including arrays where a string is expected.
- [x] Move callers over in small groups, confirming each output path escapes before removing tag stripping there.
- [x] Remove `clean_input()` once nothing calls it, with its Psalm annotation and fixture lines.

### Testing

- [x] Unit tests for the readers, including array-for-string input, hostile keys and values containing quotes and tags.
- [x] `composer taint` shows no new findings, and the admin forms and public comment form are live-verified on the dev install.

**Compatibility note:** can change what is stored when input contains tags or backslashes; any visible change needs a CHANGELOG entry.

------

## FP-78. Typed Results for Update State and Schema Migration

**Status:** Complete — shipped in Redux 2.10.0

Implemented 2026-12-22: `UpdateCheckStatus` (enum), `UpdateStatusSummary` (readonly, built by `fromState()`), and `MigrationResult` (readonly) in `class/Service/`. The stored update-state JSON is unchanged: it is converted in `UpdateStatusSummary::fromState()`, which reads each field defensively (unknown status becomes "never", non-scalar values become null). `lastInstall` and `lastRollback` stay arrays. `install.php`'s schema loop is covered by unit tests but was not run live (the dev database has nothing pending).

### Background

`UpdateManager` passes update state and status summaries around as arrays, and `SchemaMigrator` returns `array{table, ok, message}` results described only in docblocks.

### Goal

Small readonly classes and a status enum that PHPStan can check, with the stored data unchanged.

### Approach

- [x] Add a status enum (never checked, ok, error) and readonly classes for the status summary and a migration result.
- [x] Convert to and from the stored JSON at the repository boundary, so state saved by earlier versions still loads.
- [x] Update the callers in `admin/`, `functions.php` and `install.php`.

### Testing

- [x] Unit tests for loading old and incomplete stored state.
- [x] Update the existing `UpdateManager` and `SchemaMigrator` tests, and live-verify Admin → Updates on the dev install.

------

## FP-79. Static Analysis: Clear the PHPStan Baseline and Analyse `functions.php`

**Status:** Complete — shipped in Redux 2.10.0

### Background

`composer stan` is clean, but 30 findings are still baselined, all in older classes: `FanUpdate` (9), `FeedWriter` (7), `FeedItem` (4), `FanUpdate_Post` (4), `SqlConnection` (2), `FileHandler` (2), `FanUpdate_Comment` (2). `functions.php` (about 1,000 lines) is only scanned for symbols, not analysed. FP-48 and FP-75 will rewrite some of this code.

### Goal

An empty baseline, with `functions.php` held to the same level.

### Approach

- [x] Add the missing types class by class, removing each baseline entry as it is fixed. Done 2026-12-22: array shapes added in docblocks for all 30 findings in `FanUpdate`, `FanUpdate_Post`, `FanUpdate_Comment`, `FeedItem`, `FeedWriter`, `FileHandler` and `SqlConnection`; `phpstan-baseline.neon` is now empty. The sharper types also let Psalm drop 8 stale taint baseline entries.
- [x] Add `functions.php` to the analysed paths and fix what it reports, baselining only the `wpautop()` pipeline if FP-48 is still open. Done 2026-12-22: `phpstan.neon` analyses it (100 files) and it reports nothing at level 6, so no baseline entries were needed; the old `scanFiles` entry is gone.
- [x] Give the PHPStan run in the Docker images enough memory (`--memory-limit=1G`); at 128M it crashes before reporting. Done 2026-12-22: the `stan` and `stan-baseline` composer scripts pass `--memory-limit=1G`; `composer stan` completes in the 8.3 image.

### Testing

- [x] Add regression tests for any real bug found on the way. No bug turned up: only docblocks changed, so no runtime behaviour moved.
- [x] Run PHPUnit, `composer stan` and the Docker matrix. Host PHPUnit, `composer stan` (empty baseline), `composer taint` and the self-test are clean; Docker 8.3–8.6 passes (1188 tests, 1 skipped) and `composer stan` completes in the 8.3 image.

------

## FP-80. Comments: Approve Button and Bulk Approve/Delete on the Pending Page

**Status:** Complete — shipped in Redux 2.10.0

Requested 2026-12-22.

### Background

On **Admin → Comments → Pending** the only row actions are Edit and Delete. Approving a comment means opening it, changing the status field and saving, which is slow when several are waiting. `approved` holds `0` for pending, `1` (any value above 0) for approved and `2` for spam (`CommentRepository::search()`). Entries already have a checkbox column with bulk delete behind a server-side confirmation view (`admin/blog.php`, actions `bulk-delete` and `bulk-delete-confirmed`); the Comments list has none.

### Goal

Approve a pending comment in one click, and approve or delete several at once from the list, with no JavaScript required.

### Approach

- [x] Add `CommentRepositoryInterface::setApproved(array $ids, int $status): int` (one prepared `UPDATE ... WHERE comment_id IN (...)`, returning the rows changed) and `CommentService::approveComments()`; no full edit round trip.
- [x] Add a per-row **Approve** button (a CSRF-protected POST, not a GET link) on the Pending page. Show it on the Spam page too as "Not spam", since it is the same status change.
- [x] Add a checkbox column and a select-all box to the Comments list (reuse the `cell-select` card style so it works on phones), with **Approve selected** and **Delete selected** buttons.
- [x] Bulk delete goes through the same confirmation view as entries (`bulk-delete` then `bulk-delete-confirmed`); bulk approve needs no confirmation but reports the count.
- [x] Validate bulk ids as in `admin/blog.php` (positive ints, unique, none selected shows an error); ignore ids that no longer exist.
- [x] Log each action with `LogService::COMMENT_CHANGED` ("Approved N comments", "Deleted N comments").
- [x] Mobile layout: **Approve** joins View/Edit/Delete in the card's button row, in both themes.

### Testing

- [x] Unit tests: `CommentRepository::setApproved()` (query shape, empty id list does nothing), `CommentService::approveComments()`.
- [x] Live-verify single approve, bulk approve, bulk delete, and an empty selection, on the dev install, with JavaScript on. Not run: JavaScript off (the actions are plain form posts, so none depends on it) and a stale id (the repository ignores ids that no longer exist; covered only by the query shape in the unit tests).
- [x] Run targeted tests, `composer stan`, `composer taint`.

**Compatibility note:** no change to stored data or the public comment form; comments approved this way behave exactly like ones approved from the edit page (the comment count and feeds pick them up the same way).

------

## FP-65. Comment Feed Publishes Commenter Email Addresses

**Status:** Complete — shipped in Redux 2.10.0

### Background

Found 2026-12-01 during the FP-62 review, by reading the code (the dev database has no approved comments to show it). `rss-comments.php` passes `$cmt->getEmail()` to `FeedItem::setAuthor()`, which writes the address into each item's public `<author>` element.

The same script does not check the entry's visibility: neither the per-entry feed nor the site-wide feed filters on `is_public` or `added`, so comments on drafts or future-dated entries would be listed, and the per-entry feed puts the entry's title in the channel. An unknown `?id=` returns a 200 feed with an empty title.

### Goal

The comment feed never contains a commenter's email address, and exposes nothing about entries the public blog hides.

### Approach

- [x] Publish the commenter's name without the email address, keeping the feed valid RSS.
- [x] Limit both feeds to comments on public entries dated no later than now, and do not name a hidden entry.
- [x] Return a sensible response for a missing or unknown entry ID.
- [x] Add a `docs/CHANGELOG.md` entry.

### Testing

- [x] Regression tests for the email address, hidden entries and an unknown ID.
- [x] Live-verify on the dev install without leaving test comments in the dev database.

------

## FP-66. Database Errors and Malformed Searches Shown to Visitors

**Status:** Complete — shipped in Redux 2.10.0

Implemented 2026-12-02: `myErrorHandler()` in `functions.php` swaps the text of errors raised by `SqlConnection.php` for a generic message (once per request) after logging the full text; `install.php` opts out with `FU_SHOW_ERROR_DETAILS`. The two search items were already done by FP-72.

### Background

Found 2026-12-01 during the FP-62 review. A failed query prints the database server's message and the full SQL on the public page: `SqlConnection::Execute()` passes both to `trigger_error()`, and `myErrorHandler()` echoes them (HTML-escaped since FP-62). Reproduced on the dev install with an invalid boolean-mode search (`show-blog.php?q=%2B%2B%2B(((`). By the code, a failed connection (`E_USER_ERROR` in `SqlConnection::Connect()`) shows the server's message the same way.

A search sent as an array (`show-blog.php?q[]=x`) returns HTTP 500 with a `TypeError` from `htmlspecialchars()`. `show-cat.php` handles `q` the same way.

### Goal

Visitors see only a generic error message. Details still reach Admin → Logs → Errors.

### Approach

- [x] Show a generic message for database errors, keeping the details in the error log and install/upgrade troubleshooting usable.
- [x] Treat an invalid boolean-mode search as a search with no results.
- [x] Ignore a non-string `q` in `show-blog.php` and `show-cat.php`.
- [x] Add a `docs/CHANGELOG.md` entry, and update `docs/TROUBLESHOOTING.md` if it relies on the on-screen messages.

### Testing

- [x] Regression tests for query errors, connection errors and both malformed searches.
- [x] Live-verify on the dev install.

------

## FP-68. Login Cookie Stays Valid After Logout

**Status:** Complete — shipped in Redux 2.10.0

### Background

Found 2026-12-01 by reading the code; not tested. The auth token is an HMAC of the username keyed with the stored password hash (`FanUpdate::login()`, `isLoggedIn()`). It carries no expiry or session identifier and logout only clears the browser's cookie, so a copied cookie keeps working until the username or password changes.

### Goal

A login token expires, and logging out invalidates it on the server.

### Approach

- [x] Give tokens a server-checked expiry and a way to revoke them on logout and password change, keeping "Remember?" working.
- [x] Add a `docs/CHANGELOG.md` entry, noting that admins have to log in again.

### Testing

- [x] Regression tests for an expired token, a token reused after logout and a password change.
- [x] Live-verify login, "Remember?" and logout on the dev install.

------

## FP-69. Login Alters Passwords and Can Reveal the Username

**Status:** Complete — shipped in Redux 2.10.0

### Background

Found 2026-12-01 by reading the code; not tested. `FanUpdate::login()` and `install.php` pass the password through `clean_input()` (strips tags and backslashes, trims spaces), while `admin/account.php` and `reset-password.php` hash it unchanged. A password containing such characters, set through Account or the reset page, would then fail at login.

`login()` also runs `password_verify()` only when the username matches, so response time could reveal the username.

### Goal

Passwords are hashed and checked exactly as typed everywhere, and a wrong username takes as long as a wrong password.

### Approach

- [x] Use the password unchanged in login and install, without locking out accounts whose stored hash came from the cleaned value.
- [x] Run the password check whether or not the username matches.
- [x] Add a `docs/CHANGELOG.md` entry.

### Testing

- [x] Regression tests for passwords containing `<`, backslashes and surrounding spaces, including an existing install-created hash.
- [x] Live-verify login on the dev install.

------

## FP-70. Updates Without a Published Checksum Can Be Installed

**Status:** Complete — shipped in Redux 2.10.0

### Background

Found 2026-12-01 by reading the code. `DownloadManager` refuses a checksum mismatch, but a release with no published checksum is accepted and can be installed; the Updates page only notes that none was published.

### Goal

An unverified download is never installed without the admin knowingly choosing to.

### Approach

- [x] Decide whether to refuse such releases or require an explicit confirmation, and implement it. Manual ZIP upload has no published checksum to check.
- [x] Add a `docs/CHANGELOG.md` entry and update the README if the update steps change.

### Testing

- [x] Regression tests for a release without a checksum.
- [x] Live-verify the Updates page on the dev install.

------

## FP-71. Admin Pages Send No Security Headers

**Status:** Complete — shipped in Redux 2.10.0

### Background

Found 2026-12-01: a search of the PHP and `.htaccess` files found no `X-Frame-Options` or `Content-Security-Policy` headers set by the app. The web server may add them; this has not been checked.

### Goal

Admin pages cannot be framed by other sites and send sensible default security headers.

### Approach

- [x] Send framing, content-type and Content Security Policy headers on admin, install and reset pages, leaving pages embedded in the site owner's own site alone.
- [x] Add a `docs/CHANGELOG.md` entry.

### Testing

- [x] Tests for the headers.
- [x] Live-verify that the admin, editor and lightbox still work on the dev install.

---

## [Redux 2.9.0] — December 1, 2026 — Security Fixes, PHP 8.6 & Tabbed Updates

## FP-67. Anyone Can Reset the Admin Password Through `reset-password.php`

**Status:** Complete — shipped in Redux 2.9.0

### Background

`reset-password.php` ships in every release and asked for no proof of identity, so anyone who opened it could set a new admin password.

### Approach

- [x] Delete the file from the live sites without waiting for a release. (Confirmed by Ariane; the local site copies were checked.)
- [x] Require proof of server access: a `password_reset_key` of 16+ characters in `blog-config.php`.
- [x] Protect existing installs: the release copy replaces the old file, and rollback leaves the file alone.
- [x] Update the login page link, `README.md` and `docs/TROUBLESHOOTING.md`.
- [x] Add a `docs/CHANGELOG.md` entry that tells users to delete the old file, and release immediately (Redux 2.9.0).

### Testing

- [x] Regression tests (`ResetPasswordTest`, `InstallManagerTest`, `RollbackManagerTest`).
- [x] Live-verified on the dev install without changing its admin password.

------

## FP-62. Cross-Site Scripting: Page Path in Public Links and Codebase-Wide Review

**Status:** Complete — shipped in Redux 2.9.0

### Background

The page path (`PHP_SELF`, `REQUEST_URI`) was printed unescaped, and a systematic output-escaping review followed.

### Approach

- [x] Escape the page path in archive, category, pagination and login form links; send logout to `SCRIPT_NAME`; collapse a leading `//host`.
- [x] Escape category names and entry titles in the archive lists.
- [x] Review visitor input: allow only web and FTP schemes in comment links, and stop template placeholders expanding inside substituted values.
- [x] Review external data: keep only web links from the news feed.
- [x] Review JavaScript sinks, feed output and error messages.
- [x] Review admin-entered values, leaving intentional HTML as it is (entry bodies, templates, admin-edited comments, Gravatar settings).
- [x] Add a `docs/CHANGELOG.md` entry.

### Testing

- [x] Regression tests (`OutputEscapingTest`; the editor image picker change has no automated test).
- [x] Live-verified on the dev install.

### Review results

Checked and found safe: comment name, email, URL and body in the admin and on the result page; comment form cookies; visitor comment HTML (`strip_tags()` at input, then fixed BBCode tags); the notification email; search and other request values; Admin → Logs; release notes (Parsedown safe mode); update, backup and log views; media file names; collective category names in admin pages; and the remaining `innerHTML` uses.

------

## FP-61. Cross-Site Scripting and Open Redirect via `returnto`

**Status:** Complete — shipped in Redux 2.9.0

### Approach

- [x] Validate the value once with `fu_safe_return_url()`: relative paths, or http(s) URLs on the `blog_page`/`install_url` host and port.
- [x] Fall back to the empty-value behaviour, and escape the value in the result page link.

### Testing

- [x] Regression tests (`CommentReturnUrlTest`).

------

## FP-60. PHP Support Notice in the Next Release Notes

**Status:** Complete — shipped in Redux 2.9.0

- [x] Include the PHP support notice in the release notes.

------

## FP-59. AJAX Comments Silently Discarded

**Status:** Complete — shipped in Redux 2.9.0

### Background

`submitCmt()` left out `fu_form_time`, which `process.php` requires, so every AJAX comment was treated as a bot and not saved.

### Approach

- [x] Post the whole form, including the honeypot and timestamp fields.
- [x] Accept the legacy template's `remember_me` value `1`.
- [x] Version the comment script URL.
- [x] Add a `docs/CHANGELOG.md` entry.

### Testing

- [x] Regression test that runs the script in Node and posts its output to `process.php`.

------

## FP-58. Incomplete Comment POSTs Crash `process.php`

**Status:** Complete — shipped in Redux 2.9.0

### Approach

- [x] Copy only the expected comment fields that are strings over the defaults.
- [x] Default a missing `Accept-Language` header to empty.
- [x] Without a return address, skip the redirect and the return link.
- [x] Add a `docs/CHANGELOG.md` entry.

### Testing

- [x] Regression test with absent and non-string fields.

------

## FP-57. Uncaught Exceptions Loop in the Error Handler on PHP 8.3+

**Status:** Complete — shipped in Redux 2.9.0

### Approach

- [x] Remove the handler with `set_exception_handler(null)` before re-throwing.
- [x] Add a `docs/CHANGELOG.md` entry.

### Testing

- [x] Regression test in a separate PHP process, run on PHP 8.2 to 8.6.

------

## FP-56. Admin Login Fails With `output_buffering` Off

**Status:** Complete — shipped in Redux 2.9.0

### Approach

- [x] Generate the CSRF token (starting the session) in `admin/header.php` before any output.
- [x] Add a `docs/CHANGELOG.md` entry.

### Testing

- [x] Regression test with `output_buffering=0`.
- [x] Smoke-tested login, admin pages, password reset, installer and comment pages with `output_buffering` 0 and 4096.

------

## FP-55. Officially Support PHP 8.6

**Status:** Complete — shipped in Redux 2.9.0

### Approach

- [x] List PHP 8.6 in the README requirements and add a `docs/CHANGELOG.md` entry.

### Testing

- [x] Lint every source file and run the PHP Test Suite on PHP 8.6.0.
- [x] Smoke-test public and admin pages on PHP 8.6.0.

------

## FP-54. Month Archives Query Fails Under `ONLY_FULL_GROUP_BY`

**Status:** Complete — shipped in Redux 2.9.0

### Approach

- [x] Group the Month Archives query by `get_monthx, get_month`.
- [x] Update `docs/CHANGELOG.md`.

### Testing

- [x] Regression test for the grouped columns.
- [x] Live-verified on the dev install.

------

## FP-53. Category-Name Queries Fail: Empty `col_id`/`col_subj`, and Standalone Categories in Hybrid Mode

**Status:** Complete — shipped in Redux 2.9.0

### Approach

- [x] Check the live site's collective option rows against its category table's columns. (After the 2.9.0 update they matched; how they became empty stays unconfirmed.)
- [x] Fall back to `fl_id`/`fl_subject` in standalone mode; never build a query with an empty or invalid column name.
- [x] Reject blank or invalid column names on save, and repair missing rows on upgrade.
- [x] Resolve category names in one shared place that covers standalone categories in hybrid mode.
- [x] Update `docs/CHANGELOG.md`.

### Testing

- [x] Regression tests for empty options, legacy migration, blank values and hybrid standalone names.
- [x] Live-verified on the dev install.

------

## FP-52. Updates Page: Tabbed GitHub / Manual Update Sources

**Status:** Complete — shipped in Redux 2.9.0

### Approach

- [x] Add "GitHub" (default) and "Manual Update" tabs.
- [x] Keep notices, database updates, the overview and backups outside the tabs.
- [x] Add accessible tab behaviour in an external script; without JavaScript both panels stay visible.
- [x] Reopen the Manual Update tab after a failed upload.
- [x] Update `README.md` and `docs/CHANGELOG.md`.

### Testing

- [x] Page markup tests.
- [x] Live-verified tab switching by mouse and keyboard, the Check button and its `s` access key, a GitHub download/install, and a ZIP upload with its progress bar.

------

## FP-51. PHP 8.5 Deprecation: `PDO::MYSQL_ATTR_USE_BUFFERED_QUERY` in `SqlConnection`

**Status:** Code shipped in Redux 2.9.0 — the live check stays in `TODO.md`

### Approach

- [x] Pick `Pdo\Mysql::ATTR_USE_BUFFERED_QUERY` or the older constant by availability.
- [x] Check for other `PDO::MYSQL_ATTR_*` uses; none found.

### Testing

- [x] Regression test that connecting raises no `E_DEPRECATED`.
- [x] Test suite and Docker matrix with zero deprecations on PHP 8.5.

------

## [Redux 2.8.0] — November 13, 2026 — Backup Downloads, Listing Admin & Self-Hosted Icons

## FP-41. Move Collective-Script Configuration from blog-config.php into the Database

**Status:** Complete — shipped in Redux 2.8.0

### Background

`collective_script`/`col_id`/`col_subj` moved from `blog-config.php`'s hardcoded array into the options table (descriptive identifiers, one-time migration for existing installs, dedicated **Admin → Options → Collective Source** subpage) — see the "Redux 2.3.0" entry. The remaining item was verification only.

### Testing

- [x] Live verification against an Enthusiast-shaped setup on the dev install (counted as the live check). `FanUpdate::hasCollectiveScript()`/`resolveCollectiveScriptConfig()` have unit coverage (`FanUpdate_CollectiveScriptTest`), and the shorthand normalisation lives in `CollectiveScriptNormalizer` (covered by `NormalizersTest`).
- [x] `install.php`'s `collective_script`/`col_id`/`col_subj` settings seeded on a fresh install — confirmed in the dev install's database (`none`/`fl_id`/`fl_subject`).

------

## FP-38. Enthusiast Fanlisting Integration: Sync, Refresh, and Delete Notifications

**Status:** Complete — shipped in Redux 2.8.0

### Background

What a collective integration maps in as a FanUpdate "category" is the collective's own list of member **fanlistings** (Enthusiast's `owned` table, `listingid`/`subject` columns), not a native category concept. The generic hybrid category model and orphan detection (`CategoryRepository::listOrphanedCollectiveCategoryIds()`, Dashboard notice, `admin/category.php` confirm-delete flow) already covered Enthusiast; this ticket verified it end to end.

### Approach

- [x] Confirm the generic orphaned-category detection works against a real Enthusiast `owned` table.
- [x] Ensure fanlisting selection, assignment, and presentation stay synchronized with the parent Enthusiast installation.
- [x] Refresh fanlisting data from `owned` automatically and on request.
- [x] Notify and ask for confirmation before deleting a category whose fanlisting was removed from `owned`.

### Testing

- [x] `CategoryRepositoryTest` covers Enthusiast's `owned`/`listingid`/`subject` shape. Live-checked the list/find/orphan SQL against Enthusiast-shaped latin1 and utf8mb4 tables.

------

## FP-39. Listing Admin Fanlisting Integration: Sync, Refresh, and Delete Notifications

**Status:** Complete — shipped in Redux 2.8.0

### Background

Same naming correction as FP-38. Listing Admin's main fanlistings table (`trex` by default; the Listing Admin table prefix without the underscore) with `id`/`subject` columns was confirmed against the Listing Admin Redux source and is now an option in **Admin → Options → Collective Source**.

### Approach

- [x] Confirm Listing Admin's fanlisting table shape.
- [x] Verify the generic orphaned-category detection against it.
- [x] Ensure fanlisting selection, assignment, and presentation stay synchronized with Listing Admin.
- [x] Refresh fanlisting data automatically and on request.
- [x] Notify and ask for confirmation before deleting a category whose fanlisting was removed in Listing Admin.
- [x] Fix: the combined category list failed on utf8mb3/latin1 collective tables; names are now converted to utf8mb4 first.

### Testing

- [x] `CategoryRepositoryTest` covers the Listing Admin column names and the utf8mb3 `CONVERT` fix. Live-checked the list/find/orphan SQL against a Listing Admin–shaped utf8mb3 table.

------

## FP-50. Download a Created Backup from the Update Page

**Status:** Complete — shipped in Redux 2.8.0

### Background

Backups made on **Admin → Updates** (`BackupManager`, stored in `fu-backups/`) could only be restored or deleted there; getting a copy off the server meant FTP. Archives contain `blog-config.php`, so the download is admin-only and serves only files `BackupManager` created. The same release raised the number of kept backups from 3 to 10.

### Approach

- [x] `BackupManager::locateBackup()` resolves a bare filename (must match the `backup-<version>-<date>-<time>.zip` pattern and resolve by `realpath()` inside the backup directory).
- [x] `admin/update.php` `download_backup` POST action: login + CSRF required, streams the ZIP with `Content-Disposition: attachment`, `nosniff` and `no-store`, and logs a `UPDATE_ACTION` event.
- [x] Download button per row in the Backups table, plus a hint that the file contains `blog-config.php`.
- [x] README and CHANGELOG updated.

### Testing

- [x] `BackupManagerTest`: valid backup resolves; traversal, nested/absolute paths, wrong extension, unrelated files, missing files, empty names and an outward symlink are rejected. Live-checked on the dev install.

------

## [Redux 2.7.1] — November 12, 2026 — Strict-CSP Admin & Upload Fixes

## FP-49. Strict-CSP-Compatible Admin: Remove Inline Scripts and Handlers

**Status:** Complete — shipped in Redux 2.7.1

### Background

A host or site-wide `Content-Security-Policy` of `script-src 'self'` (as on the Unloved Heart root `.htaccess`) blocks every inline `<script>` and `onclick=`/`onsubmit=` attribute in the admin. The visible failure was `admin/header.php`'s inline `const fuCsrfToken = …;` never running, so the editor's image upload sent an empty token and failed with "Security check failed" (forms were unaffected because they carry the token in a hidden field). The same CSP also blocks the theme-flash script, `fuAssetVersion`, and the inline blocks in `blog.php`, `collective-source.php`, `media.php` and `update.php`. The public blog output had the same problem (inline `fuLightboxInit()`, `submitCmtInit()` and `fu_url` scripts from `FanUpdate::printBlog()`), which stopped the lightbox on strict-CSP sites; fixed in the same ticket by letting `fanupdate.js` and `fanupdate-comment-submit.js` self-wire. Interim workaround: an `admin/.htaccess` on the affected site that sets `script-src 'self' 'unsafe-inline'` for the admin only.

### Approach

- [x] Pass `fuCsrfToken` and `fuAssetVersion` to the JS via a `<meta>` tag or `data-` attributes on `<body>`, read by `fanupdate.js`/`fanupdate-admin.js` (keep the `fuCsrfToken` global for existing scripts).
- [x] Move the theme-flash script in `admin/header.php` to an external file loaded in `<head>`.
- [x] Move the inline `<script>` blocks in `admin/blog.php`, `admin/collective-source.php`, `admin/media.php` and `admin/update.php` into external JS, passing any PHP values through `data-` attributes.
- [x] Replace the inline `onclick=`/`onsubmit=` confirm handlers in `admin/category.php` and `admin/logs.php` with a `data-confirm` attribute handled by `fanupdate-admin.js`.
- [x] Check the TinyMCE editor and Media lightbox still work with inline scripts disallowed (TinyMCE may need `style-src 'unsafe-inline'`; document the minimum policy).
- [x] Document a CSP that FanUpdate's admin works under, in the README's troubleshooting/security notes and `docs/TROUBLESHOOTING.md`.

### Testing

- [x] Live-verify on the dev install with a strict `script-src 'self'` header: login, create/edit entry, image upload, Media page, Updates page, Logs clear confirms.
- [x] Regression test (PHPUnit) that `admin/*.php` contain no inline `<script>` without a `src` and no `on*=` attributes.

**Compatibility note:** no behaviour change for sites without a CSP.

------

## [Redux 2.7.0] — November 6, 2026 — Activity & Error Logs, Hidden Collective Categories & More

## FP-37. Per-Installation Toggle for Collective-Sourced Category Visibility

**Status:** Complete — shipped in Redux 2.7.0

### Background

Standalone/collective hybrid categories, source-labeled UI, and
standalone-vs-collective edit/delete rules are complete — see
`docs/HISTORY.md`'s "Redux 2.3.0" entry. Today, whenever a collective
script is configured, its categories always appear alongside standalone
ones, with no way to opt out.

### Goal

Let an installation decide whether collective-sourced categories are
shown at all, independent of whether a collective script is configured
for account/data purposes — a site may still choose standalone-only
categories.

### Approach

- [x] Add an options-page toggle read by `admin/category.php`'s/
`admin/blog.php`'s category-listing calls.

Implemented as a plain y/n option, `show_collective_categories`, so it
appears as a toggle on Admin → Options → Main with no new UI code. A missing
row counts as "yes" (`FanUpdate::showCollectiveCategories()`), so existing
installs are unchanged; `UpgradeRunner::NEW_DEFAULT_OPTIONS` adds the row at
the next version upgrade and `install.php` seeds it on fresh installs. It
only changes what `CategoryRepository::listAll()` returns (the Categories
page and the entry category picker): entries already filed under a
collective category, public category links, and editing a collective
category's settings by URL are untouched.

### Testing

- [x] `CategoryRepositoryTest` (hidden / shown / no standalone table) and
`UpgradeRunnerTest` (backfill) — full suite 551 tests / 1539 assertions,
passing on PHP 8.5 locally. Not yet run through the 8.2–8.6 Docker matrix.

------
## FP-40. Database Engine & Charset Migration: MyISAM → InnoDB, latin1 → utf8mb4

**Status:** Complete — shipped in Redux 2.7.0

### Background

Every FanUpdate-owned table — on fresh installs (`install.php`'s
`CREATE TABLE` statements) and on existing live installations alike
(confirmed directly via phpMyAdmin on the production site: `blog`,
`blog_blacklist`, `blog_category`, `blog_catjoin`, `blog_catoptions`,
`blog_comments`, `blog_options`, `blog_smilies` are all `ENGINE=MyISAM`)
— uses `MyISAM`, which does not support transactions.

`CategoryService::createCategory()`/`deleteCategory()` and
`BlogService::createEntry()`/`updateEntry()`/`BlogRepository::delete()`
all wrap multi-statement writes in `beginTransaction()`/`commit()`/
`rollBack()` (added during the Final Security & Code Quality Audit
specifically for data-integrity reasons — see `docs/CHANGELOG.md`'s
Redux 2.2.0 entry). On `MyISAM` these calls are silent no-ops: every
statement auto-commits immediately regardless of a later rollback, so
the "atomic, all-or-nothing" behaviour documented throughout the
Repository/Service layer does not actually hold today. This was a
contributing factor in the `catoptions`/`catjoin` settings bug fixed
July 17, 2026 (see that entry in `docs/CHANGELOG.md`) — a failed
settings write didn't roll back the category's identity insert, because
MyISAM has no rollback to perform.

Separately, per the same phpMyAdmin inspection, every table except
`blog_category` is `latin1_swedish_ci` by default (only `blog_category`
explicitly specifies `utf8mb4` in `install.php`), even though the
project targets modern multi-byte content (emoji, non-Latin scripts in
post titles/comments). **Decided: fold this into the same migration**,
rather than leaving it a separate future pass — see rationale below.

### Goal

Migrate every FanUpdate-owned table to `ENGINE=InnoDB` **and**
`utf8mb4` in one combined pass, on both fresh installs and existing
installations, so the transaction wrapping already implemented in the
Repository/Service layer provides real atomicity, and multi-byte
content is stored correctly.

**Why combined, not two separate migrations:** both an
`ENGINE=` change and a `CONVERT TO CHARACTER SET` change trigger a full
table rebuild on their own — doing them as two separate `ALTER TABLE`
passes means rebuilding every table twice for no benefit. A single
`ALTER TABLE x ENGINE=InnoDB, CONVERT TO CHARACTER SET utf8mb4 COLLATE utf8mb4_general_ci` per table does both in one rebuild, which also
directly helps the shared-hosting execution-time risk noted below.
(`utf8mb4_general_ci` to match `blog_category`'s existing collation
choice for consistency across every table — simpler/faster comparisons
than `utf8mb4_unicode_ci`, and this project has no requirement for
linguistically-precise sort ordering that would justify the tradeoff.)

**Critical pre-migration data-safety check:** a plain
`CONVERT TO CHARACTER SET` is only correct if the existing
`latin1`-declared columns genuinely contain latin1 bytes. This
codebase ran on raw `mysqli` before the Redux 2.1.0 PDO migration, and
it's a common failure mode for an older PHP app's *connection* to have
been sending UTF-8 while the *column* stayed declared latin1 — MySQL/
MariaDB just stores the raw bytes as given, without transcoding, in
that case. If that happened here, any existing accented characters or
emoji already in blog posts/comments are really UTF-8 bytes mislabeled
as latin1, and a plain `CONVERT TO CHARACTER SET` would double-encode
them into mojibake instead of fixing anything. **Must audit actual
column byte content first** (e.g. `SELECT ... WHERE col RLIKE '[\\x80-\\xFF]'`-style inspection, or just eyeballing any known
non-ASCII test content) to determine which of the two cases applies,
and pick the conversion method accordingly:

* Genuinely latin1 data → plain `CONVERT TO CHARACTER SET utf8mb4` is
correct and does the right transcoding.
* Mis-stored UTF-8-as-latin1 data → re-declare the column as binary
first (e.g. `MODIFY col BLOB`) to strip the charset tag without
touching the underlying bytes, then re-declare it as
`utf8mb4` (e.g. `MODIFY col TEXT CHARACTER SET utf8mb4`) so the
same bytes get correctly reinterpreted, instead of re-encoded.

### Approach

Fresh-install `CREATE TABLE` statements, the automated mis-encoded-UTF8
detection, the idempotent per-table migration path, and the
execution-time-risk mitigation are all complete — see `docs/HISTORY.md`'s
"Redux 2.3.0" entry. Remaining:

* [x] Confirm `FULLTEXT` indexes (`blog.title`+`body`,
`blog_comments.name`+`comment`) work correctly under InnoDB.
InnoDB has supported `FULLTEXT` since MySQL 5.6.4 / MariaDB
10.0.5 — comfortably below this project's stated minimum (MySQL
5.7+ / MariaDB 10.3+, per `README.md`'s Requirements table) — but
verify `show-blog.php`'s `MATCH ... AGAINST (... IN BOOLEAN MODE)`
search still returns correct results after conversion, since
InnoDB's FULLTEXT implementation differs from MyISAM's in some
particulars (stopword list, minimum indexed word length defaults).
*(Verified 2026-11-03 against the dev install's InnoDB tables on
MySQL 8.0 — see `PHP Test Suite/TEST_LOG.md`. Not re-run on MariaDB.)*
* [x] Re-verify `CategoryService`/`BlogService`'s transaction-wrapped
methods actually roll back correctly against real InnoDB tables
— today this is only proven via mocked `SqlConnection` in unit
tests, never against a real transactional engine.

### Testing

Fresh-install and upgrade-path conversion are both confirmed (live on
production — see `docs/HISTORY.md`'s "Redux 2.3.0" entry). Remaining:

* [x] Existing non-ASCII content (if any) reads back correctly after
conversion — the specific risk the pre-migration data-safety audit
above is meant to catch. *(No real legacy installs available, so tested
2026-11-03 with synthetic MyISAM/latin1 tables — mis-encoded UTF-8 and
genuine latin1 — via `PHP Test Suite/Manual/fp40_legacy_charset_check.php`.
That test found and fixed three bugs in the legacy path; see
`docs/CHANGELOG.md` [Unreleased].)*
* [x] New multi-byte content (emoji, non-Latin scripts) can be saved and
displayed correctly post-migration, in post titles/bodies and
comments.
* [x] FULLTEXT search (blog entries and comments) returns correct
results after conversion.
* [x] `CategoryService`/`BlogService`'s transaction rollback paths
actually roll back against a real InnoDB database, not just a
mocked `SqlConnection`.
* [x] Large-table `ALTER TABLE` timing/behaviour under a shared-hosting-
like execution time limit. *(Measured 2026-11-04 on the dev MySQL 8.0 with
synthetic scratch tables via `PHP Test Suite/Manual/fp40_large_table_timing.php`:
100,000 entries + 200,000 comments, ~450–530 MB — vastly bigger than a real
fan site. Plain latin1 → 20 s; UTF-8-stored-as-latin1 (reinterpretation
path) → 55 s, i.e. over a 30 s limit but under 60 s. 2,000 + 4,000 rows take
0.5 s / 1.5 s. All checks pass (row counts, content, FULLTEXT, idempotent).
Takeaway: ~10–20 MB of table data per second; a typical site (a few thousand
rows) finishes in seconds. Wall-clock matters, not PHP's `max_execution_time`
(which counts CPU time on Linux, not time waiting on MySQL) — the risk is a
web-server/proxy timeout on a very large legacy site. Each table's ALTER is
all-or-nothing and the run is idempotent, so a timed-out run is simply
re-run from Admin → Updates. `SchemaMigrator::runPendingSchemaChanges()` now
calls `set_time_limit(0)` (when not disabled) and `ignore_user_abort(true)`.)*

------
## FP-16. Curated Release ZIP for GitHub Updates

**Status:** Complete — shipped in Redux 2.7.0

### Goal

Same problem as Lumora Gallery's `LG-36` and Lumora Press's `LP-052`: build a clean,
curated release ZIP instead of relying on GitHub's raw tag-archive snapshot, upload it
as a release asset, and let the update system pick it up automatically.

**This is simpler here than in the other two projects.** Read
`class/Update/GitHubUpdateProvider.php::normalise()` — it already loops
`$release['assets']` and uses the **first asset whose name ends in `.zip`**
(`browser_download_url`) as `downloadUrl`, falling back to `zipball_url` only when no
`.zip` asset exists. That means no code change is required in `GitHubUpdateProvider`
for this ticket — uploading a curated `.zip` asset to a release is already sufficient
to make the updater prefer it over the raw archive. This ticket is packaging +
Release-process wiring only.

**Checksum note:** unlike `LG-36`/`LP-052`'s design, this project's
`DownloadManager` already computes a SHA-256 of whatever gets downloaded
(`hash_file('sha256', $destPath)` in `DownloadManager.php`) purely for its own
logging/state — it does not fetch or verify against a separately published checksum
asset. So publishing a `.sha256` file alongside the ZIP is optional/for record-keeping
only right now, not something the app consumes. Worth flagging as a possible future
hardening item (verify the downloaded ZIP against a signed checksum before install)
but out of scope for this ticket.

The repo root is `fanupdate-redux/` itself (`.git` lives there) — `PHP Test Suite/`,
the various `reference - */` directories, and the outer project docs (`CLAUDE.md`,
`TODO.md`, `TODO-security.md`, `SESSION.md`, `PROMPT.md`, `V3.md`, `TESTING.md`,
`style issues.md`, `standalone + fanatically.md`) were never pushed to GitHub and
don't need excluding. There is currently **no `.gitignore`** in `fanupdate-redux/` —
worth adding one as part of this ticket so a real `blog-config.php` can never be
accidentally committed in the first place, separately from the packaging script's own
exclusion of it.

`build-release.sh`, the exclusion list, the `.gitignore`, and the
CLAUDE.md Release-process wiring are all complete and verified — see
`docs/HISTORY.md`'s "Redux 2.3.0" entry.

### Acceptance criteria

- [x] Uploading `FanUpdateRedux-v{version}.zip`/`.sha256` to an actual GitHub release
  and confirming the live Updates page picks it up — genuinely requires a real
  release to be cut. Redux 2.3.0 is the first version built after this ticket
  shipped — confirmed working.

------
## FP-19. Replace Timezone Offset with Timezone Selection

**Status:** Complete — shipped in Redux 2.7.0

The IANA timezone selector, migration from legacy UTC offsets, and
consistent use for post/comment/dashboard dates are complete — see
`docs/HISTORY.md`'s "Redux 2.3.0" entry. Remaining:

### Usage

- ~~Scheduled publishing~~ — **Declined:** the admin/blog.php entry-date
field is still a plain UTC-only text input — an admin scheduling a future
local time must still convert to UTC by hand; the underlying
`added <= UTC_TIMESTAMP()` comparison itself was already correct/unaffected
by the old offset arithmetic, so nothing was silently broken, but the field
doesn't yet accept/display local time.
- [x] Logs — Admin → Logs (FP-46) shows times, and interprets its date filters, in
the configured timezone; storage stays UTC. Error-log times convert the same way.
- ~~Any future scheduled tasks (cron jobs)~~ — **Declined:** none exist yet — nothing to apply this to.

------
## FP-30. CSS Hook Classes for Nav/Category/Comment-Count/Credit Links

**Status:** Complete — shipped in Redux 2.7.0

*(Nov 4, 2026: the footer half of the fix had been lost when `printBlogFooter()`
was rewritten in 2.3.0 — default `footer_template` in `install.php` and the
`printBlogFooter()` fallback had no `fu-nav-link`/`fu-credit-link`. Restored and
verified on the dev blog page. Existing sites keep their stored footer; the README
tells them to add the classes by hand rather than auto-migrating, since a
migration could only match the exact old text.)*

### Background

`printBlogFooter()`'s default `footer_template` (main/archive nav links, the
credit link) and `FanUpdate_Post::getCategoryLinks()`/`printPost()`'s
`{{comment_link}}` all emitted bare `<a href="...">` tags with **no class at
all**, relying on inheriting `font-size`/`letter-spacing` from an ancestor
(`div.archivelink`, `p.catfile`, `div.credit`). Every other piece of default
markup in this codebase gets a `fu-`-prefixed hook class for exactly this
reason (`fu-entry`, `fu-comment`, `fu-lightbox`, `fu-archive-item`, etc.) —
these four were the gap.

This isn't just a style-authoring inconvenience: an explicit CSS declaration
on the element itself always beats an inherited value regardless of selector
specificity. Discovered live on the Winged Reverie skin (`unloved-heart.net`,
`skins/3-wingedreverie`) — its `style.css` has a sitewide
`a { font-size: 1rem; padding: 6px 4px; letter-spacing: 1.2px; }` rule, which
silently overrode the intended small inherited size on these specific links
(main/archive nav, category filter links, the comment-count link, the
FanUpdate credit link), rendering them noticeably oversized versus their
surrounding small-print context — most visible on mobile.

### Fix

- [x] `class/FanUpdate.php`'s `printBlogFooter()` — main/archive links now
  `class="fu-nav-link"`; credit link now `class="ext fu-credit-link"`
  (kept `ext` alongside it).
- [x] `class/FanUpdate_Post.php`'s `getCategoryLinks()` — category filter
  links now `class="fu-cat-link"`.
- [x] `class/FanUpdate_Post.php`'s `printPost()` — the `{{comment_link}}`
  comment-count link now `class="fu-comment-count-link"`.
- [x] Winged Reverie skin (`skins/3-wingedreverie/fanupdate.css`) updated to
  style `.fu-nav-link`/`.fu-cat-link`/`.fu-comment-count-link`/
  `.fu-credit-link` directly, with the old ancestor-based
  `font-size: inherit` rules (`div.archivelink a`, `p.catfile a`,
  `div.credit a`) kept as a fallback for any install still running an
  unpatched FanUpdate version without these classes.

### Remaining

- [x] Per `CLAUDE.md`'s "Downstream Skins" section: audit every skin under
  every `/skins/` directory listed there (`1-reverie`, `2-solstice`, and
  the `startrektng`/`ardeth`/`jeri`/`seven` sites' skins — Winged Reverie
  is the only one updated so far) and add matching
  `.fu-nav-link`/`.fu-cat-link`/`.fu-comment-count-link`/`.fu-credit-link`
  rules where useful. Lower urgency than a typical hook-rename in this
  section — these are purely additive (the old ancestor selectors still
  match, so nothing regresses), but any skin with the same
  "small-print context + sitewide unscoped `a` rule" pattern will have
  the identical oversized-link bug until updated.
  Audited all six: only Winged Reverie's `style.css` had a sitewide `a {}`
  rule that also set `font-size` (the exact bug pattern) — already fixed.
  `2-solstice` and `jeri/skins/1` have sitewide `a {}` rules but neither
  sets `font-size`, so no inherited-size collision there; `startrektng`/
  `ardeth`'s `div#fanupdate a` rule only sets `color`/`text-decoration`.
  Added the four hook classes to all six skins' `style.css` regardless
  (purely additive, matching each skin's existing archivelink/catfile/
  credit styling) for consistency and to future-proof against any later
  sitewide `a` rule gaining a `font-size`.
- [x] Add `fu-nav-link`/`fu-cat-link`/`fu-comment-count-link`/`fu-credit-link`
  to `admin/get-code.php`'s CSS starter and the README's hook-class list
  (see `CLAUDE.md`'s "Downstream Skins" note on where the authoritative
  list lives) so new skins get these hooks documented from the start.
  Added empty rule stubs to `get-code.php`'s CSS starter next to
  `p.catfile`/`div.archivelink`/`div.credit`, and a new "Nav, category,
  comment-count, and credit links" section to `README.md` documenting all
  four classes.

### Testing

- [x] No PHPUnit coverage — these are plain string-literal template changes
  in non-injectable code (`class/FanUpdate.php`'s default `footer_template`,
  `FanUpdate_Post`'s default `entry_template`/category-link building), same
  category as FP-28's admin markup work. Verify manually: view source on a
  live blog page and confirm `fu-nav-link`/`fu-cat-link`/
  `fu-comment-count-link`/`fu-credit-link` are present on the respective
  links, and that a site with a custom (admin-saved) `footer_template`/
  `entry_template` overriding the default is unaffected (expected — custom
  templates are opaque strings this ticket doesn't touch).

------
## FP-42. Code Comment Cleanup

**Status:** Complete — shipped in Redux 2.7.0

Verified comment-only: identical PHP token streams (apart from a few comments
inside inline HTML/JS), `php -l`, `node --check`, and a green test suite.
Ticket references, change history and "bug fix" narration were removed from
the PHP/JS/CSS comments; the reasons for non-obvious behaviour were kept.
Deliberately left alone: vendored libraries (`class/Parsedown.php` body,
`assets/vendor/`), `admin/get-code.php`'s user-facing CSS-starter text, and
`old-docs/`.

Go through the **entire codebase** and review all code comments for clarity and usefulness.

Comments should explain intent or non-obvious behavior, not document every implementation detail. Avoid listing callers, enumerating every affected function, describing obvious control flow, or explaining routine performance characteristics.

- Remove **extraneous, redundant, or unnecessary comments** that do not add meaningful information.
- Keep comments that explain **why** something is done, non-obvious behavior, important constraints, workarounds, security considerations, or other context that cannot be understood easily from the code itself.
- Rewrite overly verbose comments to be **short, clear, and to the point**.
- Avoid comments that merely restate what the code already clearly does.
- Comments should explain **intent or non-obvious behavior**, not document every implementation detail.
- Avoid listing every function that calls a helper, enumerating every affected code path, or explaining obvious control flow.
- Detailed explanations of **how or why a change was introduced**, historical context, TODO history, or implementation history generally belong in **git history, commit messages, changelogs, or project documentation**, rather than inline code comments.
- Keep comments consistent in tone and style throughout the codebase.
- Do not remove important documentation, licensing/copyright notices, file headers, or comments required by the project.
- Do not change functionality or behavior; this is strictly a **comment cleanup and refinement** task.

The goal is for every remaining comment to be **useful, concise, and intentional**, with the code itself carrying as much of the explanation as reasonably possible.

------
## FP-46. Admin Event Log & Error Log Viewer

**Status:** Complete — shipped in Redux 2.7.0

Implemented and verified on the dev install: `LogService`, `ErrorLogService`,
`admin/logs.php`, `blog_log` table (`log_table` config key, defaults to `blog_log`),
`log_retention_days`/`log_anonymize_ips` options. Integration checks live in
`PHP Test Suite/Manual/fp46_log_integration_check.php` (needs the dev stack, so
not part of PHPUnit). Media *uploads*, media-delete, smilies/templates/
collective-source edits and the optional log export are not instrumented/built,
and password change/reset and update-pipeline events have no integration check.

### Background

FanUpdate Redux has no admin-visible log. `LoginRateLimiter` and
`CommentRateLimiter` keep file-based lockout state in `data/` but record nothing
reviewable, `SqlConnection` reports failures only through `trigger_error()` (to the
host's PHP error log, which shared-host owners often cannot read), and nothing records
who changed what. Lumora Gallery and Lumora Press each solved this with a small,
always-on, Admin → Logs screen; this ticket brings the same idea here, borrowing the
better half of each:

- **Lumora Gallery** (`include/services/LogService.php`, `Migration0010_CreateAdminLogTable`,
  `admin/logs.php`): a DB table (`admin_log`) holding security/audit events, with a
  fixed `EVENT_TYPES` catalog, filter dropdown, search, date range, pagination, and a
  configurable retention window (default 90 days). Every write is wrapped in
  try/catch and fails silently — a logging problem must never break the action being
  logged.
- **Lumora Press** (`app/Core/Security/SecurityLog.php`, `Errors/ErrorLogReader.php`,
  `admin/views/maintenance/logs.php`): file-based, append-only JSON-lines security
  log with size-based rotation, control-character stripping (log-forging defence),
  optional IP anonymisation, and a separate reader for the PHP/application error log
  that reads from the end of the file in bounded chunks.

### Design decisions to settle first

- [x] **Storage: DB table vs. flat file.** Recommendation: a `{prefix}log` table
  (InnoDB, utf8mb4, per FP-40) for audit events — queryable/filterable/prunable with
  prepared statements and no web-served-file exposure risk — plus a **file-based**
  application-error log (under `data/`, protected by `.htaccess` deny) because DB
  failures are exactly when a DB-backed log is unavailable. Confirm before building.
- [x] **Privacy defaults.** Log event name, actor, IP, and a short sanitized detail
  only — never passwords, tokens, or submitted comment bodies. Add an
  "anonymise IPs in logs" option (mirrors Press) and wire the new data into the
  existing Privacy page (`admin/privacy.php`) so owners can see what is stored.

### Approach

- [x] `LogService` (new, under `class/Service/`, strict types, injected
  `SqlConnection`): `log()`, `query()`, `countByFilters()`, `prune()`; fixed
  `EVENT_TYPES` catalog; all writes try/catch + fail-silent; control characters
  stripped and field lengths capped.
- [x] Schema: create the log table via the existing `SchemaMigrator`
  (`migrationSteps()`) for upgrades **and** `install.php` for fresh installs, with a
  `down`-equivalent noted in docs; table absence on a pre-upgrade install must not
  fatal.
- [x] Instrument events: admin login success/failure and lockout
  (`LoginRateLimiter`), password change/reset (`account.php`, `reset-password.php`),
  entry create/edit/delete (`BlogService`), category and media changes, comment
  moderation/delete and rate-limit hits (`CommentService`/`CommentRateLimiter`),
  blacklist edits, options changes, and the update pipeline (check/download/install/
  rollback — `UpdateManager`/`RollbackManager`).
- [x] Application error log: a handler (set via `set_error_handler`/
  `set_exception_handler`, not `@`) that appends sanitized, path-scrubbed entries to a
  size-rotated file in `data/`; `SqlConnection`'s `trigger_error()` failures land
  there. Public pages keep showing only generic messages.
- [x] Admin → Logs page (`admin/logs.php`, linked from the admin nav): tabs for
  **Activity** (filter by event type, search, date range, pagination) and **Errors**
  (newest first, chunked tail read, "show more"). CSRF-protected **Clear** actions
  for each, and download/export optional.
- [x] Retention: setting in Options (`log_retention_days`, default 90, `0` = keep
  forever) with pruning run opportunistically on admin page load or log write
  (no cron dependency, shared-host friendly).

### Testing

- [x] Unit tests for `LogService` (write/query/filter/prune, truncation, control-char
  stripping, fail-silent when table is missing), the error-log writer/reader
  (rotation, chunked read, path scrubbing), and the event catalog.
- [x] Integration tests: each instrumented action produces exactly one expected log
  row; Logs page requires admin login and a valid CSRF token for Clear; upgrade path
  from a pre-log install creates the table without data loss.

### Documentation

- [x] README "Logs" section (what is recorded, retention, how to clear), Privacy page
  copy, `docs/CHANGELOG.md` entry, and the raw option keys in `docs/`.

**Reference implementations:** `Lumora Gallery/LumoraGallery/include/services/LogService.php`
and `admin/logs.php`; `Lumora Press/LumoraPress/app/Core/Security/SecurityLog.php`,
`Errors/ErrorLogReader.php`, and `admin/views/maintenance/logs.php`.

------
## [Redux 2.6.0] — November 3, 2026 — Media Bulk Delete, Installer Redirect, Manual ZIP Upload & More

## FP-18. Implement TinyMCE Editor

**Status:** Complete — shipped in Redux 2.6.0
*(no remaining checklist items — the one open item was resolved via
decline, see below)*

Self-hosted TinyMCE 7.9.3 integration is complete — toolbar, plugins,
configuration, and deliverables all shipped — see `docs/HISTORY.md`'s
"Redux 2.3.0" entry. Remaining:

### HTML Rules

- ~~Avoid inline styles where possible.~~ — **Declined (partial):**
TinyMCE's default alignment buttons emit `style="text-align: …"` rather
than a CSS class; switching to class-based alignment would need new
public-facing CSS classes the site's templates don't currently define,
which felt like scope creep for this ticket. Left as TinyMCE's standard,
common default rather than force a redesign.

---

## FP-26. Multiple Image Upload in WYSIWYG "Insert Image" Modal

**Status:** Complete — shipped in Redux 2.6.0

### Background

`admin/upload.php` accepts one file per POST (field name `image`) by
design — see its docblock. The "Insert Image" modal's "Upload New" tab
(`fanupdate-tinymce.js::fuTinyBuildImageModal()`/`fuTinyEnsureUploadInput()`)
uses a plain `<input type="file">` with no `multiple` attribute, and
`fuTinyUploadImage()` only ever reads `e.target.files[0]` — so picking
several files in the OS file dialog silently uploads/inserts just the
first one. Drag-and-drop/paste directly into the editor body already
supports multiple images today (TinyMCE's `images_upload_handler`
contract calls `fuTinyUploadBlob()` once per dropped/pasted file) — this
ticket is specifically about the "Choose File…" button path.

### Goal

Let an admin select multiple images at once from "Choose File…" and have
all of them uploaded and inserted into the editor, instead of one-by-one.

### Approach

Client-only change — no changes to `admin/upload.php`'s single-file
contract, validation, or security model:

- [x] Add `multiple` to `_fuTinyUploadInput` (and to `accept`'s existing
MIME list — unchanged) in `fuTinyEnsureUploadInput()`.
- [x] Rework `fuTinyUploadImage()` to iterate `e.target.files` and POST
each file to `upload.php` **sequentially** (not parallel — avoids
hammering shared hosting with concurrent uploads and keeps upload
order == insertion order predictable). Made `async`, uses a plain
`for` loop with `await fetch(...)` per file rather than chained
`.then()`s.
- [x] Update the "Choose File…" button's busy state to show progress,
e.g. "Uploading 2 of 5…", instead of the current static
"Uploading…". Only appends the "N of M" suffix when `files.length >
1`, so a single-file selection still shows the original plain
"Uploading…" text.
- [x] Insert each successfully uploaded image into the editor at the
caret as its upload completes, in selection order (reuse
`fuTinyInsertImage()` per file — TinyMCE's `insertContent()` moves
the caret after inserted content, so sequential inserts land in the
right order without extra cursor-tracking logic).
- [x] On a per-file failure, do not abort the remaining queue — continue
uploading the rest, then show a single end-of-batch summary (e.g.
"4 of 5 uploaded. Failed: bad-file.png (File type not allowed)")
rather than one `alert()` per failure.
- [x] Close the modal only after the whole batch finishes (success or
failure), not after the first file. Decided: close only once the
batch finishes **and** at least one file actually succeeded — a
total failure (0 successes) leaves the modal open, same as the
original single-file behavior never closing on a bare failure so the
admin can see the error and retry.
- [x] Manually verify: single-file selection still behaves identically
(no regression), multi-file selection uploads/inserts all of them
in order, and a mixed batch (some valid, some rejected by
`upload.php`'s existing MIME/size checks) reports the right partial
summary.

### Testing

- [x] No `admin/upload.php` PHP changes, so no new PHP Test Suite
coverage needed there. `fanupdate-tinymce.js` has no existing test
harness in this project (browser-only, DOM-driven) — verify manually
per the checklist above. Verified live in a standalone browser
harness (real `fanupdate-tinymce.js`, unmodified, with `fetch()`
mocked per-filename and a fake TinyMCE editor object): an all-success
3-file batch inserted all three in selection order with zero alerts
and closed the modal; a mixed 4-file batch (2 good, 1 server-rejected,
1 transport-error) inserted exactly the 2 successful ones, raised a
single combined-summary alert ("2 of 4 uploaded. Failed: bad.png (File
type not allowed), servererror.png (Server error 500)"), and still
closed the modal; an all-failure 1-file batch inserted nothing, raised
one alert, and left the modal open; a single-file selection showed the
busy label with no "N of M" suffix mid-flight, confirming no
regression in that case.

---

## FP-27. Prev/Next Navigation in Frontend Lightbox

**Status:** Complete — shipped in Redux 2.6.0

### Background

`fuLightboxInit()` (`assets/js/fanupdate.js`, "Lightbox" section) wires
every `<a class="fu-lightbox">` link on the page independently — each
click just swaps `#fu-lightbox-img`'s `src` to that one link's `href`
and shows the overlay. There is no concept of a gallery: with several
images in one blog entry (or across an archive page), the visitor has to
close the lightbox and click the next thumbnail manually to see the next
image, one at a time.

### Goal

Let a visitor move to the next/previous image without leaving the
lightbox — arrow buttons plus Left/Right arrow-key support — when more
than one `fu-lightbox` image is available in the current context.

### Approach

- [x] Group images by nearest ancestor `.fu-entry` (each blog post
already renders inside one — see `FanUpdate::printBlog()`) at click
time: `link.closest('.fu-entry')`, then
`querySelectorAll('a.fu-lightbox')` within it, in DOM order. Falls
back to every `a.fu-lightbox` on the whole page when the clicked
link has no `.fu-entry` ancestor (e.g. a template that doesn't use
`printBlog()`'s wrapper), so the feature still works rather than
silently doing nothing.
- [x] Compute the clicked link's index in that group; store the group +
index on the overlay (mirrors the existing `overlay._triggerLink`
pattern) so Prev/Next handlers don't need to re-query the DOM on
every step. Implemented as `overlay._group`/`overlay._index`.
- [x] Add Prev/Next buttons to the overlay markup (same self-contained
"inject once" pattern as `#fu-lightbox-close` — no separate
stylesheet dependency, so the lightbox keeps working on public
pages without the admin CSS loaded). Hide both when the group has
only one image (no regression for today's single-image case).
- [x] Wire Left/Right arrow keys to the same Prev/Next actions while the
overlay is open (Escape-to-close already exists as the precedent).
- [x] Disable (not wrap-around, to start) Prev at the first image and
Next at the last — matches the existing "no surprises" close
behaviour; wrap-around can be a later refinement if requested.
Implemented via `aria-disabled` (styled with reduced opacity +
`pointer-events: none`) plus a bounds check in `fuLbStep()` that
also guards the keyboard path.
- [x] Update `lbImg.src`/`alt` on navigation the same way the initial
open does; update `overlay._triggerLink` so focus-return-on-close
still lands on the correct originating thumbnail. Both the initial
open and every Prev/Next step now go through one shared
`fuLbUpdateImage()` helper, so this is guaranteed rather than
duplicated across two code paths.
- [x] Optional/nice-to-have: an image-count label ("3 / 7") next to the
close button, and preloading the adjacent image(s) so Next/Prev
feels instant rather than showing a flash of the loading state on
a slow connection. Both implemented — `#fu-lightbox-counter` shows
"N / total", and `fuLbUpdateImage()` preloads `group[index-1]`/
`group[index+1]` via `new Image()` on every step.
- [x] Since the lightbox markup/behaviour is a documented CSS hook
consumed by every real skin (see CLAUDE.md's "Downstream Skins"
section — `fu-lightbox` and its variants are explicitly listed),
check each skin under every `/skins/` directory listed there for
any `style.css` that positions/sizes `#fu-lightbox-overlay`'s
children by assumption (e.g. `nth-child`) and would be thrown off
by the new button elements; update as needed. Audited all seven
skins (`1-reverie`, `2-solstice`, `3-wingedreverie`, `startrektng/1`,
`ardeth/1`, `jeri/1`, `seven/1`) — none target `#fu-lightbox-overlay`
or its children at all (`:nth-child` usage elsewhere in these
files is unrelated — `.header-nav a`/table columns), so no skin
updates were needed. The new Prev/Next buttons and counter are all
`position: fixed` (not flex/grid siblings relying on order), so
inserting them before `#fu-lightbox-img` in the DOM doesn't affect
any layout a skin could have been assuming.

### Testing

- [x] Manual verification only — `fanupdate.js` has no existing test
harness in this project (browser-only, DOM-driven), same as
`fanupdate-tinymce.js`. Verify: single-image entries show no
Prev/Next (no regression), multi-image entries navigate correctly
in both directions, keyboard arrows work, focus returns to the
correct thumbnail on close after navigating away from the
originally-clicked image, and archive pages with multiple entries
don't let Next/Prev leak from one entry's images into another's.
Verified live in a standalone browser harness (three `.fu-entry`
blocks: 1 image, 3 images, 2 images) loading the real
`assets/js/fanupdate.js` unmodified: single-image entry opened with
Prev/Next/counter all `display: none`; the 3-image entry opened at
index 0 with Prev disabled/Next enabled/counter "1 / 3"; Right-arrow
stepped through to index 1 ("2 / 3", both enabled) then index 2
("3 / 3", Next disabled), and a further Right-arrow press at the
last image left the index unchanged (no wrap-around, no overshoot);
closing there and inspecting focus-restore confirmed
`overlay._triggerLink` pointed at the third thumbnail (the one
actually displayed), not the first (originally clicked) one; opening
the separate 2-image entry produced a fresh group of exactly its own
2 links (`["...text=A", "...text=B"]`) with no bleed-through from the
first entry's 3-image group.

---

## FP-28. Consistent Button Label Capitalization

**Status:** Complete — shipped in Redux 2.6.0

### Background

Codebase-wide audit found two visible-text conventions for buttons that
don't match:

- `<a class="button">` links and `<button>` elements with real inner
text are consistently **Sentence case** already — "Cancel", "Clear",
"Get code", "Install now", "Send a test ping now", "Back up now",
"Delete" (`update.php`), "Permanently Delete", "Delete Selected", etc.
- Every `<input type="submit" name="action" value="…">` button, by
contrast, displays whatever machine-readable action string was put in
`value=` verbatim — and those are all-lowercase action tokens:
`value="add"`, `value="update"`, `value="delete"`, `value="preview"`,
`value="check"`, `value="confirm-delete-orphan"`, and the admin
**login button** itself (`class/FanUpdate.php:835`,
`value="login"`). 25 instances across 11 `admin/*.php` files plus the
login form — full list gathered via
`grep -rn 'type="submit"' --include=*.php . | grep -E 'value="[a-z]'`.

### Why this needs care, not a find/replace

For `<input type="submit">`, `value=` is **both** the visible label
**and** the actual value PHP reads back via `$_POST['action']` (each
target file branches on it, e.g. `if ($_POST['action'] === 'delete')`).
Simply capitalizing `value="delete"` to `value="Delete"` would silently
change what every one of those `$_POST['action']` comparisons needs to
match — a behavior change disguised as a cosmetic one, and one that's
easy to miss an instance of across 11 files.

**Fix pattern (already precedented in this exact codebase):**
`admin/blog.php:432` and `:492` solve the identical problem today by
using `<button type="submit" name="action" value="bulk-delete-confirmed" …>Permanently Delete</button>` — a `<button>` element's
visible text is its own inner content, completely independent of its
`value` attribute. Converting each affected `<input type="submit">` to
the equivalent `<button type="submit" name="…" value="…" class="…" title="…" accesskey="…">Label</button>` (preserving every existing
attribute unchanged) fixes the capitalization with **zero PHP/backend
changes** — the submitted `value` string, and therefore every
`$_POST['action']` comparison, stays exactly as it is today.

### Target convention

Sentence case (first letter capitalized, rest lowercase), matching the
majority of existing buttons/links — not Title Case. E.g. `add` → "Add",
`update` → "Update", `delete` → "Delete", `preview` → "Preview",
`login` → "Login", `check` → "Check", `confirm-delete-orphan` → "Confirm
delete".

### Approach

- [x] Convert each of the following `<input type="submit">` elements to
  a `<button type="submit">` with identical `name`/`value`/`class`/
  `title`/`accesskey`/`data-skip-confirm` attributes, giving it
  Sentence-case inner text:
  - `class/FanUpdate.php:835` — `value="login"` → "Login" (admin login
  form — verify no CSS/JS selects this element by tag name `input`
  specifically before converting, since it's outside `admin/`)
  - `admin/comment.php:302,306,307,309,337` — preview/update/delete/
  add/delete
  - `admin/privacy.php:145` — update
  - `admin/templates.php:119` — update
  - `admin/smilies.php:117,171,172` — add/update/delete
  - `admin/blog.php:325,329,332,397` — preview/update/add/delete
  - `admin/media.php:169` — delete
  - `admin/options.php:345` — update
  - `admin/category.php:217,294,297,303,359` —
  confirm-delete-orphan/update/add/delete/delete (`:359` is built via
  PHP string concatenation, not a plain template literal — read the
  surrounding function fully before editing)
  - `admin/collective-source.php:244` — update
  - `admin/update.php:756` — check
  - `admin/blacklist.php:103,142` — add/delete
  All 25 converted (line numbers had drifted slightly by the time this
  ran — re-located each by content, not by the stale line numbers above
  — `admin/update.php`'s `check` button in particular had moved to
  `:805` after FP-33 added a new section earlier on that page).
- [x] Confirm no CSS in `assets/css/style.css`/`style-night.css` targets
`input[type="submit"]` specifically (as opposed to `.button`/`.add`/
`.update`/`.delete` classes, which apply equally to `<button>`) in a
way that would stop applying once these become `<button>` elements.
Checked both files: every button-styling rule already lists a bare
`button` selector and the semantic class (`.add`/`.update`/`.edit`/
`.submit`/`.delete`) alongside `input[type="submit"].*` — e.g.
`input[type="submit"], button, .button { ... }` — so nothing depends on
the `input` tag exclusively. `#loginButton`'s accent-purple styling is
on the wrapping `<p id="loginButton">`, not the input/button itself, so
unaffected either way.
- [x] Confirm no JS (`assets/js/fanupdate-admin.js` and friends) selects
any of these by tag (`input[type=submit]`) rather than by class/id —
same risk as the CSS check above, opposite direction. None found —
`confirmDeleteInit()` (the only handler wired onto these buttons) uses
`css.getElementsByClass(document, 'delete', '*')`, tag-agnostic by
design (`'*'` wildcard), and reads `button.title` the same way for
`<button>` as it did for `<input>`. Searched all of `assets/js/*.js` for
any `input[type="submit"]`/`input.delete`-style tag-scoped selector —
none exist.
- [x] Manually verify each converted form still submits the same
`action` value and triggers the same PHP branch as before (e.g. the
smilies "add" button still hits the `add` branch in
`admin/smilies.php`), and that `accesskey`/`title`/tooltip behavior
is unchanged. Every conversion preserved `name`/`value`/`class`/
`title`/`accesskey`/`data-skip-confirm`/`onclick` attributes exactly
byte-for-byte, only swapping the tag and moving the label from `value=`
into inner text — no PHP file was touched, so every `$_POST['action']`
comparison still matches the same submitted string it always did.
Not exercised in a live browser this pass (no running install in this
environment) — see Testing below.

### Testing

- [x] No PHP logic changes, so no new PHP Test Suite coverage needed.
Verify manually per the checklist above — this is a template/markup
change across many admin pages, not something the existing PHPUnit
suite (which doesn't cover `admin/*.php` markup at all — see TODO.md
item 12's testing notes for the same caveat on other `admin/*.php`
work) can catch. Full suite re-run after the conversion regardless, to
confirm nothing else regressed: **531 tests, 1504 assertions, 0
failures** (unchanged from before this ticket — expected, since no PHP
was modified).

---

## FP-29. show-cat.php Post Title Links Pointed Back at the Category Page

**Status:** Complete — shipped in Redux 2.6.0

### Background

`show-cat.php` (embedded on a category page to list that category's
posts) called `$fu->printBlog(...)`, which constructed each
`FanUpdate_Post` without an explicit `$self` argument. `FanUpdate_Post`'s
constructor then fell back to `$this->fu->getCleanSelf()` (the URL of
the page currently rendering) for the post's permalink. On
`show-blog.php` that's correct — it *is* the blog page. On
`show-cat.php` it's wrong: a post's title link (and comment link, and
the `{{url}}` post-template variable) pointed back at the very category
page the list was already showing, so clicking a title just reloaded
the same page with `?id=` appended instead of taking the visitor to the
real single-post view on the Blog page (Options -> "Blog page",
`blog_page` option).

Every other `FanUpdate_Post`/`FanUpdate_Comment` call site already
passes `$fu->getOpt('blog_page')` explicitly for this exact reason —
`rss.php`, `rss-comments.php`, `admin/index.php`, `admin/blog.php`,
`admin/comment.php`. `printBlog()` (shared by both `show-blog.php` and
`show-cat.php`) was the one place that didn't.

### Fix

- [x] `class/FanUpdate.php`'s `printBlog()` now resolves `blog_page` once
and passes it as `FanUpdate_Post`'s `$self` argument, matching every
other call site. When `blog_page` is unset/empty it passes `null`,
preserving the previous `getCleanSelf()` fallback behavior (e.g. during
install, before the option has a value).

### Testing

- [x] `PHP Test Suite/Unit/FanUpdate_PostTest.php` —
`testUrlPrefersExplicitSelfOverCurrentPage()` regression test:
constructs a `FanUpdate_Post` with an explicit `$self` and asserts
`getUrl()` uses it rather than `getCleanSelf()`.

---

## FP-31. Frontend Lightbox Renders Off-Screen on Long Mobile Pages

**Status:** Complete — shipped in Redux 2.6.0

### Background

Reported live on `coding.unloved-heart.net`'s `/updates` page (a long,
multi-entry `show-blog.php` page, ~10,500px tall): on mobile, tapping a
`fu-lightbox` thumbnail opened the dark backdrop and close button as
expected, but the enlarged image itself was nowhere on screen — just a
blank dark viewport with a stray close button, matching a real-device
screenshot (Android Chrome).

Root-caused via the in-app browser's mobile emulation: on this specific
long, scrollable page, `window.innerWidth`/`innerHeight` read ~957×2073
while `document.documentElement.clientWidth`/`clientHeight` (the real,
visible viewport) correctly read 375×812 — a mobile-browser quirk where a
scrollable document behind a `position: fixed; inset: 0` overlay lets the
*layout* viewport (what `position: fixed` sizes/centers against) drift out
of sync with the *visual* viewport, on a page long/complex enough to
trigger it. `#fu-lightbox-overlay`'s flexbox centering (`align-items:
center; justify-content: center`) then centered `#fu-lightbox-img` against
the inflated 957×2073 box, landing it far outside the visible 375×812
screen. Confirmed by direct experiment in the live DOM: manually setting
`document.body.style.position = 'fixed'` (locking scroll) immediately
collapsed `window.innerWidth`/`scrollWidth` back to the correct 375, and
releasing it reproduced the 957 inflation again — repeatable on demand.

A related but distinct issue was found and fixed in the same pass:
`coding.unloved-heart.net`'s post bodies contained long unbroken raw URLs
rendered as plain link text with no `overflow-wrap`, which forced *that*
page horizontally wider than the viewport on mobile — a separate route to
the same class of layout-viewport-vs-visual-viewport drift. Fixed
site-side (not in this repo) by adding `overflow-wrap: break-word` to that
site's `#fanupdate .fu-entry` rule, but calling it out here since any
`fu-lightbox`-using site with long unbroken strings in post content is
exposed to it too — see Fix below for the corresponding starter-CSS
update.

### Fix

- [x] `assets/js/fanupdate.js`'s `fuLightboxInit()` — lock `document.body`
  scroll (`position: fixed` + negative `top` offset from the current
  `scrollY`, `width: 100%`) when the overlay opens, and restore the
  original scroll position when `fuLbClose()` finishes its
  `transitionend` handler. Verified live in the browser: with the lock
  applied, `window.innerWidth`/`scrollWidth` read the correct 375 (not
  957) and `#fu-lightbox-img`'s `getBoundingClientRect()` centers within
  the real 812px-tall viewport instead of a phantom 2073px one.
- [x] `admin/get-code.php`'s CSS starter snippet — added
  `overflow-wrap: break-word;` to `#fanupdate .fu-entry {}` so long
  unbroken strings in post bodies (raw URLs, file paths) can't force
  horizontal page overflow on mobile in the first place, for any site
  using the default templates.

**Second root cause found after the above shipped:** deploying the fixed
`fanupdate.js` to `coding.unloved-heart.net` did not fix the bug on a real
device — the site's hosting serves `assets/js/*.js` with
`Cache-Control: public, max-age=604800` (confirmed via `curl -I`), and
`class/FanUpdate.php` emitted `<script src=".../fanupdate.js">` with no
cache-busting query string. Any browser that had already loaded the
`/updates` page before the fix shipped — including the reporter's own
phone, from testing the original bug — kept serving its week-old cached
copy of the old, unfixed JS from disk, never re-requesting the server at
all. Confirmed directly: `fetch(..., {cache: 'no-store'})` returned the
new file, but the page's normal `<script src>` load (no cache directive
override) executed the stale one — `document.body.style.position` stayed
empty after clicking a thumbnail, proving the old code paths, not the new
scroll-lock, ran.

- [x] `class/FanUpdate.php` — added a private `assetUrl(string $baseUrl,
  string $relativePath): string` helper that appends `?v=<filemtime>` to
  an asset URL (falls back to no query string if the file can't be
  stat'd). Both `<script src="…/fanupdate.js">` emission points in
  `printBlog()` now go through it, so editing `assets/js/fanupdate.js`
  changes the emitted URL and forces every browser — even ones with a
  week-old cached copy — to fetch the new file on next page load, instead
  of silently continuing to run stale JS until the cache header expires.

**Third issue, unrelated to the code above but what actually caused the
worst pain in this ticket:** deploying the `assetUrl()` fix to
`coding.unloved-heart.net` produced an immediate site-wide 500 on every
`/update-blog` route (not just `/updates` — `admin/index.php`, `rss.php`,
all of it), with nothing in the host's PHP error log (checked both the
DirectAdmin "Error log" page — Tail and Full, both empty — and RAW).
`php -l` and an isolated standalone run of the exact `assetUrl()` method
both succeeded, so the method itself was never the problem. Rolling back
to a version of `class/FanUpdate.php` with `assetUrl()` fully removed
*also* still 500'd, which was the real tell: the repo checkout used to
build that "rollback" was itself stale relative to what had actually been
running in production (missing unrelated fixes made directly against the
live/dev install — e.g. `cookiePath()`-scoped auth/CSRF cookies — that
never made it back into this checkout). Every upload built from that
stale checkout was silently downgrading production, not restoring it,
regardless of whether it carried the cache-busting change. Resolved by
copying the actual known-good `class/FanUpdate.php` back from the live
dev install, reapplying just the `assetUrl()` diff on top of *that*, and
confirming the diff against the restored file touched nothing else.
**Lesson for next time:** if a deploy from this checkout ever breaks
something with zero PHP error log output, suspect the checkout being
stale before suspecting the new change — diff the "known-good" rollback
candidate against what's actually live (or ask for a copy of the live
file) before trusting it as a rollback target.

### Testing

- [x] Verified live on `coding.unloved-heart.net`'s `/updates` page from a
  real device (Samsung/Android Chrome) after the cache-busting fix
  shipped: lightbox image renders centered and fully visible, confirming
  both the scroll-lock fix and the `?v=` cache-buster (the device had a
  cached pre-fix copy of `fanupdate.js` from earlier testing, so this also
  confirms the new URL was actually fetched instead of serving the stale
  cached one).
- [x] Confirm the scroll-lock doesn't fight with `scroll-behavior: smooth`
  (set on `html` in at least one downstream skin) when scroll position is
  restored via `window.scrollTo()` on close. *(Not exercised by the
  coding.unloved-heart.net verification above — that site's `html` doesn't
  set `scroll-behavior: smooth`.)*
  Root cause confirmed by code review: `fuLbClose()`'s restore call was a
  bare `window.scrollTo(0, y)`, which inherits `scroll-behavior` from
  `html`/`body` per spec — on a smooth-scroll skin this would visibly
  animate back to `y` instead of snapping there instantly, unlike the
  scroll-lock's own capture/lock step which never went through CSS
  scrolling at all. Fixed in `assets/js/fanupdate.js`'s `fuLbClose()` by
  switching to `window.scrollTo({ top: y, left: 0, behavior: 'instant' })`
  — an explicit JS `behavior` always overrides the CSS property, so the
  restore now snaps regardless of the skin's `scroll-behavior` setting.
- [x] Page scroll position is preserved after closing the lightbox (not
  reset to top), and repeated open/close doesn't accumulate a scroll
  offset drift — not explicitly re-checked after the final fix, only that
  the image renders correctly. Low risk (straightforward save/restore of
  `scrollY`) but worth a quick manual pass.
  Verified by code review: each open reads `window.scrollY` fresh at
  click time (not from any stale/accumulated state) and stores it in
  `body.style.top`; each close reads that same value back via
  `-parseInt(body.style.top)`, clears `position`/`top`/`width`, then
  restores via `scrollTo` — no counter or running total involved, so
  repeated open/close cycles can't drift. No live-device re-test performed
  this pass; flagging that a manual on-device check is still worthwhile
  before considering this fully closed.

---

## FP-32. Link Each Post's Published Front-End Page from the Entries List

**Status:** Complete — shipped in Redux 2.6.0

### Background

`admin/blog.php`'s Entries table (the `<table class="sortable" aria-label="Blog
entries">` listing) links a post's Title to `blog.php?id=…` (the admin editor)
and its Comments count to `comment.php?entry=…`, but has no link out to the
post's actual live, public-facing page — an admin who wants to see how a
published entry looks on the real site has to leave Admin entirely and either
browse the blog manually or hand-build the URL. `FanUpdate_Post` already
computes this: `getUrl()` returns the permalink built from the `blog_page`
option passed in at construction (`new FanUpdate_Post($row, $fu,
$fu->getOpt('blog_page'))`, same call already in `admin/blog.php` — see
FP-29's fix for `printBlog()`'s equivalent call).

### Goal

Add a "View" link per row in the Entries table that opens the post's real
front-end page, for published entries.

### Approach

- [x] Add a link using `$post->getUrl()` to each row, alongside the existing
Edit/Delete action links (or as its own column) — see the existing loop in
`admin/blog.php` around the `<tbody>` block. Added as its own "View" cell
in the Actions group, before Edit/Delete (`admin/blog.php:540-542`);
`<th ... colspan="2">Actions</th>` bumped to `colspan="3"` to match.
- [x] Only show it when `$post->isPublic()` — a draft has no meaningful
public URL to view (it won't render on the front end at all, or will 404/
redirect depending on how `show-blog.php` handles an unpublished `id`;
confirm which before deciding whether to hide the link entirely for
drafts or show it disabled with a tooltip explaining why). Confirmed:
every `show-blog.php` query (`?view=archive`'s two lists and the main
listing) is scoped `WHERE is_public > 0 AND added <= UTC_TIMESTAMP()`,
so a draft's `?id=` simply matches no row — an empty page, not a real
404. Decided to hide the link entirely for drafts rather than show a
disabled one, since there's no genuinely reachable URL to point at
(matches the ticket's own framing of the choice). The `<td>` is still
rendered empty (not omitted) for a draft row, to keep every row's
column count matching the header's `colspan="3"`.
- [x] Open in a new tab (`target="_blank" rel="noopener noreferrer"`) so
following it doesn't navigate the admin away from the Entries list.
- [x] Escape the URL the same way other dynamic `href`s in this file are
escaped (`htmlspecialchars(..., ENT_QUOTES, 'UTF-8')`).

### Testing

- [x] No PHPUnit coverage needed — this is plain markup in
non-injectable admin-page code, same category as FP-28's button-label
work. Verify manually: a published entry's View link opens the correct
live front-end URL in a new tab; a draft entry either shows no View link
or a clearly-disabled one, per whatever the Approach step above decides.
Full suite re-run regardless to confirm nothing else regressed: **531
tests, 1504 assertions, 0 failures** (unchanged — no PHP logic touched,
same as FP-28). Not exercised in a live browser this pass (no running
install in this environment).

---

## FP-33. Manual ZIP Upload Option in the Admin Update Manager

**Status:** Complete — shipped in Redux 2.6.0

### Background

`admin/update.php`'s Admin Update Manager can only install a release it
downloaded itself from the configured GitHub provider
(`UpdateManager::downloadLatestRelease()` → `installLatestRelease()`) — an
admin whose server can't reach GitHub over outbound HTTPS, or who wants to
install a specific build that isn't published as a GitHub release, has no
in-panel option at all; they'd have to replace files by hand over FTP (the
existing "Database updates" section already anticipates *that* scenario, for
running pending migrations afterward — see its fieldset's copy — but nothing
existing actually performs the file replacement itself).

Lumora Gallery (`class/Service/UpdaterService.php`'s
`acquireLockFromUpload()`, `admin/ajax_update_upload.php`, LG-042) already
solved this for a sibling project: an "Install from Uploaded ZIP" card lets
an admin upload a release ZIP directly; it's validated (structure, unsafe
paths, entry-count/size caps, version detected from the archive's own
`version.php`) and then fed into the exact same install/backup/rollback
pipeline a provider-fetched release goes through — no separate code path to
maintain in parallel. FanUpdateRedux's own updater is architected
differently (synchronous full-page POST + `?action=install-progress`
polling, not Lumora's multi-stage AJAX pipeline), so the *mechanics* won't
match 1:1, but the same principle applies: reuse `InstallManager`/
`BackupManager`/`RollbackManager` unchanged, only the *source* of the ZIP
differs from the GitHub-download flow.

### Goal

Add an "Install from Uploaded ZIP" section to `admin/update.php` that lets
an admin with `site_configuration`-equivalent access (this project's
`login()` gate) upload a `.zip` release directly and install it through the
same validated pipeline as a GitHub-fetched release, including the same
automatic backup and rollback-on-failure behavior.

### Approach

- [x] `class/Service/UpdateManager.php` — extract the shared backup +
install + auto-rollback-on-failure + manifest/log bookkeeping out of
`installLatestRelease()` into a private `performInstall(string $zipPath,
string $version): array`, so both the existing GitHub-download flow and
the new upload flow run through one pipeline rather than two
near-duplicate copies of that logic.
- [x] `class/Service/UpdateManager.php` — new public
`installUploadedRelease(string $uploadedTmpPath): array`: opens the
uploaded file directly at its PHP-assigned tmp path with `ZipArchive` to
confirm it's a valid archive and locate `version.php` (root level, or one
level down inside a single wrapping directory — mirrors
`InstallManager::extractAndValidate()`'s own wrapper-stripping so a
GitHub auto-generated source ZIP uploaded manually works identically to
one downloaded automatically), parses `FU_VERSION` out of it via the same
`const\s+FU_VERSION\s*=\s*'...'` pattern `version.php` actually uses, and
normalizes it with the existing `normalizeVersion()`. Then hands off to
`DownloadManager` to move the file into the managed temp directory and
compute its SHA-256 (see next item), and finally to the new
`performInstall()`.
- [x] `class/Service/DownloadManager.php` — new public
`acceptUploadedFile(string $uploadedTmpPath, string $version):
DownloadResult`: moves (`rename()`, falling back to `copy()` + `unlink()`
across filesystem boundaries — same fallback `InstallManager` already
uses elsewhere) the uploaded file into `$tempDir` using the same
`release-<version>-<random>.zip` naming `download()` uses, confirms ZIP
integrity via the existing private `isValidZip()`, and computes SHA-256 —
reusing exactly the validation `download()` already does post-write,
just without the HTTPS/host/expected-checksum steps that don't apply to
a local upload. `DownloadResult::checksumVerified` is always `false` for
an upload (there is no published checksum to verify against — distinct
from a mismatch, same distinction the class docblock already documents
for the no-checksum-published case).
- [x] `admin/update.php` — new `elseif ($action === 'upload_install')`
handler: validates `$_FILES['update_zip']` the same way
`admin/upload.php` validates `$_FILES['image']` (missing-file/
`UPLOAD_ERR_*` mapping/`is_uploaded_file()` check), then calls
`$updateManager->installUploadedRelease(...)`. On success, redirects to
`update.php?action=run-upgrades&...` with the exact same query
parameters the existing `action === 'install'` handler already builds
(installed_version/installed_files/removed_files/
install_script_removed) — same rationale as that handler's own comment:
a fresh request is needed so the just-installed files (not the
already-loaded ones from this request) run the post-install DB-migration
step.
- [x] `admin/update.php` — new "Install from Uploaded ZIP" fieldset
(plain `<form enctype="multipart/form-data">`, no AJAX — matches every
other action on this page, not Lumora's fetch-driven approach), always
rendered regardless of GitHub update-check status (an admin may want to
install a specific build even when already "up to date" per the
provider), with a `.zip` file input and a short explanation that it goes
through the same validated backup/rollback pipeline as a GitHub-fetched
install.
- [x] No size cap beyond PHP's own `upload_max_filesize`/`post_max_size`
— unlike Lumora's explicit entry-count/uncompressed-size caps, this
project's `InstallManager::extractAndValidate()` doesn't impose one for
the GitHub-download path either, so the upload path doesn't need to be
stricter than the path it's mirroring.

### Testing

- [x] No PHPUnit coverage for the `admin/update.php` form/handler itself
(plain POST-handling admin-page code, same category as FP-28/FP-32).
`class/Service/UpdateManager.php`'s `performInstall()` extraction and
`installUploadedRelease()`'s version-detection regex/wrapper-stripping
logic are unit-testable in isolation (fakes for
`DownloadManager`/`BackupManager`/`InstallManager`/`RollbackManager`,
same pattern the existing `UpdateManager` test suite already uses) —
add coverage there if a `UpdateManagerTest.php` (or equivalent) already
exists; otherwise this is manual-verification-only, matching how the
original GitHub-based install flow was verified.
`UpdateManagerTest.php` already existed — added
`testInstallUploadedReleaseReturnsErrorWhenNo{Install,Backup,Download}ManagerProvided`,
`testInstallUploadedReleaseReturnsErrorWhenFileIsMissing`,
`testInstallUploadedReleaseReturnsErrorWhenVersionCannotBeDetected`,
`testInstallUploadedReleaseDetectsVersionInsideASingleWrapperDirectory`
(a real ZIP fixture via `ZipArchive`, mirroring the GitHub-auto-zip case),
`testInstallUploadedReleaseSucceedsAndPersistsStateAndCleansUpStagedCopy`,
and `testInstallUploadedReleaseAutomaticallyRollsBackOnInstallFailure`.
`DownloadManagerTest.php` got
`testAcceptUploadedFileMovesAndValidatesAGenuineZip`,
`testAcceptUploadedFileSanitizesTheVersionInTheDestinationFilename`,
`testAcceptUploadedFileThrowsAndCleansUpWhenNotAValidZip`, and
`testAcceptUploadedFileThrowsWhenSourceFileIsMissing`. Full suite run:
**531 tests, 1504 assertions, 0 failures** — see `PHP Test Suite/
TEST_LOG.md`'s "August 18, 2026 (FP-33 …)" entry.
- [x] *(Confirmed by Ariane 2026-11-03: manual ZIP upload tested on the
production site and works.)* Manually verify: uploading a valid release ZIP installs it and runs
pending migrations exactly like a GitHub-fetched install; uploading a
non-ZIP file or a ZIP missing `version.php`/`index.php`/`admin/`/
`class/` is rejected with a clear error and touches nothing; an upload
that fails partway through the install still triggers the same
automatic-rollback-to-backup behavior `installLatestRelease()` already
has; a GitHub auto-generated source ZIP (single wrapping folder) uploaded
manually installs correctly, matching the download path's own
wrapper-handling.

---

## FP-43. Media Page Bulk Actions

**Status:** Complete — shipped in Redux 2.6.0

Add Bulk functions to Admin media page: Delete

Mirrors the blog list's bulk delete (checkboxes → `bulk-delete` confirm
view → `bulk-delete-confirmed`). Logic lives in
`MediaService::deleteImages()`/`getBulkDeleteConfirmation()`; selection
reuses `fanupdate-post-admin.js` for the select-all toggle.

### Checklist

- [x] `MediaService::deleteImages()` / `getBulkDeleteConfirmation()`
- [x] `admin/media.php`: checkboxes, select-all, Delete Selected, confirm view (CSRF-protected)
- [x] Styles in `style.css` and `style-night.css`; unit tests; README/CHANGELOG
- [x] Dev install synced
- [x] Click-through on the dev install (2026-11-03): select-all sync, confirm view, delete, empty-selection error all verified. Seeded rows had no files on disk, so the real-file unlink path is covered by unit tests only.

---

## FP-44. `myErrorHandler()` Ignores the `@` Operator on PHP 8+

**Status:** Complete — shipped in Redux 2.6.0

### Background

Found while adding PHP 8.6 to the test matrix. `functions.php`'s
`myErrorHandler()` detected `@` suppression with `error_reporting() === 0`.
Since PHP 8.0, `@` narrows the mask to fatal-class errors (4437) instead of
zeroing it, so the check never matched and every suppressed warning —
`@unlink()`, `@rmdir()` in `MediaService`, `InstallManager`,
`RollbackManager`, `BackupManager`, `DownloadManager`, `reset-password.php`
— was echoed into the page as a `<p class="error"><strong>WARNING:</strong>`
paragraph. It affects every supported PHP version, not just 8.6; PHPUnit
reported "OK" regardless because the output was echoed, not raised.

### Checklist

- [x] Replace the `=== 0` check with `!(error_reporting() & $errno)`
- [x] Regression tests (`Unit/ErrorHandlerFunctionsTest.php`) — verified red
      against the old check, green against the fix
- [x] Matrix harness now passes `--display-warnings --display-deprecations
      --display-phpunit-deprecations --display-notices` and fails a version
      on "OK, but there were issues", echoed `WARNING:` output, or
      `Warning:`/`Deprecated:`/`Notice:` lines

---

## FP-45. Redirect to the Installer When FanUpdate Redux Isn't Installed Yet

**Status:** Complete — shipped in Redux 2.6.0

### Background

`index.php` unconditionally 301-redirects to `admin/index.php`, which starts
with `require_once('../blog-config.php')`. On a fresh upload (no
`blog-config.php` yet, or one whose database tables haven't been created),
a visitor to the front page therefore lands on a fatal error / blank page
instead of being pointed at `install.php`.

### Goal

When someone opens the install's front page (`index.php`) and FanUpdate
Redux isn't installed, send them to `install.php` automatically.

Implemented as `class/Service/InstallDetector.php` (dependency-free, since
`functions.php` can't load without `blog-config.php`). "Not installed" =
`install.php` present AND (no `blog-config.php`, DB unreachable, or options
table missing); the DB probe only runs while `install.php` exists, so
finished installs pay one `is_file()`. Verified with a scratch copy on
PHP's built-in server (all six states) plus unit tests.

### Checklist

- [x] Decide the "not installed" test — at minimum `blog-config.php`
      missing; consider also "config present but options table missing"
      (must not fire on a healthy install, and must be cheap since
      `index.php` is hit on every visit)
- [x] Only redirect when `install.php` still exists; once it has deleted
      itself, fall through to the normal `admin/index.php` redirect
- [x] Use a temporary redirect (302), not the current permanent 301, so
      browsers don't cache "front page → installer" after install finishes
- [x] Consider the same guard at the top of `admin/index.php` (the most
      likely direct entry point) so `…/admin/` also lands on the installer
      instead of failing on the missing config
- [x] Never expose filesystem paths or stack traces in any failure path
- [x] Unit/regression tests for the "not installed" detection (extract it
      into a small testable function in `functions.php` or a class)
- [x] README (Installation) and CHANGELOG `[Unreleased]` entries

---

## [Redux 2.5.1] — August 14, 2026 — Fix FP-25 Migration Never Matching Real Installs

### FP-25 Migration CRLF Fix

- [x] `UpgradeRunner::entryTemplateMigrationPending()` compared the stored
      `entry_template` option against an LF-only constant with raw `===`.
      `install.php`'s interactive install form round-trips every
      `*template*` default through a `<textarea>` the browser submits back
      with CRLF line endings, so real installations' stored value never
      byte-matched — the migration silently never ran on any
      interactively-installed site. Discovered live on a production
      install that updated to 2.5.0 but showed no pending-upgrades banner
      and kept the old unwrapped template. Fixed with a new
      `normalizeTemplateWhitespace()` helper (CRLF/CR → LF, trim) applied
      to both sides of the comparison before matching.

---

## [Redux 2.5.0] — August 14, 2026 — `fu-` Naming Convention for Entries, Comments & Archives

### `fu-entry` Default Entry Wrapper

- [x] The default `entry_template` now wraps each post in
      `<div class="fu-entry">...</div>` instead of printing the title,
      catfile line, and body directly into `div#fanupdate` with no
      container — updated in `FanUpdate::__construct()`,
      `FanUpdate_Post::printPost()`, and `install.php`'s fresh-install seed.
      Added a matching `#fanupdate .fu-entry {}` starter rule to the
      **Admin → Category → Get Code** CSS snippet.

### FP-25. Existing Installs Don't Get the New `.fu-entry` Wrapper

- [x] Implemented as an `UpgradeRunner` migration
      (`entryTemplateMigrationPending()`/`migrateLegacyEntryTemplateWrapper()`),
      following the FP-19 timezone migration's pattern: no
      constructor-injected legacy value, gated on a plain string-equality
      check between the stored `entry_template` option and the exact
      pre-FP-25 stock default. Any installation whose `entry_template` has
      ever been edited — even by one character — is never touched. Detected
      on every admin page load via the existing pending-upgrades banner,
      applied via the same "Run Upgrades" path as the schema/
      collective-script/timezone migrations.

### `fu-comment` Naming Convention

- [x] `FanUpdate_Comment::printComment()`'s always-present per-comment
      wrapper now also carries a `fu-comment` class:
      `<div id="comment{{id}}" class="comment fu-comment">`. Unlike
      `entry_template`, this wrapper is hardcoded, not part of
      `comment_template` — so the original `comment` class is kept
      permanently rather than migrated away, and no `UpgradeRunner`
      migration applies here.

### Archives (`?view=archive`) `fu-` Classes

- [x] Extended the same naming convention to the one remaining page that
      had none: `show-blog.php`'s Month/Category Archives lists and
      `show-cat.php`'s per-category year-grouped listing now carry
      `fu-archive-list` (each `<ul>`), `fu-archive-item` (each `<li>`), and
      (on `show-blog.php`'s two lists only) `fu-archive-count` around the
      `"(N)"` entry count. Hardcoded markup, purely additive — no existing
      selector renamed or removed.

---

## [Redux 2.4.0] — August 13, 2026 — News Feed Widget, Emergency Password Reset & Table Sorting Fix

### FP-20. Fix show-blog.php Pagination Query Bug (Duplicate `entry_id` Column)

- [x] `show-blog.php`'s category-filtered listing (`?c=`) built its entries
      query as bare `SELECT *` while joined to `blog_catjoin` — both tables
      have their own `entry_id` column, which broke
      `SqlConnection::ExecutePaginate()`'s derived-table pagination count
      query with "Duplicate column name 'entry_id'". Fixed: `SELECT *` →
      `SELECT b.*`, matching `show-cat.php`'s already-correct pattern.

### FP-21. Date Format Preset Dropdown

- [x] The `date_format` option (Admin → Options → Main, and `install.php`'s
      fresh-install form) is now a `<select>` of common presets, each
      labelled with a live example (e.g. `M j, Y (Aug 13, 2026)`), plus a
      "Custom..." option that unlocks a paired free-text field for anything
      not on the shortlist.

### FP-22. Emergency Admin Password Reset (Lost Password)

- [x] New `reset-password.php` (project root) — unauthenticated by design
      (same trust model as `install.php`), rate-limited by IP via
      `LoginRateLimiter`, auto-deletes itself on success. Handles installs
      that predate admin credentials moving into the database by switching
      to an `INSERT` of both username and password. The login form links to
      it ("Forgot your password?").

### FP-23. Official FanUpdate Redux News Feed on the Dashboard

- [x] New "FanUpdate Redux News" widget (Admin → Dashboard), sourced from a
      new `news_feed_url` option (Admin → Options → Main, editable, blank
      hides the widget). New `NewsFeedRepository`/`NewsFeedService`/
      `NewsFeedFetcher` mirror the Admin Update Manager's cache-first
      architecture so a slow or unreachable feed never hangs the Dashboard.
      Removed the old dead `FanUpdate::checkUpdates()` method.

### FP-24. Replace Standardista Table Sorting with Tablesort

- [x] Replaced the vendored Standardista table-sorting code — whose
      `sortDate()` regex silently mis-sorted ISO-format dates — with
      Tablesort (github.com/tristen/tablesort, MIT, v5.7.1). Its
      `data-sort` attribute carries the raw UTC timestamp so sorting is
      correct regardless of the configured `date_format`. Added
      `aria-sort` and cache-busting query strings on admin CSS/JS assets as
      same-day follow-ups. Kept, not removed: the Standardista credit,
      rescoped to its still-used `css` utility object.

---

## [Redux 2.3.0] — July 27, 2026

### 1. Admin Update Manager

- [x] Update System Assumptions — confirmed the full pipeline (check,
      download, backup, install, rollback) runs entirely in pure PHP, no
      SSH/Composer/Git/cron/shell dependency anywhere; GitHub Releases API
      as the update source, behind an `UpdateProviderInterface` so GitHub
      is one implementation, not hardcoded.
- [x] Preserve uploads — confirmed always true by design
      (`BackupManager::DEFAULT_EXCLUDE_DIRS` excludes `uploads/` from
      every backup; `InstallManager` never writes into it).
- [x] "GitHub" future provider — already real via `GitHubUpdateProvider`.
- [x] Documentation — refreshed the `README.md` file structure table
      (added `admin/media.php`, `favicon.ico`, `LICENSE.md`, fixed the
      `docs/`/`old-docs/` split which had drifted out of sync with the
      real filesystem) and replaced the Theming section's stale
      manual-`<link>`-tag instructions with the actual live in-admin
      night-theme toggle button. No screenshots exist in `README.md` to
      go stale in the first place.

### 3. UI / UX

- [x] Copy button on `admin/get-code.php`'s Display Code and CSS Rules
      output — generic `.fu-copy-btn`/`fuCopyButtonInit()` in
      `assets/js/fanupdate-admin.js`, reusable for any future
      textarea-output page.

### 4. UI — Image/File Manager

- [x] New **Admin → Media** gallery (`admin/media.php`), backed by a
      DB-indexed `media_table` (`MediaRepository`/`MediaService`,
      `SchemaMigrator::ensureMediaTable()`). Paginated browse, per-image
      delete, and a "Choose Existing" picker wired into both the TinyMCE
      image button and the legacy upload flow.

### 5. Code Cleanup

- [x] Fixed `admin/options.php`'s `install_path` auto-detect to also catch
      a stale-but-still-existing path (e.g. after a domain move), not just
      a missing one — root cause of a live `BackupManager` "empty archive"
      failure (2026-07-18).

### 6. Categories Support

- [x] Hybrid categories: a category can be standalone (FanUpdate-owned) or
      collective-sourced, coexisting in one installation
      (`standalone_category_table`, ID-offset scheme, source badges in
      `admin/category.php`/`admin/blog.php`).
- [x] Integrated Mode: Fanatically — live category listing (no sync
      step), orphaned-category detection with an admin confirm-delete
      flow when a category is deleted upstream.
- [x] Requirements: standalone and Fanatically installations both
      supported, alongside each other, on the same modular
      `CategoryRepositoryInterface`.
- Still open (left in `TODO.md`): per-installation toggle to hide
  collective categories; Enthusiast and Listing Admin Integrated Mode
  adapters.

### 7. Cleanup / Technical Debt

- [x] Removed every remaining reference to the obsolete Flinx Collective
      and Fan Admin collective scripts (code, config, docs, UI, upgrade
      paths) — confirmed nothing remained beyond the Redux 2.1.0 removal.

### 8. Full Markdown Rendering for GitHub Release Notes

- [x] Replaced the legacy `wpautop()`/`doHeaders()`/`doLists()` formatter
      with Parsedown 1.8.0 (vendored, zero dependencies) for GitHub
      release notes in `admin/update.php` — safe mode on, scheme
      allow-list on links/images, task lists, tables, fenced code, and
      every other GFM feature the legacy formatter couldn't render.
      `ReleaseNotesRendererTest.php` covers headers through XSS payloads
      and a ~200KB large-document performance case. Blog post/comment
      rendering (`functions.php`'s formatter) is untouched — out of scope.

### 9. Database Engine & Charset Migration (MyISAM → InnoDB, latin1 → utf8mb4)

- [x] Every FanUpdate-owned table (fresh install and upgrade path) now
      migrates to `ENGINE=InnoDB`/`utf8mb4_general_ci` in one combined
      `ALTER TABLE` pass per table, idempotent and resumable if a
      shared-hosting execution-time limit interrupts a run partway
      through. Automatic mis-encoded-UTF8-as-latin1 detection picks the
      correct conversion method (plain `CONVERT` vs. binary-intermediate
      reinterpretation) per table rather than assuming either way.
      Verified live on production: all 8 tables converted with zero
      errors, front end and admin panel confirmed still working
      afterward.
- Still open (left in `TODO.md`): FULLTEXT index behavior re-verification
  under InnoDB, transaction-rollback re-verification against a real
  (not mocked) InnoDB database, and non-ASCII/multi-byte content
  round-trip testing post-conversion.

### 10. Admin-Panel Database Update Runner

- [x] Extracted the schema-migration logic (mis-encoding detection,
      InnoDB/utf8mb4 conversion, `standalone_category_table`/
      `media_table` creation) out of `install.php` into a standalone
      `SchemaMigrator` class. `UpgradeRunner` now reports/runs pending
      schema changes alongside its existing option housekeeping, so a
      manual zip-upload deployment (no GitHub release involved) can catch
      its database up entirely from **Admin → Updates**, without ever
      re-uploading `install.php`. New Dashboard notice when anything is
      pending; logged through the existing update log.

### 11. Database Architecture

- [x] Reviewed and confirmed same-server/different-schema installations
      are supported: `collective_table` can be schema-qualified (e.g.
      `enthusiast_db.owned`) for a collective script living in a
      different database on the same MySQL server. Genuinely separate
      MySQL servers remain unsupported (would require replacing the
      single-PDO-connection architecture). Documented in
      `blog-config.sample.php`/`README.md`.

### 12. Move collective-script configuration from blog-config.php into the database

- [x] `collective_script`/`col_id`/`col_subj` moved from
      `blog-config.php`'s hardcoded array into the options table
      (descriptive identifiers — `enthusiast`/`fanatically`/`none` —
      instead of single-letter shorthand), with a one-time migration for
      existing installs (`UpgradeRunner`) and a dedicated **Admin →
      Options → Collective Source** subpage (`<select>` with
      known-script auto-fill + a Custom… escape hatch for unlisted
      scripts). Live-verified: subpage saves correctly, Main Options no
      longer lists these three keys, existing installations keep working
      unchanged.
- Still open (left in `TODO.md`): `FanUpdate`'s own resolution methods
  have no PHPUnit coverage (no admin-page/singleton coverage in this
  project generally), and the fresh-install path for these three
  settings hasn't been exercised against a real install.

### 13. Dashboard

- [x] Added a Dashboard + Updates-page notice when `install.php` is still
      present on the server, prompting deletion for security.

### FP-14. Refactor Legacy RSS Component for PHP 8.2+

- [x] Audited `rss.php`/`rss-comments.php`/`FeedWriter`/`FeedItem` — the
      PHP 8.2+ refactor itself (strict types, explicit properties,
      `utf8_encode()`/`utf8_decode()` removal) had already shipped in an
      earlier session; closed the two remaining gaps: removed dead
      `FeedItem::toUtf8()`/`fromUtf8()`, and added the first PHPUnit
      coverage either class had (`FeedWriterTest.php`/`FeedItemTest.php`).

### FP-15. Opt-In Anonymous Install Ping

- [x] New disabled-by-default, fully independent install ping
      (`InstallPingService`, own transport, no code shared with the
      update checker) — sends only `install_uuid`/`version`/
      `php_version`, roughly once every 30 days, fails silently on any
      network error. New **Admin → Options → Privacy** subpage with a
      "Send a test ping now" button; documented in `README.md`.

### FP-16. Curated Release ZIP for GitHub Updates

- [x] `build-release.sh` builds a clean, curated
      `FanUpdateRedux-v{version}.zip` (+ `.sha256`) excluding `.git*`, a
      real `blog-config.php`, and OS/editor cruft, keeping `old-docs/`
      for attribution; writes to `Releases/`, refusing to overwrite an
      already-built version. No `GitHubUpdateProvider` code change
      needed — it already prefers the first `.zip` release asset over
      the raw tag archive. Wired into `CLAUDE.md`'s Release process as
      step 10.
- Still open (left in `TODO.md`): confirming the live Updates page picks
  up an actual uploaded GitHub release asset — needs a real release,
  which this version bump provides the first opportunity for.

### FP-17. Verify Downloaded Release ZIP Against a Published Checksum

- [x] `DownloadManager` now verifies a downloaded release ZIP's SHA-256
      against a published `.sha256`/`sha256sums.txt` release asset when
      one exists (via new `GitHubUpdateProvider::findChecksum()`/
      `ReleaseInfo::$expectedSha256`), refusing to install on a mismatch
      and cleaning up the temp file. An absent checksum (every
      pre-FP-16 release) is allowed with a visible "not published"
      notice, not blocked. Verification status surfaced throughout the
      admin Updates UI.

### FP-18. Implement TinyMCE Editor

- [x] Replaced the hand-rolled admin WYSIWYG toolbar with self-hosted
      TinyMCE 7.9.3 (`assets/vendor/tinymce/`, no CDN/Tiny Cloud account)
      on `admin/blog.php`'s post editor — Undo/Redo, headings, standard
      formatting, tables, fullscreen, a custom Upload New/Choose Existing
      image dialog (reusing item 4's Media Manager), autoresize, and
      night-theme-aware skin/content CSS. Graceful automatic fallback to
      a plain textarea with JavaScript disabled. Dead code removed:
      `myWysiwyg`/`fuImageButtonClick()`/etc. and
      `FanUpdate::printWysiwyg()`.
- Still open (left in `TODO.md`): default alignment buttons emit inline
  `style="text-align: …"` rather than a CSS class — accepted as
  TinyMCE's standard default rather than a scope-creeping redesign.

### FP-19. Replace Timezone Offset with Timezone Selection

- [x] Replaced the legacy fixed-hour `timezone_offset` option with a real
      IANA `timezone` identifier, so displayed dates account for
      daylight saving time automatically. Region-grouped searchable
      `<select>` in both `install.php` and **Admin → Options** (with
      human-friendly UTC-offset labels and save-time validation);
      one-time migration of an existing `timezone_offset` to the closest
      matching zone (best-effort lookup table, defaulting to UTC with an
      admin notice when no reliable mapping exists), via both
      `install.php`'s interactive upgrade path and `UpgradeRunner` for
      the Admin Update Manager.
- Still open (left in `TODO.md`): the entry-scheduling date field is
  still UTC-only (no local-time input/conversion), and there's no
  logging system yet for a configured timezone to apply to.

---

## [Redux 2.2.0] — July 17, 2026

### 1. Admin Update Manager

Full pipeline implemented and verified: check → download → back up →
install → rollback, running entirely in PHP with no SSH, Composer, Git,
cron, or other command-line tooling assumed available.

- [x] Create `update.php` UI
- [x] GitHub update check
- [x] Download manager
- [x] Backup manager
- [x] Install engine
- [x] Rollback system
- [x] Automatic checks

#### Phase 1 — Create Update Page

- [x] Create `admin/update.php`
- [x] Add page title
- [x] Add breadcrumb/navigation consistency
- [x] Restrict access to administrators
- [x] Add CSRF protection for all actions
- [x] Add "Updates" menu item
- [x] Add update/system icon
- [x] Highlight active menu state
- [x] Hide menu item from unauthorized users

#### Phase 2 — Update Overview Panel

- [x] Display current FanUpdate Redux version
- [x] Display build/version source
- [x] Display installation path
- [x] Display current status (Up to date / Update available / Never
      checked / Check failed)
- [x] Display latest available version
- [x] Display update channel
- [x] Display release date
- [x] Display last checked timestamp
- [x] Display configured update provider
- [x] Display repository information
- [x] Display release channel

#### Phase 3 — Update Check

- [x] Add "Check for Updates" button
- [x] Validate permissions
- [x] Validate CSRF token
- [x] Perform update check
- [x] Save result
- [x] Display success/error message
- [x] Display latest version
- [x] Display release date
- [x] Display release notes summary
- [x] Display download size (if available)
- [x] Display changelog link
- [x] Display release URL

#### Admin Dashboard

- [x] Display a prominent dashboard notice when a new version is
      available (current + latest version, release summary, "View
      Release Notes" link, "Update Now" button, dismissible until the
      next check)

#### Release Notes

- [x] Display release title, version number, publication date,
      prerelease status
- [x] Render release notes
- [x] Support Markdown (partial — via existing `wpautop()`/`doHeaders()`/
      `doLists()` formatter)
- [x] Sanitize HTML output
- [x] Preserve formatting
- [x] Support long changelogs

#### Update Installation

- [x] Show install button only when update exists
- [x] Disable install button during update
- [x] Display confirmation dialog (full server-side confirmation page)
- [x] Show installation summary (current version, target version,
      release date, update size)
- [x] Warn about backups
- [x] Warn about maintenance mode

#### Update Progress

- [x] Create progress section
- [x] Show current operation
- [x] Show percentage complete
- [x] Show installation log

#### Update History

- [x] Display previous updates, version changes, install date, update
      status, rollback events (all via the "Update logs" section)

#### Update Settings

- [x] Enable/disable automatic update checks
- [x] Configure check frequency
- [x] Configure update channel (Stable / Prerelease)

#### System Status

- [x] PHP version, ZIP extension, cURL availability, file permissions,
      available disk space, temporary directory writable — all six
      requirement checks
- [x] Status display (Pass / Warning / Error)

#### GitHub Update Provider

- [x] Repository owner / repository name (fixed constants)
- [x] Release channel (user-selectable)
- [x] Optional GitHub token
- [x] Query GitHub Releases API
- [x] Support stable releases and prereleases
- [x] Cache API responses
- [x] Handle rate limits
- [x] Retrieve latest release, release notes, download URL, release
      metadata

#### Phase 4 — Download Manager

- [x] Download release ZIP
- [x] Store in temporary directory
- [x] Validate download
- [x] Verify archive integrity
- [x] HTTPS only
- [x] Validate repository source
- [x] Validate response content
- [x] Prevent unexpected redirects

#### Installation Engine

- [x] Enable maintenance mode
- [x] Create backup
- [x] Validate backup success
- [x] Verify free disk space
- [x] Extract archive
- [x] Validate archive structure
- [x] Reject invalid archives
- [x] Reject unexpected root folders
- [x] Copy new files / replace updated files
- [x] Preserve configured directories
- [x] Remove obsolete files (optional) — manifest-based, scoped so it
      can never delete an admin-added file
- [x] Run upgrade scripts
- [x] Clear caches
- [x] Disable maintenance mode
- [x] Delete temporary files

#### Rollback System

- [x] Detect installation failure
- [x] Restore backup
- [x] Restore previous version
- [x] Restore maintenance state
- [x] Display rollback status, logs, failure reason

#### Security Hardening

- [x] Prevent Zip Slip attacks
- [x] Reject absolute paths
- [x] Reject directory traversal entries
- [x] Validate expected file structure
- [x] Verify source repository
- [x] Validate release metadata
- [x] Validate version numbers

#### Logging

- [x] Log update checks, downloads, installations, rollbacks, failures
- [x] View recent update logs
- [x] Download logs
- [x] Clear logs

#### Architecture

- [x] Abstract the update provider behind an `UpdateProviderInterface`
- [x] Create `UpdateProviderInterface`, `GitHubUpdateProvider`,
      `UpdateManager`, `DownloadManager`, `BackupManager`,
      `InstallManager`, `RollbackManager`, `UpgradeRunner`

### 2. Add automatic path discovery to `options.php`

- [x] Automatically detect and update the **Install path** option when
      the installation location changes, while still allowing manual
      override.

### 5. Code Cleanup

- [x] Audit all PHP files and remove unnecessary header comments
      documenting historical bug fixes or implementation changes. All 56
      PHP files in `fanupdate-redux/` audited (root, `admin/`, `class/`,
      `class/Repository/`, `class/Service/`).

### 2. Code Review — Audit Existing Code Against Updated PHP Development Standards

Full audit of all 56 PHP files against `CLAUDE.md` standards. No critical
issues, no security issues, no deprecated/legacy patterns found. One
cosmetic fix applied (`blog-config.sample.php` comment alignment).
Remaining items documented as technical debt for a future decision:

- A handful of read-only queries bypass the repository layer (category
  dropdowns in `admin/blog.php`/`admin/category.php`, dashboard
  stat/listing queries in `admin/index.php`).
- `FanUpdate::checkUpdates()` (legacy `scripts.robotess.net` Atom feed
  check) confirmed dead code now that the GitHub-based Admin Update
  Manager has shipped.
- Public-facing front-end scripts (`show-blog.php`, `show-cat.php`,
  `rss.php`, `rss-comments.php`) still build SQL inline rather than
  through a repository — out of scope for the Milestone 4 admin-domain
  migration.

- [x] Deprecated patterns — none found
- [x] Legacy coding styles — none found (outside root front-end scripts,
      by design)
- [x] Naming convention violations — none found
- [x] Missing type declarations — none found
- [x] Missing return types — none found
- [x] Inconsistent error handling — none found (documented split is
      intentional)
- [x] Direct database access patterns that violate current architecture
      — documented as technical debt above
- [x] Security concerns — none found
- [x] Input validation issues — none found
- [x] Output escaping issues — none found
- [x] Documentation deficiencies — none found beyond one cosmetic fix
- [x] Any code that conflicts with current project guidelines — none
      found
- [x] Report grouped by critical/recommended/style/technical-debt —
      produced
- [x] Apply straightforward low-risk fixes automatically
- [x] Preserve existing behavior
- [x] Do not introduce breaking changes
- [x] Document architectural-decision items without implementing
      immediately
- [x] Update affected files as needed
- [x] Verify that all tests continue to pass
- [x] Provide summary of files reviewed / modified / remaining issues /
      recommended future cleanup

### Legal

- [x] Add GPLv3 license
- [x] Add developer credits

### Bug Fixes

- [x] Footer credits links leading to a 404 page for guests —
      investigated and fixed
- [x] Add `declare(strict_types=1)` to all PHP files, review for
      type-related issues, resolve compatibility problems, verify
      application still functions correctly

### Categories Support — Standalone Mode

- [x] Use FanUpdate's own category system
- [x] Allow category creation, editing, and deletion within FanUpdate

### Create maintenance mode

- [x] Implemented as part of the Install engine — a flag file
      (`{install_path}/.fu-maintenance`), not a full public-facing
      takeover; `process.php` rejects new comment submissions while set.

### Testing

- [x] Test compatibility with PHP 8.2, 8.3, and 8.4 — confirmed via the
      Docker multi-version harness, PASS on all three (154 tests / 401
      assertions, zero failures, 2026-07-10 baseline; full Admin Update
      Manager pipeline later verified at 270 tests / 811 assertions).
