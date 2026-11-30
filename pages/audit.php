<?php
/** Audit trail (administrator). */
declare(strict_types=1);
$entity = preg_match('/\A[a-z_]{0,40}\z/', (string)($_GET['entity'] ?? '')) ? (string)($_GET['entity'] ?? '') : '';
$who = get_int('user');
$hideLogins = !isset($_GET['logins']);
$pageNo = max(1, get_int('p', 1)); $per = 100;
$w = '1=1'; $args = [];
if ($entity) { $w .= ' AND a.entity_type = ?'; $args[] = $entity; }
if ($who) { $w .= ' AND a.user_id = ?'; $args[] = $who; }
if ($hideLogins) { $w .= " AND a.action NOT IN ('login','logout')"; }
$n = (int)scalar("SELECT COUNT(*) FROM audit_logs a WHERE $w", $args);
$rows = all("SELECT a.*, u.display_name who FROM audit_logs a LEFT JOIN users u ON u.id=a.user_id WHERE $w ORDER BY a.id DESC LIMIT $per OFFSET " . (($pageNo - 1) * $per), $args);
$entities = array_column(all('SELECT DISTINCT entity_type FROM audit_logs ORDER BY entity_type'), 'entity_type');
$links = ['expense' => 'expense', 'expenses' => 'expense', 'requisition' => 'requisition', 'site_report' => 'site_report'];
layout_start('Audit trail', 'audit');
?>
<form class="filters" method="get"><input type="hidden" name="page" value="audit">
  <label class="field"><span>Record type</span><select name="entity" data-autosubmit><option value="">Everything</option><?php foreach ($entities as $en): ?><option<?= $entity === $en ? ' selected' : '' ?>><?= e($en) ?></option><?php endforeach; ?></select></label>
  <label class="field"><span>Person</span><select name="user" data-autosubmit><?= options(all('SELECT id, display_name name FROM users ORDER BY display_name'), $who, 'Anyone') ?></select></label>
  <label class="check"><input type="checkbox" name="logins" value="1" <?= $hideLogins ? '' : 'checked' ?> data-autosubmit> Include sign-ins</label>
</form>
<div class="table-wrap"><table class="grid">
  <thead><tr><th>When</th><th>Who</th><th>Action</th><th>Record</th><th>Details</th></tr></thead>
  <tbody><?php foreach ($rows as $r): $d = json_decode((string)$r['details'], true); ?>
    <tr><td data-label="When"><?= e(fdate($r['created_at'], 'j M Y H:i')) ?></td><td data-label="Who"><?= e($r['who'] ?: 'System') ?></td><td data-label="Action"><strong><?= e(str_replace('_', ' ', $r['action'])) ?></strong></td>
      <td data-label="Record"><?php if (isset($links[$r['entity_type']]) && $r['entity_id']): ?><a href="<?= e(url($links[$r['entity_type']], ['id' => $r['entity_id']])) ?>"><?= e($r['entity_type']) ?> #<?= (int)$r['entity_id'] ?></a><?php else: ?><?= e($r['entity_type']) ?><?= $r['entity_id'] ? ' #' . (int)$r['entity_id'] : '' ?><?php endif; ?></td>
      <td data-label="Details" class="wrap small"><?php if (is_array($d) && $d): ?><code class="details"><?= e(mb_strimwidth(json_encode($d, JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES), 0, 400, '…')) ?></code><?php endif; ?></td></tr>
  <?php endforeach; ?></tbody>
</table></div>
<?= pager($n, $per, $pageNo, array_filter(['entity' => $entity, 'user' => $who ?: null, 'logins' => $hideLogins ? null : 1]), 'audit') ?>
<?php layout_end();
