<?php
/** Site diaries (foreman daily reports). */
declare(strict_types=1);
$site = get_int('site');
$month = preg_match('/\A\d{4}-\d{2}\z/', (string)($_GET['month'] ?? '')) ? (string)$_GET['month'] : date('Y-m');
$w = "r.report_date BETWEEN ? AND ?"; $args = [$month . '-01', date('Y-m-t', strtotime($month . '-01'))];
if ($site) { $w .= ' AND r.site_id = ?'; $args[] = $site; }
$rows = all("SELECT r.*, s.name site, u.display_name who,
    (SELECT COUNT(*) FROM foreman_daily_work_items w WHERE w.report_id=r.id) works,
    (SELECT COUNT(*) FROM foreman_daily_material_items m WHERE m.report_id=r.id) mats
    FROM foreman_daily_reports r JOIN sites s ON s.id=r.site_id LEFT JOIN users u ON u.id=r.created_by WHERE $w ORDER BY r.report_date DESC, r.id DESC", $args);
$actions = role() !== 'viewer' ? '<a class="btn primary" href="' . e(url('site_report', ['new' => 1])) . '">' . icon('plus') . 'File today’s diary</a>' : '';
layout_start('Site diaries', 'site_reports', $actions);
?>
<form class="filters" method="get"><input type="hidden" name="page" value="site_reports">
  <label class="field"><span>Month</span><input type="month" name="month" value="<?= e($month) ?>"></label>
  <label class="field"><span>Site</span><select name="site"><?= options(sites(false), $site, 'All sites') ?></select></label>
  <button class="btn">Show</button></form>
<?php if (!$rows): ?><?= empty_state('No diaries for ' . fdate($month . '-01', 'F Y'), 'Each day the site agent records the work done, labour, plant and materials used.') ?>
<?php else: ?>
<div class="diary-list">
<?php foreach ($rows as $r): ?>
  <a class="diary" href="<?= e(url('site_report', ['id' => $r['id']])) ?>">
    <time><strong><?= e(fdate($r['report_date'], 'j')) ?></strong><span><?= e(fdate($r['report_date'], 'M D')) ?></span></time>
    <div><h3><?= e($r['site']) ?><?= $r['work_location'] ? ' · ' . e($r['work_location']) : '' ?></h3>
      <p><?= e(mb_strimwidth((string)$r['work_summary'], 0, 180, '…')) ?></p>
      <small class="muted"><?= (int)$r['skilled_workers'] + (int)$r['general_workers'] ?> workers · <?= (int)$r['works'] ?> work items · <?= (int)$r['mats'] ?> materials · by <?= e($r['who']) ?></small></div>
  </a>
<?php endforeach; ?>
</div>
<?php endif; ?>
<?php layout_end();
