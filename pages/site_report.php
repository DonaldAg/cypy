<?php
/** File or read one site diary. */
declare(strict_types=1);
if (isset($_GET['new'])) {
    if (role() === 'viewer') { throw new Forbidden('Viewers cannot write site diaries.'); }
    layout_start('File a site diary', 'site_reports', '', '<a href="' . e(url('site_reports')) . '">Site diaries</a>');
    $line = static fn(string $kind, int $n) => $kind === 'work'
        ? '<div class="line" data-line><label class="field"><span>Work</span><input name="work[' . $n . '][work_type]" placeholder="e.g. Drain bed"></label><label class="field"><span>Detail</span><input name="work[' . $n . '][description]"></label><label class="field"><span>Chainage / place</span><input name="work[' . $n . '][location_ref]" placeholder="0+558 to 0+618"></label><label class="field"><span>Qty done</span><input name="work[' . $n . '][achieved_qty]" inputmode="decimal"></label><label class="field"><span>Unit</span><input name="work[' . $n . '][unit]" placeholder="m, m³"></label><button type="button" class="ghost-icon" data-remove-line aria-label="Remove">' . icon('x', 16) . '</button></div>'
        : '<div class="line" data-line><label class="field"><span>Material</span><input name="mat[' . $n . '][material_name]" placeholder="e.g. Cement"></label><label class="field"><span>Qty used</span><input name="mat[' . $n . '][used_qty]" inputmode="decimal"></label><label class="field"><span>Unit</span><input name="mat[' . $n . '][unit]" placeholder="bags"></label><button type="button" class="ghost-icon" data-remove-line aria-label="Remove">' . icon('x', 16) . '</button></div>';
    ?>
    <form method="post" action="index.php" class="card form-card">
      <?= csrf_field() ?><?= hidden('action', 'save_site_report') ?>
      <div class="form-grid">
        <label class="field"><span>Date</span><input type="date" name="report_date" value="<?= e(today()) ?>" max="<?= e(today()) ?>" required></label>
        <label class="field"><span>Site</span><select name="site_id" required><?= options(work_sites(), '', 'Choose site') ?></select></label>
        <label class="field"><span>Where on site</span><input name="work_location" maxlength="220" placeholder="Chainage or street"></label>
        <label class="field"><span>Supervisor</span><input name="supervisor_name" maxlength="120" value="<?= e(user()['name']) ?>"></label>
        <label class="field"><span>Shift</span><input name="shift_label" maxlength="40" value="Day shift"></label>
        <label class="field"><span>Weather</span><input name="weather" maxlength="90" placeholder="Clear, rain from 2pm"></label>
        <label class="field"><span>Skilled workers</span><input type="number" min="0" name="skilled_workers" value="0"></label>
        <label class="field"><span>General workers</span><input type="number" min="0" name="general_workers" value="0"></label>
        <label class="field span-2"><span>Work done today</span><textarea name="work_summary" rows="3" required></textarea></label>
        <label class="field span-2"><span>Plant and equipment (hours, idle time)</span><textarea name="plant_equipment" rows="2"></textarea></label>
      </div>
      <h2 class="label spaced">Work quantities</h2>
      <div class="lines diary-work" data-lines data-template="<?= e($line('work', 999)) ?>"><?= $line('work', 0) . $line('work', 1) ?></div>
      <button type="button" class="btn sm" data-add-line><?= icon('plus', 15) ?>Add work item</button>
      <h2 class="label spaced">Materials used</h2>
      <div class="lines diary-mat" data-lines data-template="<?= e($line('mat', 999)) ?>"><?= $line('mat', 0) . $line('mat', 1) ?></div>
      <button type="button" class="btn sm" data-add-line><?= icon('plus', 15) ?>Add material</button>
      <div class="form-grid spaced">
        <label class="field span-2"><span>Delays and issues</span><textarea name="delays_issues" rows="2"></textarea></label>
        <label class="field span-2"><span>Safety and quality</span><textarea name="safety_quality" rows="2"></textarea></label>
        <label class="field span-2"><span>Plan for tomorrow</span><textarea name="instructions_next_day" rows="2"></textarea></label>
      </div>
      <div class="form-foot"><button class="btn primary">File diary</button><a class="btn ghost" href="<?= e(url('site_reports')) ?>">Cancel</a></div>
    </form>
    <?php
    layout_end();
    return;
}
$id = get_int('id');
$r = one('SELECT r.*, s.name site, u.display_name who FROM foreman_daily_reports r JOIN sites s ON s.id=r.site_id LEFT JOIN users u ON u.id=r.created_by WHERE r.id=?', [$id]);
if (!$r) { throw new UserError('That diary was not found.'); }
$works = all('SELECT * FROM foreman_daily_work_items WHERE report_id=? ORDER BY line_no', [$id]);
$mats = all('SELECT * FROM foreman_daily_material_items WHERE report_id=? ORDER BY line_no', [$id]);
layout_start('Site diary · ' . fdate($r['report_date'], 'j M Y'), 'site_reports', '<button class="btn" type="button" data-print>' . icon('print') . 'Print</button>', '<a href="' . e(url('site_reports')) . '">Site diaries</a>');
?>
<section class="card">
  <div class="doc-head"><div><h2><?= e($r['site']) ?><?= $r['work_location'] ? ' · ' . e($r['work_location']) : '' ?></h2><p class="muted"><?= e(fdate($r['report_date'], 'l j F Y')) ?> · <?= e($r['shift_label']) ?> · filed by <?= e($r['who']) ?></p></div></div>
  <dl class="facts">
    <div><dt>Supervisor</dt><dd><?= e($r['supervisor_name'] ?: '—') ?></dd></div>
    <div><dt>Workers</dt><dd><?= (int)$r['skilled_workers'] ?> skilled, <?= (int)$r['general_workers'] ?> general</dd></div>
    <div><dt>Weather</dt><dd><?= e($r['weather'] ?: '—') ?></dd></div>
  </dl>
  <?php foreach (['work_summary' => 'Work done', 'plant_equipment' => 'Plant and equipment', 'delays_issues' => 'Delays and issues', 'safety_quality' => 'Safety and quality', 'instructions_next_day' => 'Plan for the next day'] as $k => $label): if (!$r[$k]) { continue; } ?>
    <h3 class="label spaced"><?= e($label) ?></h3><p class="note-box"><?= nl2br(e($r[$k])) ?></p>
  <?php endforeach; ?>
  <?php if ($works): ?><h3 class="label spaced">Work quantities</h3><div class="table-wrap"><table class="grid"><thead><tr><th>Work</th><th>Detail</th><th>Place</th><th class="num">Quantity</th></tr></thead><tbody>
    <?php foreach ($works as $w): ?><tr><td data-label="Work"><strong><?= e($w['work_type']) ?></strong></td><td data-label="Detail" class="wrap"><?= e($w['description']) ?></td><td data-label="Place"><?= e($w['location_ref']) ?></td><td class="num" data-label="Quantity"><?= e(qty_fmt($w['achieved_qty']) . ' ' . $w['unit']) ?></td></tr><?php endforeach; ?>
  </tbody></table></div><?php endif; ?>
  <?php if ($mats): ?><h3 class="label spaced">Materials used</h3><div class="table-wrap"><table class="grid"><thead><tr><th>Material</th><th class="num">Quantity</th></tr></thead><tbody>
    <?php foreach ($mats as $m): ?><tr><td data-label="Material"><?= e($m['material_name']) ?></td><td class="num" data-label="Quantity"><?= e(qty_fmt($m['used_qty']) . ' ' . $m['unit']) ?></td></tr><?php endforeach; ?>
  </tbody></table></div><?php endif; ?>
</section>
<?php layout_end();
