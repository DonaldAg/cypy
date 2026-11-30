<?php
/** My account: change password. */
declare(strict_types=1);
layout_start('My account', 'profile');
$u = user();
?>
<div class="cols">
<section class="card">
  <h2><?= e($u['name']) ?></h2>
  <dl class="facts"><div><dt>Email</dt><dd><?= e($u['email']) ?></dd></div><div><dt>Role</dt><dd><?= e(ROLE_LABELS[$u['role']] ?? $u['role']) ?></dd></div>
  <?php if (my_partner_id()): ?><div><dt>Partner</dt><dd><?= e(name_of(partners(), my_partner_id())) ?></dd></div><?php endif; ?></dl>
</section>
<form method="post" action="index.php" class="card form-card">
  <?= csrf_field() ?><?= hidden('action', 'change_password') ?>
  <h2>Change password</h2>
  <label class="field"><span>Current password</span><input type="password" name="current" required autocomplete="current-password"></label>
  <label class="field"><span>New password (10+ characters)</span><input type="password" name="new" minlength="10" required autocomplete="new-password"></label>
  <label class="field"><span>Repeat new password</span><input type="password" name="confirm" minlength="10" required autocomplete="new-password"></label>
  <div class="form-foot"><button class="btn primary">Change password</button></div>
</form>
</div>
<?php layout_end();
