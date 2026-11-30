<?php
/** Layout and small UI components. */
declare(strict_types=1);

function icon(string $name, int $size = 18): string
{
    $p = [
        'home' => '<path d="M3 10.5 12 3l9 7.5V20a1 1 0 0 1-1 1h-5v-6h-6v6H4a1 1 0 0 1-1-1z"/>',
        'pool' => '<path d="M3 7h18M3 7v11a2 2 0 0 0 2 2h14a2 2 0 0 0 2-2V7"/><path d="M3 13c2.5 0 2.5-1.6 5-1.6s2.5 1.6 5 1.6 2.5-1.6 5-1.6 2.5 1.6 3 1.6"/>',
        'in' => '<path d="M12 3v13m0 0-5-5m5 5 5-5"/><path d="M4 20h16"/>',
        'out' => '<path d="M12 21V8m0 0-5 5m5-5 5 5"/><path d="M4 4h16"/>',
        'receipt' => '<path d="M6 3h12v18l-3-2-3 2-3-2-3 2z"/><path d="M9 8h6M9 12h6"/>',
        'clipboard' => '<rect x="5" y="4" width="14" height="17" rx="2"/><path d="M9 4V3h6v1M9 11h6M9 15h4"/>',
        'box' => '<path d="m3 7 9-4 9 4-9 4z"/><path d="M3 7v10l9 4 9-4V7M12 11v10"/>',
        'doc' => '<path d="M7 3h7l5 5v13H7z"/><path d="M14 3v5h5M10 13h6M10 17h6"/>',
        'chart' => '<path d="M4 20V10M10 20V4M16 20v-7M22 20H2"/>',
        'hardhat' => '<path d="M4 17h16M5 17a7 7 0 0 1 14 0M10 10V6h4v4"/><path d="M3 17h18v3H3z"/>',
        'users' => '<circle cx="9" cy="8" r="3.5"/><path d="M2.5 20a6.5 6.5 0 0 1 13 0"/><path d="M16 4.5a3.5 3.5 0 0 1 0 7M18 14a6 6 0 0 1 3.5 6"/>',
        'cog' => '<circle cx="12" cy="12" r="3"/><path d="M12 2v3M12 19v3M2 12h3M19 12h3M4.9 4.9 7 7M17 17l2.1 2.1M4.9 19.1 7 17M17 7l2.1-2.1"/>',
        'list' => '<path d="M8 6h13M8 12h13M8 18h13M3 6h.01M3 12h.01M3 18h.01"/>',
        'plus' => '<path d="M12 5v14M5 12h14"/>',
        'menu' => '<path d="M3 6h18M3 12h18M3 18h18"/>',
        'x' => '<path d="M6 6l12 12M18 6 6 18"/>',
        'download' => '<path d="M12 3v12m0 0-4-4m4 4 4-4M4 19h16"/>',
        'print' => '<path d="M6 9V3h12v6M6 18H4v-7h16v7h-2"/><path d="M6 14h12v7H6z"/>',
        'check' => '<path d="m4 12 5 5L20 6"/>',
        'undo' => '<path d="M9 14 4 9l5-5"/><path d="M4 9h11a5 5 0 0 1 0 10h-3"/>',
        'ban' => '<circle cx="12" cy="12" r="9"/><path d="m5.6 5.6 12.8 12.8"/>',
        'search' => '<circle cx="11" cy="11" r="7"/><path d="m21 21-4.3-4.3"/>',
        'lock' => '<rect x="4" y="11" width="16" height="10" rx="2"/><path d="M8 11V7a4 4 0 0 1 8 0v4"/>',
        'logout' => '<path d="M15 4h4v16h-4M10 17l5-5-5-5M15 12H3"/>',
        'truck' => '<path d="M3 6h11v10H3zM14 10h4l3 3v3h-7"/><circle cx="7" cy="18" r="2"/><circle cx="17" cy="18" r="2"/>',
        'edit' => '<path d="M4 20h4L19 9l-4-4L4 16z"/>',
        'arrow' => '<path d="M5 12h14m-5-5 5 5-5 5"/>',
        'shield' => '<path d="M12 3 4 6v6c0 5 3.5 8 8 9 4.5-1 8-4 8-9V6z"/>',
        'clock' => '<circle cx="12" cy="12" r="9"/><path d="M12 7v5l3 2"/>',
        'alert' => '<path d="M12 3 2 20h20z"/><path d="M12 10v4M12 17h.01"/>',
    ][$name] ?? '';
    return '<svg class="i" width="' . $size . '" height="' . $size . '" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="1.8" stroke-linecap="round" stroke-linejoin="round" aria-hidden="true">' . $p . '</svg>';
}

function nav_items(): array
{
    $items = [];
    if (can('finance.view')) {
        $items[] = ['dashboard', 'home', 'Overview'];
        $items[] = ['pool', 'pool', 'Pool account'];
    }
    if (can('finance.view') || can('injection.claim')) { $items[] = ['injections', 'in', 'Injections']; }
    if (can('finance.view')) { $items[] = ['expenses', 'receipt', 'Expenses']; }
    if (can('req.create') || can('req.approve')) { $items[] = ['requisitions', 'clipboard', 'Requisitions']; }
    if (can('store.receive') || can('store.dispatch')) { $items[] = ['store', 'box', 'Store deliveries']; }
    if (can('finance.view')) {
        $items[] = ['statement', 'doc', is_partner() ? 'My statement' : 'Partner statements'];
        $items[] = ['reports', 'chart', 'Reports'];
    }
    if (can('sitereports')) { $items[] = ['site_reports', 'hardhat', 'Site diaries']; }
    return $items;
}

function admin_nav(): array
{
    return can('admin') ? [['users', 'users', 'Users & access'], ['settings', 'cog', 'Settings'], ['audit', 'shield', 'Audit trail']] : [];
}

function layout_start(string $title, string $page, string $actions = '', ?string $crumb = null): void
{
    $flashes = take_flash();
    $pool = can('finance.view') && schema_is_current() ? pool_totals() : null;
    $pendingReq = can('req.approve') ? (int)scalar("SELECT COUNT(*) FROM requisitions WHERE status = 'pending'") : 0;
    $pendingClaims = can('injection.record') && schema_is_current() ? pending_claims_total()['count'] : 0;
    $u = user();
    ?><!doctype html>
<html lang="en">
<head>
<meta charset="utf-8">
<meta name="viewport" content="width=device-width, initial-scale=1, viewport-fit=cover">
<meta name="theme-color" content="#173A33">
<meta name="robots" content="noindex, nofollow">
<title><?= e($title) ?> — Cypy Martins</title>
<link rel="icon" href="data:image/svg+xml,%3Csvg xmlns='http://www.w3.org/2000/svg' viewBox='0 0 32 32'%3E%3Crect width='32' height='32' rx='7' fill='%23173A33'/%3E%3Cpath d='M7 19c3 0 3-2 6-2s3 2 6 2 3-2 6-2' stroke='%23E3A21A' stroke-width='2.6' fill='none' stroke-linecap='round'/%3E%3C/svg%3E">
<link rel="stylesheet" href="assets/app.css?v=<?= e(asset_v('app.css')) ?>">
<script defer src="assets/app.js?v=<?= e(asset_v('app.js')) ?>"></script>
</head>
<body data-page="<?= e($page) ?>">
<a class="skip" href="#main">Skip to content</a>
<aside class="nav" id="nav" aria-label="Main">
  <a class="brand" href="<?= e(url(home_page())) ?>">
    <span class="brand-mark" aria-hidden="true"><svg viewBox="0 0 32 32" width="34" height="34"><rect width="32" height="32" rx="8" fill="#0F2A25"/><path d="M6 19c3.3 0 3.3-2.2 6.6-2.2s3.3 2.2 6.6 2.2 3.3-2.2 6.6-2.2" stroke="#E3A21A" stroke-width="2.6" fill="none" stroke-linecap="round"/><path d="M6 24h20" stroke="#5E8C80" stroke-width="2" stroke-linecap="round"/></svg></span>
    <span class="brand-text"><strong>Cypy Martins</strong><small>Project workspace</small></span>
  </a>
  <nav class="nav-list">
    <?php foreach (nav_items() as [$p, $ic, $label]):
        $badge = $p === 'requisitions' ? $pendingReq : ($p === 'injections' ? $pendingClaims : 0); ?>
      <a href="<?= e(url($p)) ?>" class="<?= $page === $p ? 'on' : '' ?>"<?= $page === $p ? ' aria-current="page"' : '' ?>><?= icon($ic) ?><span><?= e($label) ?></span><?php if ($badge): ?><b class="badge" title="Waiting for you"><?= $badge ?></b><?php endif; ?></a>
    <?php endforeach; ?>
    <?php if ($adm = admin_nav()): ?>
      <div class="nav-sep">Administration</div>
      <?php foreach ($adm as [$p, $ic, $label]): ?>
        <a href="<?= e(url($p)) ?>" class="<?= $page === $p ? 'on' : '' ?>"><?= icon($ic) ?><span><?= e($label) ?></span></a>
      <?php endforeach; ?>
    <?php endif; ?>
  </nav>
  <div class="nav-user">
    <a class="who" href="<?= e(url('profile')) ?>">
      <span class="avatar"><?= e(mb_strtoupper(mb_substr((string)$u['name'], 0, 1))) ?></span>
      <span><strong><?= e($u['name']) ?></strong><small><?= e(ROLE_LABELS[$u['role']] ?? $u['role']) ?><?= is_partner() ? ' · ' . e(name_of(partners(), my_partner_id())) : '' ?></small></span>
    </a>
    <form method="post" action="index.php"><?= csrf_field() ?><input type="hidden" name="action" value="logout"><button class="ghost-icon" title="Sign out" aria-label="Sign out"><?= icon('logout') ?></button></form>
  </div>
</aside>
<div class="scrim" data-close-nav></div>
<div class="shell">
  <header class="top">
    <button class="menu" type="button" data-open-nav aria-label="Open menu" aria-controls="nav"><?= icon('menu', 20) ?></button>
    <div class="top-title">
      <?php if ($crumb): ?><div class="crumb"><?= $crumb ?></div><?php endif; ?>
      <h1><?= e($title) ?></h1>
    </div>
    <?php if ($pool): ?>
      <a class="pool-chip <?= $pool['balance'] < 0 ? 'neg' : '' ?>" href="<?= e(url('pool')) ?>" title="Money available in the pooled account">
        <span>In the pool</span><strong><?= e(money($pool['balance'])) ?></strong>
      </a>
    <?php endif; ?>
  </header>
  <?php if ($actions): ?><div class="page-actions"><?= $actions ?></div><?php endif; ?>
  <main id="main" class="main">
    <?php foreach ($flashes as $f): ?>
      <div class="flash <?= e($f['type']) ?>" role="<?= $f['type'] === 'error' ? 'alert' : 'status' ?>"><?= icon($f['type'] === 'error' ? 'alert' : 'check') ?><span><?= e($f['text']) ?></span></div>
    <?php endforeach; ?>
<?php
}

function layout_end(): void
{
    ?>
  </main>
  <footer class="foot">Cypy Martins Workspace <?= e(APP_VERSION) ?> · Times shown in East Africa Time</footer>
</div>
<?php if (can('void')): ?>
<dialog class="dlg" id="void-dialog" aria-labelledby="void-title">
  <form method="post" action="index.php">
    <?= csrf_field() ?>
    <input type="hidden" name="action" value="">
    <input type="hidden" name="id" value="">
    <input type="hidden" name="_return" value="">
    <header><h2 id="void-title">Void entry</h2><button type="button" class="ghost-icon" data-close aria-label="Close"><?= icon('x') ?></button></header>
    <p class="dlg-what"></p>
    <p class="muted small">The entry stays in the records, marked void, with your name and reason. Money returns to or leaves the pool accordingly.</p>
    <label class="field"><span>Reason</span><textarea name="reason" rows="3" required maxlength="250" placeholder="For example: entered twice, wrong amount"></textarea></label>
    <footer><button type="button" class="btn" data-close>Cancel</button><button class="btn danger" type="submit">Void it</button></footer>
  </form>
</dialog>
<?php endif; ?>
</body>
</html>
<?php
}

/** Opens the shared void dialog. $action e.g. void_expense */
function void_button(string $action, int $id, string $what, string $label = 'Void'): string
{
    if (!can('void')) { return ''; }
    return '<button type="button" class="btn sm danger-ghost" data-void="' . e($action) . '" data-id="' . $id . '" data-what="' . e($what) . '" data-return="' . e($_SERVER['REQUEST_URI'] ? 'index.php?' . ($_SERVER['QUERY_STRING'] ?? '') : '') . '">' . icon('ban', 15) . e($label) . '</button>';
}

function pill(string $kind, string $label): string { return '<span class="pill ' . e($kind) . '">' . e($label) . '</span>'; }

function empty_state(string $title, string $text, string $action = ''): string
{
    return '<div class="empty"><svg viewBox="0 0 120 50" width="120" height="50" aria-hidden="true"><path d="M4 30c14 0 14-8 28-8s14 8 28 8 14-8 28-8 14 8 28 8" fill="none" stroke="currentColor" stroke-width="2.5" stroke-linecap="round"/><path d="M4 42h112" stroke="currentColor" stroke-width="1.5" stroke-dasharray="3 5"/></svg><h3>' . e($title) . '</h3><p>' . e($text) . '</p>' . $action . '</div>';
}

function return_field(): string
{
    return '<input type="hidden" name="_return" value="' . e('index.php?' . ($_SERVER['QUERY_STRING'] ?? '')) . '">';
}

function hidden(string $name, mixed $value): string { return '<input type="hidden" name="' . e($name) . '" value="' . e($value) . '">'; }

function pager(int $total, int $per, int $pageNo, array $query, string $page): string
{
    $pages = (int)ceil($total / $per);
    if ($pages <= 1) { return ''; }
    $h = '<nav class="pager" aria-label="Pages"><span>' . number_format($total) . ' entries · page ' . $pageNo . ' of ' . $pages . '</span>';
    if ($pageNo > 1) { $h .= '<a class="btn sm" href="' . e(url($page, ['p' => $pageNo - 1] + $query)) . '">Previous</a>'; }
    if ($pageNo < $pages) { $h .= '<a class="btn sm" href="' . e(url($page, ['p' => $pageNo + 1] + $query)) . '">Next</a>'; }
    return $h . '</nav>';
}

/** Renders a report structure as an HTML table. */
function report_table(array $r): string
{
    $h = '<div class="table-wrap"><table class="grid report"><thead><tr>';
    foreach ($r['columns'] as $c) {
        $num = in_array($c[2], ['money', 'in', 'out', 'int', 'pct'], true);
        $h .= '<th class="' . ($num ? 'num' : '') . '">' . e($c[1]) . '</th>';
    }
    $h .= '</tr></thead><tbody>';
    if (!$r['rows']) { $h .= '<tr><td colspan="' . count($r['columns']) . '" class="muted center">No entries for this selection.</td></tr>'; }
    foreach ($r['rows'] as $row) {
        $h .= '<tr' . (!empty($row['_strong']) ? ' class="strong"' : '') . '>';
        foreach ($r['columns'] as $c) {
            $v = $row[$c[0]] ?? null;
            $num = in_array($c[2], ['money', 'in', 'out', 'int', 'pct'], true);
            $cls = trim(($num ? 'num ' : '') . ($c[2] === 'in' ? 'pos' : ($c[2] === 'out' ? 'negv' : '')) . ($c[2] === 'money' && (float)$v < 0 ? ' negv' : ''));
            $h .= '<td class="' . $cls . '" data-label="' . e($c[1]) . '">' . e(cell($v, $c[2])) . '</td>';
        }
        $h .= '</tr>';
    }
    $h .= '</tbody>';
    if ($r['total']) {
        $h .= '<tfoot><tr>';
        foreach ($r['columns'] as $c) {
            $num = in_array($c[2], ['money', 'in', 'out', 'int', 'pct'], true);
            $h .= '<td class="' . ($num ? 'num' : '') . '" data-label="' . e($c[1]) . '">' . e(cell($r['total'][$c[0]] ?? null, $c[2])) . '</td>';
        }
        $h .= '</tr></tfoot>';
    }
    return $h . '</table></div>';
}

/** Simple horizontal bars for summaries. */
/** One card per partner: capital put in, the share of spending counted against it, and the balance left. */
function position_cards(array $pos, ?int $mine = null): string
{
    if ($mine) { usort($pos, static fn($a, $b) => ((int)$b['id'] === $mine) <=> ((int)$a['id'] === $mine)); }
    $out = '<div class="position-cards">';
    foreach ($pos as $i => $c) {
        $isMine = $mine && (int)$c['id'] === $mine;
        $left = max(0, min(100, 100 - $c['used_pct']));
        $out .= '<a class="position-card' . ($isMine ? ' mine' : '') . '" href="' . e(url('statement', ['partner' => $c['id']])) . '">'
            . '<span class="pc-name">' . e($c['name']) . ($isMine ? ' <em>you</em>' : '') . '</span>'
            . '<span class="pc-label">Balance in the pool</span>'
            . '<strong class="pc-balance' . ($c['balance'] < 0 ? ' neg' : '') . '">' . e(money($c['balance'])) . '</strong>'
            . '<span class="pc-track" role="img" aria-label="' . e(number_format($left, 0)) . ' percent of this capital is unspent"><i style="width:' . number_format($left, 2, '.', '') . '%"></i></span>'
            . '<dl><div><dt>Put in</dt><dd>' . e(money($c['injected'])) . '</dd></div>'
            . '<div><dt>Spent</dt><dd>' . e(money($c['spent'])) . '</dd></div></dl>'
            . '<small>' . e(number_format($c['share'], 1)) . '% of the capital · ' . (int)$c['entries'] . ' injection' . ((int)$c['entries'] === 1 ? '' : 's') . '</small>'
            . '</a>';
    }
    return $out . '</div>';
}

function bar_list(array $items, int $limit = 10): string
{
    if (!$items) { return ''; }
    $max = max(array_map(static fn($i) => (float)$i[1], $items)) ?: 1;
    $h = '<ul class="bars">';
    foreach (array_slice($items, 0, $limit) as [$label, $value]) {
        $pct = max(0.5, (float)$value / $max * 100);
        $h .= '<li><span class="bl">' . e($label) . '</span><span class="bt"><i style="width:' . number_format($pct, 2, '.', '') . '%"></i></span><span class="bv">' . e(money($value)) . '</span></li>';
    }
    return $h . '</ul>';
}
