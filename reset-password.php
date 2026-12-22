<?php
declare(strict_types=1);

/*****************************************************************************
 * FanUpdate — reset-password.php
 *
 * Copyright (c) 2026 by Ariane (contributor)
 *
 * Emergency admin password reset: run it in a browser, without logging in,
 * when the password is lost and admin/account.php (which needs the current
 * password) is out of reach.
 *
 * The file ships with every release, so anyone can reach it. It does nothing
 * until the owner proves server access by setting a reset key in
 * blog-config.php, and a reset must repeat that key. Kept self-contained, so
 * uploading this one file protects an older install.
 *
 * Admin credentials are options rows (see AccountRepository), normally
 * updated in place. An old install may have no such rows, and an UPDATE
 * against a missing row silently changes nothing, so that case is detected
 * up front and both rows are INSERTed (asking for a username too).
 *
 * Like install.php, the file deletes itself after a successful reset.
 *
 * This program is free software: you can redistribute it and/or modify
 * it under the terms of the GNU General Public License as published by
 * the Free Software Foundation, either version 3 of the License, or
 * any later version.
 ******************************************************************************/

// ── FORCE ERRORS VISIBLE ─────────────────────────────────────────────────────
// Same reasoning as install.php: shared hosts often ship display_errors=Off,
// which would otherwise turn any failure here into a blank white page.
ini_set('display_errors', '1');
ini_set('display_startup_errors', '1');
error_reporting(E_ALL);
// ─────────────────────────────────────────────────────────────────────────────

require_once('blog-config.php');
require_once('functions.php');
require_once('class/Repository/AccountRepositoryInterface.php');
require_once('class/Repository/AccountRepository.php');

$fu = FanUpdate::instance();
$fu->db->Connect();
$fu->addOptFromDb();

$optionsTable = (string) $fu->getOpt('options_table');
$accountRepo  = new AccountRepository($fu, $fu->db, $optionsTable);

// Separate lockout store from the login form's own (data/login_attempts) —
// this is a distinct unauthenticated surface with its own attempt history.
$rateLimiter = new LoginRateLimiter(__DIR__ . '/data/reset_password_attempts');

// See the class docblock above: a query, not getOpt(), so an existing row
// with an empty optvalue (which addOptFromDb() silently skips loading into
// memory) still correctly counts as "exists" here.
$hasAdminPasswordRow = (bool) $fu->db->GetFirstCell(
    'SELECT COUNT(*) FROM ' . $optionsTable . " WHERE optkey = 'admin_password'"
);

$currentUsername = $hasAdminPasswordRow ? $accountRepo->getAdminUsername() : '';
$showform         = true;

// Read from the config file's own array, never from a database option.
$resetKey = $fanupdate['password_reset_key'] ?? '';
$resetKey = is_string($resetKey) ? trim($resetKey) : '';
$keyIsSet = strlen($resetKey) >= 16;

if ($keyIsSet && isset($_POST['reset_password'])) {
    $submittedKey = $_POST['reset_key'] ?? '';

    if (!$fu->verifyCsrfOrFail()) {
        // Invalid/missing CSRF token — error already queued; fall through to
        // render the form again.
    } elseif ($rateLimiter->isLockedOut()) {
        $fu->addErr(
            'Too many attempts. Please try again in '
            . $rateLimiter->humanTimeRemaining() . '.'
        );
    } elseif (!is_string($submittedKey) || !hash_equals($resetKey, trim($submittedKey))) {
        $rateLimiter->recordFailure();
        $fu->addErr('The reset key does not match the one in blog-config.php.');
    } else {
        $new_pw       = $_POST['new_password']     ?? '';
        $confirm_pw   = $_POST['confirm_password'] ?? '';
        $new_username = $hasAdminPasswordRow
            ? $currentUsername
            : RequestInput::text($_POST['new_username'] ?? null);

        if (!$hasAdminPasswordRow && !preg_match('/^[A-Za-z0-9_]+$/', (string) $new_username)) {
            $rateLimiter->recordFailure();
            $fu->addErr('Username may only contain letters, numbers, and underscores.');
        } elseif (mb_strlen((string) $new_pw) < 8) {
            $rateLimiter->recordFailure();
            $fu->addErr('New password must be at least 8 characters.');
        } elseif ($new_pw !== $confirm_pw) {
            $rateLimiter->recordFailure();
            $fu->addErr('New passwords do not match.');
        } else {
            $hash = password_hash((string) $new_pw, PASSWORD_BCRYPT);

            if ($hasAdminPasswordRow) {
                $ok = $accountRepo->updatePasswordHash($hash);
            } else {
                $insertQuery = 'INSERT INTO ' . $optionsTable . ' SET optkey = ?, optvalue = ?, optdesc = ?';
                $ok = $fu->db->Execute($insertQuery, 'Could not save admin username.', [
                    'admin_username',
                    $new_username,
                    'Your admin login username. Editable from Admin -> Account.',
                ]) && $fu->db->Execute($insertQuery, 'Could not save admin password.', [
                    'admin_password',
                    $hash,
                    'Your admin login password (bcrypt hash). Editable from Admin -> Account.',
                ]);
            }

            if ($ok) {
                $fu->logEvent(LogService::PASSWORD_RESET, 'Admin password reset via reset-password.php.', '');
                $rateLimiter->recordSuccess();
                $currentUsername = (string) $new_username;
                $showform        = false;
            } else {
                $rateLimiter->recordFailure();
                $fu->addErr('Could not update the password. Check your database connection and try again.');
            }
        }
    }
}

$fu->getHeader('Reset Password');
?>

<div class="page-header">
    <h2>Reset Admin Password</h2>
</div>

<div class="error" style="display:flow-root;">
    <p style="margin-bottom:0;">
        <strong>Security notice:</strong> this page resets the admin password for
        whichever database <code>blog-config.php</code> points at, without a
        login. It only works with the reset key set in that file.
        <strong>Remove the key, and delete this page, as soon as you're done.</strong>
    </p>
</div>

<?php if ($keyIsSet && !$hasAdminPasswordRow && $showform) { ?>
<div class="error" style="display:flow-root;">
    <p style="margin-bottom:0;">
        <strong>No admin_username/admin_password found in the database.</strong>
        This installation predates admin credentials moving into the database —
        they may still be set in <code>blog-config.php</code>, but the login form
        no longer reads that. Choose a username and password below to create
        fresh credentials.
    </p>
</div>
<?php } ?>

<?php if (!$keyIsSet) { ?>

    <p>To reset a forgotten password, first show that this is your server:</p>
    <ol>
        <li>Open <code>blog-config.php</code> and add this line at the end, with a key of at least 16 characters.
            This one was just generated for you:
            <pre><code>$fanupdate['password_reset_key'] = '<?php echo bin2hex(random_bytes(16)); ?>';</code></pre></li>
        <li>Save the file, upload it, and reload this page.</li>
        <li>Enter the same key with your new password.</li>
    </ol>

<?php } elseif (!$showform) { ?>

    <p class="success">
        Password for <strong><?php echo htmlspecialchars($currentUsername, ENT_QUOTES, 'UTF-8'); ?></strong>
        has been reset.
    </p>

    <?php
    $resetFile = __FILE__;
    if (@unlink($resetFile)) {
        echo '<p class="success"><strong>reset-password.php has been automatically deleted</strong> from your server.</p>' . "\n";
    } else {
        echo '<p class="error"><strong>Could not auto-delete reset-password.php</strong> — please delete it from your server manually right now.</p>' . "\n";
    }
    ?>

    <p>Now remove the <code>password_reset_key</code> line from <code>blog-config.php</code>.</p>

    <p><a href="admin/index.php">Log in with your new password.</a></p>

<?php } else { ?>

    <?php $fu->reportErrors(); ?>

    <form action="reset-password.php" method="post">
        <?php echo $fu->csrfField(); ?>
        <p><label for="reset_key">Reset key from blog-config.php</label>
        <input type="password" id="reset_key" name="reset_key" autocomplete="off" /></p>
        <?php if (!$hasAdminPasswordRow) { ?>
        <p><label for="new_username">Admin username</label>
        <input type="text" id="new_username" name="new_username" maxlength="50"
               autocomplete="username" value="admin" /></p>
        <?php } ?>
        <p><label for="new_password">New password</label>
        <input type="password" id="new_password" name="new_password"
               autocomplete="new-password" /></p>
        <p><label for="confirm_password">Confirm new password</label>
        <input type="password" id="confirm_password" name="confirm_password"
               autocomplete="new-password" /></p>
        <p><input type="submit" name="reset_password" value="Reset Password" class="update"
               title="Reset password" /></p>
    </form>

<?php } ?>

<?php
$fu->getFooter(false);
