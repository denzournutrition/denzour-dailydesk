<?php
defined('DD') or exit;
/* Offline manager desk: team dashboard, team members, targets, MRP link and special schemes. */
$pdo = db(); $me = user(); $today = today();
if (!om_is_manager($me)) { http_response_code(403); layout_head('Not allowed'); echo '<div class="card"><h1>Not allowed</h1><p class="muted">This desk is for the Offline Manager.</p></div>'; layout_foot(); exit; }
$isAdmin = om_is_admin($me);
$tab = in_array($_GET['tab'] ?? '', ['pi', 'team', 'targets', 'schemes'], true) ? (string)$_GET['tab'] : 'dash';
$members = om_members($me);
$memIds = array_map(fn($u) => (int)$u['id'], $members);
$memSql = $memIds ? implode(',', $memIds) : '0';
$q = function (string $sql, array $a = []) use ($pdo) { $st = $pdo->prepare($sql); $st->execute($a); return $st->fetchAll(); };

if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    csrf_verify(); $act = (string)($_POST['action'] ?? ''); $uid = (int)($_POST['uid'] ?? 0); $now = date('Y-m-d H:i:s');
    if ($act === 'add_member' && $uid) {
        $u = $q('SELECT * FROM users WHERE id = ? AND active = 1', [$uid])[0] ?? null;
        $mgrId = $isAdmin ? (int)($_POST['mgr'] ?? $me['id']) : (int)$me['id'];
        if (!$u || (int)$u['id'] === $mgrId) { flash('error', 'Pick a person to add.'); }
        elseif (!$isAdmin && (int)$u['reports_to'] && (int)$u['reports_to'] !== (int)$me['id']) { flash('error', $u['name'] . ' is already in another manager\'s team.'); }
        else {
            $des = $u['designation'];
            if ($u['call_person'] === '' && strcasecmp((string)$des, CT_DESIG) !== 0 && !in_array($u['role'], ['admin', 'ceo'], true)) { $des = CT_DESIG; }
            $pdo->prepare('UPDATE users SET reports_to = ?, designation = ? WHERE id = ?')->execute([$mgrId, $des, $uid]);
            flash('ok', $u['name'] . ' added to the team.');
        }
    } elseif ($act === 'remove_member' && $uid && ($isAdmin || in_array($uid, $memIds, true))) {
        $pdo->prepare('UPDATE users SET reports_to = 0 WHERE id = ?')->execute([$uid]); flash('ok', 'Removed from the team.');
    } elseif (in_array($act, ['pi_approve', 'pi_reject', 'pi_undo'], true)) {
        $iid = (int)($_POST['iid'] ?? 0); $note = mb_substr(trim((string)($_POST['note'] ?? '')), 0, 200);
        $inv = $q('SELECT id, no, seller_id FROM pf_invoice WHERE id = ?', [$iid])[0] ?? null;
        if (!$inv || !($isAdmin || in_array((int)$inv['seller_id'], $memIds, true))) { flash('error', 'That proforma is not in your team.'); }
        elseif ($act === 'pi_reject' && $note === '') { flash('error', 'Write a short reason so the caller knows what to fix.'); }
        else {
            $v = ['pi_approve' => 1, 'pi_reject' => 2, 'pi_undo' => 0][$act];
            $pdo->prepare('UPDATE pf_invoice SET pi_ok = ?, pi_by = ?, pi_at = ?, pi_note = ? WHERE id = ?')->execute([$v, $act === 'pi_undo' ? '' : $me['name'], $act === 'pi_undo' ? '' : $now, $act === 'pi_reject' ? $note : '', $iid]);
            flash('ok', $inv['no'] . ($act === 'pi_approve' ? ' approved. It now goes to finance for payment approval and counts as a sale.' : ($act === 'pi_reject' ? ' sent back.' : ' moved back to waiting.')));
        }
    } elseif ($act === 'targets') {
        $t = ct_targets();
        foreach ((array)($_POST['t'] ?? []) as $person => $r) {
            $person = (string)$person; if (!in_array($person, array_column($members, 'person'), true)) { continue; }
            $t[$person] = ['calls' => max(0, (int)($r['calls'] ?? 0)), 'orders' => max(0, (int)($r['orders'] ?? 0)), 'revenue' => max(0, (float)($r['revenue'] ?? 0))];
        }
        set_setting('ct_targets', json_encode($t)); flash('ok', 'Targets saved.');
    } elseif ($act === 'scheme_save') {
        $id = (int)($_POST['id'] ?? 0); $nm = mb_substr(trim((string)($_POST['name'] ?? '')), 0, 80); $kind = ($_POST['kind'] ?? '') === 'rate' ? 'rate' : 'percent';
        $val = max(0, (float)($_POST['value'] ?? 0)); if ($kind === 'percent') { $val = min(90, $val); }
        $fd = valid_date((string)($_POST['from_day'] ?? '')) ? (string)$_POST['from_day'] : ''; $td = valid_date((string)($_POST['to_day'] ?? '')) ? (string)$_POST['to_day'] : '';
        if ($nm === '' || $val <= 0) { flash('error', 'Enter the scheme name and a value above zero.'); }
        else {
            $a = [$nm, mb_substr(trim((string)($_POST['product'] ?? '')), 0, 160), $kind, $val, max(1, (int)($_POST['min_qty'] ?? 1)), $fd, $td, mb_substr(trim((string)($_POST['note'] ?? '')), 0, 200), empty($_POST['off']) ? 1 : 0];
            if ($id) { $pdo->prepare('UPDATE pf_scheme SET name=?, product=?, kind=?, value=?, min_qty=?, from_day=?, to_day=?, note=?, active=? WHERE id=?')->execute(array_merge($a, [$id])); }
            else { $pdo->prepare('INSERT INTO pf_scheme (name, product, kind, value, min_qty, from_day, to_day, note, active, created_by, created_at) VALUES (?,?,?,?,?,?,?,?,?,?,?)')->execute(array_merge($a, [$me['name'], $now])); }
            flash('ok', 'Scheme saved.');
        }
    } elseif ($act === 'scheme_delete') { $pdo->prepare('DELETE FROM pf_scheme WHERE id = ?')->execute([(int)($_POST['id'] ?? 0)]); flash('ok', 'Scheme deleted.'); }
    redirect(url('teamdesk', ['tab' => $tab !== 'dash' ? $tab : null]));
}

$P = period_pick(); $f = $P['from']; $t = $P['to'];
/* ----- one member: everything and the key numbers ----- */
if (isset($_GET['m'])) {
    $mu = null; foreach (($isAdmin ? array_filter(array_map(fn($x) => ($x['person'] = ct_person_for($x)) !== '' ? $x : null, $pdo->query('SELECT * FROM users WHERE active = 1')->fetchAll())) : $members) as $x) { if ((int)$x['id'] === (int)$_GET['m']) { $mu = $x; } }
    if (!$mu) { http_response_code(404); layout_head('Not found'); echo '<div class="card"><h1>Not found</h1><p class="muted">That person is not in your team.</p></div>'; layout_foot(); exit; }
    $pn = $mu['person']; $mid = (int)$mu['id'];
    $inr = fn($n) => 'Rs. ' . number_format((float)$n, 0, '.', ',');
    $span = (int)round((strtotime($t) - strtotime($f)) / 86400) + 1;
    $tg = ct_target_for($pn);
    $row = ct_month_board($f, $t); $b = ['calls' => 0, 'interested' => 0, 'orders' => 0, 'revenue' => 0]; foreach ($row as $r) { if ($r['person'] === $pn) { $b = $r; } }
    $mx = ct_matrix($pn, $f, $t); $picked = array_sum(array_column($mx, 'picked')); $nums = array_sum(array_column($mx, 'numbers'));
    $s = pf_sales($f, $t, $mid); $appr = 0.0; $pend = 0.0; $nPf = 0; foreach ($s as $r) { $appr += (float)$r['appr']; $pend += (float)$r['pend']; $nPf += (int)$r['n']; }
    $od = $q("SELECT x.name, x.phone, x.city, x.disp, x.due FROM (" . ct_cur_sql() . ") x WHERE x.person = ? AND x.cat NOT IN ('notint','wrong','todo','deal') AND x.due != '' AND x.due < ? ORDER BY x.due LIMIT 30", [$pn, $today]);
    $invs = $q("SELECT i.id, i.no, i.day, i.cust_name, i.total, i.card_fee, i.pi_ok, i.scheme, COALESCE((SELECT SUM(amount) FROM pf_pay p WHERE p.invoice_id = i.id AND p.status = 'approved'), 0) appr FROM pf_invoice i WHERE i.status = 'active' AND i.seller_id = ? AND i.day BETWEEN ? AND ? ORDER BY i.day DESC, i.id DESC LIMIT 60", [$mid, $f, $t]);
    $dsale = []; foreach ($q("SELECT day, SUM(total) rev FROM pf_invoice WHERE status = 'active' AND pi_ok = 1 AND seller_id = ? AND day BETWEEN ? AND ? GROUP BY day", [$mid, $f, $t]) as $r) { $dsale[$r['day']] = (float)$r['rev']; }
    $days = []; if ($span <= 62) { for ($d = min($t, $today); $d >= $f; $d = add_days($d, -1)) { $st = ct_day_stats($pn, $d); $days[$d] = $st; } }
    $recent = $q("SELECT day, name, phone, city, cat, disp, remark, due FROM ct_call WHERE person = ? AND cat != 'todo' AND hint NOT LIKE 'pf:%' AND day BETWEEN ? AND ? ORDER BY day DESC, rown DESC LIMIT 25", [$pn, $f, $t]);
    $pc = fn($a, $c) => $c > 0 ? min(100, (int)round($a * 100 / $c)) : 0; $tc = $tg['calls'] * $span; $tr = $tg['revenue'] * $span;
    layout_head($pn . ' · Offline team');
    ?>
<style>.om-k{display:grid;grid-template-columns:repeat(auto-fit,minmax(150px,1fr));gap:12px;margin:12px 0}.om-k div{background:#fff;border:1px solid #D8E2EE;border-radius:14px;padding:14px}.om-k b{display:block;font-size:22px}.om-k span{color:#5B6B7E;font-size:13px}</style>
<div class="pagehead"><div><h1><?= h($pn) ?></h1><p class="muted"><?= h($mu['name']) ?> · <?= h($P['label']) ?> · <a href="<?= h($isAdmin && !in_array($mid, $memIds, true) ? url('ceo') : url('teamdesk')) ?>">Back to the team</a></p></div></div>
<div class="card card--wide"><?= period_bar('teamdesk', $P, ['m' => $mid]) ?></div>
<div class="om-k">
 <div><span>Calls</span><b><?= (int)$b['calls'] ?></b><span><?= $tc ? $pc($b['calls'], $tc) . '% of ' . number_format($tc) . ' target' : 'no target' ?></span></div>
 <div><span>Numbers dialled</span><b><?= (int)$nums ?></b><span><?= (int)$picked ?> picked up</span></div>
 <div><span>Interested</span><b><?= (int)$b['interested'] ?></b><span><?= $b['calls'] ? round($b['interested'] * 100 / $b['calls']) . '% of calls' : '&nbsp;' ?></span></div>
 <div><span>Orders</span><b><?= (int)$b['orders'] ?></b><span><?= $b['calls'] ? round($b['orders'] * 100 / $b['calls'], 1) . '% call to order' : '&nbsp;' ?></span></div>
 <div><span>Sales</span><b><?= h($inr($b['revenue'])) ?></b><span><?= $tr ? $pc($b['revenue'], $tr) . '% of target' : $nPf . ' proformas' ?></span></div>
 <div><span>Payment approved</span><b><?= h($inr($appr)) ?></b><span><?= h($inr($pend)) ?> waiting</span></div>
 <div><span>Overdue follow-ups</span><b><?= count($od) ?></b><span>right now</span></div>
 <div><span>Avg order</span><b><?= $nPf ? h($inr($b['revenue'] / $nPf)) : '-' ?></b><span><?= $nPf ?> proformas</span></div>
</div>
<div class="card card--wide"><h2 style="margin-top:0">By customer type</h2><?= ct_matrix_html(array_filter($mx, fn($v) => $v['calls'] || $v['orders'])) ?></div>
<?php if ($days): ?><div class="card card--wide"><h2 style="margin-top:0">Day by day</h2><div class="tblwrap"><table class="tbl"><thead><tr><th>Day</th><th class="r">Calls</th><th class="r">Picked up</th><th class="r">Interested</th><th class="r">Orders</th><th class="r">Sales</th></tr></thead><tbody>
<?php foreach ($days as $d => $st): ?><tr><td><?= h(fmt_date($d)) ?></td><td class="r"><?= (int)$st['calls'] ?></td><td class="r"><?= (int)$st['picked'] ?></td><td class="r"><?= (int)$st['interested'] ?></td><td class="r"><?= (int)$st['orders'] ?></td><td class="r"><?= isset($dsale[$d]) ? h($inr($dsale[$d])) : '-' ?></td></tr><?php endforeach; ?></tbody></table></div></div><?php endif; ?>
<div class="card card--wide"><h2 style="margin-top:0">Proformas</h2><?php if (!$invs): ?><p class="muted">None in this period.</p><?php else: ?><div class="tblwrap"><table class="tbl"><thead><tr><th>PI</th><th>Customer</th><th class="r">Total</th><th class="r">Approved</th><th>Scheme</th><th>PI status</th><th></th></tr></thead><tbody>
<?php foreach ($invs as $i): ?><tr><td><?= h($i['no']) ?><br><span class="muted tiny"><?= h(fmt_date($i['day'])) ?></span></td><td><?= h($i['cust_name']) ?></td><td class="r"><?= h($inr($i['total'])) ?></td><td class="r"><?= h($inr($i['appr'])) ?></td><td><?= h($i['scheme'] ?: '-') ?></td><td><span class="chip <?= (int)$i['pi_ok'] === 1 ? 'chip--ok' : 'chip--warn' ?>"><?= ['Waiting', 'Approved', 'Sent back'][(int)$i['pi_ok']] ?? '' ?></span></td><td><a class="btn btn--sm btn--ghost" href="<?= h(url('pfpdf', ['id' => $i['id']])) ?>">PDF</a></td></tr><?php endforeach; ?></tbody></table></div><?php endif; ?></div>
<?php if ($od): ?><div class="card card--wide"><h2 style="margin-top:0">Overdue follow-ups</h2><div class="tblwrap"><table class="tbl"><thead><tr><th>Lead</th><th>Phone</th><th>City</th><th>Last outcome</th><th>Was due</th></tr></thead><tbody><?php foreach ($od as $x): ?><tr><td><?= h($x['name']) ?></td><td><?= h($x['phone']) ?></td><td><?= h($x['city']) ?></td><td><?= h($x['disp']) ?></td><td><?= h(fmt_date($x['due'])) ?></td></tr><?php endforeach; ?></tbody></table></div></div><?php endif; ?>
<div class="card card--wide"><h2 style="margin-top:0">Recent calls</h2><?php if (!$recent): ?><p class="muted">No calls in this period.</p><?php else: ?><div class="tblwrap"><table class="tbl"><thead><tr><th>Day</th><th>Lead</th><th>Phone</th><th>Outcome</th><th>Remark</th><th>Next call</th></tr></thead><tbody><?php foreach ($recent as $x): ?><tr><td><?= h(fmt_date($x['day'])) ?></td><td><?= h($x['name']) ?><br><span class="muted tiny"><?= h($x['city']) ?></span></td><td><?= h($x['phone']) ?></td><td><?= h($x['disp']) ?></td><td style="white-space:normal;max-width:260px"><?= h($x['remark']) ?></td><td><?= $x['due'] ? h(fmt_date($x['due'])) : '-' ?></td></tr><?php endforeach; ?></tbody></table></div><?php endif; ?></div>
<?php layout_foot(); exit; }

$span = (int)round((strtotime($t) - strtotime($f)) / 86400) + 1;
$persons = array_column($members, 'person');
$piWait = (int)$q("SELECT COUNT(*) FROM pf_invoice WHERE pi_ok = 0 AND status = 'active' AND seller_id IN ($memSql)")[0]['COUNT(*)'];
$inr = fn($n) => 'Rs. ' . number_format((float)$n, 0, '.', ',');
$tot = ['calls' => 0, 'interested' => 0, 'orders' => 0, 'revenue' => 0.0, 'appr' => 0.0, 'pend' => 0.0, 'overdue' => 0, 'tcalls' => 0, 'trev' => 0.0];
$rows = [];
if ($tab === 'dash') {
    $board = []; foreach (ct_month_board($f, $t) as $b) { $board[$b['person']] = $b; }
    $closed = "('notint','wrong','todo','deal')";
    foreach ($members as $u) {
        $p = $u['person']; $b = $board[$p] ?? ['calls' => 0, 'interested' => 0, 'orders' => 0, 'revenue' => 0];
        $s = pf_sales($f, $t, (int)$u['id']); $appr = 0.0; $pend = 0.0; foreach ($s as $r) { $appr += (float)$r['appr']; $pend += (float)$r['pend']; }
        $od = $q("SELECT COUNT(*) FROM (" . ct_cur_sql() . ") x WHERE x.person = ? AND x.cat NOT IN $closed AND x.due != '' AND x.due < ?", [$p, $today]); $od = (int)$od[0]['COUNT(*)'];
        $tg = ct_target_for($p);
        $r = ['u' => $u, 'person' => $p, 'calls' => (int)$b['calls'], 'interested' => (int)$b['interested'], 'orders' => (int)$b['orders'], 'revenue' => (float)$b['revenue'], 'appr' => $appr, 'pend' => $pend, 'overdue' => $od, 'tcalls' => $tg['calls'] * $span, 'trev' => $tg['revenue'] * $span];
        $rows[] = $r;
        foreach (['calls', 'interested', 'orders', 'revenue', 'appr', 'pend', 'overdue', 'tcalls', 'trev'] as $k) { $tot[$k] += $r[$k]; }
    }
    usort($rows, fn($a, $b) => [$b['revenue'], $b['orders'], $b['calls']] <=> [$a['revenue'], $a['orders'], $a['calls']]);
    // by customer type
    $kinds = []; foreach ($persons as $p) { foreach (ct_matrix($p, $f, $t) as $k => $m) { foreach ($m as $c => $v) { $kinds[$k][$c] = ($kinds[$k][$c] ?? 0) + $v; } } }
    // by day
    $days = []; if ($span <= 31) { for ($d = $f; $d <= min($t, $today); $d = add_days($d, 1)) { $c = 0; $o = 0; foreach ($persons as $p) { $st = ct_day_stats($p, $d); $c += (int)($st['calls'] ?? 0); $o += (int)($st['orders'] ?? ($st['deal'] ?? 0)); } $days[$d] = [$c, $o]; } }
    // every offline sale (all callers, team or not)
    $apS = "COALESCE((SELECT SUM(p.amount) FROM pf_pay p WHERE p.invoice_id = i.id AND p.status = 'approved'), 0)";
    $allOff = $q("SELECT i.seller_id, i.seller, SUM(CASE WHEN i.pi_ok = 1 THEN 1 ELSE 0 END) n, SUM(CASE WHEN i.pi_ok = 1 THEN i.total ELSE 0 END) rev, SUM(CASE WHEN i.pi_ok = 1 THEN $apS ELSE 0 END) appr, SUM(CASE WHEN i.pi_ok = 0 THEN i.total ELSE 0 END) wait FROM pf_invoice i WHERE i.status = 'active' AND i.day BETWEEN ? AND ? GROUP BY i.seller_id, i.seller ORDER BY rev DESC", [$f, $t]);
    $offTot = ['n' => 0, 'rev' => 0.0, 'appr' => 0.0, 'wait' => 0.0]; foreach ($allOff as $r) { foreach ($offTot as $k => $_) { $offTot[$k] += (float)$r[$k]; } }
    $offDay = $q("SELECT i.day, COUNT(*) n, SUM(i.total) rev FROM pf_invoice i WHERE i.status = 'active' AND i.pi_ok = 1 AND i.day BETWEEN ? AND ? GROUP BY i.day ORDER BY i.day DESC", [$f, $t]);
    // schemes used + pending approvals
    $ids = $memIds ? implode(',', $memIds) : '0';
    $sch = $q("SELECT scheme, COUNT(*) n, SUM(total) rev FROM pf_invoice WHERE scheme != '' AND status = 'active' AND day BETWEEN ? AND ? AND seller_id IN ($ids) GROUP BY scheme ORDER BY rev DESC", [$f, $t]);
    $pp = $q("SELECT COUNT(*) n, COALESCE(SUM(p.amount),0) a FROM pf_pay p JOIN pf_invoice i ON i.id = p.invoice_id WHERE p.status = 'pending' AND i.seller_id IN ($ids)")[0];
}
layout_head('Offline manager desk');
?>
<style>
.om-nav{display:flex;gap:6px;flex-wrap:wrap;margin:0 0 16px}.om-nav a{text-decoration:none;padding:8px 16px;border-radius:999px;background:#fff;border:1px solid #D8E2EE;font-weight:600;font-size:14px}.om-nav a.on{background:#0C9B8A;color:#fff!important;border-color:#0C9B8A}
.om-k{display:grid;grid-template-columns:repeat(auto-fit,minmax(150px,1fr));gap:12px;margin:12px 0}.om-k div{background:#fff;border:1px solid #D8E2EE;border-radius:14px;padding:14px}.om-k b{display:block;font-size:22px}.om-k span{color:#5B6B7E;font-size:13px}
.om-bar{height:8px;border-radius:99px;background:#E3EAF3;overflow:hidden;min-width:70px}.om-bar i{display:block;height:100%;background:#0C9B8A}
.om-form{display:flex;flex-wrap:wrap;gap:10px;align-items:flex-end}
</style>
<div class="pagehead"><div><h1>Offline manager desk</h1><p class="muted"><?= count($members) ?> in the team<?= $isAdmin ? ' (all callers)' : '' ?> · track calls and sales, manage the team, targets, MRP and schemes</p></div>
<div class="actions"><a class="btn btn--ghost" href="<?= h(url('pfproducts')) ?>">Products &amp; MRP</a> <a class="btn btn--ghost" href="<?= h(url('pfreport')) ?>">Sales reports</a></div></div>
<nav class="om-nav"><?php foreach (['dash' => 'Dashboard', 'pi' => 'PI approval' . ($piWait ? ' (' . $piWait . ')' : ''), 'team' => 'Team', 'targets' => 'Targets', 'schemes' => 'Special schemes'] as $k => $l): ?><a class="<?= $tab === $k ? 'on' : '' ?>" href="<?= h(url('teamdesk', $k === 'dash' ? [] : ['tab' => $k])) ?>"><?= h($l) ?></a><?php endforeach; ?></nav>

<?php if ($tab === 'dash'): ?>
<div class="card card--wide"><?= period_bar('teamdesk', $P) ?></div>
<?php if (!$members): ?><div class="card card--wide"><p class="muted">No one in your team yet. Open the Team tab and add your callers.</p></div><?php endif; if (true):
$pct = fn($a, $b) => $b > 0 ? min(100, (int)round($a * 100 / $b)) : 0; ?>
<div class="om-k">
 <div><span>Calls</span><b><?= number_format($tot['calls']) ?></b><span><?= $tot['tcalls'] ? $pct($tot['calls'], $tot['tcalls']) . '% of ' . number_format($tot['tcalls']) . ' target' : '&nbsp;' ?></span></div>
 <div><span>Interested</span><b><?= number_format($tot['interested']) ?></b><span><?= $tot['calls'] ? round($tot['interested'] * 100 / $tot['calls']) . '% of calls' : '&nbsp;' ?></span></div>
 <div><span>Orders</span><b><?= number_format($tot['orders']) ?></b><span><?= $tot['calls'] ? round($tot['orders'] * 100 / $tot['calls'], 1) . '% of calls' : '&nbsp;' ?></span></div>
 <div><span>Sales (proformas)</span><b><?= h($inr($tot['revenue'])) ?></b><span><?= $tot['trev'] ? $pct($tot['revenue'], $tot['trev']) . '% of target' : '&nbsp;' ?></span></div>
 <div><span>Payment approved</span><b><?= h($inr($tot['appr'])) ?></b><span><?= h($inr($pp['a'])) ?> waiting (<?= (int)$pp['n'] ?>)</span></div>
 <div><span>PIs waiting for you</span><b><?= $piWait ?></b><span><a href="<?= h(url('teamdesk', ['tab' => 'pi'])) ?>">Review</a></span></div>
 <div><span>Overdue follow-ups</span><b><?= number_format($tot['overdue']) ?></b><span>across the team</span></div>
</div>
<div class="card card--wide"><h2 style="margin-top:0">All offline sales · <?= h($P['label']) ?></h2>
<div class="om-k"><div><span>Offline sales</span><b><?= h($inr($offTot['rev'])) ?></b><span><?= (int)$offTot['n'] ?> proformas</span></div><div><span>Payment approved</span><b><?= h($inr($offTot['appr'])) ?></b><span><?= $offTot['rev'] > 0 ? round($offTot['appr'] * 100 / $offTot['rev']) . '% collected' : '&nbsp;' ?></span></div><div><span>Waiting PI approval</span><b><?= h($inr($offTot['wait'])) ?></b><span>not counted yet</span></div></div>
<?php if ($allOff): ?><div class="tblwrap"><table class="tbl"><thead><tr><th>Seller</th><th></th><th class="r">Proformas</th><th class="r">Sales</th><th class="r">Approved</th><th class="r">Waiting PI</th></tr></thead><tbody>
<?php foreach ($allOff as $r): $inTeam = in_array((int)$r['seller_id'], $memIds, true); ?><tr><td><strong><?php if ($inTeam || $isAdmin): ?><a href="<?= h(url('teamdesk', ['m' => $r['seller_id']])) ?>"><?= h($r['seller']) ?></a><?php else: ?><?= h($r['seller']) ?><?php endif; ?></strong></td><td><span class="chip <?= $inTeam ? 'chip--ok' : '' ?>"><?= $inTeam ? 'Your team' : 'Other' ?></span></td><td class="r"><?= (int)$r['n'] ?></td><td class="r"><?= h($inr($r['rev'])) ?></td><td class="r"><?= h($inr($r['appr'])) ?></td><td class="r"><?= h($inr($r['wait'])) ?></td></tr><?php endforeach; ?>
</tbody></table></div><?php else: ?><p class="muted">No offline sales in this period.</p><?php endif; ?></div>
<div class="card card--wide"><h2 style="margin-top:0">Team performance · <?= h($P['label']) ?></h2><div class="tblwrap"><table class="tbl"><thead><tr><th>Caller</th><th class="r">Calls</th><th>vs target</th><th class="r">Interested</th><th class="r">Orders</th><th class="r">Sales</th><th class="r">Approved</th><th class="r">Pending</th><th class="r">Overdue</th></tr></thead><tbody>
<?php foreach ($rows as $r): $pc = $pct($r['calls'], $r['tcalls']); ?><tr><td><strong><a href="<?= h(url('teamdesk', ['m' => $r['u']['id'], 'range' => $P['key'], 'month' => $P['month']])) ?>"><?= h($r['person']) ?></a></strong></td><td class="r"><?= $r['calls'] ?></td><td><?php if ($r['tcalls']): ?><div class="om-bar"><i style="width:<?= $pc ?>%"></i></div><span class="muted tiny"><?= $pc ?>% of <?= $r['tcalls'] ?></span><?php else: ?><span class="muted tiny">no target</span><?php endif; ?></td><td class="r"><?= $r['interested'] ?></td><td class="r"><?= $r['orders'] ?></td><td class="r"><?= h($inr($r['revenue'])) ?></td><td class="r"><?= h($inr($r['appr'])) ?></td><td class="r"><?= h($inr($r['pend'])) ?></td><td class="r"><?= $r['overdue'] ?></td></tr><?php endforeach; ?>
</tbody></table></div></div>
<div class="card card--wide"><h2 style="margin-top:0">By customer type</h2><div class="tblwrap"><table class="tbl"><thead><tr><th>Type</th><th class="r">Calls</th><th class="r">Picked up</th><th class="r">Interested</th><th class="r">Orders</th><th class="r">Sales</th></tr></thead><tbody>
<?php foreach ($kinds as $k => $m): if (!$m['calls'] && !$m['orders']) { continue; } ?><tr><td><?= h($k) ?></td><td class="r"><?= (int)$m['calls'] ?></td><td class="r"><?= (int)$m['picked'] ?></td><td class="r"><?= (int)$m['interested'] ?></td><td class="r"><?= (int)$m['orders'] ?></td><td class="r"><?= h($inr($m['revenue'])) ?></td></tr><?php endforeach; ?>
</tbody></table></div></div>
<?php if ($offDay): ?><div class="card card--wide"><h2 style="margin-top:0">Offline sales by day</h2><div class="tblwrap"><table class="tbl"><thead><tr><th>Day</th><th class="r">Proformas</th><th class="r">Sales</th></tr></thead><tbody><?php foreach ($offDay as $d): ?><tr><td><?= h(fmt_date($d['day'])) ?></td><td class="r"><?= (int)$d['n'] ?></td><td class="r"><?= h($inr($d['rev'])) ?></td></tr><?php endforeach; ?></tbody></table></div></div><?php endif; ?>
<?php if ($days): ?><div class="card card--wide"><h2 style="margin-top:0">Day by day</h2><div class="tblwrap"><table class="tbl"><thead><tr><th>Day</th><th class="r">Calls</th><th class="r">Orders</th></tr></thead><tbody><?php foreach (array_reverse($days, true) as $d => $v): ?><tr><td><?= h(fmt_date($d)) ?></td><td class="r"><?= $v[0] ?></td><td class="r"><?= $v[1] ?></td></tr><?php endforeach; ?></tbody></table></div></div><?php endif; ?>
<?php if ($sch): ?><div class="card card--wide"><h2 style="margin-top:0">Schemes used</h2><div class="tblwrap"><table class="tbl"><thead><tr><th>Scheme</th><th class="r">Proformas</th><th class="r">Sales</th></tr></thead><tbody><?php foreach ($sch as $s): ?><tr><td><?= h($s['scheme']) ?></td><td class="r"><?= (int)$s['n'] ?></td><td class="r"><?= h($inr($s['rev'])) ?></td></tr><?php endforeach; ?></tbody></table></div></div><?php endif; ?>
<?php endif; ?>

<?php elseif ($tab === 'pi'):
$view = ($_GET['v'] ?? '') === 'done' ? 'done' : 'wait';
$pis = $q("SELECT i.*, COALESCE((SELECT SUM(amount) FROM pf_pay p WHERE p.invoice_id = i.id AND p.status <> 'rejected'), 0) paid FROM pf_invoice i WHERE i.status = 'active' AND i.seller_id IN ($memSql) AND i.pi_ok " . ($view === 'wait' ? '= 0' : '<> 0') . ' ORDER BY ' . ($view === 'wait' ? 'i.id' : 'i.pi_at DESC') . ' LIMIT 100'); ?>
<div class="om-nav"><a class="<?= $view === 'wait' ? 'on' : '' ?>" href="<?= h(url('teamdesk', ['tab' => 'pi'])) ?>">Waiting (<?= $piWait ?>)</a><a class="<?= $view === 'done' ? 'on' : '' ?>" href="<?= h(url('teamdesk', ['tab' => 'pi', 'v' => 'done'])) ?>">Decided</a></div>
<div class="card card--wide"><h2 style="margin-top:0">Proforma approval</h2><p class="muted tiny">Approve a PI first. After that finance approves the payment, and only then does the sale count in reports and targets.</p>
<?php if (!$pis): ?><p class="muted"><?= $view === 'wait' ? 'Nothing waiting. New proformas from your team will appear here.' : 'No decided proformas yet.' ?></p><?php else: ?><div class="tblwrap"><table class="tbl"><thead><tr><th>PI</th><th>Caller</th><th>Customer</th><th class="r">Total</th><th class="r">Paid so far</th><th>Scheme</th><th></th></tr></thead><tbody>
<?php foreach ($pis as $i): ?><tr><td><strong><?= h($i['no']) ?></strong><br><span class="muted tiny"><?= h(fmt_date($i['day'])) ?></span></td><td><?= h($i['seller']) ?></td><td><?= h($i['cust_name']) ?><br><span class="muted tiny"><?= h($i['phone']) ?> · <?= h($i['city']) ?></span></td><td class="r"><?= h($inr($i['total'])) ?><?= (float)$i['card_fee'] > 0 ? '<br><span class="muted tiny">+ ' . h($inr($i['card_fee'])) . ' card charge</span>' : '' ?></td><td class="r"><?= h($inr($i['paid'])) ?></td><td><?= h($i['scheme'] ?: '-') ?></td>
<td style="white-space:normal;min-width:230px"><a class="btn btn--sm btn--ghost" href="<?= h(url('pfpdf', ['id' => $i['id']])) ?>">View PDF</a>
<?php if ((int)$i['pi_ok'] === 0): ?><form method="post" style="display:inline"><?= csrf_field() ?><input type="hidden" name="action" value="pi_approve"><input type="hidden" name="iid" value="<?= (int)$i['id'] ?>"><button class="btn btn--sm">Approve</button></form>
<form method="post" style="margin-top:6px"><?= csrf_field() ?><input type="hidden" name="action" value="pi_reject"><input type="hidden" name="iid" value="<?= (int)$i['id'] ?>"><input name="note" placeholder="Reason to send back" style="width:150px"> <button class="btn btn--sm btn--ghost">Send back</button></form>
<?php else: ?><span class="chip <?= (int)$i['pi_ok'] === 1 ? 'chip--ok' : 'chip--warn' ?>"><?= (int)$i['pi_ok'] === 1 ? 'Approved' : 'Sent back' ?></span> <span class="muted tiny"><?= h($i['pi_by']) ?> <?= h(substr($i['pi_at'], 0, 10)) ?><?= $i['pi_note'] ? ' · ' . h($i['pi_note']) : '' ?></span>
<form method="post" style="display:inline"><?= csrf_field() ?><input type="hidden" name="action" value="pi_undo"><input type="hidden" name="iid" value="<?= (int)$i['id'] ?>"><button class="btn btn--sm btn--ghost">Undo</button></form><?php endif; ?></td></tr><?php endforeach; ?>
</tbody></table></div><?php endif; ?></div>

<?php elseif ($tab === 'team'):
$mgrs = $isAdmin ? $q("SELECT id, name FROM users WHERE active = 1 AND (designation = ? OR role IN ('admin','ceo')) ORDER BY name", [OM_DESIG]) : [];
$others = array_values(array_filter($q("SELECT * FROM users WHERE active = 1 AND role = 'employee' ORDER BY name"), fn($u) => !in_array((int)$u['id'], $memIds, true) && strcasecmp((string)$u['designation'], OM_DESIG) !== 0 && ($isAdmin || !(int)$u['reports_to'] || (int)$u['reports_to'] === (int)$me['id'])));
?>
<form method="post" class="card card--wide"><?= csrf_field() ?><input type="hidden" name="action" value="add_member"><h2 style="margin-top:0">Add someone to the team</h2>
<div class="om-form"><label class="field grow"><span>Person</span><select name="uid"><option value="0">Choose</option><?php foreach ($others as $u): ?><option value="<?= (int)$u['id'] ?>"><?= h($u['name']) ?><?= $u['designation'] ? ' (' . h($u['designation']) . ')' : '' ?></option><?php endforeach; ?></select></label>
<?php if ($isAdmin): ?><label class="field"><span>Manager</span><select name="mgr"><?php foreach ($mgrs as $m): ?><option value="<?= (int)$m['id'] ?>" <?= (int)$m['id'] === (int)$me['id'] ? 'selected' : '' ?>><?= h($m['name']) ?></option><?php endforeach; ?></select></label><?php endif; ?>
<button class="btn">Add to team</button></div><p class="muted tiny">Someone new who is not a caller yet becomes a Calling Team member, so My calls opens for them. To create a login first, use People.</p></form>
<div class="card card--wide"><h2 style="margin-top:0">Team members</h2><?php if (!$members): ?><p class="muted">No one yet.</p><?php else: ?><div class="tblwrap"><table class="tbl"><thead><tr><th>Name</th><th>Caller name</th><th>Reports to</th><th></th></tr></thead><tbody>
<?php foreach ($members as $u): $rt = (int)$u['reports_to'] ? ($q('SELECT name FROM users WHERE id = ?', [(int)$u['reports_to']])[0]['name'] ?? '') : 'Not assigned'; ?><tr><td><a href="<?= h(url('teamdesk', ['m' => $u['id']])) ?>"><?= h($u['name']) ?></a></td><td><?= h($u['person']) ?></td><td><?= h($rt) ?></td><td>
<?php if ((int)$u['reports_to']): ?><form method="post" data-confirm-submit="Remove <?= h($u['name']) ?> from the team?"><?= csrf_field() ?><input type="hidden" name="action" value="remove_member"><input type="hidden" name="uid" value="<?= (int)$u['id'] ?>"><button class="btn btn--sm btn--ghost">Remove</button></form><?php endif; ?></td></tr><?php endforeach; ?>
</tbody></table></div><?php endif; ?></div>

<?php elseif ($tab === 'targets'): ?>
<form method="post" class="card card--wide"><?= csrf_field() ?><input type="hidden" name="action" value="targets"><h2 style="margin-top:0">Daily targets</h2><p class="muted tiny">Per caller, per day. Leave all zero to use the common target.</p>
<?php if (!$members): ?><p class="muted">Add team members first.</p><?php else: ?><div class="tblwrap"><table class="tbl"><thead><tr><th>Caller</th><th>Calls</th><th>Orders</th><th>Sales (Rs.)</th></tr></thead><tbody>
<?php foreach ($members as $u): $tg = ct_targets()[$u['person']] ?? ['calls' => 0, 'orders' => 0, 'revenue' => 0]; $n = h($u['person']); ?><tr><td><?= $n ?></td>
<td><input name="t[<?= $n ?>][calls]" inputmode="numeric" value="<?= (int)($tg['calls'] ?? 0) ?>" style="width:80px"></td><td><input name="t[<?= $n ?>][orders]" inputmode="numeric" value="<?= (int)($tg['orders'] ?? 0) ?>" style="width:80px"></td><td><input name="t[<?= $n ?>][revenue]" inputmode="decimal" value="<?= (float)($tg['revenue'] ?? 0) ?>" style="width:110px"></td></tr><?php endforeach; ?>
</tbody></table></div><p><button class="btn">Save targets</button></p><?php endif; ?></form>

<?php else: $schemes = $q('SELECT * FROM pf_scheme ORDER BY active DESC, id DESC'); $plist = array_column(pf_products(), 'name'); ?>
<form method="post" class="card card--wide"><?= csrf_field() ?><input type="hidden" name="action" value="scheme_save"><h2 style="margin-top:0">New special scheme</h2>
<div class="om-form"><label class="field"><span>Scheme name</span><input name="name" placeholder="e.g. Diwali dealer offer"></label>
<label class="field"><span>Product</span><select name="product"><option value="">All products</option><?php foreach ($plist as $n): ?><option><?= h($n) ?></option><?php endforeach; ?></select></label>
<label class="field"><span>Type</span><select name="kind"><option value="percent">% off MRP</option><option value="rate">Special rate (Rs. per unit)</option></select></label>
<label class="field"><span>Value</span><input name="value" inputmode="decimal" style="width:90px"></label>
<label class="field"><span>Min qty</span><input name="min_qty" inputmode="numeric" value="1" style="width:70px"></label>
<label class="field"><span>From</span><input type="date" name="from_day"></label><label class="field"><span>To</span><input type="date" name="to_day"></label>
<label class="field grow"><span>Note (shown to callers)</span><input name="note"></label><button class="btn">Add scheme</button></div></form>
<div class="card card--wide"><h2 style="margin-top:0">Schemes</h2><?php if (!$schemes): ?><p class="muted">No schemes yet. Callers pick a live scheme on the proforma form and the rate is filled for them.</p><?php else: ?><div class="tblwrap"><table class="tbl"><thead><tr><th>Name</th><th>Product</th><th>Offer</th><th>Min qty</th><th>Valid</th><th>Status</th><th></th></tr></thead><tbody>
<?php foreach ($schemes as $s): $live = $s['active'] && !(($s['from_day'] !== '' && $s['from_day'] > $today) || ($s['to_day'] !== '' && $s['to_day'] < $today)); ?><tr><td><?= h($s['name']) ?><br><span class="muted tiny"><?= h($s['note']) ?></span></td><td><?= h($s['product'] ?: 'All products') ?></td><td><?= $s['kind'] === 'rate' ? 'Rs. ' . (float)$s['value'] . ' per unit' : (float)$s['value'] . '% off MRP' ?></td><td><?= (int)$s['min_qty'] ?></td><td><?= h(($s['from_day'] ? fmt_date($s['from_day']) : 'Now') . ' to ' . ($s['to_day'] ? fmt_date($s['to_day']) : 'open')) ?></td><td><span class="chip <?= $live ? 'chip--ok' : '' ?>"><?= $live ? 'Live' : ($s['active'] ? 'Not in dates' : 'Off') ?></span></td>
<td style="white-space:nowrap"><form method="post" style="display:inline"><?= csrf_field() ?><input type="hidden" name="action" value="scheme_save"><input type="hidden" name="id" value="<?= (int)$s['id'] ?>"><input type="hidden" name="name" value="<?= h($s['name']) ?>"><input type="hidden" name="product" value="<?= h($s['product']) ?>"><input type="hidden" name="kind" value="<?= h($s['kind']) ?>"><input type="hidden" name="value" value="<?= (float)$s['value'] ?>"><input type="hidden" name="min_qty" value="<?= (int)$s['min_qty'] ?>"><input type="hidden" name="from_day" value="<?= h($s['from_day']) ?>"><input type="hidden" name="to_day" value="<?= h($s['to_day']) ?>"><input type="hidden" name="note" value="<?= h($s['note']) ?>"><?php if ($s['active']): ?><input type="hidden" name="off" value="1"><?php endif; ?><button class="btn btn--sm btn--ghost"><?= $s['active'] ? 'Switch off' : 'Switch on' ?></button></form>
<form method="post" style="display:inline" data-confirm-submit="Delete this scheme?"><?= csrf_field() ?><input type="hidden" name="action" value="scheme_delete"><input type="hidden" name="id" value="<?= (int)$s['id'] ?>"><button class="btn btn--sm btn--ghost">Delete</button></form></td></tr><?php endforeach; ?>
</tbody></table></div><?php endif; ?></div>
<?php endif; ?>
<?php layout_foot();
