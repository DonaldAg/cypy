<?php
/** Raise a requisition (site agent, partner, admin). */
declare(strict_types=1);
$items = old('items', []);
if (!is_array($items) || !$items) { $items = array_fill(0, 3, []); }
layout_start('New requisition', 'requisitions', '', '<a href="' . e(url('requisitions')) . '">Requisitions</a>');
?>
<form method="post" action="index.php" class="card form-card" data-req-form>
  <?= csrf_field() ?><input type="hidden" name="action" value="create_requisition">
  <div class="form-grid">
    <label class="field"><span>Site</span><select name="site_id" required><?= options(role() === 'site_agent' ? work_sites() : sites(), old('site_id'), 'Choose site') ?></select></label>
    <label class="field"><span>Date needed</span><input type="date" name="request_date" required value="<?= e(old('request_date', today())) ?>"></label>
    <label class="field span-2"><span>Purpose (optional)</span><input name="reason" maxlength="4000" value="<?= e(old('reason')) ?>" placeholder="e.g. Culvert crossing at chainage 0+640"></label>
  </div>
  <h2 class="label spaced">Items</h2>
  <div class="lines" data-lines>
    <div class="line head" aria-hidden="true"><span>Description</span><span>Qty</span><span>Unit</span><span>Est. unit price</span><span>Category</span><span class="num">Est. total</span><span></span></div>
    <?php foreach ($items as $n => $it): ?>
      <div class="line" data-line>
        <label class="field"><span>Description</span><input name="items[<?= $n ?>][description]" value="<?= e($it['description'] ?? '') ?>" maxlength="255" placeholder="Item or service"></label>
        <label class="field"><span>Qty</span><input name="items[<?= $n ?>][quantity]" value="<?= e($it['quantity'] ?? '') ?>" inputmode="decimal" data-qty></label>
        <label class="field"><span>Unit</span><input name="items[<?= $n ?>][unit]" value="<?= e($it['unit'] ?? '') ?>" maxlength="40" placeholder="bags"></label>
        <label class="field"><span>Est. unit price</span><input name="items[<?= $n ?>][unit_price]" value="<?= e($it['unit_price'] ?? '') ?>" inputmode="decimal" data-price></label>
        <label class="field"><span>Category</span><select name="items[<?= $n ?>][category_id]"><?= options(categories(), $it['category_id'] ?? '', '—') ?></select></label>
        <output class="num line-total" data-line-total>—</output>
        <button type="button" class="ghost-icon" data-remove-line aria-label="Remove line"><?= icon('x', 16) ?></button>
      </div>
    <?php endforeach; ?>
  </div>
  <div class="lines-foot">
    <button type="button" class="btn sm" data-add-line><?= icon('plus', 15) ?>Add line</button>
    <div class="grand">Estimated total <strong data-grand>KSh 0</strong></div>
  </div>
  <p class="hint">Nothing is paid when you submit. A partner or the administrator reviews the quantities and prices, and approval takes the money from the pool.</p>
  <div class="form-foot"><button class="btn primary" type="submit">Send for approval</button><a class="btn ghost" href="<?= e(url('requisitions')) ?>">Cancel</a></div>
</form>
<?php layout_end();
