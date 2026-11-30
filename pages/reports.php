<?php
/** Reports centre: choose a report, filter, view, then download CSV or PDF. */
declare(strict_types=1);

$p = report_params();
if ($p['type'] === 'partner' && !can('statement.all') && $p['partner'] !== (my_partner_id() ?? -1)) {
    throw new Forbidden('You can only open your own capital statement.');
}
$r = build_report($p);
$fmt = (string)($_GET['format'] ?? '');
if ($fmt === 'csv') { audit('export_csv', 'report', null, ['type' => $p['type']]); report_csv($r); }
if ($fmt === 'pdf') { audit('export_pdf', 'report', null, ['type' => $p['type']]); report_pdf($r); }

$fixed = $fixedType ?? null; // set by pages that embed a single report
$pageName = $fixed ? $GLOBALS['embedPage'] : 'reports';
$query = array_filter(['type' => $p['type'], 'from' => $p['from'], 'to' => $p['to'], 'month' => $p['month'], 'year' => $p['year'],
    'site' => $p['site'] ?: null, 'category' => $p['category'] ?: null, 'partner' => $p['partner'] ?: null, 'status' => $p['status'], 'q' => $p['q']]);
$exportBase = url('reports', $query);
$actions = '<a class="btn" href="' . e($exportBase . '&format=csv') . '">' . icon('download') . 'CSV</a>'
    . '<a class="btn primary" href="' . e($exportBase . '&format=pdf') . '" target="_blank" rel="noopener">' . icon('print') . 'PDF</a>';
layout_start($fixed ? ($embedTitle ?? $r['title']) : 'Reports', $pageName, $actions);

$uses = [
    'ledger' => ['range'], 'expenses' => ['range', 'site', 'category', 'q'], 'category' => ['range', 'site'], 'site' => ['range', 'category'],
    'daily' => ['month', 'site', 'category'], 'monthly' => ['year'], 'partner' => ['partner', 'range'], 'capital' => ['asat'], 'requisitions' => ['range', 'site', 'status'],
];
$use = $uses[$p['type']];
?>
<div class="report-layout <?= $fixed ? 'embedded' : '' ?>">
  <?php if (!$fixed): ?>
  <nav class="report-menu" aria-label="Report type">
    <?php foreach (REPORT_TYPES as $k => [$label, $desc]): ?>
      <a href="<?= e(url('reports', ['type' => $k] + array_intersect_key($query, ['from' => 1, 'to' => 1, 'site' => 1]))) ?>" class="<?= $k === $p['type'] ? 'on' : '' ?>"><strong><?= e($label) ?></strong><small><?= e($desc) ?></small></a>
    <?php endforeach; ?>
  </nav>
  <?php endif; ?>
  <div class="report-body">
    <form class="filters" method="get" action="index.php">
      <input type="hidden" name="page" value="<?= e($pageName) ?>">
      <input type="hidden" name="type" value="<?= e($p['type']) ?>">
      <?php if (in_array('partner', $use, true)): ?>
        <label class="field"><span>Partner</span>
          <?php if (can('statement.all')): ?><select name="partner" data-autosubmit><?= options(partners(), $p['partner']) ?></select>
          <?php else: ?><input value="<?= e(name_of(partners(), $p['partner'])) ?>" disabled><?php endif; ?>
        </label>
      <?php endif; ?>
      <?php if (in_array('range', $use, true)): ?>
        <label class="field"><span>From</span><input type="date" name="from" value="<?= e($p['from']) ?>"></label>
        <label class="field"><span>To</span><input type="date" name="to" value="<?= e($p['to']) ?>"></label>
      <?php endif; ?>
      <?php if (in_array('asat', $use, true)): ?><label class="field"><span>As at</span><input type="date" name="to" value="<?= e($p['to']) ?>"></label><?php endif; ?>
      <?php if (in_array('month', $use, true)): ?><label class="field"><span>Month</span><input type="month" name="month" value="<?= e($p['month']) ?>"></label><?php endif; ?>
      <?php if (in_array('year', $use, true)): ?><label class="field"><span>Year</span><input type="number" name="year" min="2020" max="2100" value="<?= (int)$p['year'] ?>"></label><?php endif; ?>
      <?php if (in_array('site', $use, true)): ?><label class="field"><span>Site</span><select name="site"><?= options(sites(false), $p['site'], 'All sites') ?></select></label><?php endif; ?>
      <?php if (in_array('category', $use, true)): ?><label class="field"><span>Category</span><select name="category"><?= options(categories(false), $p['category'], 'All categories') ?></select></label><?php endif; ?>
      <?php if (in_array('status', $use, true)): ?><label class="field"><span>Status</span><select name="status"><option value="">Any</option><?php foreach (['pending' => 'Awaiting approval', 'approved' => 'Approved', 'rejected' => 'Rejected'] as $k => $v): ?><option value="<?= $k ?>"<?= $p['status'] === $k ? ' selected' : '' ?>><?= $v ?></option><?php endforeach; ?></select></label><?php endif; ?>
      <?php if (in_array('q', $use, true)): ?><label class="field grow"><span>Search</span><input type="search" name="q" value="<?= e($p['q']) ?>" placeholder="Description, supplier or reference"></label><?php endif; ?>
      <button class="btn" type="submit">Show</button>
    </form>

    <div class="report-title"><h2><?= e($r['title']) ?></h2><p class="muted"><?= e($r['subtitle']) ?></p></div>
    <div class="kpis">
      <?php foreach ($r['kpis'] as [$label, $value]): ?><div class="kpi"><span><?= e($label) ?></span><strong><?= e($value) ?></strong></div><?php endforeach; ?>
    </div>
    <?php if (!empty($r['chart']) && empty($r['chart']['daily']) && $r['rows']): ?>
      <div class="card flat"><?= bar_list(array_map(static fn($row) => [$row[$r['chart']['label']], $row[$r['chart']['value']]], $r['rows']), 12) ?></div>
    <?php endif; ?>
    <?= report_table($r) ?>
    <?php foreach ($r['notes'] as $n): ?><p class="muted small"><?= e($n) ?></p><?php endforeach; ?>
  </div>
</div>
<?php layout_end();
