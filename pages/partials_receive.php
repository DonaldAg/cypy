<?php
/** Delivery form shared by the requisition page and the store page. Expects $id and $outstanding. */
declare(strict_types=1);
if (!isset($id, $outstanding)) { exit; }
?>
<form method="post" action="index.php" class="receive-form">
  <?= csrf_field() ?><?= hidden('action', 'receive_delivery') ?><?= hidden('id', $id) ?>
  <h3 class="label spaced">Record what arrived</h3>
  <div class="lines receive">
    <?php foreach ($outstanding as $i): $left = (float)($i['approved_quantity'] ?? $i['quantity']) - (float)$i['received_qty']; ?>
      <div class="line">
        <div class="line-desc"><strong><?= e($i['description']) ?></strong><small class="muted">Outstanding <?= e(qty_fmt($left) . ' ' . ($i['unit'] ?? '')) ?></small></div>
        <label class="field"><span>Received now</span><input name="received[<?= (int)$i['id'] ?>]" inputmode="decimal" placeholder="<?= e(qty_fmt($left)) ?>"></label>
      </div>
    <?php endforeach; ?>
  </div>
  <div class="form-grid">
    <label class="field"><span>Date received</span><input type="date" name="received_on" value="<?= e(today()) ?>" max="<?= e(today()) ?>" required></label>
    <label class="field"><span>Delivery note number (optional)</span><input name="delivery_reference" maxlength="130"></label>
    <label class="field span-2"><span>Remarks (shortages, damage)</span><input name="remarks" maxlength="2000"></label>
  </div>
  <div class="form-foot"><button class="btn primary"><?= icon('check') ?>Record delivery</button></div>
</form>
