<?php
/** Partner injections: money put into the pool. Admin records and verifies; partners claim their own. */
declare(strict_types=1);

$own = !can('statement.all') ? my_partner_id() : null;
$status = in_array($_GET['status'] ?? '', ['posted', 'pending', 'void'], true) ? $_GET['status'] : '';
$partner = $own ?? get_int('partner');
$type = in_array($_GET['kind'] ?? '', ['deposit', 'direct_expense', 'historical', 'opening'], true) ? $_GET['kind'] : '';
$hl = get_int('hl');
$pageNo = max(1, get_int('p', 1));
$per = 50;

$w = '1=1'; $args = [];
if ($partner) { $w .= ' AND i.partner_id = ?'; $args[] = $partner; }
if ($status) { $w .= ' AND i.status = ?'; $args[] = $status; }
if ($type) { $w .= ' AND i.source_type = ?'; $args[] = $type; }
$count = (int)scalar("SELECT COUNT(*) FROM cypy_pool_injections i WHERE $w", $args);
$rows = all("SELECT i.*, p.name partner, u.display_name created_name, v.display_name verified_name, x.display_name voided_name
             FROM cypy_pool_injections i JOIN partners p ON p.id = i.partner_id LEFT JOIN users u ON u.id = i.created_by
             LEFT JOIN users v ON v.id = i.verified_by LEFT JOIN users x ON x.id = i.voided_by
             WHERE $w ORDER BY (i.status = 'pending') DESC, i.injected_on DESC, i.id DESC LIMIT $per OFFSET " . (($pageNo - 1) * $per), $args);
$cap = partner_capital();
$kinds = ['deposit' => 'Deposit', 'direct_expense' => 'Paid a supplier', 'historical' => 'Brought forward', 'opening' => 'Opening balance'];
$showForm = isset($_GET['new']) || old('amount', '') !== '';
$canRecord = can('injection.record');
$canClaim = !$canRecord && can('injection.claim') && my_partner_id();

$actions = ($canRecord || $canClaim) ? '<button class="btn primary" type="button" data-toggle="inj-form">' . icon('plus') . ($canRecord ? 'Record injection' : 'I put money in') . '</button>' : '';
layout_start('Injections', 'injections', $actions);
?>
<section class="card form-card<?= $showForm ? '' : ' is-hidden' ?>" id="inj-form">
  <header class="card-head"><h2><?= $canRecord ? 'Record money put into the pool' : 'Tell the administrator you put money in' ?></h2></header>
  <?php if ($canClaim): ?><p class="muted">Your claim shows as pending until the administrator checks it against the M-Pesa or bank record. Only verified money counts in the pool.</p><?php endif; ?>
  <?php if ($canRecord): ?><p class="muted">Use this for deposits into the project account. If a partner paid a supplier directly, record it as an expense and choose that partner under “Who paid”, so the spend and their capital are both recorded.</p><?php endif; ?>
  <form method="post" action="index.php" class="form-grid">
    <?= csrf_field() ?><input type="hidden" name="action" value="<?= $canRecord ? 'record_injection' : 'claim_injection' ?>">
    <?php if ($canRecord): ?>
      <label class="field"><span>Partner</span><select name="partner_id" required><?= options(partners(), old('partner_id'), 'Choose partner') ?></select></label>
    <?php endif; ?>
    <label class="field"><span>Amount (KSh)</span><input name="amount" inputmode="decimal" required value="<?= e(old('amount')) ?>" placeholder="0.00"></label>
    <label class="field"><span>Date received</span><input type="date" name="injected_on" required value="<?= e(old('injected_on', today())) ?>" max="<?= e(today()) ?>"></label>
    <label class="field"><span>How</span><select name="method"><?php foreach (INJECTION_METHODS as $m) { if ($m === 'Paid supplier directly') { continue; } echo '<option' . (old('method', 'M-Pesa') === $m ? ' selected' : '') . '>' . e($m) . '</option>'; } ?></select></label>
    <label class="field"><span>Transaction reference<?= $canClaim ? '' : ' (optional)' ?></span><input name="reference_no" value="<?= e(old('reference_no')) ?>" placeholder="e.g. UKU7X465NV" <?= $canClaim ? 'required' : '' ?>></label>
    <label class="field span-2"><span>Notes (optional)</span><input name="notes" value="<?= e(old('notes')) ?>" maxlength="2000" placeholder="Anything the other partners should know"></label>
    <div class="form-foot span-2"><button class="btn primary" type="submit"><?= $canRecord ? 'Add to the pool' : 'Send for verification' ?></button><button class="btn ghost" type="button" data-toggle="inj-form">Cancel</button></div>
  </form>
</section>

<div class="capital-cards">
  <?php foreach ($cap as $i => $c): if ($own && (int)$c['id'] !== $own) { continue; } ?>
    <a class="cap-card" href="<?= e(url('statement', ['partner' => $c['id']])) ?>">
      <i class="seg s<?= $i % 4 ?>"></i><span><?= e($c['name']) ?></span>
      <strong><?= e(money($c['injected'])) ?></strong>
      <small><?= e(number_format($c['share'], 1)) ?>% of capital · <?= (int)$c['entries'] ?> entries</small>
    </a>
  <?php endforeach; ?>
</div>

<form class="filters" method="get">
  <input type="hidden" name="page" value="injections">
  <?php if (!$own): ?><label class="field"><span>Partner</span><select name="partner" data-autosubmit><?= options(partners(), $partner, 'All partners') ?></select></label><?php endif; ?>
  <label class="field"><span>Status</span><select name="status" data-autosubmit><option value="">Any</option><?php foreach (['posted' => 'In the pool', 'pending' => 'Awaiting verification', 'void' => 'Void'] as $k => $v): ?><option value="<?= $k ?>"<?= $status === $k ? ' selected' : '' ?>><?= $v ?></option><?php endforeach; ?></select></label>
  <label class="field"><span>Type</span><select name="kind" data-autosubmit><option value="">Any</option><?php foreach ($kinds as $k => $v): ?><option value="<?= $k ?>"<?= $type === $k ? ' selected' : '' ?>><?= $v ?></option><?php endforeach; ?></select></label>
</form>

<?php if (!$rows): ?>
  <?= empty_state('No injections match', 'Change the filters, or record the first injection.') ?>
<?php else: ?>
<div class="table-wrap">
<table class="grid">
  <thead><tr><th>Date</th><th>Partner</th><th>Type</th><th>Reference</th><th>Details</th><th class="num">Amount</th><th>Status</th><th></th></tr></thead>
  <tbody>
  <?php foreach ($rows as $r): ?>
    <tr class="<?= $r['status'] === 'void' ? 'voided' : '' ?><?= (int)$r['id'] === $hl ? ' hl' : '' ?>" id="inj-<?= (int)$r['id'] ?>">
      <td data-label="Date"><?= e(fdate($r['injected_on'])) ?></td>
      <td data-label="Partner"><strong><?= e($r['partner']) ?></strong></td>
      <td data-label="Type"><?= e($kinds[$r['source_type']] ?? $r['source_type']) ?><?php if ($r['linked_expense_id']): ?> · <a href="<?= e(url('expense', ['id' => $r['linked_expense_id']])) ?>">expense #<?= (int)$r['linked_expense_id'] ?></a><?php endif; ?></td>
      <td data-label="Reference" class="mono-ish"><?= e($r['reference_no']) ?></td>
      <td data-label="Details" class="wrap"><?= e($r['notes'] ?: $r['method']) ?>
        <?php if ($r['status'] === 'void'): ?><small class="void-note">Voided by <?= e($r['voided_name'] ?: 'system') ?>: <?= e($r['void_reason']) ?></small><?php endif; ?>
        <small class="muted">Recorded by <?= e($r['created_name']) ?><?= $r['verified_name'] && $r['status'] === 'posted' && $r['verified_name'] !== $r['created_name'] ? ', verified by ' . e($r['verified_name']) : '' ?></small>
      </td>
      <td data-label="Amount" class="num pos"><?= e(money2($r['amount'])) ?></td>
      <td data-label="Status"><?= $r['status'] === 'posted' ? pill('ok', 'In the pool') : ($r['status'] === 'pending' ? pill('wait', 'To verify') : pill('void', 'Void')) ?></td>
      <td class="row-actions">
        <?php if ($r['status'] === 'pending' && can('injection.record')): ?>
          <form method="post" action="index.php"><?= csrf_field() ?><?= hidden('action', 'verify_injection') ?><?= hidden('id', $r['id']) ?><?= return_field() ?><button class="btn sm primary"><?= icon('check', 15) ?>Verify</button></form>
          <?= void_button('void_injection', (int)$r['id'], 'Reject ' . $r['partner'] . '’s claim of ' . money($r['amount']), 'Reject') ?>
        <?php elseif ($r['status'] === 'posted' && $r['source_type'] !== 'direct_expense'): ?>
          <?= void_button('void_injection', (int)$r['id'], $r['partner'] . ' · ' . money($r['amount']) . ' on ' . fdate($r['injected_on'])) ?>
        <?php endif; ?>
      </td>
    </tr>
  <?php endforeach; ?>
  </tbody>
</table>
</div>
<?= pager($count, $per, $pageNo, array_filter(['partner' => $own ? null : $partner, 'status' => $status, 'kind' => $type]), 'injections') ?>
<?php endif; ?>
<?php layout_end();
