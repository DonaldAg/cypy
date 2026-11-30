<?php
/** POST handlers. Each change is validated, permission-checked, transactional and audited. */
declare(strict_types=1);

function handle_action(string $action): void
{
    if ($action === 'login') { action_login(); }
    if (!signed_in()) { go('login'); }
    if (!schema_is_current() && !in_array($action, ['logout', 'run_upgrade', 'change_password'], true)) {
        flash('error', 'The database needs upgrading before changes can be saved.');
        go('upgrade');
    }
    try {
        match ($action) {
            'logout' => action_logout(),
            'change_password' => action_change_password(),
            'record_expense' => action_record_expense(),
            'update_expense' => action_update_expense(),
            'void_expense' => action_void_expense(),
            'record_injection' => action_record_injection(),
            'claim_injection' => action_claim_injection(),
            'verify_injection' => action_verify_injection(),
            'void_injection' => action_void_injection(),
            'create_requisition' => action_create_requisition(),
            'approve_requisition' => action_approve_requisition(),
            'reject_requisition' => action_reject_requisition(),
            'reverse_requisition' => action_reverse_requisition(),
            'dispatch_requisition' => action_dispatch(),
            'receive_delivery' => action_receive(),
            'save_site_report' => action_save_site_report(),
            'save_user' => action_save_user(),
            'save_settings' => action_save_settings(),
            'save_lookup' => action_save_lookup(),
            'run_upgrade' => action_run_upgrade(),
            'run_history' => action_run_history(),
            default => throw new UserError('Unknown action.'),
        };
    } catch (UserError $ex) {
        keep_old();
        flash('error', $ex->getMessage());
        back_to(home_page());
    } catch (Forbidden $ex) {
        flash('error', $ex->getMessage());
        go(home_page());
    }
}

function reason_input(): string
{
    $r = trim((string)($_POST['reason'] ?? ''));
    if (mb_strlen($r) < 3) { throw new UserError('Give a short reason (at least 3 characters).'); }
    return mb_substr($r, 0, 250);
}
function post_id(): int
{
    $v = (string)($_POST['id'] ?? '');
    if (!ctype_digit($v)) { throw new UserError('Missing record number.'); }
    return (int)$v;
}

/* ---------------------------------------------------------------- session */

function action_login(): never
{
    verify_csrf();
    $email = strtolower(trim((string)($_POST['email'] ?? '')));
    $password = (string)($_POST['password'] ?? '');
    try {
        if ($email === '' || $password === '') { throw new UserError('Enter your email and password.'); }
        if (!attempt_login($email, $password)) { throw new UserError('That email and password do not match an active account.'); }
    } catch (UserError $ex) {
        $_SESSION['_login_email'] = $email;
        flash('error', $ex->getMessage());
        go('login');
    }
    $next = (string)($_SESSION['_after_login'] ?? '');
    unset($_SESSION['_after_login']);
    if ($next !== '' && preg_match('/\Aindex\.php\?page=[a-z_]+[A-Za-z0-9_%=&\-.]*\z/', $next)) {
        header('Location: ' . $next, true, 303);
        exit;
    }
    go(home_page());
}

function action_logout(): never
{
    audit('logout', 'user', user()['id']);
    $_SESSION = [];
    session_regenerate_id(true);
    flash('success', 'You have signed out.');
    go('login');
}

function action_change_password(): never
{
    $u = one('SELECT password_hash FROM users WHERE id = ?', [user()['id']]);
    if (!password_verify((string)($_POST['current'] ?? ''), $u['password_hash'])) { throw new UserError('Your current password is not correct.'); }
    $new = (string)($_POST['new'] ?? '');
    validate_password($new);
    if ($new !== (string)($_POST['confirm'] ?? '')) { throw new UserError('The new passwords do not match.'); }
    q('UPDATE users SET password_hash = ? WHERE id = ?', [password_hash($new, PASSWORD_DEFAULT), user()['id']]);
    audit('change_password', 'user', user()['id']);
    flash('success', 'Password changed.');
    go('profile');
}

/* ---------------------------------------------------------------- expenses */

function action_record_expense(): never
{
    need('expense.record');
    $x = expense_input();
    $partner = null;
    $paidBy = in('paid_by', 'pool');
    if ($paidBy !== 'pool') {
        need('injection.record');
        $partner = parse_id($paidBy, 'partners', 'the partner who paid');
    }
    $override = is_admin() && in('override') === '1';
    $receipt = store_receipt_upload();
    $id = record_expense($x, $partner, $override, $receipt);
    flash('success', 'Expense #' . $id . ' recorded: ' . money($x['amount']) . ($partner ? ' paid by ' . name_of(partners(), $partner) . ' and credited to their capital.' : ' from the pool.'));
    if (in('again') === '1') { go('expense_form', ['again' => 1, 'site' => $x['site_id'], 'date' => $x['spent_on']]); }
    go('expense', ['id' => $id]);
}

function action_update_expense(): never
{
    need('expense.edit');
    $id = post_id();
    update_expense($id, expense_input(), store_receipt_upload());
    flash('success', 'Expense #' . $id . ' updated.');
    go('expense', ['id' => $id]);
}

function action_void_expense(): never
{
    need('void');
    $id = post_id();
    void_expense($id, reason_input());
    flash('success', 'Expense #' . $id . ' voided. The amount is back in the pool.');
    back_to('expense', ['id' => $id]);
}

/* ---------------------------------------------------------------- injections */

function action_record_injection(): never
{
    need('injection.record');
    $x = injection_input();
    $id = record_injection($x, 'posted');
    flash('success', money($x['amount']) . ' injected by ' . name_of(partners(), $x['partner_id']) . ' and added to the pool.');
    go('injections', ['hl' => $id]);
}

function action_claim_injection(): never
{
    need('injection.claim');
    $_POST['partner_id'] = (string)(my_partner_id() ?? '');
    $x = injection_input();
    if (!$x['reference_no']) { throw new UserError('Add the M-Pesa or bank reference so the administrator can verify it.'); }
    $id = record_injection($x, 'pending');
    flash('success', 'Sent for verification. ' . money($x['amount']) . ' will count in the pool once the administrator confirms it.');
    go('injections', ['hl' => $id]);
}

function action_verify_injection(): never
{
    need('injection.record');
    $id = post_id();
    verify_injection($id);
    flash('success', 'Injection verified and added to the pool.');
    back_to('injections');
}

function action_void_injection(): never
{
    need('void');
    $id = post_id();
    $r = injection_row($id);
    void_injection($id, reason_input());
    flash('success', $r['status'] === 'pending' ? 'Claim rejected.' : 'Injection voided and removed from the pool.');
    back_to('injections');
}

/* ---------------------------------------------------------------- requisitions */

function action_create_requisition(): never
{
    need('req.create');
    $x = requisition_input();
    $id = create_requisition($x);
    flash('success', 'Requisition #' . $id . ' sent for approval. Nothing has been paid yet.');
    go('requisition', ['id' => $id]);
}

function action_approve_requisition(): never
{
    need('req.approve');
    $id = post_id();
    $lines = $_POST['lines'] ?? [];
    if (!is_array($lines)) { throw new UserError('Approval form is incomplete.'); }
    $pay = [
        'paid_on' => parse_date(in('paid_on'), 'Payment date'),
        'vendor' => opt_text('vendor', 'Supplier', 190),
        'reference' => opt_text('reference', 'Payment reference', 130),
        'notes' => opt_text('notes', 'Notes', 500),
    ];
    $override = is_admin() && in('override') === '1';
    $total = approve_requisition($id, $lines, $pay, $override);
    flash('success', 'Requisition #' . $id . ' approved. ' . money($total) . ' has been taken from the pool and recorded as expenses.');
    go('requisition', ['id' => $id]);
}

function action_reject_requisition(): never
{
    need('req.approve');
    $id = post_id();
    reject_requisition($id, reason_input());
    flash('success', 'Requisition #' . $id . ' rejected.');
    go('requisition', ['id' => $id]);
}

function action_reverse_requisition(): never
{
    need('void');
    $id = post_id();
    reverse_requisition($id, reason_input());
    flash('success', 'Requisition #' . $id . ' reopened. Its expenses were voided and the money is back in the pool.');
    go('requisition', ['id' => $id]);
}

function action_dispatch(): never
{
    need('store.dispatch');
    $id = post_id();
    dispatch_requisition($id, opt_text('delivery_notes', 'Note to the store', 1500));
    flash('success', 'Requisition #' . $id . ' sent to the store. The storeman sees items and quantities only, without prices.');
    go('requisition', ['id' => $id]);
}

function action_receive(): never
{
    need('store.receive');
    $id = post_id();
    $q = $_POST['received'] ?? [];
    receive_delivery($id, parse_date(in('received_on'), 'Date received'), opt_text('delivery_reference', 'Delivery note number', 130),
        opt_text('remarks', 'Remarks', 2000), is_array($q) ? $q : []);
    flash('success', 'Delivery recorded for requisition #' . $id . '.');
    go(role() === 'storeman' ? 'store' : 'requisition', role() === 'storeman' ? [] : ['id' => $id]);
}

/* ---------------------------------------------------------------- site diaries */

function action_save_site_report(): never
{
    need('sitereports');
    if (role() === 'viewer') { throw new Forbidden('Viewers cannot write site diaries.'); }
    $date = parse_date(in('report_date'), 'Report date');
    $site = parse_id(in('site_id'), 'sites', 'a site');
    $works = []; $mats = [];
    foreach ((array)($_POST['work'] ?? []) as $w) {
        if (!is_array($w) || trim((string)($w['work_type'] ?? '')) === '') { continue; }
        $works[] = [mb_substr(trim((string)$w['work_type']), 0, 90), mb_substr(trim((string)($w['description'] ?? '')), 0, 240) ?: null,
            mb_substr(trim((string)($w['location_ref'] ?? '')), 0, 160) ?: null, parse_qty($w['achieved_qty'] ?? '', 'Quantity achieved') ?? '0.000', mb_substr(trim((string)($w['unit'] ?? '')), 0, 16)];
    }
    foreach ((array)($_POST['mat'] ?? []) as $m) {
        if (!is_array($m) || trim((string)($m['material_name'] ?? '')) === '') { continue; }
        $mats[] = [mb_substr(trim((string)$m['material_name']), 0, 160), parse_qty($m['used_qty'] ?? '', 'Quantity used') ?? '0.000', mb_substr(trim((string)($m['unit'] ?? '')), 0, 24)];
    }
    $id = tx(function () use ($date, $site, $works, $mats) {
        if (scalar('SELECT COUNT(*) FROM foreman_daily_reports WHERE site_id = ? AND report_date = ? AND created_by = ?', [$site, $date, user()['id']])) {
            throw new UserError('You already filed a diary for this site and date.');
        }
        q("INSERT INTO foreman_daily_reports (report_date, site_id, created_by, shift_label, weather, work_location, supervisor_name, skilled_workers, general_workers,
              plant_equipment, work_summary, delays_issues, safety_quality, instructions_next_day, status, submitted_at) VALUES (?,?,?,?,?,?,?,?,?,?,?,?,?,?,'submitted',NOW())", [
            $date, $site, user()['id'], opt_text('shift_label', 'Shift', 40), opt_text('weather', 'Weather', 90), opt_text('work_location', 'Location', 220),
            opt_text('supervisor_name', 'Supervisor', 120), min(9999, (int)in('skilled_workers', '0')), min(9999, (int)in('general_workers', '0')),
            opt_text('plant_equipment', 'Plant and equipment', 4000), req_text('work_summary', 'Work done', 6000), opt_text('delays_issues', 'Delays and issues', 4000),
            opt_text('safety_quality', 'Safety and quality', 4000), opt_text('instructions_next_day', 'Plan for tomorrow', 4000),
        ]);
        $rid = (int)db()->lastInsertId();
        foreach ($works as $n => $w) { q('INSERT INTO foreman_daily_work_items (report_id, line_no, work_type, description, location_ref, achieved_qty, unit) VALUES (?,?,?,?,?,?,?)', [$rid, $n + 1, ...$w]); }
        foreach ($mats as $n => $m) { q('INSERT INTO foreman_daily_material_items (report_id, line_no, material_name, used_qty, unit) VALUES (?,?,?,?,?)', [$rid, $n + 1, ...$m]); }
        audit('submit', 'site_report', $rid, ['site_id' => $site, 'date' => $date, 'works' => count($works), 'materials' => count($mats)]);
        return $rid;
    });
    flash('success', 'Site diary filed.');
    go('site_report', ['id' => $id]);
}

/* ---------------------------------------------------------------- administration */

function action_save_user(): never
{
    need('admin');
    $id = (int)in('id', '0');
    $name = req_text('display_name', 'Name', 120);
    $email = strtolower(req_text('email', 'Email', 190));
    if (!filter_var($email, FILTER_VALIDATE_EMAIL)) { throw new UserError('Enter a valid email address.'); }
    $role = in('role');
    if (!isset(ROLE_LABELS[$role])) { throw new UserError('Choose a role.'); }
    $partner = $role === 'partner' ? parse_id(in('partner_id'), 'partners', 'the partner this login belongs to') : null;
    $active = in('is_active', '1') === '1' ? 1 : 0;
    $password = (string)($_POST['password'] ?? '');
    if (scalar('SELECT COUNT(*) FROM users WHERE email = ? AND id <> ?', [$email, $id])) { throw new UserError('Another account already uses that email.'); }
    if ($id === (int)user()['id'] && ($role !== 'admin' || !$active)) { throw new UserError('You cannot remove your own administrator access.'); }
    if ($id > 0) {
        q('UPDATE users SET display_name=?, email=?, role=?, partner_id=?, is_active=? WHERE id=?', [$name, $email, $role, $partner, $active, $id]);
        if ($password !== '') {
            validate_password($password);
            q('UPDATE users SET password_hash=? WHERE id=?', [password_hash($password, PASSWORD_DEFAULT), $id]);
        }
        audit('update', 'user', $id, ['email' => $email, 'role' => $role, 'partner_id' => $partner, 'active' => $active, 'password_reset' => $password !== '']);
        flash('success', $name . '’s account updated.');
    } else {
        validate_password($password);
        q('INSERT INTO users (display_name, email, password_hash, role, partner_id, is_active) VALUES (?,?,?,?,?,?)', [$name, $email, password_hash($password, PASSWORD_DEFAULT), $role, $partner, $active]);
        $id = (int)db()->lastInsertId();
        audit('create', 'user', $id, ['email' => $email, 'role' => $role, 'partner_id' => $partner]);
        flash('success', 'Account created for ' . $name . '. Share the password with them privately.');
    }
    go('users');
}

function action_save_settings(): never
{
    need('admin');
    set_setting('block_overdraft', in('block_overdraft') === '1' ? '1' : '0');
    audit('update', 'settings', null, ['block_overdraft' => in('block_overdraft') === '1']);
    flash('success', 'Settings saved.');
    go('settings');
}

function action_save_lookup(): never
{
    need('admin');
    $type = in('type');
    $table = ['category' => 'categories', 'site' => 'sites', 'partner' => 'partners'][$type] ?? null;
    if (!$table) { throw new UserError('Unknown list.'); }
    $name = req_text('name', 'Name', 120);
    $id = (int)in('id', '0');
    if (scalar("SELECT COUNT(*) FROM `$table` WHERE name = ? AND id <> ?", [$name, $id])) { throw new UserError('"' . $name . '" already exists.'); }
    if ($id > 0) {
        q("UPDATE `$table` SET name = ? WHERE id = ?", [$name, $id]);
        if ($table !== 'partners') { q("UPDATE `$table` SET is_active = ? WHERE id = ?", [in('is_active', '1') === '1' ? 1 : 0, $id]); }
    } else {
        q("INSERT INTO `$table` (name) VALUES (?)", [$name]);
        $id = (int)db()->lastInsertId();
    }
    audit('save', $type, $id, ['name' => $name]);
    flash('success', ucfirst($type) . ' "' . $name . '" saved.');
    go('settings');
}

function action_run_upgrade(): never
{
    need('admin');
    $steps = run_schema_upgrade();
    audit('upgrade', 'system', null, ['steps' => $steps]);
    flash('success', 'Database upgraded (' . count($steps) . ' steps).');
    go('settings', ['tab' => 'opening']);
}

function action_run_history(): never
{
    need('admin');
    if (in('confirm') !== 'YES') { throw new UserError('Type YES to confirm.'); }
    $ids = array_map('intval', array_filter((array)($_POST['sources'] ?? []), static fn($v) => ctype_digit((string)$v)));
    $res = run_history_import((int)in('unattributed_partner', '0'), $ids);
    flash('success', 'Opening position created: ' . $res['rows'] . ' brought-forward entries' . ($res['sources'] ? ' and ' . $res['sources'] . ' unspent balance(s)' : '') . '.');
    go('pool');
}
