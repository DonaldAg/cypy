<?php
/** Users, roles and permissions. */
declare(strict_types=1);

function user(): ?array { return $_SESSION['user'] ?? null; }
function signed_in(): bool { return user() !== null; }
function role(): string { return (string)(user()['role'] ?? 'guest'); }
function is_admin(): bool { return role() === 'admin'; }
function is_partner(): bool { return role() === 'partner'; }
function my_partner_id(): ?int { $p = user()['partner_id'] ?? null; return $p ? (int)$p : null; }

const ROLE_LABELS = [
    'admin' => 'Administrator',
    'partner' => 'Partner',
    'staff' => 'Finance staff',
    'viewer' => 'Viewer',
    'site_agent' => 'Site agent',
    'storeman' => 'Storeman',
];

/**
 * Permission matrix. Keep it small and explicit.
 *  finance.view     dashboard, pool account, expenditure statements, reports
 *  expense.record   record a pool-paid expense
 *  injection.record record a verified injection and attribute it to any partner (admin)
 *  injection.claim  submit own injection for admin verification (partner)
 *  void             void expenses/injections, reverse requisition approvals
 *  req.create       raise requisitions
 *  req.approve      approve or reject requisitions (deducts from the pool)
 *  store.dispatch   send approved requisitions to the store
 *  store.receive    record deliveries
 *  sitereports      foreman daily site reports
 *  admin            users, settings, audit trail, system upgrade
 */
const PERMISSIONS = [
    'admin' => ['finance.view', 'expense.record', 'expense.edit', 'injection.record', 'injection.claim', 'void', 'req.create', 'req.approve', 'store.dispatch', 'store.receive', 'sitereports', 'statement.all', 'admin'],
    'partner' => ['finance.view', 'expense.record', 'injection.claim', 'req.create', 'req.approve', 'store.dispatch', 'sitereports'],
    'staff' => ['finance.view', 'expense.record', 'req.create', 'sitereports', 'statement.all'],
    'viewer' => ['finance.view', 'sitereports', 'statement.all'],
    'site_agent' => ['req.create', 'sitereports'],
    'storeman' => ['store.receive'],
];

function can(string $perm): bool { return in_array($perm, PERMISSIONS[role()] ?? [], true); }
function need(string $perm): void
{
    if (!can($perm)) {
        http_response_code(403);
        throw new Forbidden('You do not have access to this. Ask the administrator if you need it.');
    }
}
final class Forbidden extends RuntimeException {}

function home_page(): string
{
    if (can('finance.view')) { return 'dashboard'; }
    if (role() === 'site_agent') { return 'requisitions'; }
    if (role() === 'storeman') { return 'store'; }
    return 'profile';
}

/** Refresh the session user from the database on each request so role changes apply immediately. */
function refresh_session_user(): void
{
    if (!isset($_SESSION['user']['id'])) { return; }
    try {
        $u = one('SELECT id, display_name, email, role, partner_id FROM users WHERE id = ? AND is_active = 1', [(int)$_SESSION['user']['id']]);
    } catch (Throwable $ex) {
        error_log('cypy auth refresh: ' . $ex->getMessage());
        $u = null;
    }
    if (!$u || ($u['role'] === 'partner' && !(int)$u['partner_id'])) {
        unset($_SESSION['user']);
        return;
    }
    $_SESSION['user'] = [
        'id' => (int)$u['id'], 'name' => $u['display_name'], 'email' => $u['email'],
        'role' => $u['role'], 'partner_id' => $u['partner_id'] ? (int)$u['partner_id'] : null,
    ];
}

/* ---------------------------------------------------------------- sign in */

function throttle_key(string $email): string { return hash('sha256', strtolower($email) . '|' . client_ip()); }

function attempt_login(string $email, string $password): bool
{
    $key = throttle_key($email);
    q('DELETE FROM auth_attempts WHERE attempted_at < (NOW() - INTERVAL 1 DAY)');
    $recent = (int)scalar('SELECT COUNT(*) FROM auth_attempts WHERE attempt_key = ? AND attempted_at > (NOW() - INTERVAL 15 MINUTE)', [$key]);
    if ($recent >= 6) {
        throw new UserError('Too many attempts. Wait 15 minutes and try again.');
    }
    $u = one('SELECT * FROM users WHERE email = ? AND is_active = 1', [strtolower($email)]);
    if (!$u || !password_verify($password, $u['password_hash'])) {
        q('INSERT INTO auth_attempts (attempt_key) VALUES (?)', [$key]);
        return false;
    }
    if (password_needs_rehash($u['password_hash'], PASSWORD_DEFAULT)) {
        q('UPDATE users SET password_hash = ? WHERE id = ?', [password_hash($password, PASSWORD_DEFAULT), $u['id']]);
    }
    q('DELETE FROM auth_attempts WHERE attempt_key = ?', [$key]);
    session_regenerate_id(true);
    $_SESSION['user'] = ['id' => (int)$u['id']];
    refresh_session_user();
    q('UPDATE users SET last_login_at = NOW() WHERE id = ?', [$u['id']]);
    audit('login', 'user', (int)$u['id']);
    return true;
}

function validate_password(string $p): void
{
    if (mb_strlen($p) < 10) { throw new UserError('Use a password of at least 10 characters.'); }
    if (mb_strlen($p) > 200) { throw new UserError('That password is too long.'); }
}
