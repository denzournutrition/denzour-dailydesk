<?php
defined('DD') or exit;
/* Online team: a custom dashboard per role. KPIs, daily numbers, a work log with links, targets. */
$pdo = db(); $me = user(); $today = today();
$mayAll = ot_may_view($me); $isAdm = in_array($me['role'], ['admin', 'ceo'], true); $myLanes = ot_my_lanes($me);
$lane = (string)($_GET['lane'] ?? ''); if (!isset(OT_LANES[$lane])) { $lane = ''; }
if (!$mayAll) {
    if (!$myLanes) { http_response_code(403); layout_head('Not allowed'); echo '<div class="card"><h1>Not allowed</h1><p class="muted">This page is for the online team.</p></div>'; layout_foot(); exit; }
    if ($lane === '' && count($myLanes) === 1) { redirect(url('onlineteam', ['lane' => $myLanes[0]])); }
    if ($lane !== '' && !in_array($lane, $myLanes, true)) { http_response_code(403); layout_head('Not allowed'); echo '<div class="card"><h1>Not allowed</h1><p class="muted">That dashboard belongs to another role.</p></div>'; layout_foot(); exit; }
}
$canFill = fn(string $l) => $mayAll || in_array($l, $myLanes, true);
$tab = ($_GET['tab'] ?? '') === 'targets' && $isAdm ? 'targets' : '';
$TK = []; foreach (OT_LANES as $lk => $_) { foreach (ot_kpis($lk, $today, $today) as $k) { if ($k[5]) { $TK[$lk][$k[5]] = $k[1] . ' (' . ['money' => 'Rs.', 'x' => 'x', 'pct' => '%'][$k[3]] ?? 'count' . ')'; } } }
foreach ($TK as $lk => $arr) { foreach ($arr as $kk => $lb) { $TK[$lk][$kk] = preg_replace('/\(count\)?$/', '', $lb); } }

if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    csrf_verify(); $act = (string)($_POST['action'] ?? '');
    $d = valid_date((string)($_POST['day'] ?? '')) ? (string)$_POST['day'] : $today; if ($d > $today) { $d = $today; }
    if ($act === 'targets' && $isAdm) {
        $t = []; foreach ((array)($_POST['t'] ?? []) as $k => $v) { $v = (float)str_replace(',', '', (string)$v); if ($v > 0) { $t[(string)$k] = $v; } }
        set_setting('ot_targets', json_encode($t)); flash('ok', 'Targets saved.'); redirect(url('onlineteam', ['tab' => 'targets']));
    }
    if ($lane !== '' && $canFill($lane)) {
        if ($act === 'numbers') { ot_save_numbers($lane, $d, (int)$me['id'], $_POST); flash('ok', 'Numbers saved for ' . fmt_date($d) . '.'); }
        elseif ($act === 'work_add') { $e = ot_add_work($lane, $d, (int)$me['id'], $_POST); $e === '' ? flash('ok', 'Work added.') : flash('error', $e); }
        elseif (in_array($act, ['work_status', 'work_del'], true)) {
            $w = $pdo->prepare('SELECT * FROM ot_work WHERE id = ? AND lane = ?'); $w->execute([(int)($_POST['id'] ?? 0), $lane]); $w = $w->fetch();
            if ($w && ($isAdm || (int)$w['user_id'] === (int)$me['id'])) {
                if ($act === 'work_del') { $pdo->prepare('DELETE FROM ot_work WHERE id = ?')->execute([$w['id']]); flash('ok', 'Removed.'); }
                else { $sv = (string)($_POST['status'] ?? ''); if (in_array($sv, OT_LOG[$lane]['status'], true)) { $pdo->prepare('UPDATE ot_work SET status = ? WHERE id = ?')->execute([$sv, $w['id']]); flash('ok', 'Status updated.'); } }
            }
        }
    }
    redirect(url('onlineteam', $lane ? ['lane' => $lane, 'ed' => $d] : []));
}
$P = period_pick(); $f = $P['from']; $t = min($P['to'], $today);
layout_head('Online team');
?>
<style>
.ot-g{display:grid;grid-template-columns:repeat(auto-fit,minmax(300px,1fr));gap:14px}.ot-c{background:#fff;border:1px solid #D8E2EE;border-radius:20px;padding:18px;display:block;color:inherit;text-decoration:none}.ot-c:hover{border-color:#0C9B8A}
.ot-c h3{margin:0 0 2px;font-size:17px}.ot-c p{margin:0 0 12px;color:#5B6B7E;font-size:13px}.ot-r{display:grid;grid-template-columns:1fr 1fr;gap:10px 14px}.ot-r span{color:#5B6B7E;font-size:12px;display:block}.ot-r b{font-size:18px}
.ot-k{display:grid;grid-template-columns:repeat(auto-fit,minmax(190px,1fr));gap:12px;margin:12px 0}.ot-k>div{background:#fff;border:1px solid #D8E2EE;border-radius:16px;padding:14px}.ot-k b{display:block;font-size:24px;margin:2px 0}.ot-k span{color:#5B6B7E;font-size:12.5px}
.ot-bar{height:7px;border-radius:99px;background:#E3EAF3;overflow:hidden;margin-top:8px}.ot-bar i{display:block;height:100%;background:#0C9B8A}.ot-bar i.lo{background:#E0A030}
.ot-t{display:flex;align-items:flex-end;gap:3px;height:110px;margin-top:10px}.ot-t i{flex:1;background:#0C9B8A;border-radius:4px 4px 0 0;min-height:2px;opacity:.85}
.ot-tabs{display:flex;gap:6px;flex-wrap:wrap;margin:0 0 12px}.ot-tabs a{padding:8px 14px;border-radius:999px;background:#fff;border:1px solid #D8E2EE;font-weight:600;font-size:13.5px;text-decoration:none}.ot-tabs a.on{background:#0C9B8A;color:#fff!important;border-color:#0C9B8A}
.ot-f{display:flex;flex-wrap:wrap;gap:10px;align-items:flex-end}.ot-f .field input,.ot-f .field select{min-width:150px}
</style>
<?php if ($tab === 'targets'): ?>
<div class="pagehead"><div><h1>Online team targets</h1><p class="muted">Monthly targets per role. They are scaled to the days you view. Leave blank for no target.</p></div><div class="actions"><a class="btn btn--ghost" href="<?= h(url('onlineteam')) ?>">Back</a></div></div>
<form method="post" class="card card--wide"><?= csrf_field() ?><input type="hidden" name="action" value="targets"><?php $cur = ot_targets(); foreach (OT_LANES as $lk => $L): ?>
<h2 style="margin:14px 0 6px"><?= h($L[0]) ?></h2><div class="ot-k"><?php foreach ($TK[$lk] ?? [] as $k => $lb): ?><label class="field"><span><?= h($lb) ?></span><input name="t[<?= h($k) ?>]" inputmode="decimal" value="<?= isset($cur[$k]) ? h((string)$cur[$k]) : '' ?>"></label><?php endforeach; ?></div><?php endforeach; ?>
<p><button class="btn">Save targets</button></p></form>

<?php else: ?>
<div class="pagehead"><div><h1><?= $lane ? h(OT_LANES[$lane][0]) : 'Online team' ?></h1><p class="muted"><?= $lane ? h(OT_LANES[$lane][1]) : 'Nine roles, one dashboard each, all filled in here' ?> · <?= h($P['label']) ?></p></div>
<div class="actions"><?php if ($lane && ($mayAll || count($myLanes) > 1)): ?><a class="btn btn--ghost" href="<?= h(url('onlineteam')) ?>">All roles</a> <?php endif; ?><?php if ($lane && OT_LANES[$lane][2] && $mayAll): ?><a class="btn btn--ghost" href="<?= h(url(OT_LANES[$lane][2])) ?>">Sheet-based dashboard</a><?php endif; ?><?php if ($isAdm): ?> <a class="btn btn--ghost" href="<?= h(url('onlineteam', ['tab' => 'targets'])) ?>">Set targets</a><?php endif; ?></div></div>
<?php if (!$mayAll && count($myLanes) > 1): ?><div class="ot-tabs"><?php foreach ($myLanes as $ml): ?><a class="<?= $ml === $lane ? 'on' : '' ?>" href="<?= h(url('onlineteam', ['lane' => $ml])) ?>"><?= h(OT_LANES[$ml][0]) ?></a><?php endforeach; ?></div><?php endif; ?>
<div class="card card--wide"><?= period_bar('onlineteam', $P, $lane ? ['lane' => $lane] : []) ?></div>

<?php if ($lane === ''): ?>
<div class="ot-g" style="margin-top:14px"><?php foreach (OT_LANES as $lk => $L): if (!$mayAll && !in_array($lk, $myLanes, true)) { continue; } $kp = ot_kpis($lk, $f, $t); $pp = ot_lane_people($lk); $fl = ot_filled_today($lk); ?>
<a class="ot-c" href="<?= h(url('onlineteam', ['lane' => $lk, 'range' => $P['key'], 'month' => $P['month']])) ?>"><h3><?= h($L[0]) ?> <span class="chip <?= $fl ? 'chip--ok' : 'chip--warn' ?>" style="font-size:11px;vertical-align:middle"><?= $fl ? 'Filled today' : 'Not filled today' ?></span></h3><p><?= h($L[1]) ?><br><?= $pp ? h(implode(', ', array_column($pp, 'name'))) : 'No one assigned yet' ?></p>
<div class="ot-r"><?php foreach (array_slice($kp, 0, 4) as $k): $tg = $k[5] ? ot_scaled($k[5], $f, $t) : 0; ?><div><span><?= h($k[1]) ?></span><b><?= h(ot_fmt($k[2], $k[3])) ?></b><?php if ($tg > 0): $pc = (int)min(100, round($k[2] * 100 / $tg)); ?><div class="ot-bar"><i class="<?= $pc < 50 ? 'lo' : '' ?>" style="width:<?= $pc ?>%"></i></div><span><?= $pc ?>% of target</span><?php endif; ?></div><?php endforeach; ?></div></a>
<?php endforeach; ?></div>

<?php else: $kp = ot_kpis($lane, $f, $t); [$sl, $ser] = ot_series($lane, $f, $t); $pp = ot_lane_people($lane); $LG = OT_LOG[$lane]; $ed = valid_date((string)($_GET['ed'] ?? '')) ? (string)$_GET['ed'] : $today; ?>
<div class="ot-k"><?php foreach ($kp as $k): $tg = $k[5] ? ot_scaled($k[5], $f, $t) : 0; $pc = $tg > 0 ? (int)min(100, round($k[2] * 100 / $tg)) : null; ?>
<div><span><?= h($k[1]) ?></span><b><?= h(ot_fmt($k[2], $k[3])) ?></b><span><?= h($k[4]) ?></span><?php if ($pc !== null): ?><div class="ot-bar"><i class="<?= $pc < 50 ? 'lo' : '' ?>" style="width:<?= $pc ?>%"></i></div><span><?= $pc ?>% of <?= h(ot_fmt($tg, $k[3])) ?> target</span><?php endif; ?></div><?php endforeach; ?></div>
<?php if ($ser): $mx = max($ser) ?: 1; ?><div class="card card--wide"><h2 style="margin-top:0"><?= h($sl) ?> by day</h2><div class="ot-t"><?php foreach ($ser as $d => $v): ?><i style="height:<?= max(2, (int)round($v * 100 / $mx)) ?>%" title="<?= h(fmt_date($d)) ?>: <?= h(number_format((float)$v)) ?>"></i><?php endforeach; ?></div></div><?php endif; ?>

<?php if ($canFill($lane)): ?>
<form method="post" class="card card--wide"><?= csrf_field() ?><input type="hidden" name="action" value="work_add"><h2 style="margin-top:0">Add today's work</h2><p class="muted tiny">One line for each piece of work. Paste the link so everyone can open it.</p>
<div class="ot-f"><label class="field"><span>Day</span><input type="date" name="day" value="<?= h($ed) ?>" max="<?= h($today) ?>"></label>
<label class="field grow" style="flex:1;min-width:220px"><span><?= h($LG['title']) ?></span><input name="title" maxlength="160" required></label>
<label class="field grow" style="flex:1;min-width:220px"><span><?= h($LG['link']) ?></span><input name="link" placeholder="https://"></label>
<label class="field"><span><?= h($LG['c1'][0]) ?></span><select name="c1"><?php foreach ($LG['c1'][1] as $o): ?><option><?= h($o) ?></option><?php endforeach; ?></select></label>
<label class="field"><span><?= h($LG['c2'][0]) ?></span><select name="c2"><?php foreach ($LG['c2'][1] as $o): ?><option><?= h($o) ?></option><?php endforeach; ?></select></label>
<label class="field"><span>Status</span><select name="status"><?php foreach ($LG['status'] as $o): ?><option><?= h($o) ?></option><?php endforeach; ?></select></label>
<label class="field"><span><?= h($LG['qty']) ?></span><input name="qty" inputmode="decimal" value="1" style="width:90px"></label>
<?php if ($LG['hours']): ?><label class="field"><span>Hours spent</span><input name="hours" inputmode="decimal" style="width:90px"></label><?php endif; ?>
<?php foreach ($LG['n'] as $i => $lb): ?><label class="field"><span><?= h($lb) ?></span><input name="n<?= $i + 1 ?>" inputmode="decimal" style="width:120px"></label><?php endforeach; ?>
<label class="field grow" style="flex:1;min-width:220px"><span>Note (optional)</span><input name="note" maxlength="300"></label>
<button class="btn">Add work</button></div></form>
<?php endif; ?>

<?php $wk = $pdo->prepare('SELECT w.*, u.name who FROM ot_work w JOIN users u ON u.id = w.user_id WHERE w.lane = ? AND w.day BETWEEN ? AND ? ORDER BY w.day DESC, w.id DESC LIMIT 80'); $wk->execute([$lane, $f, $t]); $wk = $wk->fetchAll(); ?>
<div class="card card--wide"><h2 style="margin-top:0">Work log · <?= h($P['label']) ?></h2><?php if (!$wk): ?><p class="muted">No work added in this period yet.</p><?php else: ?><div class="tblwrap"><table class="tbl"><thead><tr><th>Day</th><th>Who</th><th><?= h($LG['title']) ?></th><th><?= h($LG['c1'][0]) ?></th><th><?= h($LG['c2'][0]) ?></th><th>Status</th><th class="r"><?= h($LG['qty']) ?></th><?php if ($LG['hours']): ?><th class="r">Hours</th><?php endif; ?><?php foreach ($LG['n'] as $lb): ?><th class="r"><?= h($lb) ?></th><?php endforeach; ?><th></th></tr></thead><tbody>
<?php foreach ($wk as $w): $own = $isAdm || (int)$w['user_id'] === (int)$me['id']; ?><tr><td><?= h(fmt_date($w['day'])) ?></td><td><?= h($w['who']) ?></td><td style="white-space:normal;min-width:200px"><strong><?= h($w['title']) ?></strong><?php if ($w['link']): ?><br><a href="<?= h($w['link']) ?>" target="_blank" rel="noopener noreferrer">Open link</a><?php endif; ?><?= $w['note'] ? '<br><span class="muted tiny">' . h($w['note']) . '</span>' : '' ?></td><td><?= h($w['c1']) ?></td><td><?= h($w['c2']) ?></td>
<td><?php if ($own): ?><form method="post"><?= csrf_field() ?><input type="hidden" name="action" value="work_status"><input type="hidden" name="id" value="<?= (int)$w['id'] ?>"><select name="status" data-autosubmit><?php foreach ($LG['status'] as $o): ?><option <?= $o === $w['status'] ? 'selected' : '' ?>><?= h($o) ?></option><?php endforeach; ?></select></form><?php else: ?><?= h($w['status']) ?><?php endif; ?></td>
<td class="r"><?= h((string)(float)$w['qty']) ?></td><?php if ($LG['hours']): ?><td class="r"><?= (float)$w['hours'] ?: '-' ?></td><?php endif; ?><?php foreach ($LG['n'] as $i => $lb): $nv = (float)$w['n' . ($i + 1)]; ?><td class="r"><?= $nv ? h(number_format($nv)) : '-' ?></td><?php endforeach; ?>
<td><?php if ($own): ?><form method="post" data-confirm-submit="Remove this line?"><?= csrf_field() ?><input type="hidden" name="action" value="work_del"><input type="hidden" name="id" value="<?= (int)$w['id'] ?>"><button class="btn btn--sm btn--ghost">Remove</button></form><?php endif; ?></td></tr><?php endforeach; ?></tbody></table></div><?php endif; ?></div>

<?php if ($canFill($lane) && ($lane === 'market' || !empty(OT_FIELDS[$lane]))): ?>
<form method="post" class="card card--wide"><?= csrf_field() ?><input type="hidden" name="action" value="numbers"><h2 style="margin-top:0">Fill in the daily numbers</h2><p class="muted tiny">A number you type replaces the sheet figure for that day. Leave a box empty to keep what is already there.</p>
<label class="field" style="max-width:200px"><span>Day</span><input type="date" name="day" value="<?= h($ed) ?>" max="<?= h($today) ?>"></label>
<?php if ($lane === 'market'): $ex = $pdo->prepare('SELECT * FROM ecom_daily WHERE day = ?'); $ex->execute([$ed]); $ex = array_column($ex->fetchAll(), null, 'platform'); ?>
<div class="tblwrap" style="margin-top:10px"><table class="tbl"><thead><tr><th>Platform</th><?php foreach (OT_MARKET_FIELDS as $lb): ?><th><?= h($lb) ?></th><?php endforeach; ?></tr></thead><tbody>
<?php foreach (ECOM_PLATFORMS as $pk => $pv): ?><tr><td><strong><?= h($pv[0]) ?></strong></td><?php foreach (OT_MARKET_FIELDS as $fk => $lb): $cv = isset($ex[$pk]) ? (float)$ex[$pk][$fk] : null; ?><td><input name="mk[<?= h($pk) ?>][<?= h($fk) ?>]" inputmode="decimal" style="width:110px" value="<?= $cv !== null ? h((string)$cv) : '' ?>"></td><?php endforeach; ?></tr><?php endforeach; ?></tbody></table></div>
<?php else: $cu = $pdo->prepare('SELECT k, SUM(v) v FROM okpi_log WHERE day = ? AND user_id = ? GROUP BY k'); $cu->execute([$ed, (int)$me['id']]); $rc = $cu->fetchAll(); $cur = []; foreach ($rc as $cr) { if (strncmp($cr['k'], $lane . ':', strlen($lane) + 1) === 0) { $cur[substr($cr['k'], strlen($lane) + 1)] = $cr['v']; } } ?>
<div class="ot-f" style="margin-top:10px"><?php foreach (OT_FIELDS[$lane] as $k => [$lb, $kd]): ?><label class="field"><span><?= h($lb) ?></span><input name="v[<?= h($k) ?>]" inputmode="decimal" style="width:150px" value="<?= isset($cur[$k]) ? h((string)(float)$cur[$k]) : '' ?>"></label><?php endforeach; ?></div>
<?php endif; ?>
<p style="margin-top:12px"><button class="btn">Save numbers</button></p></form><?php endif; ?>

<?php if ($lane === 'market'): $rows = $pdo->prepare('SELECT platform, SUM(sales) s, SUM(orders) o, SUM(units) u, SUM(spend) sp FROM ecom_daily WHERE day BETWEEN ? AND ? GROUP BY platform ORDER BY s DESC'); $rows->execute([$f, $t]); $rows = $rows->fetchAll(); $tot = array_sum(array_column($rows, 's')); ?>
<div class="card card--wide"><h2 style="margin-top:0">By platform</h2><div class="tblwrap"><table class="tbl"><thead><tr><th>Platform</th><th class="r">Sales</th><th class="r">Share</th><th class="r">Orders</th><th class="r">Units</th><th class="r">Ad spend</th><th class="r">Return</th></tr></thead><tbody><?php foreach ($rows as $r): ?><tr><td><strong><?= h(ECOM_PLATFORMS[$r['platform']][0] ?? $r['platform']) ?></strong></td><td class="r"><?= h(ot_fmt((float)$r['s'], 'money')) ?></td><td class="r"><?= $tot > 0 ? round($r['s'] * 100 / $tot) . '%' : '-' ?></td><td class="r"><?= (int)$r['o'] ?></td><td class="r"><?= (int)$r['u'] ?></td><td class="r"><?= h(ot_fmt((float)$r['sp'], 'money')) ?></td><td class="r"><?= $r['sp'] > 0 ? round($r['s'] / $r['sp'], 2) . 'x' : '-' ?></td></tr><?php endforeach; if (!$rows): ?><tr><td colspan="7" class="muted">No platform data in this period.</td></tr><?php endif; ?></tbody></table></div></div>
<?php elseif ($lane === 'influ'): $rows = $pdo->prepare("SELECT o.code, COALESCE(NULLIF(c.name,''), NULLIF(c.disp,''), o.code) who, COUNT(*) n, SUM(o.amount) s FROM inf_order o LEFT JOIN inf_code c ON c.code = o.code WHERE o.kind = 'sale' AND o.day BETWEEN ? AND ? GROUP BY o.code ORDER BY s DESC LIMIT 15"); $rows->execute([$f, $t]); $rows = $rows->fetchAll(); if ($rows): ?>
<div class="card card--wide"><h2 style="margin-top:0">Top codes</h2><div class="tblwrap"><table class="tbl"><thead><tr><th>Code</th><th>Influencer or affiliate</th><th class="r">Orders</th><th class="r">Sales</th></tr></thead><tbody><?php foreach ($rows as $r): ?><tr><td><?= h($r['code']) ?></td><td><?= h($r['who']) ?></td><td class="r"><?= (int)$r['n'] ?></td><td class="r"><?= h(ot_fmt((float)$r['s'], 'money')) ?></td></tr><?php endforeach; ?></tbody></table></div></div><?php endif; ?>
<?php endif; ?>
<?php $bt = $pdo->prepare('SELECT c1, COUNT(*) n, SUM(qty) q, SUM(hours) h FROM ot_work WHERE lane = ? AND day BETWEEN ? AND ? GROUP BY c1 ORDER BY n DESC'); $bt->execute([$lane, $f, $t]); $bt = $bt->fetchAll(); if ($bt): ?>
<div class="card card--wide"><h2 style="margin-top:0">Work by <?= h(strtolower($LG['c1'][0])) ?></h2><div class="tblwrap"><table class="tbl"><thead><tr><th><?= h($LG['c1'][0]) ?></th><th class="r">Lines</th><th class="r"><?= h($LG['qty']) ?></th><?php if ($LG['hours']): ?><th class="r">Hours</th><?php endif; ?></tr></thead><tbody><?php foreach ($bt as $r): ?><tr><td><?= h($r['c1']) ?></td><td class="r"><?= (int)$r['n'] ?></td><td class="r"><?= round((float)$r['q'], 1) ?></td><?php if ($LG['hours']): ?><td class="r"><?= round((float)$r['h'], 1) ?></td><?php endif; ?></tr><?php endforeach; ?></tbody></table></div></div><?php endif; ?>
<?php if ($pp): ?><div class="card card--wide"><h2 style="margin-top:0">Who does this</h2><p><?= h(implode(', ', array_map(fn($u) => $u['name'] . ' (' . ($u['designation'] ?: 'Team') . ')', $pp))) ?></p></div><?php endif; ?>
<?php endif; ?>
<?php endif; ?>
<?php layout_foot();
