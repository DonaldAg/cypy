<?php
/** Pool account: the single cashbook of injections in and expenses out. */
declare(strict_types=1);
$_GET['type'] = 'ledger';
$fixedType = 'ledger';
$embedTitle = 'Pool account';
$GLOBALS['embedPage'] = 'pool';
require __DIR__ . '/reports.php';
