<?php
/**
 * Cypy Martins Workspace — bootstrap: configuration, session, database and shared helpers.
 * Plain PHP 8.1+, no framework, no Composer. Save as UTF-8 without BOM.
 */
declare(strict_types=1);

const APP_VERSION = '3.0.0';

/** Cache-busting stamp for a file under assets/: changes whenever the file changes, so browsers never keep a stale stylesheet. */
function asset_v(string $file): string { return (string)(@filemtime(__DIR__ . '/../assets/' . $file) ?: APP_VERSION); }
define('APP_ROOT', dirname(__DIR__));

$configFile = APP_ROOT . '/config.php';
if (!is_file($configFile)) {
    http_response_code(503);
    exit('Installation required: copy config.example.php to config.php and enter the MySQL details.');
}
$APP_CONFIG = require $configFile;
if (!is_array($APP_CONFIG) || !isset($APP_CONFIG['db'])) {
    http_response_code(503);
    exit('Invalid configuration file.');
}
date_default_timezone_set((string)($APP_CONFIG['timezone'] ?? 'Africa/Nairobi'));
mb_internal_encoding('UTF-8');

function config(string $key, mixed $default = null): mixed
{
    global $APP_CONFIG;
    return $APP_CONFIG[$key] ?? $default;
}

function is_https(): bool
{
    return (!empty($_SERVER['HTTPS']) && $_SERVER['HTTPS'] !== 'off')
        || (($_SERVER['HTTP_X_FORWARDED_PROTO'] ?? '') === 'https');
}

if (PHP_SAPI !== 'cli' && session_status() !== PHP_SESSION_ACTIVE) {
    session_name('cypy_ws');
    session_set_cookie_params([
        'lifetime' => 0,
        'path' => '/',
        'secure' => is_https(),
        'httponly' => true,
        'samesite' => 'Lax',
    ]);
    session_start();
}

/* ---------------------------------------------------------------- database */

function db(): PDO
{
    static $pdo = null;
    if ($pdo instanceof PDO) {
        return $pdo;
    }
    $c = config('db');
    $pdo = new PDO(
        'mysql:host=' . $c['host'] . ';port=' . (int)($c['port'] ?? 3306) . ';dbname=' . $c['name'] . ';charset=utf8mb4',
        (string)$c['user'],
        (string)$c['pass'],
        [
            PDO::ATTR_ERRMODE => PDO::ERRMODE_EXCEPTION,
            PDO::ATTR_DEFAULT_FETCH_MODE => PDO::FETCH_ASSOC,
            PDO::ATTR_EMULATE_PREPARES => false,
        ]
    );
    // TIMESTAMP columns are stored in UTC; show them in Kenya time whatever the server clock says.
    $offset = (new DateTimeImmutable('now'))->format('P');
    $pdo->exec("SET time_zone = '" . $offset . "'");
    return $pdo;
}

function q(string $sql, array $args = []): PDOStatement
{
    $s = db()->prepare($sql);
    $s->execute($args);
    return $s;
}
function all(string $sql, array $args = []): array { return q($sql, $args)->fetchAll(); }
function one(string $sql, array $args = []): ?array { $r = q($sql, $args)->fetch(); return $r ?: null; }
function scalar(string $sql, array $args = []): mixed { return q($sql, $args)->fetchColumn(); }

/** Run $fn inside a transaction; rethrows after rollback. */
function tx(callable $fn): mixed
{
    $pdo = db();
    if ($pdo->inTransaction()) {
        return $fn();
    }
    $pdo->beginTransaction();
    try {
        $result = $fn();
        $pdo->commit();
        return $result;
    } catch (Throwable $ex) {
        if ($pdo->inTransaction()) {
            $pdo->rollBack();
        }
        throw $ex;
    }
}

function table_exists(string $table): bool
{
    return (bool)scalar('SELECT COUNT(*) FROM information_schema.tables WHERE table_schema = DATABASE() AND table_name = ?', [$table]);
}
function column_exists(string $table, string $column): bool
{
    return (bool)scalar('SELECT COUNT(*) FROM information_schema.columns WHERE table_schema = DATABASE() AND table_name = ? AND column_name = ?', [$table, $column]);
}

/* ---------------------------------------------------------------- settings */

function setting(string $key, ?string $default = null): ?string
{
    if (!isset($GLOBALS['_settings'])) {
        $GLOBALS['_settings'] = [];
        try {
            foreach (all('SELECT k, v FROM cypy_settings') as $r) {
                $GLOBALS['_settings'][$r['k']] = $r['v'];
            }
        } catch (PDOException) {
            // The table is created by the upgrade; use defaults until then.
        }
    }
    return $GLOBALS['_settings'][$key] ?? $default;
}
function set_setting(string $key, string $value): void
{
    q('INSERT INTO cypy_settings (k, v, updated_by) VALUES (?, ?, ?) ON DUPLICATE KEY UPDATE v = VALUES(v), updated_by = VALUES(updated_by)',
        [$key, $value, user()['id'] ?? null]);
    setting('_');
    $GLOBALS['_settings'][$key] = $value;
}

/* ---------------------------------------------------------------- output */

function e(mixed $v): string { return htmlspecialchars((string)($v ?? ''), ENT_QUOTES | ENT_SUBSTITUTE, 'UTF-8'); }

function url(string $page, array $query = []): string
{
    $query = array_filter($query, static fn($v) => $v !== null && $v !== '');
    return 'index.php?' . http_build_query(['page' => $page] + $query);
}
function go(string $page, array $query = []): never
{
    header('Location: ' . url($page, $query), true, 303);
    exit;
}
function back_to(string $fallbackPage, array $query = []): never
{
    $ret = (string)($_POST['_return'] ?? '');
    if ($ret === '' && !empty($_SERVER['HTTP_REFERER'])) {
        $ref = parse_url((string)$_SERVER['HTTP_REFERER']);
        if (($ref['host'] ?? '') === ($_SERVER['HTTP_HOST'] ?? '') || ($ref['host'] ?? '') . ':' . ($ref['port'] ?? '') === ($_SERVER['HTTP_HOST'] ?? '')) {
            $ret = 'index.php?' . ($ref['query'] ?? '');
        }
    }
    if ($ret !== '' && preg_match('/\Aindex\.php\?page=[a-z_]+(&[A-Za-z0-9_%=\-.&\[\]+]*)?\z/', $ret)) {
        header('Location: ' . $ret, true, 303);
        exit;
    }
    go($fallbackPage, $query);
}
function flash(string $type, string $text): void { $_SESSION['_flash'][] = ['type' => $type, 'text' => $text]; }
function take_flash(): array { $f = $_SESSION['_flash'] ?? []; unset($_SESSION['_flash']); return $f; }

/** Remember submitted form values so a form can be redisplayed after a validation error. */
function keep_old(): void { $_SESSION['_old'] = $_POST; unset($_SESSION['_old']['csrf'], $_SESSION['_old']['password']); }
function old(string $key, mixed $default = ''): mixed
{
    static $old = null;
    if ($old === null) { $old = $_SESSION['_old'] ?? []; unset($_SESSION['_old']); }
    return $old[$key] ?? $default;
}

function money(mixed $v, bool $symbol = true): string
{
    $n = (float)$v;
    $s = number_format(abs($n), 2);
    if (str_ends_with($s, '.00')) { $s = substr($s, 0, -3); }
    return ($n < 0 ? '−' : '') . ($symbol ? 'KSh ' : '') . $s;
}
function money2(mixed $v): string { return number_format((float)$v, 2, '.', ','); }
function fdate(?string $d, string $fmt = 'j M Y'): string
{
    if (!$d) { return '—'; }
    try { return (new DateTimeImmutable($d))->format($fmt); } catch (Throwable) { return (string)$d; }
}
function today(): string { return date('Y-m-d'); }
function now_label(): string { return date('j M Y, H:i') . ' EAT'; }

/* ---------------------------------------------------------------- input */

final class UserError extends RuntimeException {}

function in(string $key, string $default = ''): string
{
    $v = $_POST[$key] ?? $_GET[$key] ?? $default;
    return is_string($v) ? trim($v) : $default;
}
function req_text(string $key, string $label, int $max = 255): string
{
    $s = in($key);
    if ($s === '') { throw new UserError($label . ' is required.'); }
    if (mb_strlen($s) > $max) { throw new UserError($label . ' is too long (maximum ' . $max . ' characters).'); }
    return $s;
}
function opt_text(string $key, string $label, int $max = 255): ?string
{
    $s = in($key);
    if (mb_strlen($s) > $max) { throw new UserError($label . ' is too long (maximum ' . $max . ' characters).'); }
    return $s === '' ? null : $s;
}
function parse_amount(mixed $v, string $label = 'Amount', bool $allowZero = false): string
{
    $s = str_replace([',', ' ', 'KSh', 'Ksh', 'KES'], '', trim((string)$v));
    if (!preg_match('/\A\d{1,12}(?:\.\d{1,2})?\z/', $s)) { throw new UserError($label . ' must be a number with up to 2 decimals.'); }
    if (!$allowZero && (float)$s <= 0) { throw new UserError($label . ' must be more than zero.'); }
    return number_format((float)$s, 2, '.', '');
}
function parse_qty(mixed $v, string $label = 'Quantity'): ?string
{
    $s = str_replace([',', ' '], '', trim((string)$v));
    if ($s === '') { return null; }
    if (!preg_match('/\A\d{1,10}(?:\.\d{1,3})?\z/', $s) || (float)$s <= 0) { throw new UserError($label . ' must be a positive number.'); }
    return number_format((float)$s, 3, '.', '');
}
function parse_date(mixed $v, string $label = 'Date', bool $noFuture = true): string
{
    $v = trim((string)$v);
    $d = DateTimeImmutable::createFromFormat('!Y-m-d', $v);
    if (!$d || $d->format('Y-m-d') !== $v) { throw new UserError('Choose a valid ' . strtolower($label) . '.'); }
    if ($noFuture && $v > date('Y-m-d', strtotime('+1 day'))) { throw new UserError($label . ' cannot be in the future.'); }
    if ($v < '2020-01-01') { throw new UserError($label . ' is too far in the past.'); }
    return $v;
}
function parse_id(mixed $v, string $table, string $label, bool $required = true): ?int
{
    $v = trim((string)$v);
    if ($v === '') {
        if ($required) { throw new UserError('Choose ' . $label . '.'); }
        return null;
    }
    $allowed = ['partners', 'sites', 'categories', 'users', 'expenses', 'requisitions'];
    if (!ctype_digit($v) || !in_array($table, $allowed, true) || !scalar("SELECT COUNT(*) FROM `$table` WHERE id = ?", [(int)$v])) {
        throw new UserError('Choose a valid ' . $label . '.');
    }
    return (int)$v;
}
function get_date(string $key, string $default): string
{
    $v = (string)($_GET[$key] ?? '');
    $d = DateTimeImmutable::createFromFormat('!Y-m-d', $v);
    return ($d && $d->format('Y-m-d') === $v) ? $v : $default;
}
function get_int(string $key, int $default = 0): int
{
    $v = (string)($_GET[$key] ?? '');
    return ctype_digit($v) ? (int)$v : $default;
}

/* ---------------------------------------------------------------- security */

function csrf_token(): string
{
    if (empty($_SESSION['_csrf'])) { $_SESSION['_csrf'] = bin2hex(random_bytes(32)); }
    return $_SESSION['_csrf'];
}
function csrf_field(): string { return '<input type="hidden" name="csrf" value="' . e(csrf_token()) . '">'; }
function verify_csrf(): void
{
    $t = $_POST['csrf'] ?? '';
    if (!is_string($t) || !hash_equals(csrf_token(), $t)) {
        http_response_code(419);
        exit('This form has expired. Go back, refresh the page and try again.');
    }
}
function client_ip(): string { return substr((string)($_SERVER['REMOTE_ADDR'] ?? ''), 0, 45); }

function audit(string $action, string $entity, ?int $id = null, array $details = []): void
{
    q('INSERT INTO audit_logs (user_id, action, entity_type, entity_id, details, ip_address) VALUES (?, ?, ?, ?, ?, ?)', [
        user()['id'] ?? null, $action, $entity, $id,
        json_encode($details, JSON_UNESCAPED_SLASHES | JSON_UNESCAPED_UNICODE),
        client_ip(),
    ]);
}

/* ---------------------------------------------------------------- lookups */

function partners(): array { static $p; return $p ??= all('SELECT id, name FROM partners ORDER BY id'); }
function sites(bool $activeOnly = true): array { static $s = []; return $s[(int)$activeOnly] ??= all('SELECT id, name, is_active FROM sites' . ($activeOnly ? ' WHERE is_active = 1' : '') . ' ORDER BY id'); }
function categories(bool $activeOnly = true): array { static $c = []; return $c[(int)$activeOnly] ??= all('SELECT id, name, is_active FROM categories' . ($activeOnly ? ' WHERE is_active = 1' : '') . ' ORDER BY name'); }
function work_sites(): array { return array_values(array_filter(sites(), static fn($s) => $s['name'] !== 'Project-wide / Unallocated')); }
function name_of(array $rows, mixed $id): string
{
    foreach ($rows as $r) { if ((string)$r['id'] === (string)$id) { return (string)$r['name']; } }
    return '';
}
function options(array $rows, mixed $selected = null, ?string $placeholder = null): string
{
    $h = $placeholder !== null ? '<option value="">' . e($placeholder) . '</option>' : '';
    foreach ($rows as $r) {
        $h .= '<option value="' . e($r['id']) . '"' . ((string)$r['id'] === (string)$selected ? ' selected' : '') . '>' . e($r['name']) . '</option>';
    }
    return $h;
}
function default_account_id(): int
{
    $id = (int)setting('pool_account_id', '0');
    if ($id > 0) { return $id; }
    return (int)scalar('SELECT id FROM accounts ORDER BY id LIMIT 1');
}
