<?php
/** Sign-in screen. */
declare(strict_types=1);
if (isset($_GET['page']) && $_GET['page'] !== 'login' && $_GET['page'] !== '') {
    $_SESSION['_after_login'] = 'index.php?' . ($_SERVER['QUERY_STRING'] ?? '');
}
$flashes = take_flash();
$email = (string)($_SESSION['_login_email'] ?? '');
unset($_SESSION['_login_email']);
?><!doctype html>
<html lang="en">
<head>
<meta charset="utf-8">
<meta name="viewport" content="width=device-width, initial-scale=1">
<meta name="theme-color" content="#173A33">
<meta name="robots" content="noindex, nofollow">
<title>Sign in — Cypy Martins</title>
<link rel="stylesheet" href="assets/app.css?v=<?= e(asset_v('app.css')) ?>">
</head>
<body class="auth">
<main class="auth-wrap">
  <section class="auth-side" aria-hidden="true">
    <div class="auth-mark">
      <svg viewBox="0 0 32 32" width="44" height="44"><rect width="32" height="32" rx="8" fill="#0F2A25"/><path d="M6 19c3.3 0 3.3-2.2 6.6-2.2s3.3 2.2 6.6 2.2 3.3-2.2 6.6-2.2" stroke="#E3A21A" stroke-width="2.6" fill="none" stroke-linecap="round"/><path d="M6 24h20" stroke="#5E8C80" stroke-width="2" stroke-linecap="round"/></svg>
      <span>Cypy Martins</span>
    </div>
    <p class="auth-line">One pooled account for the drainage and road works at Embakasi Village and Umoja.</p>
    <svg class="auth-waves" viewBox="0 0 400 120" preserveAspectRatio="none"><path d="M0 60c33 0 33-14 66-14s33 14 66 14 33-14 66-14 33 14 66 14 33-14 66-14 34 14 70 14v60H0z" fill="#1F5C4F"/><path d="M0 84c33 0 33-12 66-12s33 12 66 12 33-12 66-12 33 12 66 12 33-12 66-12 34 12 70 12v36H0z" fill="#2B6E5F"/></svg>
  </section>
  <section class="auth-form">
    <h1>Sign in</h1>
    <p class="muted">Use the email and password your administrator gave you.</p>
    <?php foreach ($flashes as $f): ?>
      <div class="flash <?= e($f['type']) ?>" role="alert"><?= icon($f['type'] === 'error' ? 'alert' : 'check') ?><span><?= e($f['text']) ?></span></div>
    <?php endforeach; ?>
    <form method="post" action="index.php" class="stack">
      <?= csrf_field() ?>
      <input type="hidden" name="action" value="login">
      <label class="field"><span>Email</span><input type="email" name="email" value="<?= e($email) ?>" autocomplete="username" required autofocus></label>
      <label class="field"><span>Password</span><input type="password" name="password" autocomplete="current-password" required></label>
      <button class="btn primary block" type="submit">Sign in</button>
    </form>
    <p class="muted small">Forgot your password? Ask the administrator to set a new one.</p>
  </section>
</main>
</body>
</html>
