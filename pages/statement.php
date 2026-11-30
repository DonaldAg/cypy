<?php
/** Partner capital statement. Partners see their own; administrators and staff pick a partner. */
declare(strict_types=1);
$_GET['type'] = 'partner';
if (!isset($_GET['from'])) { $_GET['from'] = (string)(scalar("SELECT MIN(injected_on) FROM cypy_pool_injections WHERE status='posted'") ?: date('Y-m-01')); }
$fixedType = 'partner';
$embedTitle = is_partner() ? 'My capital statement' : 'Partner statements';
$GLOBALS['embedPage'] = 'statement';
require __DIR__ . '/reports.php';
