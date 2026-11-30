<?php
/** First-run: create the administrator when the users table is empty. Requires the setup key from config.php. */
declare(strict_types=1);
$error = '';
if (($_SERVER['REQUEST_METHOD'] ?? '') === 'POST') {
    verify_csrf();
    try {
        $key = (string)config('setup_key', '');
        if (strlen($key) < 32 || !hash_equals($key, (string)($_POST['setup_key'] ?? ''))) { throw new UserError('The setup key does not match config.php.'); }
        $email = strtolower(trim((string)($_POST['email'] ?? '')));
        if (!filter_var($email, FILTER_VALIDATE_EMAIL)) { throw new UserError('Enter a valid email.'); }
        $name = trim((string)($_POST['name'] ?? ''));
        if ($name === '') { throw new UserError('Enter your name.'); }
        validate_password((string)($_POST['password'] ?? ''));
        if (scalar('SELECT COUNT(*) FROM users')) { throw new UserError('Setup is already complete.'); }
        q("INSERT INTO users (display_name, email, password_hash, role) VALUES (?,?,?,'admin')", [$name, $email, password_hash((string)$_POST['password'], PASSWORD_DEFAULT)]);
        flash('success', 'Administrator created. Sign in to continue.');
        go('login');
    } catch (UserError $ex) { $error = $ex->getMessage(); }
}
?><!doctype html><html lang="en"><head><meta charset="utf-8"><meta name="viewport" content="width=device-width, initial-scale=1"><title>Set up — Cypy Martins</title><link rel="stylesheet" href="assets/app.css"></head>
<body class="auth"><main class="auth-wrap single"><section class="auth-form">
<h1>Create the administrator</h1><p class="muted">This page only works while there are no user accounts.</p>
<?php if ($error): ?><div class="flash error"><?= icon('alert') ?><span><?= e($error) ?></span></div><?php endif; ?>
<form method="post" class="stack"><?= csrf_field() ?>
<label class="field"><span>Setup key (from config.php)</span><input type="password" name="setup_key" required></label>
<label class="field"><span>Your name</span><input name="name" required></label>
<label class="field"><span>Email</span><input type="email" name="email" required></label>
<label class="field"><span>Password (10+ characters)</span><input type="password" name="password" minlength="10" required></label>
<button class="btn primary block">Create administrator</button></form></section></main></body></html>
