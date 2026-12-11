<?php
defined('DD') or exit;
/* Proforma reports for the offline team (same tabs as the old Proforma Dashboard): Dashboard, Revenue, Products, Customers, Payments, Geography, Sellers, Daily.
   Callers see only their own proformas; managers, admin and the CEO see everyone. */
$pdo = db(); $me = user();
if (!pf_can_use($me)) { http_response_code(403); layout_head('Not allowed'); echo '<div class="card"><h1>Not allowed</h1></div>'; layout_foot(); exit; }
$all = pf_sees_all($me) || om_is_manager($me); $tm = pf_team_ids($me); $tmSql = $tm !== null && $all ? ' AND i.seller_id IN (' . ($tm ? implode(',', $tm) : '0') . ')' : '';
$TABS = ['dash' => 'Dashboard', 'revenue' => 'Revenue / MTD', 'products' => 'Product sales', 'customers' => 'Top customers', 'payments' => 'Payments', 'geo' => 'Geography', 'sellers' => 'Sellers', 'daily' => 'Daily tracker'];
$v = isset($TABS[$_GET['v'] ?? '']) ? $_GET['v'] : 'dash';
if (!$all && $v === 'sellers') { $v = 'dash'; }
$P = period_pick(); $f = $P['from']; $t = $P['to'];
$sid = $all ? (int)($_GET['seller'] ?? 0) : (int)$me['id'];
$noRto = !isset($_GET['inc_rto']);
$q = function (string $sql, array $a = []) use ($pdo) { $st = $pdo->prepare($sql); $st->execute($a); return $st->fetchAll(); };
$W = " i.pi_ok = 1$tmSql AND i.day BETWEEN ? AND ?" . ($sid ? ' AND i.seller_id = ' . $sid : '') . ($noRto ? " AND i.status = 'active'" : " AND i.status <> 'cancelled'");
$A = [$f, $t];
$apprSql = "COALESCE((SELECT SUM(p.amount) FROM pf_pay p WHERE p.invoice_id = i.id AND p.status = 'approved'), 0)";
$pendSql = "COALESCE((SELECT SUM(p.amount) FROM pf_pay p WHERE p.invoice_id = i.id AND p.status = 'pending'), 0)";
$inr = fn($n) => 'Rs. ' . pf_num((float)$n);
$pct = fn($a, $b) => $b > 0 ? round($a / $b * 100, 1) . '%' : '0%';
$kpis = []; $head = []; $data = []; $title = ''; $right = []; $bar = -1; $month = '';

if ($v === 'revenue') {
    $month = preg_match('/^\d{4}-\d{2}$/', (string)($_GET['m'] ?? '')) ? $_GET['m'] : substr(today(), 0, 7);
    $f = $month . '-01'; $t = date('Y-m-t', strtotime($f)); $A = [$f, $t];
    $pm = date('Y-m', strtotime($f . ' -1 month'));
    $tot = $q("SELECT COUNT(*) n, COALESCE(SUM(i.total),0) rev, COALESCE(SUM(i.card_fee),0) fee, COALESCE(SUM($apprSql),0) appr, COALESCE(SUM($pendSql),0) pend FROM pf_invoice i WHERE $W", $A)[0];
    $prev = $q("SELECT COALESCE(SUM(i.total),0) rev FROM pf_invoice i WHERE " . str_replace('i.day BETWEEN ? AND ?', 'substr(i.day,1,7) = ?', $W), [$pm])[0];
    $kpis = [['Month revenue · ' . date('M Y', strtotime($f)), $inr($tot['rev']), ''], ['Received (approved)', $inr($tot['appr']), $inr($tot['pend']) . ' waiting for finance'], ['Balance due', $inr(max(0, $tot['rev'] + $tot['fee'] - $tot['appr'])), ''], ['Proformas', (string)$tot['n'], ''], ['Previous month', $inr($prev['rev']), '']];
    $title = 'Seller-wise revenue · ' . date('M Y', strtotime($f));
    $head = ['Seller', 'Proformas', 'Revenue', 'Approved', 'Waiting', 'Balance', 'Share']; $right = [1, 2, 3, 4, 5]; $bar = 6;
    foreach ($q("SELECT i.seller, COUNT(*) n, SUM(i.total) rev, SUM(i.card_fee) fee, SUM($apprSql) appr, SUM($pendSql) pend FROM pf_invoice i WHERE $W GROUP BY i.seller_id ORDER BY rev DESC", $A) as $r) {
        $data[] = [$r['seller'], (int)$r['n'], $inr($r['rev']), $inr($r['appr']), $inr($r['pend']), $inr(max(0, $r['rev'] + $r['fee'] - $r['appr'])), ['bar' => $tot['rev'] > 0 ? $r['rev'] / $tot['rev'] * 100 : 0, 'text' => $pct($r['rev'], $tot['rev'])]];
    }
} elseif ($v === 'products') {
    $rows = $q("SELECT x.item, SUM(x.qty) u, SUM(x.rate * x.qty) rev, COUNT(DISTINCT i.id) n, i.seller FROM pf_item x JOIN pf_invoice i ON i.id = x.invoice_id WHERE $W GROUP BY x.item, i.seller_id", $A);
    $by = []; foreach ($rows as $r) { $b = &$by[$r['item']]; $b['u'] = ($b['u'] ?? 0) + $r['u']; $b['rev'] = ($b['rev'] ?? 0) + $r['rev']; $b['n'] = ($b['n'] ?? 0) + $r['n']; $b['s'][$r['seller']] = (int)$r['u']; unset($b); }
    uasort($by, fn($a, $b) => $b['u'] <=> $a['u']);
    $U = array_sum(array_column($by, 'u')); $R = array_sum(array_column($by, 'rev'));
    $np = $q("SELECT COUNT(*) FROM pf_invoice i WHERE $W", $A)[0]['COUNT(*)'];
    $kpis = [['Total units sold', (string)$U, ''], ['Product revenue', $inr($R), ''], ['Products sold', (string)count($by), ''], ['Proformas', (string)$np, '']];
    $title = 'Units sold per product · ' . $P['label']; $head = ['#', 'Product', 'Units sold', '% units', 'Revenue', '% revenue', 'Proformas', 'Avg rate', 'Sold by (seller: units)']; $right = [0, 2, 3, 4, 5, 6, 7]; $n = 0;
    foreach ($by as $nm => $r) { arsort($r['s']); $sb = []; foreach ($r['s'] as $k => $c) { $sb[] = "$k: $c"; } $data[] = [++$n, $nm, (int)$r['u'], $pct($r['u'], $U), $inr($r['rev']), $pct($r['rev'], $R), (int)$r['n'], $inr($r['u'] ? $r['rev'] / $r['u'] : 0), implode(' · ', $sb)]; }
} elseif ($v === 'customers') {
    $dir = ($_GET['sort'] ?? 'high') === 'low' ? 'ASC' : 'DESC';
    $rows = $q("SELECT i.phone, MAX(i.cust_name) nm, COUNT(*) n, SUM(i.total) rev, SUM(i.card_fee) fee, SUM($apprSql) appr, MAX(i.day) last FROM pf_invoice i WHERE $W GROUP BY i.phone ORDER BY rev $dir", $A);
    $R = array_sum(array_column($rows, 'rev')); $O = array_sum(array_column($rows, 'n'));
    $kpis = [['Customers', (string)count($rows), ''], ['Total revenue', $inr($R), ''], ['Orders', (string)$O, ''], ['Top customer', $dir === 'DESC' && $rows ? $rows[0]['nm'] : ($rows ? end($rows)['nm'] : '--'), '']];
    $title = 'Customers ranked by revenue · ' . $P['label']; $head = ['#', 'Customer', 'Phone', 'Orders', 'Revenue', '% share', 'Cumulative %', 'Approved', 'Balance', 'Last order']; $right = [0, 3, 4, 5, 6, 7, 8]; $cum = 0; $n = 0;
    foreach ($rows as $r) { $cum += $r['rev']; $data[] = [++$n, $r['nm'], $r['phone'], (int)$r['n'], $inr($r['rev']), $pct($r['rev'], $R), $pct($cum, $R), $inr($r['appr']), $inr(max(0, $r['rev'] + $r['fee'] - $r['appr'])), fmt_date($r['last'])]; }
} elseif ($v === 'payments') {
    $stt = in_array($_GET['st'] ?? '', ['pending', 'approved', 'rejected'], true) ? $_GET['st'] : '';
    $rows = $q("SELECT p.*, i.no, i.cust_name, i.seller FROM pf_pay p JOIN pf_invoice i ON i.id = p.invoice_id WHERE p.day BETWEEN ? AND ?" . ($sid ? ' AND i.seller_id = ' . $sid : '') . ($stt ? " AND p.status = '$stt'" : '') . ' ORDER BY p.day DESC, p.rowid DESC', $A);
    $s = ['approved' => 0, 'pending' => 0, 'rejected' => 0]; foreach ($rows as $r) { $s[$r['status']] += $r['amount']; }
    $kpis = [['Approved', $inr($s['approved']), ''], ['Waiting for finance', $inr($s['pending']), ''], ['Sent back', $inr($s['rejected']), ''], ['Payments', (string)count($rows), '']];
    $title = 'Payments · ' . $P['label']; $head = ['Paid on', 'Proforma', 'Customer', 'Seller', 'UPI reference', 'Amount', 'Finance']; $right = [5];
    foreach ($rows as $r) { $data[] = [fmt_date($r['day']), $r['no'], $r['cust_name'], $r['seller'], $r['ref'] ?: '--', $inr($r['amount']), ['approved' => 'Approved by ' . $r['approved_by'], 'pending' => 'Waiting', 'rejected' => 'Sent back'][$r['status']] ?? $r['status']]; }
} elseif ($v === 'geo') {
    $rows = $q("SELECT CASE WHEN i.state = '' THEN 'Not entered' ELSE i.state END st, COUNT(*) n, COUNT(DISTINCT i.phone) c, SUM(i.total) rev FROM pf_invoice i WHERE $W GROUP BY st ORDER BY rev DESC", $A);
    $R = array_sum(array_column($rows, 'rev'));
    $kpis = [['States', (string)count($rows), ''], ['Revenue', $inr($R), ''], ['Top state', $rows ? $rows[0]['st'] : '--', '']];
    $title = 'Revenue by state · ' . $P['label']; $head = ['State', 'Customers', 'Proformas', 'Revenue', 'Share']; $right = [1, 2, 3]; $bar = 4;
    foreach ($rows as $r) { $data[] = [$r['st'], (int)$r['c'], (int)$r['n'], $inr($r['rev']), ['bar' => $R > 0 ? $r['rev'] / $R * 100 : 0, 'text' => $pct($r['rev'], $R)]]; }
} elseif ($v === 'sellers') {
    $rows = $q("SELECT i.seller, COUNT(*) n, COUNT(DISTINCT i.phone) c, SUM(i.total) rev, SUM(i.card_fee) fee, SUM($apprSql) appr, SUM($pendSql) pend FROM pf_invoice i WHERE $W GROUP BY i.seller_id ORDER BY rev DESC", $A);
    $R = array_sum(array_column($rows, 'rev'));
    $kpis = [['Sellers', (string)count($rows), ''], ['Revenue', $inr($R), ''], ['Approved', $inr(array_sum(array_column($rows, 'appr'))), '']];
    $title = 'Sellers · ' . $P['label']; $head = ['Seller', 'Proformas', 'Customers', 'Revenue', 'Approved', 'Waiting', 'Avg order', 'Share']; $right = [1, 2, 3, 4, 5, 6]; $bar = 7;
    foreach ($rows as $r) { $data[] = [$r['seller'], (int)$r['n'], (int)$r['c'], $inr($r['rev']), $inr($r['appr']), $inr($r['pend']), $inr($r['n'] ? $r['rev'] / $r['n'] : 0), ['bar' => $R > 0 ? $r['rev'] / $R * 100 : 0, 'text' => $pct($r['rev'], $R)]]; }
} elseif ($v === 'daily') {
    $rows = $q("SELECT i.day, i.seller, COUNT(*) n, SUM(i.total) rev, SUM($apprSql) appr FROM pf_invoice i WHERE $W GROUP BY i.day, i.seller_id ORDER BY i.day DESC, rev DESC", $A);
    $kpis = [['Days with proformas', (string)count(array_unique(array_column($rows, 'day'))), ''], ['Proformas', (string)array_sum(array_column($rows, 'n')), ''], ['Revenue', $inr(array_sum(array_column($rows, 'rev'))), '']];
    $title = 'Day by day · ' . $P['label']; $head = ['Day', 'Seller', 'Proformas', 'Revenue', 'Approved']; $right = [2, 3, 4];
    foreach ($rows as $r) { $data[] = [fmt_date($r['day']), $r['seller'], (int)$r['n'], $inr($r['rev']), $inr($r['appr'])]; }
} else { // dashboard overview
    $tot = $q("SELECT COUNT(*) n, COALESCE(SUM(i.total),0) rev, COALESCE(SUM(i.card_fee),0) fee, COALESCE(SUM($apprSql),0) appr, COALESCE(SUM($pendSql),0) pend, COUNT(DISTINCT i.phone) c FROM pf_invoice i WHERE $W", $A)[0];
    $cert = $q("SELECT CASE WHEN i.certificate LIKE 'Yes%' THEN 'With certificate' ELSE 'Without certificate' END k, COUNT(*) n FROM pf_invoice i WHERE $W GROUP BY k", $A);
    $kpis = [['Revenue · ' . $P['label'], $inr($tot['rev']), $tot['n'] . ' proformas'], ['Received (approved)', $inr($tot['appr']), $pct($tot['appr'], $tot['rev']) . ' of revenue'], ['Waiting for finance', $inr($tot['pend']), ''], ['Balance to collect', $inr(max(0, $tot['rev'] + $tot['fee'] - $tot['appr'])), ''], ['Customers', (string)$tot['c'], '']];
    foreach ($cert as $c) { $kpis[] = [$c['k'], (string)$c['n'], 'proformas']; }
    $title = 'Latest proformas'; $head = ['No', 'Date', 'Customer', 'Seller', 'Total', 'Approved', 'Payment']; $right = [4, 5];
    foreach ($q("SELECT i.*, $apprSql appr, $pendSql pend FROM pf_invoice i WHERE $W ORDER BY i.day DESC, i.id DESC LIMIT 15", $A) as $r) { $data[] = [$r['no'], fmt_date($r['day']), $r['cust_name'], $r['seller'], $inr($r['total']), $inr($r['appr']), PF_PAY_LABEL[pf_pay_state((float)$r['total'] + (float)$r['card_fee'], (float)$r['appr'], (float)$r['pend'])]]; }
}

if (isset($_GET['csv'])) {
    while (ob_get_level()) { ob_end_clean(); }
    header('Content-Type: text/csv; charset=utf-8'); header('Content-Disposition: attachment; filename="proforma-' . $v . '-' . $f . '-to-' . $t . '.csv"');
    $o = fopen('php://output', 'w'); fwrite($o, "\xEF\xBB\xBF"); fputcsv($o, $head);
    foreach ($data as $r) { fputcsv($o, array_map(fn($c) => is_array($c) ? $c['text'] : preg_replace('/^Rs\. /', '', (string)$c), $r)); }
    fclose($o); exit;
}
layout_head('Proforma reports');
$keep = ['v' => $v, 'seller' => $sid && $all ? $sid : null];
?>
<div class="pagehead"><div><h1>Proforma reports</h1><p class="muted"><?= $all ? 'Offline team' : 'Your sales' ?> · RTO and cancelled orders <?= $noRto ? 'left out' : 'included (cancelled still left out)' ?></p></div>
  <div class="pagehead__r"><a class="btn btn--ghost" href="<?= h(url('proforma')) ?>">Proformas</a><a class="btn" href="<?= h(url('pfreport', array_filter(['csv' => 1, 'v' => $v, 'range' => $P['key'], 'from' => $f, 'to' => $t, 'month' => $P['month'], 'm' => $month ?: null, 'seller' => $sid && $all ? $sid : null, 'inc_rto' => $noRto ? null : 1, 'sort' => $_GET['sort'] ?? null, 'st' => $_GET['st'] ?? null]))) ?>"><?= icon('download') ?>CSV</a><button class="btn btn--ghost" type="button" data-print>PDF / Print</button></div></div>
<div class="tabs" style="margin-bottom:12px;flex-wrap:wrap"><?php foreach ($TABS as $k => $l): if (!$all && $k === 'sellers') { continue; } ?><a class="tab <?= $v === $k ? 'is-on' : '' ?>" href="<?= h(url('pfreport', ['v' => $k, 'range' => $P['key'], 'from' => $P['from'], 'to' => $P['to'], 'month' => $P['month'], 'seller' => $sid && $all ? $sid : null])) ?>"><?= h($l) ?></a> <?php endforeach; ?></div>
<?php if ($v === 'revenue'): ?>
<form method="get" class="filters" style="margin:0 0 12px"><input type="hidden" name="p" value="pfreport"><input type="hidden" name="v" value="revenue"><label class="field"><span>Month</span><input type="month" name="m" value="<?= h($month) ?>" data-autosubmit></label>
<?php else: ?><div style="margin:0 0 12px;display:flex;gap:12px;flex-wrap:wrap;align-items:flex-end"><?= period_bar('pfreport', $P, array_filter($keep, fn($x) => $x !== null) + ($noRto ? [] : ['inc_rto' => 1])) ?>
<form method="get" class="filters" style="margin:0"><input type="hidden" name="p" value="pfreport"><input type="hidden" name="v" value="<?= h($v) ?>"><input type="hidden" name="range" value="<?= h($P['key']) ?>"><input type="hidden" name="from" value="<?= h($f) ?>"><input type="hidden" name="to" value="<?= h($t) ?>"><input type="hidden" name="month" value="<?= h($P['month']) ?>">
<?php endif; ?>
  <?php if ($all): ?><select name="seller" data-autosubmit><option value="0">All sellers</option><?php foreach (array_filter($q('SELECT DISTINCT seller_id, seller FROM pf_invoice ORDER BY seller'), fn($r) => $tm === null || in_array((int)$r['seller_id'], $tm, true)) as $s): ?><option value="<?= (int)$s['seller_id'] ?>" <?= $sid === (int)$s['seller_id'] ? 'selected' : '' ?>><?= h($s['seller']) ?></option><?php endforeach; ?></select><?php endif; ?>
  <?php if ($v === 'customers'): ?><select name="sort" data-autosubmit><option value="high">High to low</option><option value="low" <?= ($_GET['sort'] ?? '') === 'low' ? 'selected' : '' ?>>Low to high</option></select><?php endif; ?>
  <?php if ($v === 'payments'): ?><select name="st" data-autosubmit><option value="">All payments</option><?php foreach (['pending' => 'Waiting', 'approved' => 'Approved', 'rejected' => 'Sent back'] as $k => $l): ?><option value="<?= $k ?>" <?= ($_GET['st'] ?? '') === $k ? 'selected' : '' ?>><?= $l ?></option><?php endforeach; ?></select><?php endif; ?>
  <label style="display:flex;gap:6px;align-items:center"><input type="checkbox" name="inc_rto" value="1" <?= $noRto ? '' : 'checked' ?> data-autosubmit> Include RTO</label></form>
<?php if ($v !== 'revenue'): ?></div><?php endif; ?>
<div class="kpis"><?php foreach ($kpis as [$l, $val, $sub]): ?><div class="kpi"><div class="kpi__top"><span class="kpi__l"><?= h($l) ?></span></div><div class="kpi__v"><?= h($val) ?></div><div class="kpi__s"><?= h($sub) ?></div></div><?php endforeach; ?></div>
<div class="card card--wide"><h2 style="margin-top:0"><?= h($title) ?></h2><div class="tblwrap"><table class="tbl"><thead><tr><?php foreach ($head as $i => $hd): ?><th class="<?= in_array($i, $right, true) ? 'r' : '' ?>"><?= h($hd) ?></th><?php endforeach; ?></tr></thead><tbody>
<?php if (!$data): ?><tr><td colspan="<?= count($head) ?>" class="muted">No proformas in this period. Make a proforma and it shows up here.</td></tr><?php endif; ?>
<?php foreach ($data as $r): ?><tr><?php foreach ($r as $i => $c): ?><td class="<?= in_array($i, $right, true) ? 'r' : '' ?>" <?= $i === count($r) - 1 && $v === 'products' ? 'style="white-space:normal;min-width:240px"' : '' ?>><?php if (is_array($c)): ?><div style="height:8px;min-width:90px;background:#EAF0F6;border-radius:99px"><i style="display:block;height:100%;width:<?= round(min(100, $c['bar'])) ?>%;background:#F28C1E;border-radius:99px"></i></div><span class="muted tiny"><?= h($c['text']) ?></span><?php else: ?><?= h((string)$c) ?><?php endif; ?></td><?php endforeach; ?></tr><?php endforeach; ?>
</tbody></table></div></div>
<?php layout_foot();
