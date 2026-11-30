<?php
/**
 * One-time database upgrade to the pooled workspace (v3) and the historical opening position.
 * Every step is additive and safe to run more than once. Nothing is deleted.
 */
declare(strict_types=1);

function schema_is_current(): bool
{
    try {
        return table_exists('cypy_settings') && column_exists('expenses', 'entry_source') && column_exists('cypy_pool_injections', 'source_type')
            && setting('schema_version') === APP_VERSION;
    } catch (Throwable) {
        return false;
    }
}

/** Returns a list of human-readable steps performed. */
function run_schema_upgrade(): array
{
    $done = [];
    $pdo = db();
    $exec = static function (string $sql, string $label) use ($pdo, &$done): void { $pdo->exec($sql); $done[] = $label; };

    if (!table_exists('cypy_settings')) {
        $exec("CREATE TABLE cypy_settings (
            k VARCHAR(60) NOT NULL PRIMARY KEY,
            v TEXT NULL,
            updated_by BIGINT UNSIGNED NULL,
            updated_at TIMESTAMP NOT NULL DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP
        ) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci", 'Created settings table');
    }
    $pdo->exec("INSERT IGNORE INTO cypy_settings (k, v) VALUES ('pool_lock', '0'), ('block_overdraft', '1')");

    if (!table_exists('cypy_pool_injections')) {
        $exec("CREATE TABLE cypy_pool_injections (
            id BIGINT UNSIGNED NOT NULL AUTO_INCREMENT PRIMARY KEY,
            partner_id BIGINT UNSIGNED NOT NULL,
            injected_on DATE NOT NULL,
            amount DECIMAL(16,2) NOT NULL,
            reference_no VARCHAR(130) NOT NULL,
            method VARCHAR(60) NULL,
            notes VARCHAR(2000) NULL,
            status ENUM('posted','void') NOT NULL DEFAULT 'posted',
            void_reason VARCHAR(255) NULL,
            created_by BIGINT UNSIGNED NOT NULL,
            created_at TIMESTAMP NOT NULL DEFAULT CURRENT_TIMESTAMP,
            UNIQUE KEY uq_pool_reference (reference_no),
            KEY idx_partner_date (partner_id, injected_on, status),
            KEY idx_pool_date (injected_on, status)
        ) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_general_ci", 'Created injections table');
    }
    $type = (string)scalar("SELECT COLUMN_TYPE FROM information_schema.columns WHERE table_schema = DATABASE() AND table_name = 'cypy_pool_injections' AND column_name = 'status'");
    if (!str_contains($type, 'pending')) {
        $exec("ALTER TABLE cypy_pool_injections MODIFY status ENUM('pending','posted','void') NOT NULL DEFAULT 'posted'", 'Injections can now be pending verification');
    }
    $injCols = [
        'source_type' => "ADD COLUMN source_type ENUM('deposit','direct_expense','historical','opening') NOT NULL DEFAULT 'deposit' AFTER method",
        'linked_expense_id' => 'ADD COLUMN linked_expense_id BIGINT UNSIGNED NULL AFTER source_type, ADD KEY idx_inj_expense (linked_expense_id)',
        'verified_by' => 'ADD COLUMN verified_by BIGINT UNSIGNED NULL',
        'verified_at' => 'ADD COLUMN verified_at DATETIME NULL',
        'voided_by' => 'ADD COLUMN voided_by BIGINT UNSIGNED NULL',
        'voided_at' => 'ADD COLUMN voided_at DATETIME NULL',
    ];
    foreach ($injCols as $col => $ddl) {
        if (!column_exists('cypy_pool_injections', $col)) { $exec('ALTER TABLE cypy_pool_injections ' . $ddl, 'Injections: added ' . $col); }
    }
    $expCols = [
        'entry_source' => "ADD COLUMN entry_source ENUM('legacy','manual','requisition','direct_spend') NOT NULL DEFAULT 'legacy'",
        'requisition_id' => 'ADD COLUMN requisition_id BIGINT UNSIGNED NULL, ADD KEY idx_exp_requisition (requisition_id)',
        'voided_by' => 'ADD COLUMN voided_by BIGINT UNSIGNED NULL',
        'voided_at' => 'ADD COLUMN voided_at DATETIME NULL',
    ];
    foreach ($expCols as $col => $ddl) {
        if (!column_exists('expenses', $col)) { $exec('ALTER TABLE expenses ' . $ddl, 'Expenses: added ' . $col); }
    }
    if (!column_exists('requisitions', 'decision_reason')) {
        $exec('ALTER TABLE requisitions ADD COLUMN decision_reason VARCHAR(1000) NULL', 'Requisitions: added decision reason');
    }

    $storeTables = [
        'cypy_store_dispatches' => "CREATE TABLE cypy_store_dispatches (
            id BIGINT UNSIGNED NOT NULL AUTO_INCREMENT PRIMARY KEY, requisition_id BIGINT UNSIGNED NOT NULL,
            dispatched_by BIGINT UNSIGNED NOT NULL, dispatched_at TIMESTAMP NOT NULL DEFAULT CURRENT_TIMESTAMP,
            delivery_notes VARCHAR(1500) NULL, UNIQUE KEY uq_req_dispatch (requisition_id)
        ) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_general_ci",
        'cypy_store_receipts' => "CREATE TABLE cypy_store_receipts (
            id BIGINT UNSIGNED NOT NULL AUTO_INCREMENT PRIMARY KEY, dispatch_id BIGINT UNSIGNED NOT NULL,
            received_by BIGINT UNSIGNED NOT NULL, received_on DATE NOT NULL, delivery_reference VARCHAR(130) NULL,
            remarks VARCHAR(2000) NULL, created_at TIMESTAMP NOT NULL DEFAULT CURRENT_TIMESTAMP,
            KEY idx_dispatch (dispatch_id), KEY idx_received (received_on)
        ) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_general_ci",
        'cypy_store_receipt_items' => "CREATE TABLE cypy_store_receipt_items (
            id BIGINT UNSIGNED NOT NULL AUTO_INCREMENT PRIMARY KEY, receipt_id BIGINT UNSIGNED NOT NULL,
            requisition_item_id BIGINT UNSIGNED NOT NULL, received_quantity DECIMAL(13,3) NOT NULL,
            KEY idx_item (requisition_item_id), KEY idx_receipt (receipt_id)
        ) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_general_ci",
    ];
    foreach ($storeTables as $t => $ddl) {
        if (!table_exists($t)) { $exec($ddl, 'Created ' . $t); }
    }

    // Older tables were latin1 or mixed collations; use utf8mb4_unicode_ci everywhere so names, notes and
    // pasted SMS keep every character and text from different tables can be combined in one report.
    foreach (all("SELECT table_name AS t FROM information_schema.tables WHERE table_schema = DATABASE() AND table_type = 'BASE TABLE'
                  AND (table_collation IS NULL OR table_collation <> 'utf8mb4_unicode_ci')") as $row) {
        $t = $row['t'];
        $exec("ALTER TABLE `$t` CONVERT TO CHARACTER SET utf8mb4 COLLATE utf8mb4_unicode_ci", 'Converted ' . $t . ' to utf8mb4');
    }

    q("INSERT INTO cypy_settings (k, v) VALUES ('schema_version', ?) ON DUPLICATE KEY UPDATE v = VALUES(v)", [APP_VERSION]);
    $done[] = 'Schema version set to ' . APP_VERSION;
    return $done;
}

/* ---------------------------------------------------------------- historical opening position */

/** What the brought-forward import would create. Read-only. */
function history_preview(): array
{
    $rows = all("SELECT id, spent_on, amount, partner_id FROM expenses WHERE status = 'posted' AND entry_source = 'legacy'");
    $byPartner = [];
    $days = [];
    $unattributed = 0.0;
    $undated = 0;
    foreach ($rows as $x) {
        if (!$x['spent_on']) { $undated++; }
        foreach (historical_split($x) as $pid => $amt) {
            if ($pid === 0) { $unattributed += $amt; continue; }
            $byPartner[$pid] = ($byPartner[$pid] ?? 0) + $amt;
            $days[$pid][$x['spent_on'] ?? 'undated'] = true;
        }
    }
    $sources = [];
    if (table_exists('cypy_fund_sources')) {
        $sources = all("SELECT s.id, s.funded_on, s.source_kind, s.funder_partner_id, s.custodian_partner_id, s.amount, s.reference_no, s.notes,
                COALESCE((SELECT SUM(a.amount) FROM cypy_expense_funding_allocations a JOIN expenses e ON e.id = a.expense_id
                          WHERE a.fund_source_id = s.id AND e.status = 'posted'), 0)
              + COALESCE((SELECT SUM(e2.amount) FROM expenses e2 WHERE e2.status = 'posted' AND e2.funding_advance_id = s.legacy_advance_id
                          AND s.legacy_advance_id IS NOT NULL
                          AND NOT EXISTS (SELECT 1 FROM cypy_expense_funding_allocations a2 WHERE a2.expense_id = e2.id)), 0) AS used
            FROM cypy_fund_sources s WHERE s.status = 'posted' ORDER BY s.funded_on, s.id");
        $sources = array_values(array_filter(array_map(static function ($s) {
            $s['unspent'] = round((float)$s['amount'] - (float)$s['used'], 2);
            return $s;
        }, $sources), static fn($s) => $s['unspent'] > 0.5 && $s['source_kind'] !== 'direct_topup'));
    }
    return [
        'expenses' => count($rows),
        'total' => array_sum(array_map(static fn($x) => (float)$x['amount'], $rows)),
        'by_partner' => $byPartner,
        'days' => array_map('count', $days),
        'unattributed' => round($unattributed, 2),
        'undated' => $undated,
        'sources' => $sources,
    ];
}

/**
 * Create the brought-forward contributions: one injection per partner per day equal to
 * the spending that partner funded that day, so the pool starts balanced at zero.
 * Optionally bring in unspent advances/declared funds that the admin confirms were real money.
 */
function run_history_import(int $unattributedPartner, array $sourceIds): array
{
    if (setting('history_imported') === '1') { throw new UserError('The opening position has already been created.'); }
    return tx(function () use ($unattributedPartner, $sourceIds) {
        lock_pool();
        set_setting('history_unattributed_partner', (string)$unattributedPartner);
        $cutover = today();
        // Undated older expenses are brought forward on the first recorded date, so balances before any date stay consistent.
        $undatedOn = (string)(scalar("SELECT MIN(spent_on) FROM expenses WHERE status = 'posted' AND entry_source = 'legacy'") ?: $cutover);
        set_setting('history_undated_date', $undatedOn);
        $groups = [];
        $counts = [];
        foreach (all("SELECT id, spent_on, amount, partner_id FROM expenses WHERE status = 'posted' AND entry_source = 'legacy'") as $x) {
            foreach (historical_split($x) as $pid => $amt) {
                if ($pid === 0) { $pid = $unattributedPartner; }
                if ($pid === 0) { throw new UserError('Choose a partner for the unattributed historical spending.'); }
                $key = $pid . '|' . ($x['spent_on'] ?? '');
                $groups[$key] = ($groups[$key] ?? 0) + $amt;
                $counts[$key] = ($counts[$key] ?? 0) + 1;
            }
        }
        ksort($groups);
        $created = 0;
        foreach ($groups as $key => $amt) {
            [$pid, $date] = explode('|', $key);
            $date = $date === '' ? null : $date;
            $ref = history_reference((int)$pid, $date);
            if (scalar('SELECT COUNT(*) FROM cypy_pool_injections WHERE reference_no = ?', [$ref])) { continue; }
            q("INSERT INTO cypy_pool_injections (partner_id, injected_on, amount, reference_no, method, notes, status, source_type, created_by, verified_by, verified_at)
               VALUES (?,?,?,?,?,?,'posted','historical',?,?,NOW())", [
                (int)$pid, $date ?? $undatedOn, number_format(round($amt, 2), 2, '.', ''), $ref, 'Brought forward',
                'Brought forward: ' . $counts[$key] . ' expense' . ($counts[$key] === 1 ? '' : 's') . ' funded before the pooled account'
                    . ($date ? '.' : ' (recorded without a date).'),
                user()['id'], user()['id'],
            ]);
            $created++;
        }
        $brought = 0;
        $preview = history_preview();
        foreach ($preview['sources'] as $s) {
            if (!in_array((int)$s['id'], $sourceIds, true)) { continue; }
            q("INSERT INTO cypy_pool_injections (partner_id, injected_on, amount, reference_no, method, notes, status, source_type, created_by, verified_by, verified_at)
               VALUES (?,?,?,?,?,?,'posted','opening',?,?,NOW())", [
                (int)$s['funder_partner_id'], $s['funded_on'], number_format($s['unspent'], 2, '.', ''), 'OPEN-SRC-' . $s['id'], 'Unspent balance',
                'Unspent balance of earlier ' . $s['source_kind'] . ' #' . $s['id'] . ' (' . $s['reference_no'] . ') confirmed as money in the pool.',
                user()['id'], user()['id'],
            ]);
            $brought++;
        }
        set_setting('history_imported', '1');
        set_setting('history_cutover', $cutover);
        audit('history_import', 'pool', null, ['rows' => $created, 'unspent_sources' => $sourceIds, 'cutover' => $cutover]);
        return ['rows' => $created, 'sources' => $brought];
    });
}
