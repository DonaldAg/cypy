<?php
/** Requisition PDF. copy=store gives the price-free receiving copy (always for the storeman). */
declare(strict_types=1);
$id = get_int('id');
$r = req_row($id);
if (role() === 'site_agent' && (int)$r['created_by'] !== (int)user()['id']) { throw new Forbidden('You can only print requisitions you raised.'); }
$store = ($_GET['copy'] ?? '') === 'store' || role() === 'storeman';
if (role() === 'storeman' && !req_dispatch($id)) { throw new Forbidden('This requisition has not been sent to the store.'); }
$items = req_items($id);
[, $state] = req_state($r, req_dispatch($id), $items);
$pdf = new Pdf(($store ? 'Store receiving copy' : 'Requisition') . ' #' . $id, $r['site_name'] . ' — ' . fdate($r['request_date'], 'j F Y'), (string)user()['name']);
$pdf->addPage();
$pairs = [['Site', $r['site_name']], ['Date', fdate($r['request_date'], 'j M Y')], ['Requested by', $r['requested_by']], ['Status', $state]];
if (!$store && $r['approved_amount'] !== null) { $pairs[] = ['Approved amount', money($r['approved_amount'])]; $pairs[] = ['Approved by', ($r['decided_by_name'] ?: '—') . ($r['paid_on'] ? ' on ' . fdate($r['paid_on'], 'j M Y') : '')]; }
$pdf->details($pairs, 2);
if ($r['reason']) { $pdf->paragraph('Purpose: ' . $r['reason'], 9, [36, 44, 41]); }
$rows = [];
foreach ($items as $i) {
    if ($store && $i['approved_quantity'] !== null && (float)$i['approved_quantity'] <= 0) { continue; }
    $qty = $i['approved_quantity'] ?? $i['quantity'];
    $rows[] = [
        'd' => $i['description'], 'req' => qty_fmt($i['quantity']) . ' ' . ($i['unit'] ?? ''), 'appr' => $i['approved_quantity'] !== null ? qty_fmt($i['approved_quantity']) : '',
        'price' => $i['approved_unit_price'] ?? $i['estimated_unit_price'], 'total' => ($i['approved_unit_price'] ?? $i['estimated_unit_price']) !== null ? (float)$qty * (float)($i['approved_unit_price'] ?? $i['estimated_unit_price']) : null,
        'rec' => qty_fmt($i['received_qty']), 'blank' => '',
    ];
}
if ($store) {
    $pdf->table([['d', 'Item', 'text', 46], ['req', 'Requested', 'text', 14], ['appr', 'Approved', 'text', 12], ['rec', 'Received so far', 'text', 14], ['blank', 'Received now', 'text', 14]], $rows);
    $pdf->paragraph('Prices are deliberately not shown on this copy. Receiving goods does not create any payment.');
    $pdf->signatures(['Delivered by', 'Received by (storeman)', 'Date']);
} else {
    $sum = array_sum(array_map(static fn($r) => (float)$r['total'], $rows));
    $pdf->table([['d', 'Item', 'text', 40], ['req', 'Requested', 'text', 13], ['appr', 'Approved', 'text', 11], ['price', 'Unit price', 'money', 16], ['total', 'Line total', 'money', 20]], $rows,
        ['d' => $r['approved_amount'] !== null ? 'Approved total' : 'Estimated total', 'req' => '', 'appr' => '', 'price' => null, 'total' => $sum]);
    $pdf->signatures(['Requested by', 'Approved by', 'Received by']);
}
$pdf->send(($store ? 'store-copy-' : 'requisition-') . $id . '.pdf');
