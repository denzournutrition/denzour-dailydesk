<?php
defined('DD') or exit;
/* Online sales team: hub with one card per lane, and a dashboard per lane (KPIs, targets, trend, who does what). */
$pdo = db(); $me = user(); $today = today();
$lane = (string)($_GET['lane'] ?? ''); if (!isset(OT_LANES[$lane])) { $lane = ''; }
$mayAll = ot_may_view($me); $isAdm = in_array($me['role'], ['admin', 'ceo'], true);
$mine = ''; foreach (OT_LANES as $k => $_) { if (ot_in_lane($me, $k)) { $mine = $k; break; } }
if (!$mayAll && ($lane === '' ? $mine === '' : !ot_in_lane($me, $lane))) { http_response_code(403); layout_head('Not allowed'); echo '<div class="card"><h1>Not allowed</h1><p class="muted">This page is for the online sales team.</p></div>'; layout_foot(); exit; }
if (!$mayAll && $lane === '') { redirect(url('onlineteam', ['lane' => $mine])); }
$tab = ($_GET['tab'] ?? '') === 'targets' && $isAdm ? 'targets' : '';
$TKEYS = [];
foreach (OT_LANES as $lk => $_) { foreach (ot_kpis($lk, $today, $today) as $k) { if ($k[5]) { $TKEYS[$lk][$k[5]] = $k[1] . ' (' . ($k[3] === 'money' ? 'Rs.' : ($k[3] === 'x' ? 'x' : ($k[3] === 'pct' ? '%' : 'count'))) . ')'; } } }

if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    csrf_verify(); $act = (string)($_POST['action'] ?? '');
    if ($act === 'targets' && $isAdm) {
        $t = []; foreach ((array)($_POST['t'] ?? []) as $k => $v) { $v = (float)str_replace(',', '', (string)$v); if ($v > 0) { $t[(string)$k] = $v; } }
        set_setting('ot_targets', json_encode($t)); flash('ok', 'Targets saved.'); redirect(url('onlineteam', ['tab' => 'targets']));
    }
    if ($act === 'entry' && $lane !== '' && ($mayAll || ot_in_lane($me, $lane))) {
        $d = valid_date((string)($_POST['day'] ?? '')) ? (string)$_POST['day'] : $today; if ($d > $today) { $d = $today; }
        ot_save_entry($lane, $d, (int)$me['id'], $_POST); flash('ok', 'Saved for ' . fmt_date($d) . '.'); redirect(url('onlineteam', ['lane' => $lane, 'ed' => $d]));
    }
    redirect(url('onlineteam', $lane ? ['lane' => $lane] : []));
}
$P = period_pick(); $f = $P['from']; $t = min($P['to'], $today);
layout_head('Online sales team');
?>
<style>
.ot-g{display:grid;grid-template-columns:repeat(auto-fit,minmax(300px,1fr));gap:14px}.ot-c{background:#fff;border:1px solid #D8E2EE;border-radius:20px;padding:18px;display:block;color:inherit;text-decoration:none}.ot-c:hover{border-color:#0C9B8A}
.ot-c h3{margin:0 0 2px;font-size:17px}.ot-c p{margin:0 0 12px;color:#5B6B7E;font-size:13px}.ot-r{display:grid;grid-template-columns:1fr 1fr;gap:10px 14px}.ot-r span{color:#5B6B7E;font-size:12px;display:block}.ot-r b{font-size:18px}
.ot-k{display:grid;grid-template-columns:repeat(auto-fit,minmax(190px,1fr));gap:12px;margin:12px 0}.ot-k>div{background:#fff;border:1px solid #D8E2EE;border-radius:16px;padding:14px}.ot-k b{display:block;font-size:24px;margin:2px 0}.ot-k span{color:#5B6B7E;font-size:12.5px}
.ot-bar{height:7px;border-radius:99px;background:#E3EAF3;overflow:hidden;margin-top:8px}.ot-bar i{display:block;height:100%;background:#0C9B8A}.ot-bar i.lo{background:#E0A030}
.ot-t{display:flex;align-items:flex-end;gap:3px;height:110px;margin-top:10px}.ot-t i{flex:1;background:#0C9B8A;border-radius:4px 4px 0 0;min-height:2px;opacity:.85}
</style>
<?php if ($tab === 'targets'): ?>
<div class="pagehead"><div><h1>Online team targets</h1><p class="muted">Monthly targets. They are scaled to the days you view. Leave blank for no target.</p></div><div class="actions"><a class="btn btn--ghost" href="<?= h(url('onlineteam')) ?>">Back</a></div></div>
<form method="post" class="card card--wide"><?= csrf_field() ?><input type="hidden" name="action" value="targets"><?php $cur = ot_targets(); foreach (OT_LANES as $lk => $L): ?>
<h2 style="margin:14px 0 6px"><?= h($L[0]) ?></h2><div class="ot-k"><?php foreach ($TKEYS[$lk] ?? [] as $k => $lb): ?><label class="field"><span><?= h($lb) ?></span><input name="t[<?= h($k) ?>]" inputmode="decimal" value="<?= isset($cur[$k]) ? h((string)$cur[$k]) : '' ?>"></label><?php endforeach; ?></div><?php endforeach; ?>
<p><button class="btn">Save targets</button></p></form>

<?php else: ?>
<div class="pagehead"><div><h1><?= $lane ? h(OT_LANES[$lane][0]) : 'Online sales team' ?></h1><p class="muted"><?= $lane ? h(OT_LANES[$lane][1]) : 'Five roles, one view of how online sales are being driven' ?> · <?= h($P['label']) ?></p></div>
<div class="actions"><?php if ($lane): ?><a class="btn btn--ghost" href="<?= h(url('onlineteam')) ?>">All roles</a> <a class="btn btn--ghost" href="<?= h(url(OT_LANES[$lane][3])) ?>">Detailed dashboard</a><?php endif; ?><?php if ($isAdm): ?> <a class="btn btn--ghost" href="<?= h(url('onlineteam', ['tab' => 'targets'])) ?>">Set targets</a><?php endif; ?></div></div>
<div class="card card--wide"><?= period_bar('onlineteam', $P, $lane ? ['lane' => $lane] : []) ?></div>

<?php if ($lane === ''): ?>
<div class="ot-g" style="margin-top:14px"><?php foreach (OT_LANES as $lk => $L): $kp = ot_kpis($lk, $f, $t); $pp = ot_lane_people($lk); $fl = ot_filled_today($lk); ?>
<a class="ot-c" href="<?= h(url('onlineteam', ['lane' => $lk, 'range' => $P['key'], 'month' => $P['month']])) ?>"><h3><?= h($L[0]) ?> <span class="chip <?= $fl ? 'chip--ok' : 'chip--warn' ?>" style="font-size:11px;vertical-align:middle"><?= $fl ? 'Filled today' : 'Not filled today' ?></span></h3><p><?= h($L[1]) ?><br><?= $pp ? h(implode(', ', array_column($pp, 'name'))) : 'No one assigned yet' ?></p>
<div class="ot-r"><?php foreach (array_slice($kp, 0, 4) as $k): $tg = $k[5] ? ot_scaled($k[5], $f, $t) : 0; ?><div><span><?= h($k[1]) ?></span><b><?= h(ot_fmt($k[2], $k[3])) ?></b><?php if ($tg > 0): $pc = (int)min(100, round($k[2] * 100 / $tg)); ?><div class="ot-bar"><i class="<?= $pc < 50 ? 'lo' : '' ?>" style="width:<?= $pc ?>%"></i></div><span><?= $pc ?>% of target</span><?php endif; ?></div><?php endforeach; ?></div></a>
<?php endforeach; ?></div>

<?php else: $kp = ot_kpis($lane, $f, $t); [$sl, $ser] = ot_series($lane, $f, $t); $pp = ot_lane_people($lane); ?>
<div class="ot-k"><?php foreach ($kp as $k): $tg = $k[5] ? ot_scaled($k[5], $f, $t) : 0; $pc = $tg > 0 ? (int)min(100, round($k[2] * 100 / $tg)) : null; ?>
<div><span><?= h($k[1]) ?></span><b><?= h(ot_fmt($k[2], $k[3])) ?></b><span><?= h($k[4]) ?></span><?php if ($pc !== null): ?><div class="ot-bar"><i class="<?= $pc < 50 ? 'lo' : '' ?>" style="width:<?= $pc ?>%"></i></div><span><?= $pc ?>% of <?= h(ot_fmt($tg, $k[3])) ?> target</span><?php endif; ?></div><?php endforeach; ?></div>
<?php if ($ser): $mx = max($ser) ?: 1; ?><div class="card card--wide"><h2 style="margin-top:0"><?= h($sl) ?> by day</h2><div class="ot-t"><?php foreach ($ser as $d => $v): ?><i style="height:<?= max(2, (int)round($v * 100 / $mx)) ?>%" title="<?= h(fmt_date($d)) ?>: <?= h(number_format((float)$v)) ?>"></i><?php endforeach; ?></div></div><?php endif; ?>

<?php if ($lane === 'market'): $rows = $pdo->prepare('SELECT platform, SUM(sales) s, SUM(orders) o, SUM(units) u, SUM(spend) sp FROM ecom_daily WHERE day BETWEEN ? AND ? GROUP BY platform ORDER BY s DESC'); $rows->execute([$f, $t]); $rows = $rows->fetchAll(); $tot = array_sum(array_column($rows, 's')); ?>
<div class="card card--wide"><h2 style="margin-top:0">By platform</h2><div class="tblwrap"><table class="tbl"><thead><tr><th>Platform</th><th class="r">Sales</th><th class="r">Share</th><th class="r">Orders</th><th class="r">Units</th><th class="r">Ad spend</th><th class="r">Return</th></tr></thead><tbody><?php foreach ($rows as $r): ?><tr><td><strong><?= h(ECOM_PLATFORMS[$r['platform']][0] ?? $r['platform']) ?></strong></td><td class="r"><?= h(ot_fmt((float)$r['s'], 'money')) ?></td><td class="r"><?= $tot > 0 ? round($r['s'] * 100 / $tot) . '%' : '-' ?></td><td class="r"><?= (int)$r['o'] ?></td><td class="r"><?= (int)$r['u'] ?></td><td class="r"><?= h(ot_fmt((float)$r['sp'], 'money')) ?></td><td class="r"><?= $r['sp'] > 0 ? round($r['s'] / $r['sp'], 2) . 'x' : '-' ?></td></tr><?php endforeach; if (!$rows): ?><tr><td colspan="7" class="muted">No platform data in this period.</td></tr><?php endif; ?></tbody></table></div></div>
<?php elseif ($lane === 'recover'): $rows = $pdo->prepare("SELECT u.name, (SELECT COUNT(*) FROM sales_calls c WHERE c.user_id = u.id AND c.call_date BETWEEN ? AND ?) calls, (SELECT COALESCE(SUM(connected),0) FROM sales_calls c WHERE c.user_id = u.id AND c.call_date BETWEEN ? AND ?) conn, (SELECT COUNT(*) FROM sales_orders o WHERE o.user_id = u.id AND o.order_date BETWEEN ? AND ?) ord, (SELECT COALESCE(SUM(amount),0) FROM sales_orders o WHERE o.user_id = u.id AND o.order_date BETWEEN ? AND ?) val FROM users u WHERE u.active = 1 AND u.role = 'employee' AND (u.designation = 'Inside Sales' OR u.sales_access = 1) ORDER BY val DESC"); $rows->execute([$f, $t, $f, $t, $f, $t, $f, $t]); $rows = $rows->fetchAll(); ?>
<div class="card card--wide"><h2 style="margin-top:0">By person</h2><div class="tblwrap"><table class="tbl"><thead><tr><th>Name</th><th class="r">Calls</th><th class="r">Connected</th><th class="r">Orders</th><th class="r">Order value</th><th class="r">Call to order</th></tr></thead><tbody><?php foreach ($rows as $r): ?><tr><td><strong><?= h($r['name']) ?></strong></td><td class="r"><?= (int)$r['calls'] ?></td><td class="r"><?= (int)$r['conn'] ?></td><td class="r"><?= (int)$r['ord'] ?></td><td class="r"><?= h(ot_fmt((float)$r['val'], 'money')) ?></td><td class="r"><?= $r['conn'] > 0 ? round($r['ord'] * 100 / $r['conn'], 1) . '%' : '-' ?></td></tr><?php endforeach; if (!$rows): ?><tr><td colspan="6" class="muted">No Inside Sales people yet.</td></tr><?php endif; ?></tbody></table></div></div>
<?php elseif ($lane === 'influ'): $rows = $pdo->prepare("SELECT o.code, COALESCE(NULLIF(c.name,''), NULLIF(c.disp,''), o.code) who, COUNT(*) n, SUM(o.amount) s FROM inf_order o LEFT JOIN inf_code c ON c.code = o.code WHERE o.kind = 'sale' AND o.day BETWEEN ? AND ? GROUP BY o.code ORDER BY s DESC LIMIT 15"); $rows->execute([$f, $t]); $rows = $rows->fetchAll(); ?>
<div class="card card--wide"><h2 style="margin-top:0">Top codes</h2><div class="tblwrap"><table class="tbl"><thead><tr><th>Code</th><th>Influencer or affiliate</th><th class="r">Orders</th><th class="r">Sales</th></tr></thead><tbody><?php foreach ($rows as $r): ?><tr><td><?= h($r['code']) ?></td><td><?= h($r['who']) ?></td><td class="r"><?= (int)$r['n'] ?></td><td class="r"><?= h(ot_fmt((float)$r['s'], 'money')) ?></td></tr><?php endforeach; if (!$rows): ?><tr><td colspan="4" class="muted">No code sales in this period.</td></tr><?php endif; ?></tbody></table></div></div>
<?php elseif ($lane === 'orders'): $rows = $pdo->prepare("SELECT sc, COUNT(*) n, SUM(amt) a FROM kb_conf WHERE day > 0 AND " . ot_ymd() . " BETWEEN ? AND ? GROUP BY sc ORDER BY n DESC"); $rows->execute([$f, $t]); $rows = $rows->fetchAll(); $SC = ['del' => 'Delivered', 'tra' => 'In transit', 'ofd' => 'Out for delivery', 'rto' => 'RTO', 'can' => 'Cancelled', 'oth' => 'Other']; ?>
<div class="card card--wide"><h2 style="margin-top:0">Where the orders stand</h2><div class="tblwrap"><table class="tbl"><thead><tr><th>Status</th><th class="r">Orders</th><th class="r">Value</th></tr></thead><tbody><?php foreach ($rows as $r): ?><tr><td><?= h($SC[$r['sc']] ?? $r['sc']) ?></td><td class="r"><?= (int)$r['n'] ?></td><td class="r"><?= h(ot_fmt((float)$r['a'], 'money')) ?></td></tr><?php endforeach; if (!$rows): ?><tr><td colspan="3" class="muted">No orders in this period.</td></tr><?php endif; ?></tbody></table></div></div>
<?php else: $vr = $pdo->prepare("SELECT person, COUNT(*) n, AVG(NULLIF(hook,0)) hook, SUM(hours) hrs FROM cr_log WHERE status = 'Done' AND delivered BETWEEN ? AND ? GROUP BY person ORDER BY n DESC"); $vr->execute([$f, $t]); $vr = $vr->fetchAll();
$gr = $pdo->prepare("SELECT person, COUNT(*) n, SUM(hours) hrs FROM gw_log WHERE status = 'Done' AND day BETWEEN ? AND ? GROUP BY person ORDER BY n DESC"); $gr->execute([$f, $t]); $gr = $gr->fetchAll(); ?>
<div class="card card--wide"><h2 style="margin-top:0">Video and graphic output</h2><div class="tblwrap"><table class="tbl"><thead><tr><th>Person</th><th>Work</th><th class="r">Delivered</th><th class="r">Hours</th><th class="r">Avg hook rate</th></tr></thead><tbody><?php foreach ($vr as $r): ?><tr><td><?= h($r['person']) ?></td><td>Video</td><td class="r"><?= (int)$r['n'] ?></td><td class="r"><?= round((float)$r['hrs'], 1) ?></td><td class="r"><?= $r['hook'] ? round((float)$r['hook'], 1) : '-' ?></td></tr><?php endforeach; foreach ($gr as $r): ?><tr><td><?= h($r['person']) ?></td><td>Graphics</td><td class="r"><?= (int)$r['n'] ?></td><td class="r"><?= round((float)$r['hrs'], 1) ?></td><td class="r">-</td></tr><?php endforeach; if (!$vr && !$gr): ?><tr><td colspan="5" class="muted">No delivered work in this period.</td></tr><?php endif; ?></tbody></table></div></div>
<?php endif; ?>

<?php if ($mayAll || ot_in_lane($me, $lane)): $ed = valid_date((string)($_GET['ed'] ?? '')) ? (string)$_GET['ed'] : $today; ?>
<form method="post" class="card card--wide"><?= csrf_field() ?><input type="hidden" name="action" value="entry"><h2 style="margin-top:0">Fill in the numbers</h2><p class="muted tiny">Type the day's figures here, no sheet needed. A number you type replaces the sheet figure for that day. Leave a box empty to keep what is already there. Saving a day again replaces it.</p>
<label class="field" style="max-width:200px"><span>Day</span><input type="date" name="day" value="<?= h($ed) ?>" max="<?= h($today) ?>"></label>
<?php if ($lane === 'market'): $ex = $pdo->prepare('SELECT * FROM ecom_daily WHERE day = ?'); $ex->execute([$ed]); $ex = array_column($ex->fetchAll(), null, 'platform'); ?>
<div class="tblwrap" style="margin-top:10px"><table class="tbl"><thead><tr><th>Platform</th><?php foreach (OT_MARKET_FIELDS as $lb): ?><th><?= h($lb) ?></th><?php endforeach; ?></tr></thead><tbody>
<?php foreach (ECOM_PLATFORMS as $pk => $pv): ?><tr><td><strong><?= h($pv[0]) ?></strong></td><?php foreach (OT_MARKET_FIELDS as $fk => $lb): $cv = isset($ex[$pk]) ? (float)$ex[$pk][$fk] : null; ?><td><input name="mk[<?= h($pk) ?>][<?= h($fk) ?>]" inputmode="decimal" style="width:110px" value="<?= $cv !== null ? h((string)$cv) : '' ?>"></td><?php endforeach; ?></tr><?php endforeach; ?></tbody></table></div>
<?php else: $cur = $pdo->prepare('SELECT k, SUM(v) v FROM okpi_log WHERE day = ? AND user_id = ? GROUP BY k'); $cur->execute([$ed, (int)$me['id']]); $rowsC = $cur->fetchAll(); $cur = []; foreach ($rowsC as $cr) { if (strncmp($cr['k'], $lane . ':', strlen($lane) + 1) === 0) { $cur[substr($cr['k'], strlen($lane) + 1)] = $cr['v']; } } ?>
<div style="display:flex;flex-wrap:wrap;gap:10px;margin-top:10px"><?php foreach (OT_FIELDS[$lane] as $k => [$lb, $kd]): ?><label class="field"><span><?= h($lb) ?></span><input name="v[<?= h($k) ?>]" inputmode="decimal" style="width:150px" value="<?= isset($cur[$k]) ? h((string)(float)$cur[$k]) : '' ?>"></label><?php endforeach; ?></div>
<?php endif; ?>
<p style="margin-top:12px"><button class="btn">Save numbers</button></p></form><?php endif; ?>
<?php if ($pp): ?><div class="card card--wide"><h2 style="margin-top:0">Who does this</h2><p><?= h(implode(', ', array_map(fn($u) => $u['name'] . ' (' . ($u['designation'] ?: 'Team') . ')', $pp))) ?></p></div><?php endif; ?>
<?php endif; ?>
<?php endif; ?>
<?php layout_foot();
