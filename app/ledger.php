<?php
/**
 * The pooled project account.
 *
 *   Pool balance = posted partner injections − posted expenses
 *
 * Injections are the only thing that belongs to a partner. Expenses are never
 * "paid by" a partner: they are drawn from the pool. When a partner pays a bill
 * out of pocket, the system records two linked entries in one transaction: an
 * expense from the pool and an injection credited to that partner (net zero).
 */
declare(strict_types=1);

const INJECTION_METHODS = ['M-Pesa', 'Bank transfer', 'Cash', 'Cheque', 'Paid supplier directly', 'Other'];

/* ---------------------------------------------------------------- balances */

function pool_totals(?string $upTo = null): array
{
    $dateI = $upTo ? ' AND injected_on <= ?' : '';
    $dateE = $upTo ? ' AND (spent_on <= ? OR spent_on IS NULL)' : '';
    $args = $upTo ? [$upTo] : [];
    $in = (float)scalar("SELECT COALESCE(SUM(amount),0) FROM cypy_pool_injections WHERE status = 'posted'" . $dateI, $args);
    $out = (float)scalar("SELECT COALESCE(SUM(amount),0) FROM expenses WHERE status = 'posted'" . $dateE, $args);
    return ['injected' => $in, 'spent' => $out, 'balance' => round($in - $out, 2)];
}

function pending_claims_total(): array
{
    $r = one("SELECT COUNT(*) n, COALESCE(SUM(amount),0) t FROM cypy_pool_injections WHERE status = 'pending'");
    return ['count' => (int)$r['n'], 'total' => (float)$r['t']];
}

/** Each partner's posted capital, share of total, and count of injections. */
function partner_capital(?string $upTo = null): array
{
    $sql = "SELECT p.id, p.name,
                COALESCE(SUM(CASE WHEN i.status='posted'" . ($upTo ? ' AND i.injected_on <= ?' : '') . " THEN i.amount END),0) AS injected,
                COUNT(CASE WHEN i.status='posted' THEN 1 END) AS entries,
                MAX(CASE WHEN i.status='posted' THEN i.injected_on END) AS last_on
            FROM partners p LEFT JOIN cypy_pool_injections i ON i.partner_id = p.id
            GROUP BY p.id, p.name ORDER BY p.id";
    $rows = all($sql, $upTo ? [$upTo] : []);
    $total = array_sum(array_map(static fn($r) => (float)$r['injected'], $rows));
    foreach ($rows as &$r) {
        $r['injected'] = (float)$r['injected'];
        $r['share'] = $total > 0 ? $r['injected'] / $total * 100 : 0.0;
    }
    return $rows;
}

/**
 * Each partner's position in the pool: capital put in, their share of what has been spent, and what is left.
 *
 * Spending comes from the pool as a whole, so it is shared in proportion to capital: a partner who put in 60% of the
 * money has 60% of the spending counted against them. The shares are rounded to cents with the leftover cents given to
 * the largest holders, so the partners' figures always add up exactly to the pool totals.
 */
function partner_position(?string $upTo = null): array
{
    $rows = partner_capital($upTo);
    $t = pool_totals($upTo);
    $cents = (int)round($t['spent'] * 100);
    $in = array_sum(array_column($rows, 'injected'));
    $alloc = []; $left = $cents;
    foreach ($rows as $i => $r) {
        $exact = $in > 0 ? $cents * $r['injected'] / $in : 0.0;
        $alloc[$i] = (int)floor($exact + 1e-9);
        $frac[$i] = $exact - $alloc[$i];
        $left -= $alloc[$i];
    }
    if ($in > 0 && $left > 0) {
        arsort($frac);
        foreach (array_keys($frac) as $i) { if ($left-- <= 0) { break; } $alloc[$i]++; }
    }
    foreach ($rows as $i => &$r) {
        $r['spent'] = ($alloc[$i] ?? 0) / 100;
        $r['balance'] = round($r['injected'] - $r['spent'], 2);
        $r['used_pct'] = $r['injected'] > 0 ? $r['spent'] / $r['injected'] * 100 : 0.0;
    }
    return $rows;
}

function overdraft_blocked(): bool { return setting('block_overdraft', '1') === '1'; }

/** Serialise money movements so two approvals cannot both spend the last shilling. */
function lock_pool(): void { scalar("SELECT v FROM cypy_settings WHERE k = 'pool_lock' FOR UPDATE"); }

function assert_funds(float $amount, bool $override): void
{
    if (!overdraft_blocked() || $override) { return; }
    $bal = pool_totals()['balance'];
    if ($amount > $bal + 0.001) {
        throw new UserError('Not enough money in the pool: available ' . money($bal) . ', needed ' . money($amount)
            . '. Record a partner injection first' . (is_admin() ? ', or tick "Allow this to overdraw the pool".' : '.'));
    }
}

/* ---------------------------------------------------------------- receipts */

/** Validate and store an uploaded receipt. Returns [filename, mime] or null when nothing was uploaded. */
function store_receipt_upload(string $field = 'receipt'): ?array
{
    $f = $_FILES[$field] ?? null;
    if (!$f || ($f['error'] ?? UPLOAD_ERR_NO_FILE) === UPLOAD_ERR_NO_FILE) { return null; }
    if ($f['error'] !== UPLOAD_ERR_OK) { throw new UserError('The receipt did not upload. Try a smaller file (maximum 8 MB).'); }
    if ($f['size'] > 8 * 1024 * 1024) { throw new UserError('The receipt is larger than 8 MB.'); }
    $mime = (new finfo(FILEINFO_MIME_TYPE))->file($f['tmp_name']);
    $ext = ['image/jpeg' => 'jpg', 'image/png' => 'png', 'application/pdf' => 'pdf'][$mime] ?? null;
    if (!$ext) { throw new UserError('Receipts must be a photo (JPG or PNG) or a PDF.'); }
    $name = bin2hex(random_bytes(20)) . '.' . $ext;
    $dir = APP_ROOT . '/storage/receipts';
    if (!is_dir($dir) && !mkdir($dir, 0750, true)) { throw new RuntimeException('Receipt folder is missing.'); }
    if (!move_uploaded_file($f['tmp_name'], $dir . '/' . $name)) { throw new RuntimeException('Could not save the receipt.'); }
    return [$name, $mime];
}

/* ---------------------------------------------------------------- expenses */

/**
 * Validate the shared expense form fields. Returns a normalised array.
 */
function expense_input(): array
{
    $qty = parse_qty(in('quantity'));
    $unitPrice = in('unit_price') === '' ? null : parse_amount(in('unit_price'), 'Unit price');
    $amountRaw = in('amount');
    if ($amountRaw === '' && $qty !== null && $unitPrice !== null) {
        $amount = number_format(round((float)$qty * (float)$unitPrice, 2), 2, '.', '');
    } else {
        $amount = parse_amount($amountRaw, 'Amount');
    }
    return [
        'spent_on' => parse_date(in('spent_on'), 'Date paid'),
        'description' => req_text('description', 'What was paid for', 255),
        'category_id' => parse_id(in('category_id'), 'categories', 'a category'),
        'site_id' => parse_id(in('site_id'), 'sites', 'a site'),
        'vendor' => opt_text('vendor', 'Paid to', 190),
        'quantity' => $qty,
        'unit' => opt_text('unit', 'Unit', 40),
        'unit_price' => $unitPrice,
        'amount' => $amount,
        'reference_no' => opt_text('reference_no', 'Transaction reference', 130),
        'notes' => opt_text('notes', 'Notes', 4000),
    ];
}

/**
 * Record an expense paid from the pool, or (when $directPartnerId is given) paid
 * by a partner out of pocket, which also credits that partner with an injection.
 */
function record_expense(array $x, ?int $directPartnerId = null, bool $override = false, ?array $receipt = null, string $source = 'manual', ?int $requisitionId = null): int
{
    return tx(function () use ($x, $directPartnerId, $override, $receipt, $source, $requisitionId) {
        lock_pool();
        if ($directPartnerId === null) {
            assert_funds((float)$x['amount'], $override);
        }
        $entry = $directPartnerId !== null ? 'direct_spend' : $source;
        q('INSERT INTO expenses (spent_on, description, category_id, account_id, site_id, partner_id, paid_by_partner_id, funding_advance_id,
                vendor, quantity, unit, unit_price, amount, reference_no, receipt_path, receipt_mime, notes, status, created_by, entry_source, requisition_id)
           VALUES (?,?,?,?,?,NULL,NULL,NULL,?,?,?,?,?,?,?,?,?,\'posted\',?,?,?)', [
            $x['spent_on'], $x['description'], $x['category_id'], default_account_id(), $x['site_id'],
            $x['vendor'], $x['quantity'], $x['unit'], $x['unit_price'], $x['amount'], $x['reference_no'],
            $receipt[0] ?? null, $receipt[1] ?? null, $x['notes'], user()['id'] ?? null, $entry, $requisitionId,
        ]);
        $id = (int)db()->lastInsertId();
        if ($directPartnerId !== null) {
            record_injection([
                'partner_id' => $directPartnerId,
                'injected_on' => $x['spent_on'],
                'amount' => $x['amount'],
                'reference_no' => 'DIRECT-EXP-' . $id,
                'method' => 'Paid supplier directly',
                'notes' => 'Paid out of pocket for expense #' . $id . ': ' . mb_substr($x['description'], 0, 200),
            ], 'posted', 'direct_expense', $id);
        }
        audit('create', 'expense', $id, [
            'amount' => $x['amount'], 'category_id' => $x['category_id'], 'site_id' => $x['site_id'],
            'source' => $entry, 'direct_partner_id' => $directPartnerId, 'overdraft_override' => $override,
        ]);
        return $id;
    });
}

function expense_row(int $id, bool $lock = false): array
{
    $r = one('SELECT * FROM expenses WHERE id = ?' . ($lock ? ' FOR UPDATE' : ''), [$id]);
    if (!$r) { throw new UserError('That expense no longer exists.'); }
    return $r;
}

/** Admin correction of an expense. Keeps linked injections and history consistent. */
function update_expense(int $id, array $x, ?array $receipt): void
{
    tx(function () use ($id, $x, $receipt) {
        lock_pool();
        $before = expense_row($id, true);
        if ($before['status'] !== 'posted') { throw new UserError('A voided expense cannot be edited.'); }
        if ($before['entry_source'] === 'requisition') {
            throw new UserError('This expense came from an approved requisition. Reverse the approval and approve it again with the right figures.');
        }
        $delta = (float)$x['amount'] - (float)$before['amount'];
        if ($before['entry_source'] !== 'direct_spend' && $delta > 0) {
            assert_funds($delta, true);
        }
        if ($before['entry_source'] === 'legacy') { history_adjust($before, -1); }
        q('UPDATE expenses SET spent_on=?, description=?, category_id=?, site_id=?, vendor=?, quantity=?, unit=?, unit_price=?, amount=?, reference_no=?, notes=?,
              receipt_path=COALESCE(?, receipt_path), receipt_mime=COALESCE(?, receipt_mime) WHERE id=?', [
            $x['spent_on'], $x['description'], $x['category_id'], $x['site_id'], $x['vendor'], $x['quantity'], $x['unit'],
            $x['unit_price'], $x['amount'], $x['reference_no'], $x['notes'], $receipt[0] ?? null, $receipt[1] ?? null, $id,
        ]);
        $after = expense_row($id);
        if ($before['entry_source'] === 'legacy') { history_adjust($after, +1, (float)$before['amount']); }
        if ($before['entry_source'] === 'direct_spend') {
            q("UPDATE cypy_pool_injections SET amount = ?, injected_on = ? WHERE linked_expense_id = ? AND status = 'posted'", [$x['amount'], $x['spent_on'], $id]);
        }
        $changed = [];
        foreach ($x as $k => $v) {
            if ((string)$before[$k] !== (string)$v) { $changed[$k] = ['from' => $before[$k], 'to' => $v]; }
        }
        audit('update', 'expense', $id, ['changes' => $changed, 'receipt_replaced' => $receipt !== null]);
    });
}

/** Void an expense. Money returns to the pool; a linked out-of-pocket injection is voided with it. */
function void_expense(int $id, string $reason, bool $fromRequisition = false): void
{
    tx(function () use ($id, $reason, $fromRequisition) {
        lock_pool();
        $x = expense_row($id, true);
        if ($x['status'] !== 'posted') { throw new UserError('Expense #' . $id . ' is already void.'); }
        q("UPDATE expenses SET status='void', void_reason=?, voided_by=?, voided_at=NOW() WHERE id=?", [$reason, user()['id'] ?? null, $id]);
        $linked = all("SELECT id FROM cypy_pool_injections WHERE linked_expense_id = ? AND status = 'posted'", [$id]);
        foreach ($linked as $inj) {
            q("UPDATE cypy_pool_injections SET status='void', void_reason=?, voided_by=?, voided_at=NOW() WHERE id=?",
                ['Linked expense #' . $id . ' voided: ' . $reason, user()['id'] ?? null, $inj['id']]);
        }
        if ($x['entry_source'] === 'legacy') { history_adjust($x, -1); }
        if (!$fromRequisition && $x['requisition_id']) {
            // Voiding one line of an approved requisition: keep the requisition's approved total truthful.
            q("UPDATE requisitions SET approved_amount = (SELECT COALESCE(SUM(amount),0) FROM expenses WHERE requisition_id = ? AND status = 'posted') WHERE id = ?",
                [$x['requisition_id'], $x['requisition_id']]);
        }
        // Keep the legacy partner-mirror table consistent for anyone still reading it.
        q("UPDATE funding SET status='void', void_reason='Linked expense was voided' WHERE linked_expense_id=? AND status='posted'", [$id]);
        audit('void', 'expense', $id, ['reason' => $reason, 'amount' => $x['amount'], 'linked_injections_voided' => count($linked)]);
    });
}

/* ---------------------------------------------------------------- injections */

function injection_input(): array
{
    return [
        'partner_id' => parse_id(in('partner_id'), 'partners', 'a partner'),
        'injected_on' => parse_date(in('injected_on'), 'Date received'),
        'amount' => parse_amount(in('amount')),
        'reference_no' => opt_text('reference_no', 'Transaction reference', 130),
        'method' => in_array(in('method'), INJECTION_METHODS, true) ? in('method') : 'Other',
        'notes' => opt_text('notes', 'Notes', 2000),
    ];
}

function record_injection(array $x, string $status = 'posted', string $sourceType = 'deposit', ?int $linkedExpenseId = null): int
{
    return tx(function () use ($x, $status, $sourceType, $linkedExpenseId) {
        $ref = $x['reference_no'] ?: ('INJ-' . str_replace('-', '', $x['injected_on']) . '-' . strtoupper(bin2hex(random_bytes(3))));
        if (scalar('SELECT COUNT(*) FROM cypy_pool_injections WHERE reference_no = ?', [$ref])) {
            throw new UserError('An injection with reference "' . $ref . '" already exists. Check you are not recording it twice.');
        }
        $verified = $status === 'posted';
        q('INSERT INTO cypy_pool_injections (partner_id, injected_on, amount, reference_no, method, notes, status, source_type, linked_expense_id, created_by, verified_by, verified_at)
           VALUES (?,?,?,?,?,?,?,?,?,?,?,' . ($verified ? 'NOW()' : 'NULL') . ')', [
            $x['partner_id'], $x['injected_on'], $x['amount'], $ref, $x['method'], $x['notes'], $status, $sourceType,
            $linkedExpenseId, user()['id'] ?? 1, $verified ? (user()['id'] ?? null) : null,
        ]);
        $id = (int)db()->lastInsertId();
        audit($status === 'pending' ? 'claim' : 'create', 'injection', $id, ['partner_id' => $x['partner_id'], 'amount' => $x['amount'], 'source' => $sourceType]);
        return $id;
    });
}

function injection_row(int $id, bool $lock = false): array
{
    $r = one('SELECT * FROM cypy_pool_injections WHERE id = ?' . ($lock ? ' FOR UPDATE' : ''), [$id]);
    if (!$r) { throw new UserError('That injection no longer exists.'); }
    return $r;
}

function verify_injection(int $id): void
{
    tx(function () use ($id) {
        $r = injection_row($id, true);
        if ($r['status'] !== 'pending') { throw new UserError('Only pending claims can be verified.'); }
        q("UPDATE cypy_pool_injections SET status='posted', verified_by=?, verified_at=NOW() WHERE id=?", [user()['id'], $id]);
        audit('verify', 'injection', $id, ['amount' => $r['amount'], 'partner_id' => $r['partner_id']]);
    });
}

function void_injection(int $id, string $reason): void
{
    tx(function () use ($id, $reason) {
        lock_pool();
        $r = injection_row($id, true);
        if ($r['status'] === 'void') { throw new UserError('That injection is already void.'); }
        if ($r['source_type'] === 'direct_expense' && $r['status'] === 'posted') {
            throw new UserError('This injection is tied to expense #' . $r['linked_expense_id'] . '. Void the expense to remove both.');
        }
        q("UPDATE cypy_pool_injections SET status='void', void_reason=?, voided_by=?, voided_at=NOW() WHERE id=?", [$reason, user()['id'], $id]);
        audit($r['status'] === 'pending' ? 'reject' : 'void', 'injection', $id, ['reason' => $reason, 'amount' => $r['amount'], 'partner_id' => $r['partner_id']]);
    });
}

/* ---------------------------------------------------------------- history (pre-pool expenses) */

/**
 * Who funded a legacy expense, in shillings per partner. Uses the old funding
 * allocations where they exist, otherwise the expense's partner column. Scales to
 * the expense amount so an edited amount keeps the same proportions.
 * Returns [partnerId => amount]; partner 0 means "unattributed".
 */
function historical_split(array $x, ?float $previousAmount = null): array
{
    $amount = (float)$x['amount'];
    $alloc = all('SELECT funder_partner_id p, SUM(amount) a FROM cypy_expense_funding_allocations WHERE expense_id = ? GROUP BY funder_partner_id', [$x['id']]);
    $split = [];
    if ($alloc) {
        $sum = array_sum(array_map(static fn($r) => (float)$r['a'], $alloc));
        foreach ($alloc as $r) { $split[(int)$r['p']] = $sum > 0 ? (float)$r['a'] / $sum * $amount : 0; }
    } else {
        $split[(int)($x['partner_id'] ?: 0)] = $amount;
    }
    // Round to cents and put any rounding difference on the largest share.
    $rounded = array_map(static fn($v) => round($v, 2), $split);
    $diff = round($amount - array_sum($rounded), 2);
    if ($diff != 0.0 && $rounded) { $k = array_search(max($rounded), $rounded, true); $rounded[$k] += $diff; }
    return $rounded;
}

function history_reference(int $partnerId, ?string $date): string
{
    return 'HIST-P' . $partnerId . '-' . ($date ? str_replace('-', '', $date) : 'UNDATED');
}

/** Add (+1) or remove (−1) a legacy expense's share from the brought-forward contribution rows. */
function history_adjust(array $x, int $sign, ?float $unused = null): void
{
    if (setting('history_imported') !== '1') { return; }
    $fallback = (int)setting('history_unattributed_partner', '0');
    foreach (historical_split($x) as $pid => $amt) {
        if ($pid === 0) { $pid = $fallback; }
        if ($pid === 0 || $amt == 0.0) { continue; }
        $ref = history_reference($pid, $x['spent_on']);
        $row = one('SELECT * FROM cypy_pool_injections WHERE reference_no = ? FOR UPDATE', [$ref]);
        if ($row) {
            $new = round((float)$row['amount'] + $sign * $amt, 2);
            if ($new <= 0.004) {
                q("UPDATE cypy_pool_injections SET amount = 0, status = 'void', void_reason = 'All brought-forward expenses on this date were voided' WHERE id = ?", [$row['id']]);
            } else {
                q("UPDATE cypy_pool_injections SET amount = ?, status = 'posted', void_reason = NULL WHERE id = ?", [$new, $row['id']]);
            }
        } elseif ($sign > 0) {
            q("INSERT INTO cypy_pool_injections (partner_id, injected_on, amount, reference_no, method, notes, status, source_type, created_by, verified_by, verified_at)
               VALUES (?,?,?,?,?,?,'posted','historical',?,?,NOW())", [
                $pid, $x['spent_on'] ?: (setting('history_undated_date') ?: today()), number_format($amt, 2, '.', ''), $ref, 'Brought forward',
                'Brought forward from spending recorded before the pooled account.', user()['id'] ?? 1, user()['id'] ?? null,
            ]);
        }
    }
}
