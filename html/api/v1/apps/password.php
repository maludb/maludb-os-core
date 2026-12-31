<?php
declare(strict_types=1);
/**
 * POST /api/v1/apps/password.php — a person changes their kernel password from an application's own settings
 * screen (the kernel signs everyone in, so an application holds no password of its own). Bearer = the calling
 * application's token (internal port); X-Acting-Member = the person, who must hold a live grant on the
 * application (application_acting_member()). Body {current_password, new_password, confirm_password?}.
 *
 * The application token alone changes nothing: the person's CURRENT password is always required, so an account
 * with none (Google only) is refused here and adds one in the kernel's Settings. A wrong current password counts
 * against the sign-in limit. 200 {changed: true} | 422 invalid {errors[]} | 429 rate_limited. Neither password is
 * logged or echoed. Rules: change_member_password() (app/features/settings/queries.php).
 */
require_once dirname(__DIR__, 4) . '/app/api/bootstrap.php';
require_once dirname(__DIR__, 4) . '/app/api/directory.php';
require_once dirname(__DIR__, 4) . '/app/features/settings/queries.php';

header('Cache-Control: no-store');
$application = directory_authenticate();
if (directory_method() !== 'POST') {
    header('Allow: POST');
    api_error('method_not_allowed', 'POST.', 405);
}
$pdo = db();
$member = application_acting_member($pdo);          // the database context is theirs from here
$body = directory_body();
$current = $body['current_password'] ?? null;
$new = $body['new_password'] ?? null;
if (!is_string($current) || !is_string($new) || $current === '') {
    api_error('invalid', 'current_password and new_password are required.', 422);
}
$confirm = is_string($body['confirm_password'] ?? null) ? $body['confirm_password'] : $new;
$errors = change_member_password($pdo, $member, $current, $new, $confirm, false,
    ['source' => 'application', 'after' => ['via_application' => $application['app_key']]]);
if ($errors !== []) {
    $limited = str_starts_with($errors[0], 'Too many attempts');
    api_error($limited ? 'rate_limited' : 'invalid', implode(' ', $errors), $limited ? 429 : 422);
}
api_json(['changed' => true, 'member_id' => (int) $member['id']]);
