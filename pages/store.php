<?php
/** Store deliveries: price-free view of what has been sent to the store and what has arrived. */
declare(strict_types=1);

$id = get_int('id');
if ($id) {
    $r = req_row($id);
    $dispatch = req_dispatch($id);
    if (!$dispatch) { throw new UserError('Requisition #' . $id . ' has not been sent to the store.'); }
    $items = req_items($id);
    $outstanding = array_filter($items, static fn($i) => (float)($i['approved_quantity'] ?? $i['quantity']) - (float)$i['received_qty'] > 0.0005 && (float)($i['approved_quantity'] ?? $i['quantity']) > 0);
    $receipts = all('SELECT r.*, u.display_name who FROM cypy_store_receipts r LEFT JOIN users u ON u.id=r.received_by WHERE r.dispatch_id=? ORDER BY r.id', [$dispatch['id']]);
    [$sk, $sl] = req_state($r, $dispatch, $items);
    layout_start('Delivery for requisition #' . $id, 'store', '<a class="btn" href="' . e(url('requisition_pdf', ['id' => $id, 'copy' => 'store'])) . '" target="_blank" rel="noopener">' . icon('print') . 'Receiving copy</a>', '<a href="' . e(url('store')) . '">Store deliveries</a>');
    ?>
    <section class="card">
      <div class="doc-head"><div><h2><?= e($r['site_name']) ?></h2><p class="muted">Sent to the store on <?= e(fdate($dispatch['dispatched_at'], 'j M Y')) ?> by <?= e($dispatch['dispatched_by_name']) ?></p>
        <?php if ($dispatch['delivery_notes']): ?><p><?= e($dispatch['delivery_notes']) ?></p><?php endif; ?></div><div><?= pill($sk, $sl) ?></div></div>
      <div class="table-wrap"><table class="grid">
        <thead><tr><th>Item</th><th class="num">Expected</th><th class="num">Received</th><th class="num">Outstanding</th></tr></thead>
        <tbody><?php foreach ($items as $i): $exp = (float)($i['approved_quantity'] ?? $i['quantity']); if ($exp <= 0) { continue; } ?>
          <tr><td data-label="Item"><strong><?= e($i['description']) ?></strong></td><td class="num" data-label="Expected"><?= e(qty_fmt($exp) . ' ' . ($i['unit'] ?? '')) ?></td>
          <td class="num" data-label="Received"><?= e(qty_fmt($i['received_qty'])) ?></td><td class="num" data-label="Outstanding"><?= e(qty_fmt(max(0, $exp - (float)$i['received_qty']))) ?></td></tr>
        <?php endforeach; ?></tbody>
      </table></div>
      <?php foreach ($receipts as $rc): ?>
        <div class="notice ok"><?= icon('box') ?><div>Received <?= e(fdate($rc['received_on'])) ?> by <?= e($rc['who']) ?><?= $rc['delivery_reference'] ? ' · note ' . e($rc['delivery_reference']) : '' ?><?= $rc['remarks'] ? ' — ' . e($rc['remarks']) : '' ?></div></div>
      <?php endforeach; ?>
      <?php if ($outstanding && can('store.receive')) { require __DIR__ . '/partials_receive.php'; } ?>
    </section>
    <?php
    layout_end();
    return;
}

$tab = ($_GET['tab'] ?? '') === 'done' ? 'done' : 'open';
$rows = all("SELECT r.id, r.request_date, r.item, s.name site, d.dispatched_at,
      (SELECT COALESCE(SUM(COALESCE(i.approved_quantity, i.quantity)),0) FROM requisition_items i WHERE i.requisition_id=r.id AND COALESCE(i.approved_quantity, i.quantity) > 0) want,
      (SELECT COALESCE(SUM(ri.received_quantity),0) FROM cypy_store_receipt_items ri JOIN requisition_items i ON i.id=ri.requisition_item_id WHERE i.requisition_id=r.id) got
    FROM cypy_store_dispatches d JOIN requisitions r ON r.id=d.requisition_id LEFT JOIN sites s ON s.id=r.site_id ORDER BY d.dispatched_at DESC");
$rows = array_values(array_filter($rows, static fn($r) => $tab === 'done' ? (float)$r['got'] + 0.0005 >= (float)$r['want'] : (float)$r['got'] + 0.0005 < (float)$r['want']));
layout_start('Store deliveries', 'store');
?>
<nav class="tabs"><a href="<?= e(url('store')) ?>" class="<?= $tab === 'open' ? 'on' : '' ?>">To receive</a><a href="<?= e(url('store', ['tab' => 'done'])) ?>" class="<?= $tab === 'done' ? 'on' : '' ?>">Fully delivered</a></nav>
<?php if (!$rows): ?>
  <?= empty_state($tab === 'open' ? 'Nothing waiting to be received' : 'No completed deliveries yet', 'Approved requisitions appear here once a partner or the administrator sends them to the store.') ?>
<?php else: ?>
<div class="table-wrap"><table class="grid clickable">
  <thead><tr><th>Requisition</th><th>Site</th><th>Items</th><th>Sent</th><th>Progress</th></tr></thead>
  <tbody><?php foreach ($rows as $r): $href = url('store', ['id' => $r['id']]); $pct = (float)$r['want'] > 0 ? min(100, (float)$r['got'] / (float)$r['want'] * 100) : 0; ?>
    <tr data-href="<?= e($href) ?>"><td data-label="Requisition"><a href="<?= e($href) ?>">#<?= (int)$r['id'] ?></a></td><td data-label="Site"><?= e($r['site']) ?></td>
      <td data-label="Items" class="wrap"><?= e($r['item']) ?></td><td data-label="Sent"><?= e(fdate($r['dispatched_at'])) ?></td>
      <td data-label="Progress"><span class="progress"><i style="width: <?= number_format($pct, 1, '.', '') ?>%"></i></span> <small><?= e(number_format($pct)) ?>%</small></td></tr>
  <?php endforeach; ?></tbody>
</table></div>
<?php endif; ?>
<?php layout_end();
