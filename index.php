<?php
/**
 * Cypy Martins Workspace — front controller.
 * Every request enters here: index.php?page=… for screens, POST action=… for changes.
 */
declare(strict_types=1);

require __DIR__ . '/app/bootstrap.php';
require __DIR__ . '/app/auth.php';
require __DIR__ . '/app/ledger.php';
require __DIR__ . '/app/requisitions.php';
require __DIR__ . '/app/reports.php';
require __DIR__ . '/app/pdf.php';
require __DIR__ . '/app/upgrade.php';
require __DIR__ . '/app/ui.php';

header('X-Content-Type-Options: nosniff');
header('X-Frame-Options: DENY');
header('Referrer-Policy: same-origin');
header('X-Robots-Tag: noindex, nofollow');
header("Content-Security-Policy: default-src 'self'; img-src 'self' data:; style-src 'self' 'unsafe-inline'; script-src 'self'; frame-ancestors 'none'; form-action 'self'; base-uri 'none'; object-src 'self'");
header('Permissions-Policy: camera=(), microphone=(), geolocation=()');
if (is_https()) { header('Strict-Transport-Security: max-age=31536000'); }

$page = 'unknown';
try {
    refresh_session_user();
    $method = $_SERVER['REQUEST_METHOD'] ?? 'GET';

    $hasUsers = (bool)scalar('SELECT COUNT(*) FROM users');
    if (!$hasUsers) {
        require __DIR__ . '/pages/setup.php';
        exit;
    }

    if ($method === 'POST') {
        verify_csrf();
        require __DIR__ . '/app/actions.php';
        handle_action((string)($_POST['action'] ?? ''));
        exit;
    }
    if (!in_array($method, ['GET', 'HEAD'], true)) {
        http_response_code(405);
        exit;
    }

    $page = (string)($_GET['page'] ?? '');
    if (!signed_in()) {
        require __DIR__ . '/pages/login.php';
        exit;
    }
    if ($page === '' || $page === 'login') { go(home_page()); }

    if (!schema_is_current() && $page !== 'profile') {
        if (is_admin()) { $page = 'upgrade'; }
        else {
            http_response_code(503);
            exit('The workspace is being upgraded. Please try again shortly, or ask the administrator.');
        }
    }

    $routes = [
        'dashboard' => ['finance.view'],
        'pool' => ['finance.view'],
        'injections' => ['finance.view', 'injection.claim'],
        'expenses' => ['finance.view'],
        'expense' => ['finance.view'],
        'expense_form' => ['expense.record'],
        'requisitions' => ['req.create', 'req.approve', 'store.dispatch'],
        'requisition' => ['req.create', 'req.approve', 'store.dispatch', 'store.receive'],
        'requisition_new' => ['req.create'],
        'requisition_pdf' => ['req.create', 'req.approve', 'store.dispatch', 'store.receive'],
        'store' => ['store.receive', 'store.dispatch'],
        'statement' => ['finance.view'],
        'reports' => ['finance.view'],
        'site_reports' => ['sitereports'],
        'site_report' => ['sitereports'],
        'receipt' => ['finance.view'],
        'users' => ['admin'],
        'settings' => ['admin'],
        'audit' => ['admin'],
        'upgrade' => ['admin'],
        'profile' => [],
    ];
    if (!isset($routes[$page])) {
        http_response_code(404);
        layout_start('Page not found', '');
        echo empty_state('That page does not exist', 'Use the menu to find what you need.', '<a class="btn primary" href="' . e(url(home_page())) . '">Go to the start page</a>');
        layout_end();
        exit;
    }
    $allowed = $routes[$page] === [] || array_filter($routes[$page], 'can');
    if (!$allowed) {
        throw new Forbidden('Your account does not have access to this page.');
    }
    require __DIR__ . '/pages/' . $page . '.php';
} catch (Forbidden $ex) {
    http_response_code(403);
    if (!headers_sent() && signed_in()) {
        layout_start('No access', '');
        echo empty_state('No access', $ex->getMessage(), '<a class="btn primary" href="' . e(url(home_page())) . '">Back to your start page</a>');
        layout_end();
    } else {
        echo e($ex->getMessage());
    }
} catch (UserError $ex) {
    // A validation problem outside a form handler (for example an unknown record in the URL).
    flash('error', $ex->getMessage());
    go(home_page());
} catch (Throwable $ex) {
    while (ob_get_level() > 0) { ob_end_clean(); }
    $ref = strtoupper(bin2hex(random_bytes(4)));
    error_log(sprintf('cypy [%s] page=%s %s in %s:%d', $ref, $page, $ex->getMessage(), $ex->getFile(), $ex->getLine()));
    http_response_code(500);
    if (!headers_sent()) { header('Content-Type: text/html; charset=UTF-8'); }
    echo '<!doctype html><html lang="en"><head><meta charset="utf-8"><meta name="viewport" content="width=device-width,initial-scale=1"><title>Something went wrong</title>'
        . '<link rel="stylesheet" href="assets/app.css"></head><body class="plain"><main class="error-card"><h1>This page could not load</h1>'
        . '<p>The problem was logged with reference <strong>' . e($ref) . '</strong>. If you were saving something, check whether it was saved before trying again.</p>'
        . '<a class="btn primary" href="index.php">Back to the workspace</a></main></body></html>';
}
