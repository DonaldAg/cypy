<?php
/** Expense register with filters. */
declare(strict_types=1);

$from = get_date('from', date('Y-m-01'));
$to = get_date('to', today());
if ($from > $to) { [$from, $to] = [$to, $from]; }
$site = get_int('site'); $cat = get_int('category');
$q = mb_substr(trim((string)($_GET['q'] ?? '')), 0, 80);
$st = in_array($_GET['status'] ?? '', ['posted', 'void', 'all'], true) ? $_GET['status'] : 'posted';
$src = in_array($_GET['source'] ?? '', ['legacy', 'manual', 'requisition', 'direct_spend'], true) ? $_GET['source'] : '';
$pageNo = max(1, get_int('p', 1)); $per = 50;

$w = 'e.spent_on BETWEEN ? AND ?'; $args = [$from, $to];
if ($st !== 'all') { $w .= ' AND e.status = ?'; $args[] = $st; }
if ($site) { $w .= ' AND e.site_id = ?'; $args[] = $site; }
if ($cat) { $w .= ' AND e.category_id = ?'; $args[] = $cat; }
if ($src) { $w .= ' AND e.entry_source = ?'; $args[] = $src; }
if ($q !== '') {
    $like = '%' . addcslashes($q, '%_\\') . '%';
    $w .= ' AND (e.description LIKE ? OR e.vendor LIKE ? OR e.reference_no LIKE ? OR e.notes LIKE ? OR e.id = ?)';
    array_push($args, $like, $like, $like, $like, ctype_digit(ltrim($q, '#')) ? (int)ltrim($q, '#') : 0);
}
$sum = one("SELECT COUNT(*) n, COALESCE(SUM(CASE WHEN e.status='posted' THEN e.amount END),0) t FROM expenses e WHERE $w", $args);
$rows = all("SELECT e.*, c.name category, s.name site FROM expenses e LEFT JOIN categories c ON c.id=e.category_id LEFT JOIN sites s ON s.id=e.site_id
             WHERE $w ORDER BY e.spent_on DESC, e.id DESC LIMIT $per OFFSET " . (($pageNo - 1) * $per), $args);
$undated = (int)scalar("SELECT COUNT(*) FROM expenses WHERE status='posted' AND spent_on IS NULL");
$filters = array_filter(['from' => $from, 'to' => $to, 'site' => $site ?: null, 'category' => $cat ?: null, 'q' => $q, 'status' => $st === 'posted' ? null : $st, 'source' => $src]);
$sources = ['legacy' => 'Earlier records', 'manual' => 'Entered directly', 'requisition' => 'From a requisition', 'direct_spend' => 'Paid by a partner'];

$actions = (can('expense.record') ? '<a class="btn primary" href="' . e(url('expense_form')) . '">' . icon('plus') . 'Record expense</a>' : '')
    . '<a class="btn" href="' . e(url('reports', ['type' => 'expenses', 'from' => $from, 'to' => $to, 'site' => $site ?: null, 'category' => $cat ?: null, 'q' => $q, 'format' => 'pdf'])) . '" target="_blank" rel="noopener">' . icon('print') . 'Statement PDF</a>';
layout_start('Expenses', 'expenses', $actions);
$quick = [
    'Today' => [today(), today()],
    'Yesterday' => [date('Y-m-d', strtotime('-1 day')), date('Y-m-d', strtotime('-1 day'))],
    'Last 7 days' => [date('Y-m-d', strtotime('-6 days')), today()],
    'This month' => [date('Y-m-01'), today()],
    'Last month' => [date('Y-m-01', strtotime('first day of last month')), date('Y-m-t', strtotime('last day of last month'))],
    'Everything' => ['2020-01-01', today()],
];
?>
<?php if ($undated && can('expense.edit')): ?>
  <div class="notice"><?= icon('alert') ?><div><?= $undated ?> expense<?= $undated === 1 ? ' has' : 's have' ?> no date and will not appear in dated reports.
    <a href="<?= e(url('expenses', ['from' => '2020-01-01', 'to' => today(), 'q' => ''])) ?>">Find</a> them by searching, then edit to add the date. <?php foreach (all("SELECT id FROM expenses WHERE status='posted' AND spent_on IS NULL LIMIT 5") as $u): ?><a href="<?= e(url('expense', ['id' => $u['id']])) ?>">#<?= (int)$u['id'] ?></a> <?php endforeach; ?></div></div>
<?php endif; ?>
<div class="chips" role="group" aria-label="Quick periods">
  <?php foreach ($quick as $label => [$a, $b]): ?>
    <a class="chip<?= $a === $from && $b === $to ? ' on' : '' ?>" href="<?= e(url('expenses', ['from' => $a, 'to' => $b] + array_diff_key($filters, ['from' => 1, 'to' => 1]))) ?>"><?= e($label) ?></a>
  <?php endforeach; ?>
</div>
<form class="filters" method="get">
  <input type="hidden" name="page" value="expenses">
  <label class="field"><span>From</span><input type="date" name="from" value="<?= e($from) ?>"></label>
  <label class="field"><span>To</span><input type="date" name="to" value="<?= e($to) ?>"></label>
  <label class="field"><span>Site</span><select name="site"><?= options(sites(false), $site, 'All sites') ?></select></label>
  <label class="field"><span>Category</span><select name="category"><?= options(categories(false), $cat, 'All categories') ?></select></label>
  <label class="field"><span>Entered as</span><select name="source"><option value="">Any</option><?php foreach ($sources as $k => $v): ?><option value="<?= $k ?>"<?= $src === $k ? ' selected' : '' ?>><?= $v ?></option><?php endforeach; ?></select></label>
  <label class="field"><span>Show</span><select name="status"><option value="posted">Active</option><option value="void"<?= $st === 'void' ? ' selected' : '' ?>>Voided only</option><option value="all"<?= $st === 'all' ? ' selected' : '' ?>>Active and voided</option></select></label>
  <label class="field grow"><span>Search</span><input type="search" name="q" value="<?= e($q) ?>" placeholder="Description, supplier, reference or #number"></label>
  <button class="btn">Show</button>
</form>
<div class="summary-line"><strong><?= e(money($sum['t'])) ?></strong> spent in <?= number_format((int)$sum['n']) ?> entr<?= (int)$sum['n'] === 1 ? 'y' : 'ies' ?> · <?= e(period_label($from, $to)) ?></div>

<?php if (!$rows): ?>
  <?= empty_state('No expenses match', 'Try a wider date range or clear the search.', can('expense.record') ? '<a class="btn primary" href="' . e(url('expense_form')) . '">Record an expense</a>' : '') ?>
<?php else: ?>
<div class="table-wrap">
<table class="grid clickable">
  <thead><tr><th>Date</th><th>No.</th><th>Description</th><th>Category</th><th>Site</th><th>Paid to</th><th class="num">Amount</th></tr></thead>
  <tbody>
  <?php foreach ($rows as $r): $href = url('expense', ['id' => $r['id']]); ?>
    <tr class="<?= $r['status'] === 'void' ? 'voided' : '' ?>" data-href="<?= e($href) ?>">
      <td data-label="Date"><?= e(fdate($r['spent_on'])) ?></td>
      <td data-label="No."><a href="<?= e($href) ?>">#<?= (int)$r['id'] ?></a></td>
      <td data-label="Description" class="wrap"><strong><?= e($r['description']) ?></strong>
        <?php if ($r['entry_source'] === 'requisition'): ?><small class="tag">Requisition #<?= (int)$r['requisition_id'] ?></small><?php endif; ?>
        <?php if ($r['entry_source'] === 'direct_spend'): ?><small class="tag">Partner paid</small><?php endif; ?>
        <?php if ($r['receipt_path']): ?><small class="tag">Receipt</small><?php endif; ?>
        <?php if ($r['status'] === 'void'): ?><small class="void-note">Void: <?= e($r['void_reason']) ?></small><?php endif; ?>
      </td>
      <td data-label="Category"><?= e($r['category']) ?></td>
      <td data-label="Site"><?= e($r['site']) ?></td>
      <td data-label="Paid to"><?= e($r['vendor']) ?></td>
      <td data-label="Amount" class="num"><?= e(money2($r['amount'])) ?></td>
    </tr>
  <?php endforeach; ?>
  </tbody>
</table>
</div>
<?= pager((int)$sum['n'], $per, $pageNo, $filters, 'expenses') ?>
<?php endif; ?>
<?php layout_end();
