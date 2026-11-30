<?php
/** Streams a stored receipt. Files live outside the public assets and are only served to signed-in finance users. */
declare(strict_types=1);
$r = one('SELECT id, receipt_path, receipt_mime FROM expenses WHERE id = ?', [get_int('id')]);
if (!$r || !$r['receipt_path'] || !preg_match('/\A[a-f0-9]{40}\.(?:jpg|png|pdf)\z/', (string)$r['receipt_path'])
    || !in_array($r['receipt_mime'], ['image/jpeg', 'image/png', 'application/pdf'], true)) {
    http_response_code(404); exit('Receipt not found.');
}
$path = APP_ROOT . '/storage/receipts/' . $r['receipt_path'];
if (!is_file($path)) { http_response_code(404); exit('The receipt file is missing from storage.'); }
header('Content-Type: ' . $r['receipt_mime']);
header('Content-Length: ' . filesize($path));
header('Content-Disposition: inline; filename="receipt-' . (int)$r['id'] . '.' . pathinfo($path, PATHINFO_EXTENSION) . '"');
header('Cache-Control: private, max-age=600');
readfile($path);
