<?php
declare(strict_types=1);
/**
 * POST /settings/password.php — the signed-in person changes their own password (Settings →
 * Security). current_password, new_password, confirm_password. change_member_password() holds
 * every rule; this is the session's way in (applications use /api/v1/apps/password.php).
 */
require_once dirname(__DIR__, 2) . '/app/bootstrap.php';
require_once dirname(__DIR__, 2) . '/app/features/settings/queries.php';
require_login(); require_post(); verify_csrf();
header('Cache-Control: no-store');
$pdo = db(); $me = (int) current_member_id();
$member = find_member_by_id($pdo, $me);
$hadPassword = ($member['password_hash'] ?? null) !== null;
$errors = change_member_password($pdo, $member,
    (string) ($_POST['current_password'] ?? ''), (string) ($_POST['new_password'] ?? ''), (string) ($_POST['confirm_password'] ?? ''));
if ($errors !== []) {
    emit_action_status(false, ['errors' => $errors]);
    echo settings_section_html($pdo, $me, 'security', ['error' => implode(' ', $errors)]); exit;
}
emit_action_status(true, ['did' => $hadPassword ? 'Password changed' : 'Password added']);
echo settings_section_html($pdo, $me, 'security');
