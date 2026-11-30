<?php
/** Requisitions list, by stage. Site agents see their own. */
declare(strict_types=1);

$tab = in_array($_GET['status'] ?? '', ['pending', 'approved', 'store', 'rejected', 'all'], true) ? $_GET['status'] : (can('req.approve') ? 'pending' : 'all');
$mine = role() === 'site_agent' || (!can('req.approve') && !can('finance.view'));
$base = 'FROM requisitions r LEFT JOIN sites s ON s.id=r.site_id LEFT JOIN users u ON u.id=r.created_by LEFT JOIN cypy_store_dispatches d ON d.requisition_id = r.id WHERE 1=1';
$args = [];
if ($mine) { $base .= ' AND r.created_by = ?'; $args[] = user()['id']; }
$counts = one("SELECT SUM(r.status='pending') pending, SUM(r.status IN ('approved','purchased','partially_paid') AND d.id IS NULL) approved,
               SUM(d.id IS NOT NULL) store, SUM(r.status='rejected') rejected, COUNT(*) total $base", $args);
$w = match ($tab) {
    'pending' => " AND r.status='pending'",
    'approved' => " AND r.status IN ('approved','purchased','partially_paid') AND d.id IS NULL",
    'store' => ' AND d.id IS NOT NULL',
    'rejected' => " AND r.status='rejected'",
    default => '',
};
$rows = all("SELECT r.*, s.name site, u.display_name who, d.id dispatch_id, (SELECT COUNT(*) FROM requisition_items i WHERE i.requisition_id=r.id) n $base $w ORDER BY r.request_date DESC, r.id DESC LIMIT 200", $args);

$actions = can('req.create') ? '<a class="btn primary" href="' . e(url('requisition_new')) . '">' . icon('plus') . 'New requisition</a>' : '';
layout_start($mine ? 'My requisitions' : 'Requisitions', 'requisitions', $actions);
$tabs = ['pending' => 'Awaiting approval', 'approved' => 'Approved', 'store' => 'With the store', 'rejected' => 'Rejected', 'all' => 'All'];
?>
<nav class="tabs" aria-label="Requisition stage">
  <?php foreach ($tabs as $k => $label): $n = $k === 'all' ? $counts['total'] : $counts[$k]; ?>
    <a href="<?= e(url('requisitions', ['status' => $k])) ?>" class="<?= $tab === $k ? 'on' : '' ?>"><?= e($label) ?><b><?= (int)$n ?></b></a>
  <?php endforeach; ?>
</nav>
<?php if (!$rows): ?>
  <?= empty_state($tab === 'pending' ? 'Nothing waiting for approval' : 'No requisitions here', $mine ? 'Raise a requisition when the site needs materials, plant or labour.' : 'Requisitions from the site appear here.', can('req.create') ? '<a class="btn primary" href="' . e(url('requisition_new')) . '">New requisition</a>' : '') ?>
<?php else: ?>
<div class="table-wrap">
<table class="grid clickable">
  <thead><tr><th>No.</th><th>Date</th><th>Site</th><th>Items</th><th>Requested by</th><th class="num">Amount</th><th>Stage</th></tr></thead>
  <tbody>
  <?php foreach ($rows as $r): $href = url('requisition', ['id' => $r['id']]); [$sk, $sl] = req_state($r, $r['dispatch_id'] ? ['id' => $r['dispatch_id']] : null); ?>
    <tr data-href="<?= e($href) ?>">
      <td data-label="No."><a href="<?= e($href) ?>">#<?= (int)$r['id'] ?></a></td>
      <td data-label="Date"><?= e(fdate($r['request_date'])) ?></td>
      <td data-label="Site"><?= e($r['site']) ?></td>
      <td data-label="Items" class="wrap"><strong><?= e($r['item']) ?></strong><small class="muted"><?= (int)$r['n'] ?> line<?= (int)$r['n'] === 1 ? '' : 's' ?><?= $r['reason'] ? ' · ' . e(mb_strimwidth($r['reason'], 0, 60, '…')) : '' ?></small></td>
      <td data-label="Requested by"><?= e($r['who']) ?></td>
      <td data-label="Amount" class="num"><?= $r['approved_amount'] !== null ? e(money2($r['approved_amount'])) : ($r['estimated_amount'] !== null ? '<span class="muted">≈ ' . e(money2($r['estimated_amount'])) . '</span>' : '—') ?></td>
      <td data-label="Stage"><?= pill($sk, $sl) ?></td>
    </tr>
  <?php endforeach; ?>
  </tbody>
</table>
</div>
<?php endif; ?>
<?php layout_end();
