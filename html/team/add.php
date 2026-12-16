<?php
declare(strict_types=1);

/**
 * Action `member_add` — log `member.add`. Add a person directly: the account exists at once and NO email is sent
 * (2026-12-15; docs/build-specs/member-add-and-landing.md). The administrator gives the email they will sign in
 * with, their name, what they will be, optionally a department and a landing page, and a first password, and
 * tells them the password themselves; the person changes it under their own settings.
 *
 * Gate: exactly the invitation's (html/team/invitations/save.php) — admin; only a super-admin adds a super-admin;
 * a dept-admin adds only into a department they administer. What the person is given is what an accepted
 * invitation gives (apply_invitation_grants()): the business role and the department, nothing else — access to
 * an application is still granted on that application's Access tab.
 * Refused for an email that already belongs to someone, or that has an invitation waiting (revoke it first: its
 * link would otherwise still be open). People only; agents are hired in Agent HR. The password is never logged.
 * Born after the cut-over: no template, so a refusal says its own words (respond_invalid).
 */
require_once dirname(__DIR__, 2) . '/app/bootstrap.php';
require_once dirname(__DIR__, 2) . '/app/features/invitations/queries.php';
require_once dirname(__DIR__, 2) . '/app/features/team/queries.php';
require_once dirname(__DIR__, 2) . '/app/features/team/landing.php';

require_business_admin();
require_post();
verify_csrf();

$pdo = db();
$email = normalize_email(request_string('email'));
$displayName = trim(request_string('display_name'));
$role = request_string('business_role', 'user');
$departmentId = request_integer('department');
$password = (string) ($_POST['password'] ?? '');

$errors = [];
if ($email === '' || filter_var($email, FILTER_VALIDATE_EMAIL) === false || mb_strlen($email) > 254) {
    $errors[] = 'Enter a valid email address.';
} elseif (find_member_by_email($pdo, $email) !== null) {
    $errors[] = 'That email already belongs to someone here.';
} else {
    $waiting = $pdo->prepare('SELECT 1 FROM invitations WHERE lower(email) = lower(:e) AND accepted_at IS NULL AND revoked_at IS NULL AND expires_at > now()');
    $waiting->execute(['e' => $email]);
    if ($waiting->fetchColumn() !== false) {
        $errors[] = 'An invitation is already waiting for that email — revoke it first, or let them accept it.';
    }
}
if ($displayName === '' || mb_strlen($displayName) > 120) {
    $errors[] = 'A name is needed (up to 120 characters).';
}
if (!in_array($role, INVITABLE_BUSINESS_ROLES, true)) {
    $errors[] = 'Choose what they will be: user, department admin or super-admin.';
}
$department = $departmentId !== null ? find_department($pdo, $departmentId) : null;
if ($departmentId !== null && $department === null) {
    $errors[] = 'That department does not exist.';
}
if ($role === 'dept_admin' && $departmentId === null) {
    $errors[] = 'A department admin needs a department to administer.';
}
$errors = array_merge($errors, array_map(static fn (string $e): string => 'First password: ' . lcfirst($e), validate_password($password)));
[$landing, $landingProblem] = landing_page_from_input($pdo, request_string('landing_page'));
if ($landingProblem !== null) {
    $errors[] = $landingProblem;
}
if ($errors !== []) {
    emit_action_status(false, ['errors' => $errors]);
    respond_invalid($errors);
}

if ($role === 'super_admin' && !is_super_admin()) {
    deny('Only a super-admin can add another super-admin.');
}
if (!is_super_admin()) {
    if ($departmentId === null) {
        deny('Choose one of your departments — you add people into the departments you administer.');
    }
    require_admin_for_department($pdo, $departmentId);
}

// The approval request carries everything but the password: an agent never sets a person's password.
check_approval($pdo, 'member_add', 'member.add',
    'Add ' . $displayName . ' (' . $email . ') as ' . $role . ($department !== null ? ' into ' . $department['name'] : ''),
    ['email' => $email, 'display_name' => $displayName, 'business_role' => $role, 'department' => $departmentId, 'landing_page' => $landing],
    'member', null);

try {
    $pdo->beginTransaction();
    $st = $pdo->prepare(<<<'SQL'
        INSERT INTO members (email, password_hash, display_name, role, email_verified_at, landing_page)
        VALUES (:email, :hash, :name, 'member', now(), :landing)
        RETURNING id
    SQL);
    $st->execute(['email' => $email, 'hash' => hash_password($password), 'name' => $displayName, 'landing' => $landing]);
    $memberId = (int) $st->fetchColumn();
    // The business role and the department, as an accepted invitation gives them — inside this transaction.
    apply_invitation_grants($pdo, ['business_role_granted' => $role, 'department_id' => $departmentId,
        'invited_by' => (int) current_member_id()], $memberId);
    log_activity($pdo, 'member.add', 'member', $memberId, [
        'after' => ['email' => $email, 'display_name' => $displayName, 'business_role' => $role, 'department_id' => $departmentId,
                    'landing_page' => $landing, 'invited' => false],
    ]);
    $pdo->commit();
} catch (PDOException $ex) {
    if ($pdo->inTransaction()) {
        $pdo->rollBack();
    }
    $message = $ex->getCode() === '23505' ? 'That email already belongs to someone here.' : 'That person could not be added.';
    error_log('member_add failed: ' . $ex->getMessage());
    emit_action_status(false, ['errors' => [$message]]);
    respond_invalid([$message]);
}

$did = 'Added ' . $displayName . ' — no email was sent; give them their first password yourself';
emit_action_status(true, ['did' => $did, 'refresh' => 'memberChanged']);
respond_saved(['did' => $did, 'location' => '/team/' . $memberId]);
