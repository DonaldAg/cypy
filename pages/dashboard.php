<?php
/** Overview: the pool level, capital split, recent movement and what needs attention. */
declare(strict_types=1);

$t = pool_totals();
$cap = partner_capital();
$monthStart = date('Y-m-01');
$monthSpent = (float)scalar("SELECT COALESCE(SUM(amount),0) FROM expenses WHERE status='posted' AND spent_on >= ?", [$monthStart]);
$monthIn = (float)scalar("SELECT COALESCE(SUM(amount),0) FROM cypy_pool_injections WHERE status='posted' AND source_type IN ('deposit','direct_expense') AND injected_on >= ?", [$monthStart]);
$pendingReq = one("SELECT COUNT(*) n, COALESCE(SUM(estimated_amount),0) v FROM requisitions WHERE status='pending'");
$claims = pending_claims_total();
$historyDone = setting('history_imported') === '1';

// Daily spending, last 30 days
$from = date('Y-m-d', strtotime('-29 days'));
$daily = [];
foreach (all("SELECT spent_on d, SUM(amount) a FROM expenses WHERE status='posted' AND spent_on >= ? GROUP BY spent_on", [$from]) as $r) { $daily[$r['d']] = (float)$r['a']; }
$days = [];
for ($i = 0; $i < 30; $i++) { $d = date('Y-m-d', strtotime($from . " +$i day")); $days[] = [$d, $daily[$d] ?? 0.0]; }
$maxDay = max(array_column($days, 1)) ?: 1;
$sum30 = array_sum(array_column($days, 1));

$byCat = all("SELECT c.name, SUM(e.amount) a FROM expenses e JOIN categories c ON c.id = e.category_id WHERE e.status='posted' AND e.spent_on >= ? GROUP BY c.id, c.name ORDER BY a DESC", [$monthStart]);
$recent = all("SELECT * FROM (
    SELECT 'in' k, i.id, i.injected_on d, i.amount, CONCAT(p.name, ' injected') title, COALESCE(i.method,'') sub, i.created_at c
      FROM cypy_pool_injections i JOIN partners p ON p.id = i.partner_id WHERE i.status='posted' AND i.source_type <> 'historical'
    UNION ALL
    SELECT 'out', e.id, e.spent_on, e.amount, e.description, COALESCE(s.name,''), e.created_at
      FROM expenses e LEFT JOIN sites s ON s.id = e.site_id WHERE e.status='posted'
  ) t ORDER BY c DESC, id DESC LIMIT 8");
$waiting = all("SELECT r.id, r.request_date, r.item, r.estimated_amount, s.name site, u.display_name who FROM requisitions r
                LEFT JOIN sites s ON s.id=r.site_id LEFT JOIN users u ON u.id=r.created_by WHERE r.status='pending' ORDER BY r.request_date, r.id LIMIT 6");

$level = $t['injected'] > 0 ? max(0, min(100, $t['balance'] / $t['injected'] * 100)) : 0;
$actions = (can('expense.record') ? '<a class="btn primary" href="' . e(url('expense_form')) . '">' . icon('plus') . 'Record expense</a>' : '')
    . (can('injection.record') ? '<a class="btn" href="' . e(url('injections', ['new' => 1])) . '">' . icon('in') . 'Record injection</a>' : '')
    . (!can('injection.record') && can('injection.claim') ? '<a class="btn" href="' . e(url('injections', ['new' => 1])) . '">' . icon('in') . 'I put money in</a>' : '');
layout_start('Overview', 'dashboard', $actions);
?>
<?php if (!$historyDone && is_admin()): ?>
  <div class="notice warn"><?= icon('alert') ?><div><strong>Set up the opening position.</strong> The pool counts every expense, but no partner capital has been brought forward yet, so the balance shows the full spend as a shortfall.
    <a href="<?= e(url('settings', ['tab' => 'opening'])) ?>">Review and create it</a>.</div></div>
<?php endif; ?>

<section class="pool-hero">
  <div class="pool-head">
    <div>
      <h2 class="label">Money in the pool</h2>
      <div class="pool-balance <?= $t['balance'] < 0 ? 'neg' : '' ?>"><?= e(money($t['balance'])) ?></div>
      <p class="muted">Partners have put in <?= e(money($t['injected'])) ?> and the project has spent <?= e(money($t['spent'])) ?>.</p>
    </div>
    <dl class="pool-facts">
      <div><dt>Spent this month</dt><dd><?= e(money($monthSpent)) ?></dd></div>
      <div><dt>Put in this month</dt><dd><?= e(money($monthIn)) ?></dd></div>
      <div><dt>Awaiting approval</dt><dd><a href="<?= e(url('requisitions', ['status' => 'pending'])) ?>"><?= (int)$pendingReq['n'] ?> requisition<?= (int)$pendingReq['n'] === 1 ? '' : 's' ?></a><?php if ((float)$pendingReq['v'] > 0): ?><small>about <?= e(money($pendingReq['v'])) ?></small><?php endif; ?></dd></div>
      <?php if ($claims['count']): ?><div><dt>Injections to verify</dt><dd><a href="<?= e(url('injections', ['status' => 'pending'])) ?>"><?= $claims['count'] ?> · <?= e(money($claims['total'])) ?></a></dd></div><?php endif; ?>
    </dl>
  </div>
  <div class="level" role="img" aria-label="<?= e(number_format($level, 1)) ?> percent of injected capital is still in the pool">
    <div class="level-water" style="width: <?= number_format($level, 2, '.', '') ?>%"></div>
    <span class="level-mark" style="left: <?= number_format($level, 2, '.', '') ?>%"></span>
  </div>
  <div class="level-scale"><span><?= e(number_format($level, 1)) ?>% of capital still available</span><span><?= e(number_format(100 - $level, 1)) ?>% spent</span></div>

  <h3 class="label spaced">Capital by partner</h3>
  <div class="capital-bar">
    <?php foreach ($cap as $i => $c): if ($c['share'] <= 0) { continue; } ?>
      <span class="seg s<?= $i % 4 ?>" style="width: <?= number_format($c['share'], 2, '.', '') ?>%" title="<?= e($c['name'] . ': ' . money($c['injected'])) ?>"></span>
    <?php endforeach; ?>
  </div>
  <ul class="capital-legend">
    <?php foreach ($cap as $i => $c): ?>
      <li><i class="seg s<?= $i % 4 ?>"></i><strong><?= e($c['name']) ?></strong><span><?= e(money($c['injected'])) ?></span><span class="muted"><?= e(number_format($c['share'], 1)) ?>%</span></li>
    <?php endforeach; ?>
  </ul>
</section>

<div class="cols">
  <section class="card">
    <header class="card-head"><h2>Spending, last 30 days</h2><span class="muted"><?= e(money($sum30)) ?></span></header>
    <div class="spark" role="img" aria-label="Daily spending over the last 30 days">
      <?php foreach ($days as [$d, $a]): ?>
        <a href="<?= e(url('expenses', ['from' => $d, 'to' => $d])) ?>" title="<?= e(fdate($d, 'D j M') . ': ' . money($a)) ?>"><i style="height: <?= $a > 0 ? number_format(max(3, $a / $maxDay * 100), 2, '.', '') : '0' ?>%"></i></a>
      <?php endforeach; ?>
    </div>
    <div class="spark-axis"><span><?= e(fdate($from, 'j M')) ?></span><span>Today</span></div>
  </section>
  <section class="card">
    <header class="card-head"><h2>This month by category</h2><a href="<?= e(url('reports', ['type' => 'category'])) ?>">Full report</a></header>
    <?= $byCat ? bar_list(array_map(static fn($r) => [$r['name'], $r['a']], $byCat), 7) : empty_state('Nothing spent yet this month', 'Expenses recorded this month will show here.') ?>
  </section>
</div>

<div class="cols">
  <section class="card">
    <header class="card-head"><h2>Latest movements</h2><a href="<?= e(url('pool')) ?>">Pool account</a></header>
    <?php if (!$recent): ?><?= empty_state('No movements yet', 'Injections and expenses will appear here.') ?><?php else: ?>
    <ul class="feed">
      <?php foreach ($recent as $r): ?>
        <li>
          <span class="dir <?= $r['k'] ?>"><?= icon($r['k'] === 'in' ? 'in' : 'out', 16) ?></span>
          <a href="<?= e($r['k'] === 'in' ? url('injections', ['hl' => $r['id']]) : url('expense', ['id' => $r['id']])) ?>"><strong><?= e($r['title']) ?></strong><small><?= e(fdate($r['d'])) ?><?= $r['sub'] ? ' · ' . e($r['sub']) : '' ?></small></a>
          <span class="amt <?= $r['k'] === 'in' ? 'pos' : '' ?>"><?= $r['k'] === 'in' ? '+' : '−' ?><?= e(money($r['amount'], false)) ?></span>
        </li>
      <?php endforeach; ?>
    </ul><?php endif; ?>
  </section>
  <section class="card">
    <header class="card-head"><h2>Waiting for approval</h2><a href="<?= e(url('requisitions', ['status' => 'pending'])) ?>">All requisitions</a></header>
    <?php if (!$waiting): ?><?= empty_state('Nothing waiting', 'New requisitions from the site will appear here.') ?><?php else: ?>
    <ul class="feed">
      <?php foreach ($waiting as $r): ?>
        <li>
          <span class="dir wait"><?= icon('clock', 16) ?></span>
          <a href="<?= e(url('requisition', ['id' => $r['id']])) ?>"><strong>#<?= (int)$r['id'] ?> · <?= e($r['item']) ?></strong><small><?= e($r['site']) ?> · <?= e($r['who']) ?> · <?= e(fdate($r['request_date'])) ?></small></a>
          <span class="amt"><?= $r['estimated_amount'] !== null ? e(money($r['estimated_amount'], false)) : '—' ?></span>
        </li>
      <?php endforeach; ?>
    </ul><?php endif; ?>
  </section>
</div>
<?php layout_end();
