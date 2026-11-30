<?php
/** Settings (administrator): money rules, lists, opening position, system. */
declare(strict_types=1);
$tab = in_array($_GET['tab'] ?? '', ['general', 'lists', 'opening', 'system'], true) ? $_GET['tab'] : 'general';
layout_start('Settings', 'settings');
$tabs = ['general' => 'Money rules', 'lists' => 'Sites, categories & partners', 'opening' => 'Opening position', 'system' => 'System'];
?>
<nav class="tabs"><?php foreach ($tabs as $k => $v): ?><a href="<?= e(url('settings', ['tab' => $k])) ?>" class="<?= $tab === $k ? 'on' : '' ?>"><?= e($v) ?></a><?php endforeach; ?></nav>

<?php if ($tab === 'general'): ?>
<form method="post" action="index.php" class="card form-card narrow">
  <?= csrf_field() ?><?= hidden('action', 'save_settings') ?>
  <h2>Spending rules</h2>
  <label class="check big"><input type="checkbox" name="block_overdraft" value="1" <?= overdraft_blocked() ? 'checked' : '' ?>>
    <span><strong>Only allow spending the pool can cover</strong><small>Expenses and requisition approvals are refused when they would take the pool below zero. Administrators can still override one entry at a time. Partner-paid expenses are always allowed, because they bring in the same amount they spend.</small></span></label>
  <div class="form-foot"><button class="btn primary">Save</button></div>
</form>

<?php elseif ($tab === 'lists'): ?>
<div class="cols three">
  <?php foreach (['site' => [sites(false), 'Sites'], 'category' => [categories(false), 'Expense categories'], 'partner' => [partners(), 'Partners']] as $type => [$rows, $title]): ?>
  <section class="card">
    <h2><?= e($title) ?></h2>
    <ul class="lookup">
      <?php foreach ($rows as $r): ?>
        <li><form method="post" action="index.php" class="inline-form tight"><?= csrf_field() ?><?= hidden('action', 'save_lookup') ?><?= hidden('type', $type) ?><?= hidden('id', $r['id']) ?>
          <input name="name" value="<?= e($r['name']) ?>" aria-label="Name" maxlength="120">
          <?php if ($type !== 'partner'): ?><select name="is_active" aria-label="Status"><option value="1">In use</option><option value="0"<?= isset($r['is_active']) && !(int)$r['is_active'] ? ' selected' : '' ?>>Hidden</option></select><?php endif; ?>
          <button class="btn sm">Save</button></form></li>
      <?php endforeach; ?>
    </ul>
    <form method="post" action="index.php" class="inline-form tight"><?= csrf_field() ?><?= hidden('action', 'save_lookup') ?><?= hidden('type', $type) ?>
      <input name="name" placeholder="Add <?= e(strtolower(rtrim($title, 's'))) ?>" maxlength="120" required aria-label="New name"><button class="btn sm primary"><?= icon('plus', 15) ?>Add</button></form>
    <?php if ($type === 'partner'): ?><p class="hint">After adding a partner, create their login under Users &amp; access with the Partner role.</p><?php endif; ?>
  </section>
  <?php endforeach; ?>
</div>

<?php elseif ($tab === 'opening'): ?>
  <?php if (setting('history_imported') === '1'): $cap = partner_capital(); ?>
    <section class="card narrow">
      <h2>Opening position created on <?= e(fdate(setting('history_cutover'), 'j F Y')) ?></h2>
      <p>Spending recorded before the pooled account was turned into brought-forward capital, one entry per partner per day, so the pool started balanced. Voiding or editing one of those older expenses adjusts that partner’s brought-forward capital automatically.</p>
      <ul class="capital-legend"><?php foreach ($cap as $i => $c): ?><li><i class="seg s<?= $i % 4 ?>"></i><strong><?= e($c['name']) ?></strong><span><?= e(money($c['injected'])) ?></span><span class="muted"><?= e(number_format($c['share'], 1)) ?>%</span></li><?php endforeach; ?></ul>
      <p><a href="<?= e(url('injections', ['kind' => 'historical'])) ?>">See the brought-forward entries</a></p>
    </section>
  <?php else: $pv = history_preview(); ?>
    <form method="post" action="index.php" class="card form-card">
      <?= csrf_field() ?><?= hidden('action', 'run_history') ?>
      <h2>Bring the earlier records into the pool</h2>
      <p>Before the pooled account, each expense was marked as funded by Banice or Jacob. From now on, partners only hold <em>capital</em>: the money they put in. To start the pool on a true footing, each partner is credited with exactly what they funded, as one brought-forward entry per day. The pool then starts at zero and every expense stays in the expenditure reports.</p>
      <div class="kpis">
        <div class="kpi"><span>Earlier expenses</span><strong><?= number_format($pv['expenses']) ?></strong></div>
        <div class="kpi"><span>Total spent</span><strong><?= e(money($pv['total'])) ?></strong></div>
        <?php foreach ($pv['by_partner'] as $pid => $amt): ?><div class="kpi"><span>Funded by <?= e(name_of(partners(), $pid)) ?></span><strong><?= e(money($amt)) ?></strong><small class="muted"><?= (int)($pv['days'][$pid] ?? 0) ?> days</small></div><?php endforeach; ?>
      </div>
      <?php if ($pv['undated']): ?><p class="notice"><?= icon('alert') ?><span><?= $pv['undated'] ?> expense(s) have no date; their share is brought forward as of today. You can add the date later and it will move.</span></p><?php endif; ?>
      <?php if ($pv['unattributed'] > 0): ?>
        <label class="field narrow"><span><?= e(money($pv['unattributed'])) ?> of spending has no partner. Credit it to:</span><select name="unattributed_partner" required><?= options(partners(), '', 'Choose partner') ?></select></label>
      <?php else: ?><?= hidden('unattributed_partner', 0) ?><?php endif; ?>

      <?php if ($pv['sources']): ?>
        <h3 class="label spaced">Money set aside earlier but not yet spent</h3>
        <p class="hint">These are advances and “funds available” declared in the old system that were not fully used. Tick one only if that money really exists and is now part of the pool; it will be credited to the partner who provided it. Leave unticked if it was only a promise.</p>
        <div class="table-wrap"><table class="grid">
          <thead><tr><th></th><th>Date</th><th>Kind</th><th>Provided by</th><th>Held by</th><th class="num">Declared</th><th class="num">Spent</th><th class="num">Unspent</th></tr></thead>
          <tbody><?php foreach ($pv['sources'] as $s): ?>
            <tr><td><input type="checkbox" name="sources[]" value="<?= (int)$s['id'] ?>" aria-label="Bring in source <?= (int)$s['id'] ?>"></td><td data-label="Date"><?= e(fdate($s['funded_on'])) ?></td>
              <td data-label="Kind"><?= e(['advance' => 'Advance to the other partner', 'available' => 'Declared as available'][$s['source_kind']] ?? $s['source_kind']) ?></td>
              <td data-label="Provided by"><?= e(name_of(partners(), $s['funder_partner_id'])) ?></td><td data-label="Held by"><?= e(name_of(partners(), $s['custodian_partner_id'])) ?></td>
              <td class="num" data-label="Declared"><?= e(money2($s['amount'])) ?></td><td class="num" data-label="Spent"><?= e(money2($s['used'])) ?></td><td class="num" data-label="Unspent"><strong><?= e(money2($s['unspent'])) ?></strong></td></tr>
          <?php endforeach; ?></tbody>
        </table></div>
      <?php endif; ?>
      <label class="field narrow spaced"><span>Type YES to create the opening position</span><input name="confirm" required pattern="YES" autocomplete="off"></label>
      <div class="form-foot"><button class="btn primary">Create opening position</button></div>
      <p class="hint">This runs once. Nothing is deleted; the older funding tables stay untouched for reference.</p>
    </form>
  <?php endif; ?>

<?php else: ?>
<section class="card narrow">
  <h2>System</h2>
  <dl class="facts">
    <div><dt>Version</dt><dd><?= e(APP_VERSION) ?></dd></div>
    <div><dt>Database schema</dt><dd><?= e(setting('schema_version', 'not upgraded')) ?></dd></div>
    <div><dt>PHP</dt><dd><?= e(PHP_VERSION) ?></dd></div>
    <div><dt>Database</dt><dd><?= e((string)scalar('SELECT VERSION()')) ?></dd></div>
    <div><dt>Server time</dt><dd><?= e(now_label()) ?></dd></div>
    <div><dt>Receipt storage</dt><dd><?= is_writable(APP_ROOT . '/storage/receipts') ? 'Writable' : '<strong class="negv">Not writable — receipts cannot be uploaded</strong>' ?></dd></div>
  </dl>
  <form method="post" action="index.php"><?= csrf_field() ?><?= hidden('action', 'run_upgrade') ?><button class="btn">Re-run database upgrade</button></form>
  <p class="hint">Safe to run again after installing a new version.</p>
</section>
<?php endif; ?>
<?php layout_end();
