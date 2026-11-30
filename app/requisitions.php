<?php
/**
 * Requisitions: site agent requests → approval deducts the pool (one expense per approved line)
 * → optional price-free dispatch to the store → storeman records what arrived.
 * Receiving never creates a second expense.
 */
declare(strict_types=1);

const REQ_MAX_ITEMS = 40;

function req_row(int $id, bool $lock = false): array
{
    $r = one('SELECT r.*, s.name AS site_name, u.display_name AS requested_by, d.display_name AS decided_by_name
              FROM requisitions r LEFT JOIN sites s ON s.id = r.site_id LEFT JOIN users u ON u.id = r.created_by
              LEFT JOIN users d ON d.id = r.decided_by WHERE r.id = ?' . ($lock ? ' FOR UPDATE' : ''), [$id]);
    if (!$r) { throw new UserError('Requisition #' . $id . ' was not found.'); }
    return $r;
}

function req_items(int $id): array
{
    return all('SELECT i.*, c.name AS category_name, e.status AS expense_status,
           COALESCE((SELECT SUM(ri.received_quantity) FROM cypy_store_receipt_items ri WHERE ri.requisition_item_id = i.id), 0) AS received_qty
        FROM requisition_items i LEFT JOIN categories c ON c.id = i.category_id LEFT JOIN expenses e ON e.id = i.linked_expense_id
        WHERE i.requisition_id = ? ORDER BY i.id', [$id]);
}

function req_dispatch(int $id): ?array
{
    return one('SELECT d.*, u.display_name AS dispatched_by_name FROM cypy_store_dispatches d LEFT JOIN users u ON u.id = d.dispatched_by WHERE d.requisition_id = ?', [$id]);
}

/** Posted expenses that this requisition put into the books (new approvals and older partner payments). */
function req_expenses(int $id): array
{
    return all("SELECT e.* FROM expenses e WHERE e.status = 'posted' AND (e.requisition_id = ?
                 OR e.id IN (SELECT a.expense_id FROM requisition_payment_allocations a JOIN requisition_payments p ON p.id = a.payment_id
                             WHERE p.requisition_id = ? AND p.status = 'posted')) ORDER BY e.id", [$id, $id]);
}

/** Display state for a requisition: [key, label]. */
function req_state(array $r, ?array $dispatch = null, ?array $items = null): array
{
    return match ($r['status']) {
        'pending' => ['pending', 'Awaiting approval'],
        'rejected' => ['rejected', 'Rejected'],
        'approved', 'purchased', 'partially_paid' => (function () use ($r, $dispatch, $items) {
            if (!$dispatch) { return ['approved', 'Approved · paid']; }
            $items ??= req_items((int)$r['id']);
            $want = 0.0; $got = 0.0;
            foreach ($items as $i) {
                $q = (float)($i['approved_quantity'] ?? $i['quantity']);
                if ($q <= 0) { continue; }
                $want += $q; $got += min($q, (float)$i['received_qty']);
            }
            if ($got <= 0) { return ['dispatched', 'At the store']; }
            return $got + 0.0005 >= $want ? ['received', 'Delivered'] : ['partial', 'Partly delivered'];
        })(),
        default => [$r['status'], ucfirst((string)$r['status'])],
    };
}

/* ---------------------------------------------------------------- create */

function requisition_input(): array
{
    $site = parse_id(in('site_id'), 'sites', 'a site');
    $raw = $_POST['items'] ?? [];
    if (!is_array($raw)) { throw new UserError('Add at least one item.'); }
    $items = [];
    foreach ($raw as $line) {
        if (!is_array($line)) { continue; }
        $desc = trim((string)($line['description'] ?? ''));
        $qtyRaw = trim((string)($line['quantity'] ?? ''));
        $priceRaw = trim((string)($line['unit_price'] ?? ''));
        if ($desc === '' && $qtyRaw === '' && $priceRaw === '') { continue; }
        if ($desc === '') { throw new UserError('Every item needs a description.'); }
        if (mb_strlen($desc) > 255) { throw new UserError('Item descriptions are limited to 255 characters.'); }
        $unit = trim((string)($line['unit'] ?? ''));
        if (mb_strlen($unit) > 40) { throw new UserError('Units are limited to 40 characters.'); }
        $cat = trim((string)($line['category_id'] ?? ''));
        $items[] = [
            'description' => $desc,
            'quantity' => parse_qty($qtyRaw === '' ? '1' : $qtyRaw, 'Quantity for "' . $desc . '"'),
            'unit' => $unit === '' ? null : $unit,
            'unit_price' => $priceRaw === '' ? null : parse_amount($priceRaw, 'Price for "' . $desc . '"'),
            'category_id' => $cat === '' ? null : parse_id($cat, 'categories', 'a category'),
        ];
    }
    if (!$items) { throw new UserError('Add at least one item.'); }
    if (count($items) > REQ_MAX_ITEMS) { throw new UserError('A requisition can have up to ' . REQ_MAX_ITEMS . ' items. Split it into two.'); }
    return [
        'site_id' => $site,
        'request_date' => parse_date(in('request_date'), 'Request date', false),
        'reason' => opt_text('reason', 'Purpose', 4000),
        'items' => $items,
    ];
}

function create_requisition(array $x): int
{
    return tx(function () use ($x) {
        $estimate = 0.0; $priced = true;
        foreach ($x['items'] as $i) {
            if ($i['unit_price'] === null) { $priced = false; continue; }
            $estimate += round((float)$i['quantity'] * (float)$i['unit_price'], 2);
        }
        $summary = mb_substr($x['items'][0]['description'] . (count($x['items']) > 1 ? ' + ' . (count($x['items']) - 1) . ' more' : ''), 0, 255);
        q("INSERT INTO requisitions (request_date, site_id, item, estimated_amount, reason, status, created_by) VALUES (?,?,?,?,?,'pending',?)",
            [$x['request_date'], $x['site_id'], $summary, $priced ? number_format($estimate, 2, '.', '') : null, $x['reason'], user()['id']]);
        $id = (int)db()->lastInsertId();
        foreach ($x['items'] as $i) {
            q('INSERT INTO requisition_items (requisition_id, description, quantity, unit, estimated_unit_price, category_id) VALUES (?,?,?,?,?,?)',
                [$id, $i['description'], $i['quantity'], $i['unit'], $i['unit_price'], $i['category_id']]);
        }
        audit('create', 'requisition', $id, ['items' => count($x['items']), 'site_id' => $x['site_id'], 'estimate' => $priced ? $estimate : null]);
        return $id;
    });
}

/* ---------------------------------------------------------------- approve / reject / reverse */

/**
 * Approve: every line with a quantity above zero becomes one posted expense drawn from the pool.
 * $lines = [itemId => ['quantity' => , 'unit_price' => , 'category_id' => ]]
 */
function approve_requisition(int $id, array $lines, array $pay, bool $override): float
{
    return tx(function () use ($id, $lines, $pay, $override) {
        lock_pool();
        $r = req_row($id, true);
        if ($r['status'] !== 'pending') { throw new UserError('Requisition #' . $id . ' is no longer awaiting approval.'); }
        $items = req_items($id);
        $plan = [];
        $total = 0.0;
        foreach ($items as $i) {
            $l = $lines[$i['id']] ?? null;
            if (!$l) { throw new UserError('Approval form is out of date. Reload the requisition.'); }
            $qty = trim((string)$l['quantity']) === '' || (float)$l['quantity'] == 0.0 ? 0.0 : (float)parse_qty($l['quantity'], 'Approved quantity for "' . $i['description'] . '"');
            if ($qty <= 0) { $plan[] = [$i, 0.0, null, null, 0.0]; continue; }
            $price = (float)parse_amount($l['unit_price'] ?? '', 'Unit price for "' . $i['description'] . '"');
            $cat = parse_id((string)($l['category_id'] ?? ''), 'categories', 'a category for "' . $i['description'] . '"');
            $lineTotal = round($qty * $price, 2);
            $total += $lineTotal;
            $plan[] = [$i, $qty, $price, $cat, $lineTotal];
        }
        if ($total <= 0) { throw new UserError('Approve at least one line with a quantity and price, or reject the requisition.'); }
        assert_funds($total, $override);
        foreach ($plan as [$i, $qty, $price, $cat, $lineTotal]) {
            $expenseId = null;
            if ($qty > 0) {
                $expenseId = record_expense([
                    'spent_on' => $pay['paid_on'],
                    'description' => $i['description'],
                    'category_id' => $cat,
                    'site_id' => (int)$r['site_id'],
                    'vendor' => $pay['vendor'],
                    'quantity' => number_format($qty, 3, '.', ''),
                    'unit' => $i['unit'],
                    'unit_price' => number_format($price, 2, '.', ''),
                    'amount' => number_format($lineTotal, 2, '.', ''),
                    'reference_no' => $pay['reference'],
                    'notes' => 'Requisition #' . $id . ($pay['notes'] ? ' — ' . $pay['notes'] : ''),
                ], null, true, null, 'requisition', $id);
            }
            q('UPDATE requisition_items SET approved_quantity = ?, approved_unit_price = ?, category_id = COALESCE(?, category_id), linked_expense_id = ? WHERE id = ?',
                [number_format($qty, 3, '.', ''), $price === null ? null : number_format($price, 2, '.', ''), $cat, $expenseId, $i['id']]);
        }
        q("UPDATE requisitions SET status = 'approved', approved_amount = ?, approved_vendor = ?, decision_notes = ?, decided_by = ?, decided_at = NOW(),
              paid_on = ?, paid_by_user_id = ?, decision_reason = NULL WHERE id = ?",
            [number_format($total, 2, '.', ''), $pay['vendor'], $pay['notes'], user()['id'], $pay['paid_on'], user()['id'], $id]);
        audit('approve', 'requisition', $id, ['amount' => $total, 'lines' => count(array_filter($plan, static fn($p) => $p[1] > 0)), 'overdraft_override' => $override]);
        return $total;
    });
}

function reject_requisition(int $id, string $reason): void
{
    tx(function () use ($id, $reason) {
        $r = req_row($id, true);
        if ($r['status'] !== 'pending') { throw new UserError('Only requisitions awaiting approval can be rejected.'); }
        q("UPDATE requisitions SET status = 'rejected', decision_reason = ?, decided_by = ?, decided_at = NOW() WHERE id = ?", [$reason, user()['id'], $id]);
        audit('reject', 'requisition', $id, ['reason' => $reason]);
    });
}

/**
 * Admin: undo an approval (or an older partner payment) so it can be corrected and approved again.
 * Voids every expense it created; money returns to the pool. Blocked once the store has received anything.
 */
function reverse_requisition(int $id, string $reason): void
{
    tx(function () use ($id, $reason) {
        lock_pool();
        $r = req_row($id, true);
        if ($r['status'] === 'pending') { throw new UserError('This requisition has not been approved.'); }
        $dispatch = req_dispatch($id);
        if ($dispatch && scalar('SELECT COUNT(*) FROM cypy_store_receipts WHERE dispatch_id = ?', [$dispatch['id']])) {
            throw new UserError('The store has already received items for this requisition, so the approval cannot be reversed. Void the individual expense lines that were wrong instead.');
        }
        $voided = 0;
        foreach (req_expenses($id) as $x) {
            void_expense((int)$x['id'], 'Requisition #' . $id . ' approval reversed: ' . $reason, true);
            $voided++;
        }
        q("UPDATE requisition_payments SET status = 'void', void_reason = ? WHERE requisition_id = ? AND status = 'posted'", [mb_substr('Reversed: ' . $reason, 0, 255), $id]);
        q('UPDATE requisition_items SET linked_expense_id = NULL WHERE requisition_id = ?', [$id]);
        if ($dispatch) { q('DELETE FROM cypy_store_dispatches WHERE id = ?', [$dispatch['id']]); }
        q("UPDATE requisitions SET status = 'pending', approved_amount = NULL, decided_by = NULL, decided_at = NULL, paid_on = NULL,
              paid_by_user_id = NULL, paid_by_partner_id = NULL, payment_reference = NULL, decision_reason = ? WHERE id = ?",
            [mb_substr('Reopened: ' . $reason, 0, 1000), $id]);
        audit('reverse', 'requisition', $id, ['reason' => $reason, 'previous_status' => $r['status'], 'expenses_voided' => $voided, 'dispatch_cancelled' => (bool)$dispatch]);
    });
}

/* ---------------------------------------------------------------- store */

function dispatch_requisition(int $id, ?string $notes): void
{
    tx(function () use ($id, $notes) {
        $r = req_row($id, true);
        if (!in_array($r['status'], ['approved', 'purchased', 'partially_paid'], true)) { throw new UserError('Only approved requisitions can be sent to the store.'); }
        if (req_dispatch($id)) { throw new UserError('This requisition is already with the store.'); }
        q('INSERT INTO cypy_store_dispatches (requisition_id, dispatched_by, delivery_notes) VALUES (?,?,?)', [$id, user()['id'], $notes]);
        audit('dispatch', 'requisition', $id, []);
    });
}

function receive_delivery(int $requisitionId, string $receivedOn, ?string $reference, ?string $remarks, array $qtys): void
{
    tx(function () use ($requisitionId, $receivedOn, $reference, $remarks, $qtys) {
        $d = req_dispatch($requisitionId);
        if (!$d) { throw new UserError('This requisition has not been sent to the store.'); }
        $items = req_items($requisitionId);
        $lines = [];
        foreach ($items as $i) {
            $raw = trim((string)($qtys[$i['id']] ?? ''));
            if ($raw === '' || (float)$raw == 0.0) { continue; }
            $q = (float)parse_qty($raw, 'Quantity received for "' . $i['description'] . '"');
            $max = (float)($i['approved_quantity'] ?? $i['quantity']) - (float)$i['received_qty'];
            if ($q > $max + 0.0005) { throw new UserError('More "' . $i['description'] . '" received than is outstanding (' . rtrim(rtrim(number_format($max, 3), '0'), '.') . ').'); }
            $lines[] = [$i['id'], $q];
        }
        if (!$lines) { throw new UserError('Enter the quantity received for at least one item.'); }
        q('INSERT INTO cypy_store_receipts (dispatch_id, received_by, received_on, delivery_reference, remarks) VALUES (?,?,?,?,?)',
            [$d['id'], user()['id'], $receivedOn, $reference, $remarks]);
        $rid = (int)db()->lastInsertId();
        foreach ($lines as [$itemId, $q]) {
            q('INSERT INTO cypy_store_receipt_items (receipt_id, requisition_item_id, received_quantity) VALUES (?,?,?)', [$rid, $itemId, number_format($q, 3, '.', '')]);
        }
        audit('receive', 'requisition', $requisitionId, ['receipt_id' => $rid, 'lines' => count($lines)]);
    });
}

function qty_fmt(mixed $v): string
{
    if ($v === null || $v === '') { return '—'; }
    return rtrim(rtrim(number_format((float)$v, 3), '0'), '.');
}
