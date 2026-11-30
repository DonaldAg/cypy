<?php
/** One expense: details, receipt, where it came from, history and corrections. */
declare(strict_types=1);

$id = get_int('id');
$x = one('SELECT e.*, c.name category, s.name site, u.display_name created_name, v.display_name voided_name FROM expenses e
          LEFT JOIN categories c ON c.id=e.category_id LEFT JOIN sites s ON s.id=e.site_id LEFT JOIN users u ON u.id=e.created_by
          LEFT JOIN users v ON v.id=e.voided_by WHERE e.id = ?', [$id]);
if (!$x) { throw new UserError('Expense #' . $id . ' was not found.'); }
$linked = all("SELECT i.*, p.name partner FROM cypy_pool_injections i JOIN partners p ON p.id=i.partner_id WHERE i.linked_expense_id = ?", [$id]);
$legacyReq = one('SELECT p.requisition_id FROM requisition_payment_allocations a JOIN requisition_payments p ON p.id=a.payment_id WHERE a.expense_id = ?', [$id]);
$history = all("SELECT a.*, u.display_name who FROM audit_logs a LEFT JOIN users u ON u.id=a.user_id WHERE a.entity_type IN ('expense','expenses') AND a.entity_id = ? ORDER BY a.id", [$id]);
$sources = ['legacy' => 'Recorded before the pooled account', 'manual' => 'Entered directly, paid from the pool', 'requisition' => 'Approved requisition, paid from the pool', 'direct_spend' => 'Paid by a partner out of pocket'];

$actions = '';
if ($x['status'] === 'posted') {
    if (can('expense.edit') && $x['entry_source'] !== 'requisition') { $actions .= '<a class="btn" href="' . e(url('expense_form', ['id' => $id])) . '">' . icon('edit') . 'Edit</a>'; }
    $actions .= void_button('void_expense', $id, 'Expense #' . $id . ' · ' . $x['description'] . ' · ' . money($x['amount']));
}
layout_start('Expense #' . $id, 'expenses', $actions, '<a href="' . e(url('expenses')) . '">Expenses</a>');
?>
<div class="cols wide-left">
  <section class="card">
    <div class="doc-head">
      <div><h2><?= e($x['description']) ?></h2><p class="muted"><?= e($x['category']) ?> · <?= e($x['site']) ?></p></div>
      <div class="doc-amount <?= $x['status'] === 'void' ? 'struck' : '' ?>"><?= e(money($x['amount'])) ?></div>
    </div>
    <?php if ($x['status'] === 'void'): ?><div class="notice danger"><?= icon('ban') ?><div><strong>Void.</strong> <?= e($x['void_reason']) ?><?= $x['voided_name'] ? ' — ' . e($x['voided_name']) : '' ?><?= $x['voided_at'] ? ', ' . e(fdate($x['voided_at'], 'j M Y H:i')) : '' ?></div></div><?php endif; ?>
    <dl class="facts">
      <div><dt>Date paid</dt><dd><?= e(fdate($x['spent_on'], 'l j F Y')) ?></dd></div>
      <div><dt>Paid to</dt><dd><?= e($x['vendor'] ?: '—') ?></dd></div>
      <div><dt>Quantity</dt><dd><?= $x['quantity'] !== null ? e(qty_fmt($x['quantity']) . ' ' . ($x['unit'] ?? '')) : '—' ?><?= $x['unit_price'] !== null ? ' at ' . e(money($x['unit_price'])) : '' ?></dd></div>
      <div><dt>Reference</dt><dd class="wrap"><?= e($x['reference_no'] ?: '—') ?></dd></div>
      <div><dt>Source</dt><dd><?= e($sources[$x['entry_source']] ?? $x['entry_source']) ?>
        <?php if ($x['requisition_id']): ?> · <a href="<?= e(url('requisition', ['id' => $x['requisition_id']])) ?>">requisition #<?= (int)$x['requisition_id'] ?></a><?php endif; ?>
        <?php if ($legacyReq): ?> · <a href="<?= e(url('requisition', ['id' => $legacyReq['requisition_id']])) ?>">requisition #<?= (int)$legacyReq['requisition_id'] ?></a><?php endif; ?></dd></div>
      <div><dt>Recorded by</dt><dd><?= e($x['created_name'] ?: 'Import') ?> · <?= e(fdate($x['created_at'], 'j M Y H:i')) ?></dd></div>
    </dl>
    <?php if ($x['notes']): ?><h3 class="label">Notes</h3><p class="note-box"><?= nl2br(e($x['notes'])) ?></p><?php endif; ?>
    <?php foreach ($linked as $l): ?>
      <div class="notice ok"><?= icon('in') ?><div><?= e($l['partner']) ?> paid this out of pocket, so <?= e(money($l['amount'])) ?> was credited to their capital (<a href="<?= e(url('injections', ['hl' => $l['id']])) ?>"><?= e($l['reference_no']) ?></a><?= $l['status'] === 'void' ? ', now void' : '' ?>).</div></div>
    <?php endforeach; ?>
  </section>
  <aside class="card">
    <h2 class="label">Receipt</h2>
    <?php if ($x['receipt_path']): $rurl = url('receipt', ['id' => $id]); ?>
      <?php if (str_starts_with((string)$x['receipt_mime'], 'image/')): ?><a href="<?= e($rurl) ?>" target="_blank" rel="noopener"><img class="receipt-img" src="<?= e($rurl) ?>" alt="Receipt for expense #<?= $id ?>"></a>
      <?php else: ?><a class="btn" href="<?= e($rurl) ?>" target="_blank" rel="noopener"><?= icon('doc') ?>Open PDF receipt</a><?php endif; ?>
    <?php else: ?><p class="muted">No receipt attached.<?= can('expense.edit') && $x['status'] === 'posted' && $x['entry_source'] !== 'requisition' ? ' Edit the expense to add one.' : '' ?></p><?php endif; ?>
    <h2 class="label spaced">History</h2>
    <ol class="timeline">
      <?php foreach ($history as $h): $d = json_decode((string)$h['details'], true) ?: []; ?>
        <li><strong><?= e(ucfirst(str_replace('_', ' ', $h['action']))) ?></strong> by <?= e($h['who'] ?: 'system') ?><small><?= e(fdate($h['created_at'], 'j M Y H:i')) ?><?= isset($d['reason']) ? ' · ' . e($d['reason']) : '' ?></small></li>
      <?php endforeach; ?>
      <?php if (!$history): ?><li class="muted">No changes recorded.</li><?php endif; ?>
    </ol>
  </aside>
</div>
<?php layout_end();
