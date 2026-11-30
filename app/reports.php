<?php
/**
 * Report builders. Each returns a renderer-neutral structure used for screen, CSV and PDF:
 *   title, subtitle, kpis[[label, value]], columns[[key, label, type, weight]], rows[], total (row|null), notes[], landscape
 * Column types: text, date, money, in, out, qty, int, pct.
 */
declare(strict_types=1);

const REPORT_TYPES = [
    'ledger' => ['Pool account statement', 'Every injection in and expense out, with the running balance.'],
    'expenses' => ['Expenditure statement', 'Itemised expenses with site, category and search filters.'],
    'category' => ['Spending by category', 'Totals and share for each expense category.'],
    'site' => ['Spending by site', 'Totals and share for each site.'],
    'daily' => ['Daily spending (one month)', 'Spending for every day of a month, including quiet days.'],
    'monthly' => ['Monthly summary (one year)', 'Money in, money out and net for each month.'],
    'partner' => ['Partner capital statement', 'One partner\'s injections with opening and closing capital.'],
    'capital' => ['Partner capital summary', 'Each partner\'s total injected capital and share of the pool.'],
    'requisitions' => ['Requisitions register', 'Requests, approvals and amounts in a period.'],
];

function report_params(): array
{
    $first = date('Y-m-01');
    $p = [
        'type' => array_key_exists((string)($_GET['type'] ?? ''), REPORT_TYPES) ? (string)$_GET['type'] : 'ledger',
        'from' => get_date('from', $first),
        'to' => get_date('to', today()),
        'month' => preg_match('/\A\d{4}-\d{2}\z/', (string)($_GET['month'] ?? '')) ? (string)$_GET['month'] : date('Y-m'),
        'year' => (int)($_GET['year'] ?? 0) >= 2020 && (int)($_GET['year'] ?? 0) <= 2100 ? (int)$_GET['year'] : (int)date('Y'),
        'site' => get_int('site'),
        'category' => get_int('category'),
        'partner' => get_int('partner'),
        'status' => in_array($_GET['status'] ?? '', ['pending', 'approved', 'rejected'], true) ? (string)$_GET['status'] : '',
        'q' => mb_substr(trim((string)($_GET['q'] ?? '')), 0, 80),
    ];
    if ($p['from'] > $p['to']) { [$p['from'], $p['to']] = [$p['to'], $p['from']]; }
    if (!can('statement.all')) {
        $p['partner'] = my_partner_id() ?? 0;
    }
    if ($p['type'] === 'partner' && $p['partner'] === 0) { $p['partner'] = (int)(partners()[0]['id'] ?? 0); }
    return $p;
}

function period_label(string $from, string $to): string
{
    return $from === $to ? fdate($from, 'j F Y') : fdate($from, 'j M Y') . ' to ' . fdate($to, 'j M Y');
}

function build_report(array $p): array
{
    return match ($p['type']) {
        'ledger' => report_ledger($p),
        'expenses' => report_expenses($p),
        'category' => report_group($p, 'category'),
        'site' => report_group($p, 'site'),
        'daily' => report_daily($p),
        'monthly' => report_monthly($p),
        'partner' => report_partner($p),
        'capital' => report_capital($p),
        'requisitions' => report_requisitions($p),
    };
}

function report_ledger(array $p): array
{
    $before = date('Y-m-d', strtotime($p['from'] . ' -1 day'));
    $open = pool_totals($before);
    $rows = all("
        SELECT * FROM (
          SELECT i.injected_on AS d, 0 AS ord, i.id, CONCAT('Injection · ', p.name) AS entry,
                 COALESCE(NULLIF(i.notes,''), i.method) AS details, i.reference_no AS ref, i.amount AS m_in, 0 AS m_out
            FROM cypy_pool_injections i JOIN partners p ON p.id = i.partner_id
           WHERE i.status = 'posted' AND i.injected_on BETWEEN ? AND ?
          UNION ALL
          SELECT e.spent_on, 1, e.id, CONCAT('Expense #', e.id), CONCAT(e.description, IFNULL(CONCAT(' — ', s.name), '')), e.reference_no, 0, e.amount
            FROM expenses e LEFT JOIN sites s ON s.id = e.site_id
           WHERE e.status = 'posted' AND e.spent_on BETWEEN ? AND ?
        ) t ORDER BY d, ord, id", [$p['from'], $p['to'], $p['from'], $p['to']]);
    $bal = $open['balance'];
    $in = 0.0; $out = 0.0;
    foreach ($rows as &$r) {
        $bal += (float)$r['m_in'] - (float)$r['m_out'];
        $in += (float)$r['m_in']; $out += (float)$r['m_out'];
        $r['balance'] = $bal;
    }
    unset($r);
    array_unshift($rows, ['d' => $p['from'], 'entry' => 'Opening balance', 'details' => 'Balance brought forward', 'ref' => '', 'm_in' => null, 'm_out' => null, 'balance' => $open['balance'], '_strong' => true]);
    return [
        'title' => 'Pool account statement',
        'subtitle' => period_label($p['from'], $p['to']),
        'kpis' => [['Opening balance', money($open['balance'])], ['Money in', money($in)], ['Money out', money($out)], ['Closing balance', money($bal)]],
        'columns' => [['d', 'Date', 'date', 9], ['entry', 'Entry', 'text', 15], ['details', 'Details', 'text', 33], ['ref', 'Reference', 'text', 13],
            ['m_in', 'Money in', 'in', 11], ['m_out', 'Money out', 'out', 11], ['balance', 'Balance', 'money', 12]],
        'rows' => $rows,
        'total' => ['d' => null, 'entry' => 'Totals', 'details' => '', 'ref' => '', 'm_in' => $in, 'm_out' => $out, 'balance' => $bal],
        'notes' => ['Expenses are drawn from the single pooled account; partners are credited only with the money they inject.'],
        'landscape' => true,
    ];
}

function expense_filters(array $p, array &$args): string
{
    $w = "e.status = 'posted' AND e.spent_on BETWEEN ? AND ?";
    $args = [$p['from'], $p['to']];
    if ($p['site']) { $w .= ' AND e.site_id = ?'; $args[] = $p['site']; }
    if ($p['category']) { $w .= ' AND e.category_id = ?'; $args[] = $p['category']; }
    if ($p['q'] !== '') {
        $w .= ' AND (e.description LIKE ? OR e.vendor LIKE ? OR e.reference_no LIKE ? OR e.notes LIKE ?)';
        $like = '%' . addcslashes($p['q'], '%_\\') . '%';
        array_push($args, $like, $like, $like, $like);
    }
    return $w;
}

function filter_label(array $p): string
{
    $bits = [];
    if ($p['site']) { $bits[] = 'Site: ' . name_of(sites(false), $p['site']); }
    if ($p['category']) { $bits[] = 'Category: ' . name_of(categories(false), $p['category']); }
    if ($p['q'] !== '') { $bits[] = 'Search: "' . $p['q'] . '"'; }
    return $bits ? ' — ' . implode(', ', $bits) : '';
}

function report_expenses(array $p): array
{
    $args = [];
    $w = expense_filters($p, $args);
    $rows = all("SELECT e.spent_on, e.id, e.description, c.name AS category, s.name AS site, e.vendor, e.quantity, e.unit, e.reference_no, e.amount
                   FROM expenses e LEFT JOIN categories c ON c.id = e.category_id LEFT JOIN sites s ON s.id = e.site_id
                  WHERE $w ORDER BY e.spent_on, e.id", $args);
    $total = array_sum(array_map(static fn($r) => (float)$r['amount'], $rows));
    foreach ($rows as &$r) { $r['qty'] = $r['quantity'] !== null ? qty_fmt($r['quantity']) . ($r['unit'] ? ' ' . $r['unit'] : '') : ''; $r['id'] = '#' . $r['id']; }
    unset($r);
    $days = max(1, (int)((strtotime($p['to']) - strtotime($p['from'])) / 86400) + 1);
    return [
        'title' => 'Expenditure statement',
        'subtitle' => period_label($p['from'], $p['to']) . filter_label($p),
        'kpis' => [['Total spent', money($total)], ['Entries', number_format(count($rows))], ['Average per day', money($total / $days)]],
        'columns' => [['spent_on', 'Date', 'date', 9], ['id', 'No.', 'text', 6], ['description', 'Description', 'text', 27], ['category', 'Category', 'text', 13],
            ['site', 'Site', 'text', 11], ['vendor', 'Paid to', 'text', 12], ['qty', 'Qty', 'text', 7], ['reference_no', 'Reference', 'text', 11], ['amount', 'Amount', 'money', 11]],
        'rows' => $rows,
        'total' => ['spent_on' => null, 'id' => '', 'description' => 'Total', 'category' => '', 'site' => '', 'vendor' => '', 'qty' => '', 'reference_no' => '', 'amount' => $total],
        'notes' => [],
        'landscape' => true,
    ];
}

function report_group(array $p, string $by): array
{
    $args = [];
    $w = expense_filters($p, $args);
    $join = $by === 'category' ? 'LEFT JOIN categories g ON g.id = e.category_id' : 'LEFT JOIN sites g ON g.id = e.site_id';
    $rows = all("SELECT COALESCE(g.name, 'Not set') AS name, COUNT(*) AS n, SUM(e.amount) AS amount FROM expenses e $join WHERE $w GROUP BY g.id, g.name ORDER BY amount DESC", $args);
    $total = array_sum(array_map(static fn($r) => (float)$r['amount'], $rows));
    foreach ($rows as &$r) { $r['share'] = $total > 0 ? (float)$r['amount'] / $total * 100 : 0; }
    unset($r);
    $label = $by === 'category' ? 'Category' : 'Site';
    return [
        'title' => 'Spending by ' . strtolower($label),
        'subtitle' => period_label($p['from'], $p['to']) . filter_label($p),
        'kpis' => [['Total spent', money($total)], [$by === 'category' ? 'Categories' : 'Sites', (string)count($rows)], ['Largest', $rows ? $rows[0]['name'] : '—']],
        'columns' => [['name', $label, 'text', 45], ['n', 'Entries', 'int', 15], ['amount', 'Amount', 'money', 22], ['share', 'Share', 'pct', 18]],
        'rows' => $rows,
        'total' => ['name' => 'Total', 'n' => array_sum(array_column($rows, 'n')), 'amount' => $total, 'share' => $total > 0 ? 100 : 0],
        'notes' => [],
        'landscape' => false,
        'chart' => ['label' => 'name', 'value' => 'amount'],
    ];
}

function report_daily(array $p): array
{
    $from = $p['month'] . '-01';
    $to = date('Y-m-t', strtotime($from));
    $q = $p; $q['from'] = $from; $q['to'] = $to;
    $args = [];
    $w = expense_filters($q, $args);
    $map = [];
    foreach (all("SELECT e.spent_on d, COUNT(*) n, SUM(e.amount) a FROM expenses e WHERE $w GROUP BY e.spent_on", $args) as $r) { $map[$r['d']] = $r; }
    $rows = []; $run = 0.0; $busiest = null;
    for ($d = $from; $d <= $to; $d = date('Y-m-d', strtotime($d . ' +1 day'))) {
        $a = (float)($map[$d]['a'] ?? 0);
        $run += $a;
        $rows[] = ['d' => $d, 'dow' => date('D', strtotime($d)), 'n' => (int)($map[$d]['n'] ?? 0), 'amount' => $a, 'running' => $run];
        if ($a > 0 && (!$busiest || $a > $busiest['amount'])) { $busiest = end($rows); }
    }
    $active = count(array_filter($rows, static fn($r) => $r['amount'] > 0));
    return [
        'title' => 'Daily spending',
        'subtitle' => fdate($from, 'F Y') . filter_label($p),
        'kpis' => [['Month total', money($run)], ['Days with spending', $active . ' of ' . count($rows)], ['Busiest day', $busiest ? fdate($busiest['d'], 'j M') . ' · ' . money($busiest['amount']) : '—']],
        'columns' => [['d', 'Date', 'date', 22], ['dow', 'Day', 'text', 12], ['n', 'Entries', 'int', 14], ['amount', 'Spent', 'money', 24], ['running', 'Month to date', 'money', 28]],
        'rows' => $rows,
        'total' => ['d' => null, 'dow' => 'Total', 'n' => array_sum(array_column($rows, 'n')), 'amount' => $run, 'running' => $run],
        'notes' => [],
        'landscape' => false,
        'chart' => ['label' => 'd', 'value' => 'amount', 'daily' => true],
    ];
}

function report_monthly(array $p): array
{
    $y = $p['year'];
    $inj = []; $exp = [];
    foreach (all("SELECT MONTH(injected_on) m, SUM(amount) a FROM cypy_pool_injections WHERE status='posted' AND YEAR(injected_on)=? GROUP BY m", [$y]) as $r) { $inj[(int)$r['m']] = (float)$r['a']; }
    foreach (all("SELECT MONTH(spent_on) m, SUM(amount) a, COUNT(*) n FROM expenses WHERE status='posted' AND YEAR(spent_on)=? GROUP BY m", [$y]) as $r) { $exp[(int)$r['m']] = $r; }
    $rows = []; $ti = 0.0; $te = 0.0; $tn = 0;
    $bal = pool_totals(($y - 1) . '-12-31')['balance'];
    for ($m = 1; $m <= 12; $m++) {
        $i = $inj[$m] ?? 0.0; $e = (float)($exp[$m]['a'] ?? 0); $n = (int)($exp[$m]['n'] ?? 0);
        $bal += $i - $e;
        $rows[] = ['m' => date('F', mktime(0, 0, 0, $m, 1, $y)), 'n' => $n, 'in' => $i, 'out' => $e, 'net' => $i - $e, 'balance' => $bal];
        $ti += $i; $te += $e; $tn += $n;
    }
    return [
        'title' => 'Monthly summary',
        'subtitle' => 'January to December ' . $y,
        'kpis' => [['Injected in ' . $y, money($ti)], ['Spent in ' . $y, money($te)], ['Net', money($ti - $te)]],
        'columns' => [['m', 'Month', 'text', 18], ['n', 'Expenses', 'int', 12], ['in', 'Injected', 'in', 18], ['out', 'Spent', 'out', 18], ['net', 'Net', 'money', 16], ['balance', 'Pool at month end', 'money', 18]],
        'rows' => $rows,
        'total' => ['m' => 'Total', 'n' => $tn, 'in' => $ti, 'out' => $te, 'net' => $ti - $te, 'balance' => $bal],
        'notes' => [],
        'landscape' => false,
    ];
}

function report_partner(array $p): array
{
    $pid = $p['partner'];
    $name = name_of(partners(), $pid) ?: 'Partner';
    $opening = (float)scalar("SELECT COALESCE(SUM(amount),0) FROM cypy_pool_injections WHERE status='posted' AND partner_id=? AND injected_on < ?", [$pid, $p['from']]);
    $rows = all("SELECT injected_on, reference_no, method, source_type, notes, amount FROM cypy_pool_injections
                  WHERE status='posted' AND partner_id=? AND injected_on BETWEEN ? AND ? ORDER BY injected_on, id", [$pid, $p['from'], $p['to']]);
    $run = $opening; $sum = 0.0;
    $kind = ['deposit' => 'Deposit', 'direct_expense' => 'Paid a supplier', 'historical' => 'Brought forward', 'opening' => 'Opening balance'];
    foreach ($rows as &$r) {
        $run += (float)$r['amount']; $sum += (float)$r['amount'];
        $r['kind'] = $kind[$r['source_type']] ?? 'Deposit';
        $r['details'] = $r['notes'] ?: $r['method'];
        $r['cumulative'] = $run;
    }
    unset($r);
    array_unshift($rows, ['injected_on' => $p['from'], 'reference_no' => '', 'kind' => 'Opening', 'details' => 'Capital injected before this period', 'amount' => null, 'cumulative' => $opening, '_strong' => true]);
    $share = 0.0; $spent = 0.0; $bal = 0.0;
    foreach (partner_position($p['to']) as $c) { if ((int)$c['id'] === $pid) { $share = $c['share']; $spent = $c['spent']; $bal = $c['balance']; } }
    return [
        'title' => 'Capital statement — ' . $name,
        'subtitle' => period_label($p['from'], $p['to']),
        'kpis' => [['Opening capital', money($opening)], ['Injected this period', money($sum)], ['Capital put in to date', money($run)], ['Spent from it to date', money($spent)], ['Balance in the pool', money($bal)]],
        'columns' => [['injected_on', 'Date', 'date', 11], ['reference_no', 'Reference', 'text', 17], ['kind', 'Type', 'text', 13], ['details', 'Details', 'text', 33], ['amount', 'Injected', 'in', 13], ['cumulative', 'Capital to date', 'money', 13]],
        'rows' => $rows,
        'total' => ['injected_on' => null, 'reference_no' => '', 'kind' => '', 'details' => 'Total injected this period', 'amount' => $sum, 'cumulative' => $run],
        'notes' => ['Capital is the money this partner has put into the pooled account. Expenses are paid from the pool as a whole; each partner\'s spent figure is their share (' . number_format($share, 1) . '%) of all spending to ' . fdate($p['to'], 'j M Y') . ', in proportion to capital.'],
        'landscape' => true,
        'partner_id' => $pid,
    ];
}

function report_capital(array $p): array
{
    $rows = partner_position($p['to']);
    $total = array_sum(array_column($rows, 'injected'));
    $pool = pool_totals($p['to']);
    return [
        'title' => 'Partner capital summary',
        'subtitle' => 'As at ' . fdate($p['to'], 'j F Y'),
        'kpis' => [['Total capital injected', money($total)], ['Total spent', money($pool['spent'])], ['Pool balance', money($pool['balance'])]],
        'columns' => [['name', 'Partner', 'text', 22], ['entries', 'Injections', 'int', 10], ['last_on', 'Last injection', 'date', 14], ['injected', 'Put in', 'money', 15], ['spent', 'Spent', 'money', 15], ['balance', 'Balance', 'money', 15], ['share', 'Share', 'pct', 9]],
        'rows' => $rows,
        'total' => ['name' => 'Total', 'entries' => array_sum(array_column($rows, 'entries')), 'last_on' => null, 'injected' => $total, 'spent' => array_sum(array_column($rows, 'spent')), 'balance' => array_sum(array_column($rows, 'balance')), 'share' => $total > 0 ? 100 : 0],
        'notes' => ['Spending comes from the pool as a whole and is shared between partners in proportion to the capital each has put in.'],
        'landscape' => false,
        'chart' => ['label' => 'name', 'value' => 'injected'],
    ];
}

function report_requisitions(array $p): array
{
    $w = 'r.request_date BETWEEN ? AND ?';
    $args = [$p['from'], $p['to']];
    if ($p['site']) { $w .= ' AND r.site_id = ?'; $args[] = $p['site']; }
    if ($p['status'] === 'approved') { $w .= " AND r.status IN ('approved','purchased','partially_paid')"; }
    elseif ($p['status'] !== '') { $w .= ' AND r.status = ?'; $args[] = $p['status']; }
    $rows = all("SELECT r.id, r.request_date, s.name AS site, r.item, u.display_name AS requester, r.status, r.estimated_amount, r.approved_amount
                   FROM requisitions r LEFT JOIN sites s ON s.id = r.site_id LEFT JOIN users u ON u.id = r.created_by WHERE $w ORDER BY r.request_date, r.id", $args);
    $labels = ['pending' => 'Awaiting approval', 'approved' => 'Approved', 'purchased' => 'Approved', 'partially_paid' => 'Part paid', 'rejected' => 'Rejected'];
    $appr = 0.0;
    foreach ($rows as &$r) {
        $r['status'] = $labels[$r['status']] ?? $r['status'];
        $r['id'] = '#' . $r['id'];
        $appr += (float)$r['approved_amount'];
    }
    unset($r);
    return [
        'title' => 'Requisitions register',
        'subtitle' => period_label($p['from'], $p['to']) . ($p['site'] ? ' — ' . name_of(sites(false), $p['site']) : ''),
        'kpis' => [['Requisitions', (string)count($rows)], ['Approved value', money($appr)], ['Awaiting approval', (string)count(array_filter($rows, static fn($r) => $r['status'] === 'Awaiting approval'))]],
        'columns' => [['id', 'No.', 'text', 6], ['request_date', 'Date', 'date', 10], ['site', 'Site', 'text', 13], ['item', 'Items', 'text', 28], ['requester', 'Requested by', 'text', 14], ['status', 'Status', 'text', 11], ['estimated_amount', 'Estimate', 'money', 9], ['approved_amount', 'Approved', 'money', 9]],
        'rows' => $rows,
        'total' => ['id' => '', 'request_date' => null, 'site' => '', 'item' => 'Total approved', 'requester' => '', 'status' => '', 'estimated_amount' => null, 'approved_amount' => $appr],
        'notes' => ['Approved requisitions are already included in expenditure. Do not add them a second time.'],
        'landscape' => true,
    ];
}

/** Format a cell for screen/CSV. */
function cell(mixed $v, string $type, bool $forCsv = false): string
{
    if ($v === null || $v === '') { return ''; }
    return match ($type) {
        'in', 'out' => (float)$v == 0.0 ? '' : ($forCsv ? number_format((float)$v, 2, '.', '') : money2($v)),
        'money' => $forCsv ? number_format((float)$v, 2, '.', '') : money2($v),
        'date' => $forCsv ? (string)$v : fdate((string)$v, 'j M Y'),
        'int' => (string)(int)$v,
        'pct' => number_format((float)$v, 1) . '%',
        default => (string)$v,
    };
}

function report_csv(array $r): never
{
    $name = preg_replace('/[^a-z0-9]+/', '-', strtolower($r['title'] . ' ' . $r['subtitle']));
    header('Content-Type: text/csv; charset=UTF-8');
    header('Content-Disposition: attachment; filename="cypy-' . trim($name, '-') . '.csv"');
    header('Cache-Control: private, no-store');
    $out = fopen('php://output', 'w');
    fwrite($out, "\xEF\xBB\xBF");
    fputcsv($out, [$r['title'], $r['subtitle']]);
    fputcsv($out, ['Generated by ' . (user()['name'] ?? '') . ' on ' . now_label()]);
    fputcsv($out, []);
    fputcsv($out, array_map(static fn($c) => $c[1], $r['columns']));
    foreach ($r['rows'] as $row) {
        fputcsv($out, array_map(static fn($c) => cell($row[$c[0]] ?? null, $c[2], true), $r['columns']));
    }
    if ($r['total']) { fputcsv($out, array_map(static fn($c) => cell($r['total'][$c[0]] ?? null, $c[2], true), $r['columns'])); }
    fclose($out);
    exit;
}
