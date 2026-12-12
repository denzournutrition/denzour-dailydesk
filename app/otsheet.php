<?php
defined('DD') or exit;
/* Sheet ledgers: every column of the Google Sheets, filled in the role's own dashboard.
   Rows go into the same tables the sheet sync fills, so the Inside Sales, Influencer, Order, Performance,
   Video, Graphic and CEO dashboards update on their own. */

/** field: [column, label, type(text|long|date|num|int|sel|bool|url), options, required] */
const OT_LEDGERS = [
    'recover' => [
        'orders' => ['label' => 'Sales orders', 'table' => 'sales_orders', 'date' => 'order_date', 'scope' => 'user_id', 'kind' => ['sales'],
            'fields' => [['order_date', 'Order date', 'date', [], 1], ['order_id', 'Order ID', 'text', [], 1], ['customer', 'Customer name', 'text'], ['phone', 'Phone', 'text'], ['source', 'Source', 'sel', ['Call', 'WhatsApp', 'Abandoned cart', 'Instagram', 'Repeat customer', 'Referral', 'Other']],
                ['products', 'Products', 'text'], ['amount', 'Amount (Rs.)', 'num', [], 1], ['code', 'Code used', 'text'], ['payment', 'Payment', 'sel', ['Prepaid', 'COD', 'Partial COD', 'Pending']], ['dispatch', 'Dispatch status', 'sel', ['', 'Pending', 'Dispatched', 'In transit', 'Delivered']], ['rto', 'RTO', 'sel', ['', 'RTO', 'Cancelled']]]],
        'calls' => ['label' => 'Calls', 'table' => 'sales_calls', 'date' => 'call_date', 'scope' => 'user_id',
            'fields' => [['call_date', 'Call date', 'date', [], 1], ['customer', 'Customer name', 'text'], ['phone', 'Phone', 'text', [], 1], ['connected', 'Picked up', 'bool'], ['tab', 'Type', 'sel', ['Abandoned cart', 'Fresh lead', 'Callback', 'Follow-up', 'Repeat customer', 'Other']], ['ref_code', 'Reference or code', 'text'], ['remark', 'Remark', 'long']]],
    ],
    'influ' => [
        'orders' => ['label' => 'Code orders', 'table' => 'inf_order', 'date' => 'day', 'kind' => ['inf'],
            'fields' => [['day', 'Date', 'date', [], 1], ['oid', 'Order ID', 'text', [], 1], ['code', 'Influencer code', 'text', [], 1], ['amount', 'Amount (Rs.)', 'num', [], 1], ['status', 'Status', 'sel', ['prepaid', 'cod', 'delivered', 'transit', 'partially paid', 'rto', 'cancelled', 'return', 'voided', 'not reached']],
                ['products', 'Products', 'text'], ['qty', 'Quantity', 'num'], ['cogs', 'COGS (Rs.)', 'num'], ['ship', 'Shipping (Rs.)', 'num'], ['tot', 'Total (Rs.)', 'num'], ['realv', 'Realised value (Rs.)', 'num']]],
        'codes' => ['label' => 'Influencers and codes', 'table' => 'inf_code',
            'fields' => [['code', 'Code', 'text', [], 1], ['name', 'Name', 'text'], ['insta', 'Instagram link', 'url'], ['stack', 'Stack with other offers', 'sel', ['', 'yes', 'no']], ['comm', 'Commission', 'text']]],
        'pay' => ['label' => 'Payments', 'table' => 'inf_pay',
            'fields' => [['block', 'Batch (e.g. November)', 'text'], ['name', 'Name', 'text', [], 1], ['code', 'Code', 'text', [], 1], ['total', 'Total sales (Rs.)', 'num'], ['net', 'Net sales (Rs.)', 'num'], ['comm', 'Commission (Rs.)', 'num'], ['paid', 'Paid', 'bool']]],
        'barter' => ['label' => 'Barter', 'table' => 'inf_barter',
            'fields' => [['grp', 'Group', 'text'], ['name', 'Name', 'text', [], 1], ['code', 'Code', 'text'], ['insta', 'Instagram link', 'url'], ['product', 'Product sent', 'text'], ['reel', 'Reel link', 'url']]],
    ],
    'orders' => [
        'conf' => ['label' => 'Order confirmation', 'table' => 'kb_conf', 'date' => "(ym || '-' || printf('%02d', day))", 'kind' => ['kbconf'], 'dcol' => '_date',
            'fields' => [['_date', 'Date', 'date', [], 1], ['oid', 'Order ID', 'text', [], 1], ['conf', 'Confirmation', 'sel', ['', 'Confirmed', 'Not confirmed', 'Called, no answer', 'Cancelled by customer']], ['status', 'Delivery status', 'sel', ['', 'Delivered', 'In transit', 'Out for delivery', 'RTO', 'Cancelled', 'Pending']],
                ['courier', 'Courier', 'text'], ['pay', 'Payment method', 'sel', ['', 'Prepaid', 'COD', 'Partial COD']], ['amt', 'Amount (Rs.)', 'num'], ['reason', 'Reason for cancel or RTO', 'text']]],
        'off' => ['label' => 'Offline orders', 'table' => 'kb_off', 'date' => 'day', 'kind' => ['kbdet'],
            'fields' => [['day', 'Date', 'date', [], 1], ['party', 'Party', 'text', [], 1], ['oid', 'Order or invoice no.', 'text'], ['base', 'Base amount (Rs.)', 'num'], ['track', 'Tracking no.', 'text'], ['courier', 'Courier', 'text'], ['pay', 'Payment', 'sel', ['', 'Advance', 'Full prepaid', 'COD', 'Credit']], ['adv', 'Advance (Rs.)', 'num'], ['cod', 'COD (Rs.)', 'num'], ['pstat', 'Payment status', 'sel', ['', 'Pending', 'Received', 'Partial']], ['pend', 'Pending (Rs.)', 'num'], ['total', 'Total (Rs.)', 'num']]],
        'on' => ['label' => 'Online orders', 'table' => 'kb_on', 'date' => 'day',
            'fields' => [['day', 'Date', 'date', [], 1], ['oid', 'Order ID', 'text', [], 1], ['track', 'Tracking no.', 'text'], ['courier', 'Courier', 'text'], ['dstatus', 'Delivery status', 'sel', ['', 'Delivered', 'In transit', 'Out for delivery', 'RTO', 'Cancelled']], ['pay', 'Payment', 'sel', ['', 'Prepaid', 'COD', 'Partial COD']], ['total', 'Total (Rs.)', 'num']]],
        'b2b' => ['label' => 'Distributor orders', 'table' => 'kb_b2b', 'date' => 'day',
            'fields' => [['who', 'Handled by', 'text'], ['day', 'Date', 'date', [], 1], ['party', 'Party', 'text', [], 1], ['addr', 'Address', 'text'], ['contact', 'Contact', 'text'], ['oid', 'Order no.', 'text'], ['track', 'Tracking no.', 'text'], ['courier', 'Courier', 'text'], ['status', 'Status', 'sel', ['', 'Pending', 'Dispatched', 'In transit', 'Delivered', 'RTO']], ['pay', 'Payment', 'text'], ['adv', 'Advance (Rs.)', 'num'], ['pend', 'Pending (Rs.)', 'num'], ['total', 'Total (Rs.)', 'num'], ['remark', 'Remark', 'text']]],
        'samp' => ['label' => 'Samples', 'table' => 'kb_samp',
            'fields' => [['party', 'Party', 'text', [], 1], ['items', 'Items sent', 'text'], ['addr', 'Address', 'text'], ['contact', 'Contact', 'text'], ['oid', 'Order no.', 'text'], ['track', 'Tracking no.', 'text'], ['courier', 'Courier', 'text'], ['status', 'Status', 'sel', ['', 'Pending', 'Dispatched', 'Delivered', 'RTO']], ['pay', 'Payment', 'text'], ['total', 'Value (Rs.)', 'num'], ['sender', 'Sent by', 'text']]],
        'rto' => ['label' => 'RTO follow-up', 'table' => 'kb_rto', 'date' => 'day',
            'fields' => [['day', 'Date', 'date', [], 1], ['oid', 'Order ID', 'text', [], 1], ['t1', 'First follow-up', 'text'], ['t2', 'Second follow-up', 'text']]],
        'cod' => ['label' => 'COD tracking', 'table' => 'kb_cod',
            'fields' => [['cust', 'Customer', 'text', [], 1], ['sales', 'Sales person', 'text'], ['oid', 'Order ID', 'text'], ['sent', 'Sent on', 'text'], ['track', 'Tracking no.', 'text'], ['status', 'Status', 'sel', ['', 'In transit', 'Delivered', 'RTO']], ['delivered', 'Delivered on', 'text'], ['adv', 'Advance (Rs.)', 'num'], ['cod', 'COD (Rs.)', 'num'], ['total', 'Total (Rs.)', 'num']]],
    ],
    'perf' => [
        'daily' => ['label' => 'Daily performance', 'table' => 'perf_daily', 'date' => "(ym || '-' || printf('%02d', day))", 'kind' => ['perf'], 'dcol' => '_date', 'upsert' => 1,
            'fields' => [['_date', 'Date', 'date', [], 1], ['m_spend', 'Meta spend', 'num'], ['m_sales', 'Meta sales', 'num'], ['m_impr', 'Meta impressions', 'num'], ['m_visits', 'Meta visits', 'num'], ['m_orders', 'Meta orders', 'num'],
                ['g_spend', 'Google spend', 'num'], ['g_sales', 'Google sales', 'num'], ['g_impr', 'Google impressions', 'num'], ['g_visits', 'Google visits', 'num'], ['g_orders', 'Google orders', 'num'],
                ['shop', 'Shopify sales', 'num'], ['net', 'Net sales', 'num'], ['organic', 'Organic sales', 'num'], ['sessions', 'Sessions', 'num'], ['carts', 'Add to carts', 'num'], ['checkouts', 'Checkouts', 'num'], ['orders', 'Orders', 'num'], ['bounce', 'Bounce rate %', 'num']]],
    ],
    'video' => [
        'log' => ['label' => 'Video log', 'table' => 'cr_log', 'date' => "CASE WHEN delivered != '' THEN delivered ELSE requested END", 'scope' => 'person', 'kind' => ['creative'],
            'fields' => [['requested', 'Requested on', 'date'], ['title', 'Video name', 'text', [], 1], ['type', 'Type', 'sel', ['Reel', 'Ad creative', 'Product video', 'YouTube video', 'Influencer edit', 'Other']], ['platform', 'Platform', 'sel', ['Instagram', 'YouTube', 'Meta ad', 'Website', 'Other']], ['len', 'Length (seconds)', 'int'], ['due', 'Due date', 'date'], ['delivered', 'Delivered on', 'date'],
                ['rev', 'Revisions', 'int'], ['status', 'Status', 'sel', ['To do', 'In process', 'Done']], ['hours', 'Hours spent', 'num'], ['hook', 'Hook rate %', 'num']]],
    ],
    'graphic' => [
        'log' => ['label' => 'Design log', 'table' => 'gw_log', 'date' => 'day', 'scope' => 'person', 'kind' => ['worklog'],
            'fields' => [['day', 'Date', 'date', [], 1], ['task', 'Design or task', 'text', [], 1], ['cat', 'Category', 'sel', ['Ad creative', 'Product banner', 'Social post', 'Packaging', 'Listing image', 'Print', 'Other']], ['status', 'Status', 'sel', ['To do', 'In process', 'Done']], ['hours', 'Hours spent', 'num']]],
    ],
];

/** Pause or restart the Google Sheet sync that feeds a role (the sync would overwrite what is typed here). */
function ot_sheet_paused(string $kind): bool { return setting('ot_pause_' . $kind, '0') === '1'; }
function ot_lane_kinds(string $lane): array { $k = []; foreach (OT_LEDGERS[$lane] ?? [] as $L) { foreach ($L['kind'] ?? [] as $x) { $k[$x] = 1; } } return array_keys($k); }

function ot_assign(): array { $j = json_decode((string)setting('ot_assign', '{}'), true); return is_array($j) ? $j : []; }
function ot_assigned(string $lane): array { return array_map('intval', ot_assign()[$lane] ?? []); }

function ot_dash_upload(int $uid): int
{
    $pdo = db(); $st = $pdo->prepare("SELECT id FROM sales_uploads WHERE user_id = ? AND filename = 'Dashboard entries'"); $st->execute([$uid]); $id = (int)$st->fetchColumn();
    if ($id) { return $id; }
    $pdo->prepare("INSERT INTO sales_uploads (user_id, filename, uploaded_at, from_date) VALUES (?, 'Dashboard entries', ?, ?)")->execute([$uid, date('Y-m-d H:i:s'), today()]);
    return (int)$pdo->lastInsertId();
}
function ot_user_name(int $uid): string { $st = db()->prepare('SELECT name FROM users WHERE id = ?'); $st->execute([$uid]); return (string)$st->fetchColumn(); }

/** Rows of a ledger for the period. Employees see their own rows in personal ledgers; admins see everyone's. */
function ot_led_rows(string $lane, string $key, array $u, bool $all, string $f, string $t, string $q): array
{
    $L = OT_LEDGERS[$lane][$key]; $w = []; $a = [];
    $dx = $L['date'] ?? ''; if ($dx !== '' && !isset($L['nodate'])) { $w[] = "($dx) BETWEEN ? AND ?"; $a[] = $f; $a[] = $t; }
    if (!$all && ($L['scope'] ?? '') === 'user_id') { $w[] = 'user_id = ?'; $a[] = (int)$u['id']; }
    if (!$all && ($L['scope'] ?? '') === 'person') { $w[] = 'person = ?'; $a[] = (string)$u['name']; }
    if ($q !== '') { $o = []; foreach ($L['fields'] as $fd) { if (in_array($fd[2], ['text', 'long', 'url'], true) && $fd[0][0] !== '_') { $o[] = $fd[0] . ' LIKE ?'; $a[] = '%' . $q . '%'; } } if ($o) { $w[] = '(' . implode(' OR ', $o) . ')'; } }
    $sel = 'rowid AS _id, *' . ($dx !== '' ? ", ($dx) AS _date" : ", '' AS _date");
    $st = db()->prepare("SELECT $sel FROM {$L['table']}" . ($w ? ' WHERE ' . implode(' AND ', $w) : '') . ' ORDER BY ' . ($dx !== '' ? '_date DESC, ' : '') . 'rowid DESC LIMIT 200');
    $st->execute($a); return $st->fetchAll();
}
function ot_led_get(string $lane, string $key, int $id): ?array
{
    $L = OT_LEDGERS[$lane][$key]; $dx = $L['date'] ?? '';
    $st = db()->prepare('SELECT rowid AS _id, *' . ($dx !== '' ? ", ($dx) AS _date" : ", '' AS _date") . " FROM {$L['table']} WHERE rowid = ?"); $st->execute([$id]); $r = $st->fetch(); return $r ?: null;
}
/** Save one row. $who = the person the row belongs to (sales and video/graphic ledgers). Returns an error text or ''. */
function ot_led_save(string $lane, string $key, int $id, array $p, int $who): string
{
    $L = OT_LEDGERS[$lane][$key]; $T = $L['table']; $pdo = db(); $v = [];
    foreach ($L['fields'] as $fd) {
        [$c, $lb, $ty] = $fd; $opts = $fd[3] ?? []; $req = !empty($fd[4]); $raw = $p[$c] ?? '';
        if ($ty === 'bool') { $v[$c] = !empty($p[$c]) ? 1 : 0; continue; }
        $raw = is_string($raw) ? trim($raw) : '';
        if ($req && $raw === '') { return $lb . ' is needed.'; }
        if ($ty === 'date') { if ($raw !== '' && !valid_date($raw)) { return $lb . ' is not a valid date.'; } $v[$c] = $raw; }
        elseif ($ty === 'num' || $ty === 'int') { $n = $raw === '' ? 0 : (float)str_replace(',', '', $raw); if ($n < 0) { return $lb . ' cannot be negative.'; } $v[$c] = $ty === 'int' ? (int)$n : $n; }
        elseif ($ty === 'sel') { if ($raw !== '' && !in_array($raw, $opts, true)) { $raw = $opts[0] ?? ''; } $v[$c] = $raw === '' ? ($req ? ($opts[0] ?? '') : '') : $raw; }
        elseif ($ty === 'url') { if ($raw !== '' && !preg_match('~^https?://~i', $raw)) { $raw = 'https://' . $raw; } if ($raw !== '' && !filter_var($raw, FILTER_VALIDATE_URL)) { return $lb . ' does not look like a link.'; } $v[$c] = mb_substr($raw, 0, 300); }
        else { $v[$c] = mb_substr($raw, 0, $ty === 'long' ? 600 : 200); }
    }
    // columns that are derived from the form
    if (isset($v['_date'])) { $d = $v['_date']; unset($v['_date']); $v['ym'] = substr($d, 0, 7); $v['day'] = (int)substr($d, 8, 2); }
    if ($T === 'inf_order') { [$st, $kd] = inf_status((string)$v['status'], (float)$v['amount']); $v['status'] = $st; $v['kind'] = $kd === 'skip' ? 'sale' : $kd; $v['month'] = substr($v['day'], 0, 7); $v['value'] = (float)$v['amount']; $v['code'] = strtolower(preg_replace('/\s+/', '', (string)$v['code'])); }
    if ($T === 'inf_code') { $v['code'] = strtolower(preg_replace('/\s+/', '', (string)$v['code'])); $v['disp'] = $v['code']; }
    if ($T === 'kb_conf') { $v['sc'] = kb_sc((string)$v['status']); }
    if ($T === 'kb_b2b' && (string)$v['who'] === '') { $v['who'] = ot_user_name($who); }
    if ($T === 'sales_orders' || $T === 'sales_calls') { $v['phone'] = preg_replace('/\D+/', '', (string)($v['phone'] ?? '')); }
    if ($T === 'sales_calls') { $v['customer'] = (string)($v['customer'] ?? ''); }
    $pdo->beginTransaction();
    try {
        if (!empty($L['upsert'])) {   // one row per day: write over that day
            $ex = $pdo->prepare("SELECT rowid FROM $T WHERE ym = ? AND day = ?"); $ex->execute([$v['ym'], $v['day']]); $found = (int)$ex->fetchColumn(); if ($found) { $id = $found; }
        }
        if ($id > 0) {
            $chk = $pdo->prepare("SELECT 1 FROM $T WHERE rowid = ?"); $chk->execute([$id]); if (!$chk->fetchColumn()) { throw new RuntimeException('That row no longer exists.'); }
            $sets = []; $args = []; foreach ($v as $c => $x) { $sets[] = "$c = ?"; $args[] = $x; } $args[] = $id;
            $pdo->prepare("UPDATE $T SET " . implode(', ', $sets) . ' WHERE rowid = ?')->execute($args);
        } else {
            if ($T === 'sales_orders') { $v += ['user_id' => $who, 'upload_id' => ot_dash_upload($who), 'order_key' => 'dash:' . bin2hex(random_bytes(6))]; }
            if ($T === 'sales_calls') { $v += ['user_id' => $who, 'upload_id' => ot_dash_upload($who), 'call_key' => 'dash:' . bin2hex(random_bytes(6))]; }
            if ($T === 'cr_log' || $T === 'gw_log') { $v += ['person' => ot_user_name($who), 'rown' => 1000000 + random_int(1, 8000000)]; }
            if ($T === 'inf_code') { $pdo->prepare('DELETE FROM inf_code WHERE code = ?')->execute([$v['code']]); }
            $cols = array_keys($v);
            $pdo->prepare("INSERT INTO $T (" . implode(',', $cols) . ') VALUES (' . implode(',', array_fill(0, count($cols), '?')) . ')')->execute(array_values($v));
        }
        $pdo->commit();
    } catch (Throwable $e) { $pdo->rollBack(); return $e instanceof RuntimeException ? $e->getMessage() : 'Could not save: ' . $e->getMessage(); }
    return '';
}
function ot_led_delete(string $lane, string $key, int $id): void { $T = OT_LEDGERS[$lane][$key]['table']; db()->prepare("DELETE FROM $T WHERE rowid = ?")->execute([$id]); }
