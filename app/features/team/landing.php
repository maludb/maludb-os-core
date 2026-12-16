<?php
declare(strict_types=1);

/**
 * A person's landing page (db/187, 2026-12-15): where sign-in takes them when they asked for nowhere in particular.
 *
 * members.landing_page holds what the administrator typed — a path of the operating system ("/launcher") or the
 * address of an installed application ("https://cidery.example.com"). Sign-in only ever redirects to a path of this
 * app (safe_next(), the React side's webPath()), so an application's address is turned into its launch route
 * (/launch/<id>): the person arrives in the application signed in, by the hand-off token, exactly as from the
 * launcher. Anything that no longer resolves (the application retired, the address changed) falls back to "/".
 */

/** The application an address belongs to: the row whose url has the same host. Null when none is installed there. */
function landing_application_for(PDO $pdo, string $url): ?array
{
    $host = strtolower((string) (parse_url($url, PHP_URL_HOST) ?? ''));
    if ($host === '') {
        return null;
    }
    foreach ($pdo->query("SELECT id, name, url, status, sso_path FROM applications WHERE status <> 'retired' AND url IS NOT NULL AND url <> '' ORDER BY id") as $app) {
        if (strtolower((string) (parse_url((string) $app['url'], PHP_URL_HOST) ?? '')) === $host) {
            return $app;
        }
    }
    return null;
}

/** [value to store (null clears), error or null] for what an administrator typed. */
function landing_page_from_input(PDO $pdo, string $typed): array
{
    $v = trim($typed);
    if ($v === '') {
        return [null, null];
    }
    if (mb_strlen($v) > 500 || preg_match('/[\s\x00-\x1f\x7f]/', $v)) {
        return [null, 'A landing page is one address with no spaces, up to 500 characters.'];
    }
    if ($v[0] === '/') {
        return str_starts_with($v, '//') ? [null, 'A landing page on the operating system starts with one slash, like /launcher.'] : [$v, null];
    }
    if (!preg_match('#^https?://#i', $v) || filter_var($v, FILTER_VALIDATE_URL) === false) {
        return [null, 'A landing page is a path here (like /launcher) or the address of an installed application (like https://cidery.example.com).'];
    }
    if (landing_application_for($pdo, $v) === null) {
        return [null, 'No installed application lives at ' . (parse_url($v, PHP_URL_HOST) ?: 'that address') . ' — use the address shown on the application\'s page.'];
    }
    return [$v, null];
}

/** The landing page stored for a member (the base table: the team view does not carry it). */
function member_landing_page(PDO $pdo, int $memberId): ?string
{
    $st = $pdo->prepare('SELECT landing_page FROM members WHERE id = :id');
    $st->execute(['id' => $memberId]);
    $v = $st->fetchColumn();
    return $v === false || $v === null || $v === '' ? null : (string) $v;
}

/** The path of this app a stored landing page means right now, or null when it no longer resolves. */
function landing_path(PDO $pdo, string $landing): ?string
{
    if ($landing === '') {
        return null;
    }
    if ($landing[0] === '/') {
        return str_starts_with($landing, '//') ? null : $landing;
    }
    $app = landing_application_for($pdo, $landing);
    return $app !== null && $app['status'] === 'active' ? '/launch/' . (int) $app['id'] : null;
}

/**
 * Where a completed sign-in goes: the destination that was asked for (a deep link, ?next=) wins; with none ("/"),
 * a person's landing page; else "/". Agents do not sign in here and are never redirected by it.
 */
function after_sign_in(PDO $pdo, array $member, string $next): string
{
    if ($next !== '/' || ($member['member_kind'] ?? 'human') !== 'human') {
        return $next;
    }
    $landing = member_landing_page($pdo, (int) $member['id']);
    return $landing === null ? $next : (landing_path($pdo, $landing) ?? $next);
}
