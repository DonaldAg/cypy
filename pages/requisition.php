<?php
/** One requisition: review and approve (deducts the pool), reject, send to store, record deliveries, reverse. */
declare(strict_types=1);

if (role() === 'storeman') { go('store', ['id' => get_int('id')]); }
$id = get_int('id');
$r = req_row($id);
if (role() === 'site_agent' && (int)$r['created_by'] !== (int)user()['id']) { throw new Forbidden('You can only open requisitions you raised.'); }
$items = req_items($id);
$dispatch = req_dispatch($id);
[$sk, $sl] = req_state($r, $dispatch, $items);
$expenses = req_expenses($id);
$legacyPays = all('SELECT p.*, u.display_name who, fp.name funder FROM requisition_payments p LEFT JOIN users u ON u.id=p.paid_by_user_id LEFT JOIN partners fp ON fp.id=p.funding_partner_id WHERE p.requisition_id=? ORDER BY p.id', [$id]);
$receipts = $dispatch ? all('SELECT r.*, u.display_name who FROM cypy_store_receipts r LEFT JOIN users u ON u.id=r.received_by WHERE r.dispatch_id=? ORDER BY r.id', [$dispatch['id']]) : [];
$pending = $r['status'] === 'pending';
$approved = in_array($r['status'], ['approved', 'purchased', 'partially_paid'], true);
$canApprove = $pending && can('req.approve');
$seePrices = role() !== 'storeman';
$pool = can('finance.view') ? pool_totals() : null;
$outstanding = array_filter($items, static fn($i) => (float)($i['approved_quantity'] ?? $i['quantity']) - (float)$i['received_qty'] > 0.0005 && (float)($i['approved_quantity'] ?? $i['quantity']) > 0);

$actions = '<a class="btn" href="' . e(url('requisition_pdf', ['id' => $id])) . '" target="_blank" rel="noopener">' . icon('print') . 'PDF</a>';
if ($approved || $dispatch) { $actions .= '<a class="btn" href="' . e(url('requisition_pdf', ['id' => $id, 'copy' => 'store'])) . '" target="_blank" rel="noopener">' . icon('box') . 'Store copy</a>'; }
if (!$pending && can('void') && !$receipts) {
    $actions .= void_button('reverse_requisition', $id, 'Requisition #' . $id . ($approved ? ' · its ' . count($expenses) . ' expense(s) will be voided and ' . money(array_sum(array_column($expenses, 'amount'))) . ' returned to the pool' : ''), $approved ? 'Reverse approval' : 'Reopen');
}
layout_start('Requisition #' . $id, 'requisitions', $actions, '<a href="' . e(url('requisitions')) . '">Requisitions</a>');
?>
<section class="card">
  <div class="doc-head">
    <div>
      <h2><?= e($r['item']) ?></h2>
      <p class="muted"><?= e($r['site_name']) ?> · raised by <?= e($r['requested_by']) ?> for <?= e(fdate($r['request_date'], 'l j F Y')) ?></p>
      <?php if ($r['reason']): ?><p><?= nl2br(e($r['reason'])) ?></p><?php endif; ?>
    </div>
    <div class="doc-state"><?= pill($sk, $sl) ?>
      <?php if ($approved && $r['approved_amount'] !== null && $seePrices): ?><div class="doc-amount"><?= e(money($r['approved_amount'])) ?></div><small class="muted">approved by <?= e($r['decided_by_name'] ?: '—') ?><?= $r['paid_on'] ? ', paid ' . e(fdate($r['paid_on'])) : '' ?></small><?php endif; ?>
    </div>
  </div>
  <?php if ($r['status'] === 'rejected'): ?><div class="notice danger"><?= icon('ban') ?><div><strong>Rejected<?= $r['decided_by_name'] ? ' by ' . e($r['decided_by_name']) : '' ?>.</strong> <?= e($r['decision_reason']) ?></div></div><?php endif; ?>
  <?php if ($pending && $r['decision_reason']): ?><div class="notice"><?= icon('undo') ?><div><?= e($r['decision_reason']) ?></div></div><?php endif; ?>

<?php if ($canApprove): ?>
  <form method="post" action="index.php" data-approve-form>
    <?= csrf_field() ?><?= hidden('action', 'approve_requisition') ?><?= hidden('id', $id) ?>
    <h3 class="label spaced">Review and approve</h3>
    <p class="hint">Adjust quantities and prices to what will actually be paid. Set a quantity to 0 to leave a line out. Each approved line becomes an expense from the pool.</p>
    <div class="lines approve" data-lines>
      <div class="line head" aria-hidden="true"><span>Item</span><span>Requested</span><span>Approve qty</span><span>Unit price</span><span>Category</span><span class="num">Total</span></div>
      <?php foreach ($items as $i): ?>
        <div class="line" data-line>
          <div class="line-desc"><strong><?= e($i['description']) ?></strong><?php if ($i['estimated_unit_price'] !== null): ?><small class="muted">Estimate <?= e(money($i['estimated_unit_price'])) ?> each</small><?php endif; ?></div>
          <div class="line-req" data-label="Requested"><?= e(qty_fmt($i['quantity']) . ' ' . ($i['unit'] ?? '')) ?></div>
          <label class="field"><span>Approve qty</span><input name="lines[<?= (int)$i['id'] ?>][quantity]" inputmode="decimal" value="<?= e(qty_fmt($i['quantity'])) ?>" data-qty></label>
          <label class="field"><span>Unit price</span><input name="lines[<?= (int)$i['id'] ?>][unit_price]" inputmode="decimal" value="<?= e($i['estimated_unit_price'] !== null ? money2($i['estimated_unit_price']) : '') ?>" data-price></label>
          <label class="field"><span>Category</span><select name="lines[<?= (int)$i['id'] ?>][category_id]"><?= options(categories(), $i['category_id'], 'Choose') ?></select></label>
          <output class="num line-total" data-line-total>—</output>
        </div>
      <?php endforeach; ?>
    </div>
    <div class="form-grid">
      <label class="field"><span>Date paid</span><input type="date" name="paid_on" value="<?= e(today()) ?>" max="<?= e(today()) ?>" required></label>
      <label class="field"><span>Supplier (optional)</span><input name="vendor" maxlength="190"></label>
      <label class="field"><span>Payment reference (optional)</span><input name="reference" maxlength="130" placeholder="M-Pesa or bank code"></label>
      <label class="field"><span>Note (optional)</span><input name="notes" maxlength="500"></label>
    </div>
    <div class="approve-bar">
      <div><span class="muted">To be paid from the pool</span><strong data-grand>KSh 0</strong><?php if ($pool): ?><small class="muted" data-available="<?= e((string)$pool['balance']) ?>">Available: <?= e(money($pool['balance'])) ?></small><?php endif; ?></div>
      <?php if (is_admin() && overdraft_blocked()): ?><label class="check"><input type="checkbox" name="override" value="1"> Allow overdraw</label><?php endif; ?>
      <button class="btn primary" type="submit" data-confirm="Approve and take this amount from the pool?"><?= icon('check') ?>Approve and pay</button>
    </div>
  </form>
  <details class="reject">
    <summary class="btn danger-ghost"><?= icon('ban', 15) ?>Reject instead</summary>
    <form method="post" action="index.php" class="inline-form">
      <?= csrf_field() ?><?= hidden('action', 'reject_requisition') ?><?= hidden('id', $id) ?>
      <label class="field grow"><span>Reason the site will see</span><input name="reason" required maxlength="250" placeholder="e.g. Already bought on 19 Nov, or prices too high"></label>
      <button class="btn danger">Reject requisition</button>
    </form>
  </details>
<?php else: ?>
  <div class="table-wrap">
  <table class="grid">
    <thead><tr><th>Item</th><th class="num">Requested</th><?php if ($seePrices): ?><th class="num">Est. price</th><?php endif; ?>
      <?php if ($approved): ?><th class="num">Approved</th><?php if ($seePrices): ?><th class="num">Unit price</th><th class="num">Paid</th><?php endif; ?><?php endif; ?>
      <?php if ($dispatch): ?><th class="num">Received</th><?php endif; ?><th>Category</th></tr></thead>
    <tbody>
    <?php foreach ($items as $i): $aq = $i['approved_quantity']; ?>
      <tr>
        <td data-label="Item" class="wrap"><strong><?= e($i['description']) ?></strong><?php if ($i['linked_expense_id']): ?><small><a href="<?= e(url('expense', ['id' => $i['linked_expense_id']])) ?>">expense #<?= (int)$i['linked_expense_id'] ?></a><?= $i['expense_status'] === 'void' ? ' · void' : '' ?></small>
          <?php if ($i['expense_status'] === 'posted' && $receipts): ?><?= void_button('void_expense', (int)$i['linked_expense_id'], $i['description'] . ' on requisition #' . $id, 'Void line') ?><?php endif; ?><?php endif; ?></td>
        <td data-label="Requested" class="num"><?= e(qty_fmt($i['quantity']) . ' ' . ($i['unit'] ?? '')) ?></td>
        <?php if ($seePrices): ?><td data-label="Est. price" class="num"><?= $i['estimated_unit_price'] !== null ? e(money2($i['estimated_unit_price'])) : '—' ?></td><?php endif; ?>
        <?php if ($approved): ?>
          <td data-label="Approved" class="num"><?= e(qty_fmt($aq)) ?></td>
          <?php if ($seePrices): ?><td data-label="Unit price" class="num"><?= $i['approved_unit_price'] !== null ? e(money2($i['approved_unit_price'])) : '—' ?></td>
          <td data-label="Paid" class="num"><?= $aq !== null && $i['approved_unit_price'] !== null ? e(money2((float)$aq * (float)$i['approved_unit_price'])) : '—' ?></td><?php endif; ?>
        <?php endif; ?>
        <?php if ($dispatch): ?><td data-label="Received" class="num"><?= e(qty_fmt($i['received_qty'])) ?></td><?php endif; ?>
        <td data-label="Category"><?= e($i['category_name'] ?: '—') ?></td>
      </tr>
    <?php endforeach; ?>
    </tbody>
  </table>
  </div>
<?php endif; ?>
</section>

<?php if ($legacyPays && $seePrices): ?>
<section class="card">
  <h2 class="label">Payments recorded before the pooled account</h2>
  <ul class="feed">
  <?php foreach ($legacyPays as $p): ?>
    <li><span class="dir out"><?= icon('out', 16) ?></span><span><strong><?= e(money($p['amount'])) ?> on <?= e(fdate($p['paid_on'])) ?></strong><small>Recorded by <?= e($p['who']) ?><?= $p['notes'] ? ' · ' . e($p['notes']) : '' ?></small></span><?= $p['status'] === 'void' ? pill('void', 'Void') : pill('ok', 'Posted') ?></li>
  <?php endforeach; ?>
  </ul>
</section>
<?php endif; ?>

<?php if ($approved): ?>
<section class="card">
  <header class="card-head"><h2>Store</h2><?php if ($dispatch): ?><span class="muted">Sent by <?= e($dispatch['dispatched_by_name']) ?> on <?= e(fdate($dispatch['dispatched_at'], 'j M Y H:i')) ?></span><?php endif; ?></header>
  <?php if (!$dispatch): ?>
    <?php if (can('store.dispatch')): ?>
      <form method="post" action="index.php" class="inline-form">
        <?= csrf_field() ?><?= hidden('action', 'dispatch_requisition') ?><?= hidden('id', $id) ?>
        <label class="field grow"><span>Note to the storeman (optional)</span><input name="delivery_notes" maxlength="1500" placeholder="e.g. Deliver to Umoja yard"></label>
        <button class="btn primary"><?= icon('truck') ?>Send to the store</button>
      </form>
      <p class="hint">The storeman sees items and quantities only, never prices.</p>
    <?php else: ?><p class="muted">Not yet sent to the store.</p><?php endif; ?>
  <?php else: ?>
    <?php if ($dispatch['delivery_notes']): ?><p><?= e($dispatch['delivery_notes']) ?></p><?php endif; ?>
    <?php foreach ($receipts as $rc): ?>
      <div class="notice ok"><?= icon('box') ?><div>Received on <?= e(fdate($rc['received_on'])) ?> by <?= e($rc['who']) ?><?= $rc['delivery_reference'] ? ' · delivery note ' . e($rc['delivery_reference']) : '' ?><?= $rc['remarks'] ? ' — ' . e($rc['remarks']) : '' ?></div></div>
    <?php endforeach; ?>
    <?php if ($outstanding && can('store.receive')): require __DIR__ . '/partials_receive.php'; endif; ?>
  <?php endif; ?>
</section>
<?php endif; ?>
<?php layout_end();
