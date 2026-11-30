<?php
/** Admin: one-click database upgrade to the pooled workspace. */
declare(strict_types=1);
layout_start('Upgrade the database', 'settings');
?>
<section class="card narrow">
  <h2>This workspace needs a one-time database upgrade</h2>
  <p>The new pooled account keeps every existing record. The upgrade only adds what it needs:</p>
  <ul class="ticks">
    <li>Partner injections can be pending (claimed by a partner) until you verify them, and are linked to the expense when a partner paid a supplier directly.</li>
    <li>Expenses record where they came from (older records, manual entry, an approved requisition, or paid by a partner) and who voided them.</li>
    <li>A settings table, the store delivery tables if missing, and full Unicode text in the older tables.</li>
  </ul>
  <p class="muted">Take a database backup in cPanel (phpMyAdmin → Export) before you start. The upgrade is safe to run more than once.</p>
  <form method="post" action="index.php">
    <?= csrf_field() ?><input type="hidden" name="action" value="run_upgrade">
    <button class="btn primary" type="submit"><?= icon('check') ?>Upgrade the database</button>
  </form>
</section>
<?php layout_end();
