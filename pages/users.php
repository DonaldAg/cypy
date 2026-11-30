<?php
/** Users & access (administrator). */
declare(strict_types=1);
$edit = get_int('id');
$u = $edit ? one('SELECT * FROM users WHERE id=?', [$edit]) : null;
$rows = all('SELECT u.*, p.name partner FROM users u LEFT JOIN partners p ON p.id=u.partner_id ORDER BY u.is_active DESC, FIELD(u.role,"admin","partner","staff","site_agent","storeman","viewer"), u.display_name');
$show = $u || isset($_GET['new']);
layout_start('Users & access', 'users', '<a class="btn primary" href="' . e(url('users', ['new' => 1])) . '">' . icon('plus') . 'Add user</a>');
$roleHelp = [
    'admin' => 'Everything, including voiding, injections, users and settings.',
    'partner' => 'Sees the pool and reports, records expenses, approves requisitions, sends to store, sees their own capital statement and claims injections.',
    'staff' => 'Records expenses and requisitions, sees reports and all statements.',
    'viewer' => 'Read-only access to the pool, reports and statements.',
    'site_agent' => 'Raises requisitions for the sites and files site diaries. No money figures.',
    'storeman' => 'Sees items sent to the store without prices and records deliveries.',
];
?>
<?php if ($show): ?>
<form method="post" action="index.php" class="card form-card">
  <?= csrf_field() ?><?= hidden('action', 'save_user') ?><?= hidden('id', $u['id'] ?? 0) ?>
  <header class="card-head"><h2><?= $u ? 'Edit ' . e($u['display_name']) : 'New user' ?></h2></header>
  <div class="form-grid">
    <label class="field"><span>Name</span><input name="display_name" required maxlength="120" value="<?= e(old('display_name', $u['display_name'] ?? '')) ?>"></label>
    <label class="field"><span>Email (sign-in)</span><input type="email" name="email" required value="<?= e(old('email', $u['email'] ?? '')) ?>"></label>
    <label class="field"><span>Role</span><select name="role" data-role-select><?php foreach (ROLE_LABELS as $k => $v): ?><option value="<?= $k ?>"<?= old('role', $u['role'] ?? 'site_agent') === $k ? ' selected' : '' ?>><?= e($v) ?></option><?php endforeach; ?></select></label>
    <label class="field" data-partner-field><span>Partner (for partner logins)</span><select name="partner_id"><?= options(partners(), old('partner_id', $u['partner_id'] ?? ''), '—') ?></select></label>
    <label class="field"><span><?= $u ? 'New password (leave blank to keep)' : 'Password (10+ characters)' ?></span><input type="text" name="password" minlength="10" autocomplete="new-password" <?= $u ? '' : 'required' ?>></label>
    <label class="field"><span>Status</span><select name="is_active"><option value="1">Active</option><option value="0"<?= $u && !(int)$u['is_active'] ? ' selected' : '' ?>>Disabled (cannot sign in)</option></select></label>
  </div>
  <dl class="role-help"><?php foreach ($roleHelp as $k => $v): ?><div><dt><?= e(ROLE_LABELS[$k]) ?></dt><dd><?= e($v) ?></dd></div><?php endforeach; ?></dl>
  <div class="form-foot"><button class="btn primary">Save user</button><a class="btn ghost" href="<?= e(url('users')) ?>">Cancel</a></div>
</form>
<?php endif; ?>
<div class="table-wrap"><table class="grid clickable">
  <thead><tr><th>Name</th><th>Email</th><th>Role</th><th>Last sign-in</th><th>Status</th></tr></thead>
  <tbody><?php foreach ($rows as $r): $href = url('users', ['id' => $r['id']]); ?>
    <tr data-href="<?= e($href) ?>" class="<?= (int)$r['is_active'] ? '' : 'voided' ?>"><td data-label="Name"><a href="<?= e($href) ?>"><strong><?= e($r['display_name']) ?></strong></a></td><td data-label="Email"><?= e($r['email']) ?></td>
      <td data-label="Role"><?= e(ROLE_LABELS[$r['role']] ?? $r['role']) ?><?= $r['partner'] ? ' · ' . e($r['partner']) : '' ?></td>
      <td data-label="Last sign-in"><?= e($r['last_login_at'] ? fdate($r['last_login_at'], 'j M Y H:i') : 'Never') ?></td>
      <td data-label="Status"><?= (int)$r['is_active'] ? pill('ok', 'Active') : pill('void', 'Disabled') ?></td></tr>
  <?php endforeach; ?></tbody>
</table></div>
<?php layout_end();
