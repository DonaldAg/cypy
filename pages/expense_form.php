<?php
/** Record a new expense, or correct one (administrator). */
declare(strict_types=1);

$id = get_int('id');
$x = null;
if ($id) {
    need('expense.edit');
    $x = expense_row($id);
    if ($x['status'] !== 'posted') { throw new UserError('Voided expenses cannot be edited.'); }
    if ($x['entry_source'] === 'requisition') { throw new UserError('Requisition expenses are corrected by reversing the approval.'); }
}
$v = static fn(string $k, mixed $d = '') => old($k, $x[$k] ?? $d);
$site = $x['site_id'] ?? (get_int('site') ?: (work_sites()[0]['id'] ?? ''));
$date = $x['spent_on'] ?? get_date('date', today());
$pool = pool_totals();
$crumb = '<a href="' . e(url('expenses')) . '">Expenses</a>' . ($id ? ' / <a href="' . e(url('expense', ['id' => $id])) . '">#' . $id . '</a>' : '');
layout_start($id ? 'Edit expense #' . $id : 'Record an expense', 'expenses', '', $crumb);
?>
<form method="post" action="index.php" enctype="multipart/form-data" class="card form-card" data-expense-form>
  <?= csrf_field() ?>
  <input type="hidden" name="action" value="<?= $id ? 'update_expense' : 'record_expense' ?>">
  <?php if ($id): ?><input type="hidden" name="id" value="<?= $id ?>"><?php endif; ?>
  <?php if (isset($_GET['again'])): ?><div class="notice ok"><?= icon('check') ?><div>Saved. Record the next one.</div></div><?php endif; ?>

  <div class="form-grid">
    <label class="field span-2"><span>What was paid for</span><input name="description" required maxlength="255" value="<?= e($v('description')) ?>" placeholder="e.g. Excavator diesel, 80 litres" autofocus></label>
    <label class="field"><span>Date paid</span><input type="date" name="spent_on" required value="<?= e(old('spent_on', $date)) ?>" max="<?= e(today()) ?>"></label>
    <label class="field"><span>Site</span><select name="site_id" required><?= options(sites(), old('site_id', $site)) ?></select></label>
    <label class="field"><span>Category</span><select name="category_id" required><?= options(categories(), $v('category_id'), 'Choose category') ?></select></label>
    <label class="field"><span>Paid to (optional)</span><input name="vendor" maxlength="190" value="<?= e($v('vendor')) ?>" placeholder="Supplier or person"></label>
  </div>

  <fieldset class="money-row">
    <legend>Amount</legend>
    <label class="field"><span>Quantity</span><input name="quantity" inputmode="decimal" value="<?= e($v('quantity') !== '' && $v('quantity') !== null ? qty_fmt($v('quantity')) : '') ?>" data-qty></label>
    <label class="field"><span>Unit</span><input name="unit" maxlength="40" value="<?= e($v('unit')) ?>" placeholder="litres, bags, trips"></label>
    <label class="field"><span>Unit price</span><input name="unit_price" inputmode="decimal" value="<?= e($v('unit_price')) ?>" data-price></label>
    <label class="field big"><span>Total paid (KSh)</span><input name="amount" inputmode="decimal" required value="<?= e($v('amount')) ?>" data-amount placeholder="0.00"></label>
  </fieldset>
  <p class="hint">Quantity and unit price are optional; when both are filled the total is worked out for you.</p>

  <div class="form-grid">
    <label class="field"><span>Transaction reference</span><input name="reference_no" maxlength="130" value="<?= e($v('reference_no')) ?>" placeholder="M-Pesa or bank code"></label>
    <label class="field"><span>Receipt photo or PDF<?= $x && $x['receipt_path'] ? ' (replaces the current one)' : '' ?></span><input type="file" name="receipt" accept="image/jpeg,image/png,application/pdf" capture="environment"></label>
    <label class="field span-2"><span>Notes (optional)</span><textarea name="notes" rows="3" maxlength="4000" placeholder="Paste the M-Pesa message or add details"><?= e($v('notes')) ?></textarea></label>
  </div>

  <?php if (!$id && can('injection.record')): ?>
    <fieldset class="who-paid">
      <legend>Who paid</legend>
      <label class="radio"><input type="radio" name="paid_by" value="pool" <?= old('paid_by', 'pool') === 'pool' ? 'checked' : '' ?>><span><strong>The pool</strong><small>Paid from project money. Reduces the pool balance.</small></span></label>
      <?php foreach (partners() as $p): ?>
        <label class="radio"><input type="radio" name="paid_by" value="<?= (int)$p['id'] ?>" <?= (string)old('paid_by') === (string)$p['id'] ? 'checked' : '' ?>><span><strong><?= e($p['name']) ?> paid out of pocket</strong><small>Records the expense and credits <?= e($p['name']) ?> with the same amount as an injection. Use this to catch up on spending that was never recorded.</small></span></label>
      <?php endforeach; ?>
    </fieldset>
  <?php elseif (!$id): ?>
    <p class="hint">This is paid from the pool. Available now: <strong><?= e(money($pool['balance'])) ?></strong>.</p>
  <?php endif; ?>

  <?php if (is_admin() && overdraft_blocked()): ?>
    <label class="check"><input type="checkbox" name="override" value="1"> Allow this to overdraw the pool (available now: <?= e(money($pool['balance'])) ?>)</label>
  <?php endif; ?>

  <div class="form-foot">
    <button class="btn primary" type="submit"><?= $id ? 'Save changes' : 'Save expense' ?></button>
    <?php if (!$id): ?><button class="btn" type="submit" name="again" value="1">Save and add another</button><?php endif; ?>
    <a class="btn ghost" href="<?= e($id ? url('expense', ['id' => $id]) : url('expenses')) ?>">Cancel</a>
  </div>
</form>
<?php layout_end();
