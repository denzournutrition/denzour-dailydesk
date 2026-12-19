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
    if ($lane !== '' && $isAdm && $act === 'assign') {
        $as = ot_assign(); $as[$lane] = array_values(array_unique(array_map('intval', (array)($_POST['people'] ?? [])))); set_setting('ot_assign', json_encode($as)); flash('ok', 'Assigned people saved.');
        redirect(url('onlineteam', ['lane' => $lane]));
    }
    if ($lane !== '' && $isAdm && in_array($act, ['pause_on', 'pause_off'], true)) {
        foreach (ot_lane_kinds($lane) as $kd) { set_setting('ot_pause_' . $kd, $act === 'pause_on' ? '1' : '0'); }
        flash('ok', $act === 'pause_on' ? 'Google Sheet sync paused. This dashboard is now the only place to fill.' : 'Google Sheet sync is running again. It can overwrite rows typed here.');
        redirect(url('onlineteam', ['lane' => $lane]));
    }
    $led = (string)($_POST['led'] ?? ''); if ($lane !== '' && !isset(OT_LEDGERS[$lane][$led])) { $led = ''; }
    if ($lane !== '' && $led !== '' && $canFill($lane) && in_array($act, ['led_save', 'led_del'], true)) {
        $rid = (int)($_POST['rid'] ?? 0);
        $who = $isAdm && (int)($_POST['who'] ?? 0) > 0 ? (int)$_POST['who'] : (int)$me['id'];
        $lt = OT_LEDGERS[$lane][$led]['table'];
        if ($act === 'led_del') { ot_led_delete($lane, $led, $rid); flash('ok', 'Row removed.'); }
        else { $e = ot_led_save($lane, $led, $rid, $_POST, $who); $e === '' ? flash('ok', $rid ? 'Row updated.' : 'Row added. Every dashboard that reads this sheet is updated.') : flash('error', $e); }
        redirect(url('onlineteam', ['lane' => $lane, 'led' => $led]));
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
$kic = ['money' => 'bag', 'int' => 'trend', 'pct' => 'check', 'x' => 'target', 'dec' => 'target'];
$kpiHtml = function (array $k) use ($f, $t, $kic): string {
    $tg = $k[5] ? ot_scaled($k[5], $f, $t) : 0; $sub = h($k[4]); $bar = '';
    if ($tg > 0) { $pc = (int)min(100, round($k[2] * 100 / $tg)); $sub = $pc . '% of ' . h(ot_fmt($tg, $k[3])) . ' target'; $bar = '<div class="hbar__t" style="margin-top:8px"><span style="width:' . $pc . '%;background:' . ($pc < 50 ? 'var(--warn)' : 'var(--pri)') . '"></span></div>'; }
    return '<div class="kpi"><div class="kpi__top"><span class="kpi__l">' . h($k[1]) . '</span><span class="kpi__ic ' . ($tg > 0 && $k[2] < $tg * 0.5 ? 'kpi__ic--warn' : '') . '">' . icon($kic[$k[3]] ?? 'trend') . '</span></div><strong class="kpi__v">' . h(ot_fmt($k[2], $k[3])) . '</strong><div class="kpi__s">' . $sub . '</div>' . $bar . '</div>';
};
layout_head($lane ? OT_LANES[$lane][0] : 'Online team');
?>
<?php if ($tab === 'targets'): ?>
<div class="pagehead"><div><h1>Online team targets</h1><p class="muted">Monthly target for each role (SEO, video, graphic, order processing and social media have none). They scale to the days you are viewing. Leave blank for no target.</p></div><div class="pagehead__r"><a class="btn btn--ghost btn--sm" href="<?= h(url('onlineteam')) ?>">Back</a></div></div>
<form method="post"><?= csrf_field() ?><input type="hidden" name="action" value="targets"><?php $cur = ot_targets(); foreach (OT_LANES as $lk => $L): if (empty($TK[$lk])) { continue; } ?>
<section class="card"><div class="card__h"><h2><?= h($L[0]) ?></h2><span class="muted tiny"><?= h($L[1]) ?></span></div><div class="formrow"><?php foreach ($TK[$lk] ?? [] as $k => $lb): ?><label class="field"><span><?= h($lb) ?></span><input name="t[<?= h($k) ?>]" inputmode="decimal" value="<?= isset($cur[$k]) ? h((string)$cur[$k]) : '' ?>"></label><?php endforeach; ?></div></section><?php endforeach; ?>
<p><button class="btn">Save targets</button></p></form>

<?php else: ?>
<?php $hr = (int)date('G'); $greet = $hr < 12 ? 'Good morning' : ($hr < 17 ? 'Good afternoon' : 'Good evening'); $first = explode(' ', trim((string)$me['name']))[0];
$heroK = $lane ? array_slice(ot_kpis($lane, $f, $t), 0, 3) : []; ?>
<section class="phero">
  <div class="phero__top">
    <div><span class="phero__eye"><?= h(fmt_date($today, true)) ?> · <?= h($P['label']) ?></span>
      <h1><?= $lane ? h(OT_LANES[$lane][0]) : 'Online sales team' ?></h1>
      <p><?= $lane ? h($greet . ', ' . $first . '. ' . OT_LANES[$lane][1] . '.') : h($greet . ', ' . $first . '. One dashboard for every role, filled in here each day.') ?></p></div>
    <div class="phero__a">
      <?php if ($lane && ($mayAll || count($myLanes) > 1)): ?><a class="btn btn--sm btn--ghost" href="<?= h(url('onlineteam')) ?>">All roles</a><?php endif; ?>
      <?php if ($lane && OT_LANES[$lane][2] && $mayAll): ?><a class="btn btn--sm btn--ghost" href="<?= h(url(OT_LANES[$lane][2])) ?>">Detailed dashboard</a><?php endif; ?>
      <?php if ($isAdm): ?><a class="btn btn--sm" href="<?= h(url('onlineteam', ['tab' => 'targets'])) ?>">Set targets</a><?php endif; ?>
    </div>
  </div>
  <?php if ($heroK): ?><div class="phero__stats"><?php foreach ($heroK as $i => $k): ?><div class="phero__st <?= $i === 0 ? 'is-gold' : '' ?>"><span><?= h($k[1]) ?></span><b><?= h(ot_fmt($k[2], $k[3])) ?></b><small><?= h($k[4]) ?></small></div><?php endforeach; ?></div><?php endif; ?>
</section>
<?php if ($lane): $tabsL = $mayAll ? array_keys(OT_LANES) : $myLanes; if (count($tabsL) > 1): ?>
<div class="pagehead__r" style="margin:-4px 0 14px;flex-wrap:wrap"><?php foreach ($tabsL as $ml): ?><a class="btn btn--sm <?= $ml === $lane ? '' : 'btn--ghost' ?>" href="<?= h(url('onlineteam', ['lane' => $ml, 'range' => $P['key'], 'month' => $P['month']])) ?>"><?= h(OT_LANES[$ml][0]) ?></a><?php endforeach; ?></div><?php endif; endif; ?>
<div style="margin:0 0 14px"><?= period_bar('onlineteam', $P, $lane ? ['lane' => $lane] : []) ?></div>

<?php if ($lane === ''): ?>
<?php $nFill = 0; $wl = $pdo->prepare('SELECT COUNT(*) n, COALESCE(SUM(hours),0) h FROM ot_work WHERE day BETWEEN ? AND ?'); $wl->execute([$f, $t]); $wl = $wl->fetch();
$hubLanes = $mayAll ? array_keys(OT_LANES) : $myLanes; foreach ($hubLanes as $lk) { if (ot_filled_today($lk)) { $nFill++; } } ?>
<div class="kpis kpis--3">
  <?= $kpiHtml(['fill', 'Roles filled today', (float)$nFill, 'int', 'out of ' . count($hubLanes) . ($mayAll ? ' roles' : ' of your dashboards'), null]) ?>
  <?= $kpiHtml(['wl', 'Work lines logged', (float)$wl['n'], 'int', h($P['label']), null]) ?>
  <?= $kpiHtml(['hr', 'Hours logged', (float)$wl['h'], 'int', 'design, video, SEO and more', null]) ?>
</div>
<section class="card"><div class="card__h"><h2><?= $mayAll ? 'All roles' : 'My dashboards' ?></h2><span class="muted tiny"><?= h($P['label']) ?> · click one to open it</span></div>
<div class="tblwrap"><table class="tbl"><thead><tr><th>Role</th><th>Who</th><th>Today</th><th colspan="4">Key numbers</th></tr></thead><tbody>
<?php foreach (OT_LANES as $lk => $L): if (!$mayAll && !in_array($lk, $myLanes, true)) { continue; } $kp = ot_kpis($lk, $f, $t); $pp = ot_lane_people($lk); $fl = ot_filled_today($lk); ?>
<tr><td><strong><a href="<?= h(url('onlineteam', ['lane' => $lk, 'range' => $P['key'], 'month' => $P['month']])) ?>"><?= h($L[0]) ?></a></strong><br><span class="muted tiny"><?= h($L[1]) ?></span></td>
<td><?= $pp ? h(implode(', ', array_column($pp, 'name'))) : '<span class="muted">No one assigned</span>' ?></td>
<td><span class="chip <?= $fl ? '' : 'chip--warn' ?>"><?= $fl ? 'Filled' : 'Not filled' ?></span></td>
<?php foreach (array_slice($kp, 0, 4) as $k): ?><td><span class="muted tiny"><?= h($k[1]) ?></span><br><strong><?= h(ot_fmt($k[2], $k[3])) ?></strong></td><?php endforeach; for ($i = count(array_slice($kp, 0, 4)); $i < 4; $i++) { echo '<td></td>'; } ?></tr>
<?php endforeach; ?></tbody></table></div></section>

<?php else: $kp = ot_kpis($lane, $f, $t); [$sl, $ser] = ot_series($lane, $f, $t); $pp = ot_lane_people($lane); $LG = OT_LOG[$lane]; $ed = valid_date((string)($_GET['ed'] ?? '')) ? (string)$_GET['ed'] : $today;
$bt = $pdo->prepare('SELECT c1, COUNT(*) n, SUM(qty) q, SUM(hours) h FROM ot_work WHERE lane = ? AND day BETWEEN ? AND ? GROUP BY c1 ORDER BY n DESC'); $bt->execute([$lane, $f, $t]); $bt = $bt->fetchAll();
$bs = $pdo->prepare('SELECT status, COUNT(*) n FROM ot_work WHERE lane = ? AND day BETWEEN ? AND ? GROUP BY status'); $bs->execute([$lane, $f, $t]); $bs = $bs->fetchAll();
$pctK = array_values(array_filter($kp, fn($k) => $k[3] === 'pct'));
?>
<?php $kpRest = array_slice($kp, 3); if ($kpRest): ?><div class="kpis kpis--4"><?php foreach ($kpRest as $k) { echo $kpiHtml($k); } ?></div><?php endif; ?>

<div class="chgrid chgrid--2">
  <section class="card"><div class="card__h"><h2><?= h($sl) ?> by day</h2><span class="muted tiny"><?= h($P['label']) ?></span></div>
    <?php if ($ser): ksort($ser); $lb = []; $vv = []; foreach ($ser as $d => $v) { $lb[] = date('j M', strtotime($d)); $vv[] = (float)$v; } echo ch_combo($lb, [['name' => $sl, 'values' => $vv, 'color' => CH_PAL[0]]], [], ['fmt' => fn($v) => number_format((float)$v), 'label' => $sl . ' by day']); else: ?><p class="muted">Nothing filled in for this period yet. Add numbers or work below.</p><?php endif; ?></section>
  <section class="card"><div class="card__h"><h2>Work by <?= h(strtolower($LG['c1'][0])) ?></h2><span class="muted tiny">from the work log</span></div>
    <?php if ($bt): $pal = CH_PAL; $parts = []; foreach ($bt as $i => $r) { $parts[] = [$r['c1'], (int)$r['n'], $pal[$i % count($pal)]]; } echo ch_donut($parts, (string)array_sum(array_column($bt, 'n')), 'work lines'); else: ?><p class="muted">No work added in this period yet.</p><?php endif; ?></section>
</div>
<?php if ($pctK || $bs): ?><div class="chgrid">
<?php foreach (array_slice($pctK, 0, 2) as $k): ?><section class="card"><div class="card__h"><h2><?= h($k[1]) ?></h2></div><div class="gauges" style="grid-template-columns:1fr"><?= ch_gauge($k[2], 100, ot_fmt($k[2], 'pct'), $k[4] ?: 'for the period', []) ?></div></section><?php endforeach; ?>
<?php if ($bs): $doneS = $LG['done']; $nd = 0; $no = 0; foreach ($bs as $r) { in_array($r['status'], $doneS, true) ? $nd += $r['n'] : $no += $r['n']; } ?>
<section class="card"><div class="card__h"><h2>Finished work</h2></div><div class="gauges" style="grid-template-columns:1fr"><?= ch_gauge($nd + $no > 0 ? $nd * 100 / ($nd + $no) : 0, 100, ($nd + $no > 0 ? round($nd * 100 / ($nd + $no)) : 0) . '%', $nd . ' finished, ' . $no . ' still open', ['bad' => 30, 'warn' => 60]) ?></div></section><?php endif; ?>
</div><?php endif; ?>

<?php if (!empty(OT_LEDGERS[$lane]) && $canFill($lane)): $leds = OT_LEDGERS[$lane]; $led = (string)($_GET['led'] ?? ''); if (!isset($leds[$led])) { $led = (string)array_key_first($leds); } $LD = $leds[$led];
$q = trim((string)($_GET['q'] ?? '')); $editId = (int)($_GET['edit'] ?? 0); $erow = $editId ? ot_led_get($lane, $led, $editId) : null;
$ledRows = ot_led_rows($lane, $led, $me, $mayAll, $f, $t, $q);
$paused = ot_lane_kinds($lane) && ot_sheet_paused(ot_lane_kinds($lane)[0]);
$whoList = $isAdm ? ($pp ?: $pdo->query("SELECT id, name FROM users WHERE active = 1 AND role = 'employee' ORDER BY name")->fetchAll()) : [];
$needsWho = in_array($LD['table'], ['sales_orders', 'sales_calls', 'cr_log', 'gw_log'], true); ?>
<section class="card ent"><div class="card__h"><h2>Sheet entry</h2><span class="muted tiny">every column of the sheet · saved straight into the dashboards</span></div>
<div class="ent-tabs"><?php foreach ($leds as $lk2 => $L2): ?><a class="ent-tab <?= $lk2 === $led ? 'on' : '' ?>" href="<?= h(url('onlineteam', ['lane' => $lane, 'led' => $lk2, 'range' => $P['key'], 'month' => $P['month']])) ?>"><?= h($L2['label']) ?></a><?php endforeach; ?></div>
<form method="post" class="ent-form"><?= csrf_field() ?><input type="hidden" name="action" value="led_save"><input type="hidden" name="led" value="<?= h($led) ?>"><input type="hidden" name="rid" value="<?= $erow ? (int)$erow['_id'] : 0 ?>">
<?php $fdraw = function (array $fd) use ($erow, $today) { [$c, $lb, $ty] = $fd; $opts = $fd[3] ?? []; $req = !empty($fd[4]); $val = $erow[$c] ?? ($ty === 'date' && $req ? $today : ''); if ($ty === 'bool') { $val = $erow ? (int)$erow[$c] : ($c === 'connected' ? 1 : 0); } ?>
<label class="field <?= $ty === 'long' ? 'ent-w2' : '' ?>"><span><?= h($lb) ?><?= $req ? ' *' : '' ?></span>
<?php if ($ty === 'sel'): ?><select name="<?= h($c) ?>" data-pv="<?= h($c) ?>"><?php foreach ($opts as $o): ?><option value="<?= h($o) ?>" <?= (string)$val === (string)$o ? 'selected' : '' ?>><?= h($o === '' ? '(none)' : $o) ?></option><?php endforeach; ?></select>
<?php elseif ($ty === 'bool'): ?><select name="<?= h($c) ?>"><option value="1" <?= $val ? 'selected' : '' ?>>Yes</option><option value="0" <?= $val ? '' : 'selected' ?>>No</option></select>
<?php elseif ($ty === 'date'): ?><input type="date" name="<?= h($c) ?>" data-pv="<?= h($c) ?>" value="<?= h((string)$val) ?>"<?= $req ? ' required' : '' ?>>
<?php elseif ($ty === 'num' || $ty === 'int'): ?><input name="<?= h($c) ?>" data-pv="<?= h($c) ?>" inputmode="decimal" placeholder="0" value="<?= $val !== '' && (float)$val != 0 ? h((string)(float)$val) : '' ?>"<?= $req ? ' required' : '' ?>>
<?php else: ?><input name="<?= h($c) ?>" data-pv="<?= h($c) ?>" value="<?= h((string)$val) ?>" maxlength="<?= $ty === 'long' ? 600 : 200 ?>"<?= $req ? ' required' : '' ?>><?php endif; ?></label>
<?php };
$grpA = []; $grpB = []; foreach ($LD['fields'] as $fd) { if (in_array($fd[2], ['num', 'int'], true)) { $grpB[] = $fd; } else { $grpA[] = $fd; } }
$pvAmt = $grpB[0] ?? null; $pvRows = array_slice($grpA, 0, 4); ?>
<div class="ent-split"><div class="ent-fm">
<div class="ent-grp"><h3>Details</h3><div class="ent-grid"><?php foreach ($grpA as $fd) { $fdraw($fd); } ?>
<?php if ($needsWho && $whoList && !$erow): ?><label class="field"><span>For person</span><select name="who"><?php foreach ($whoList as $wu): ?><option value="<?= (int)$wu['id'] ?>"><?= h($wu['name']) ?></option><?php endforeach; ?></select></label><?php endif; ?></div></div>
<?php if ($grpB): ?><div class="ent-grp"><h3>Numbers</h3><div class="ent-grid"><?php foreach ($grpB as $fd) { $fdraw($fd); } ?></div></div><?php endif; ?>
</div>
<aside class="ent-pv"><span class="ent-pvt"><?= $erow ? 'Editing this row' : 'Entry preview' ?></span>
<?php if ($pvAmt): ?><b class="ent-amt" data-pvamt="<?= h($pvAmt[0]) ?>"><?= h($pvAmt[1]) ?>: 0</b><?php endif; ?>
<?php foreach ($pvRows as $fd): ?><div class="ent-ln"><span><?= h($fd[1]) ?></span><em data-pvout="<?= h($fd[0]) ?>">-</em></div><?php endforeach; ?>
<button class="btn ent-wide"><?= $erow ? 'Save changes' : 'Add row' ?></button>
<?php if ($erow): ?><a class="btn btn--ghost ent-wide" href="<?= h(url('onlineteam', ['lane' => $lane, 'led' => $led])) ?>">Cancel</a><?php endif; ?></aside></div></form>
<form method="get" class="ent-search"><input type="hidden" name="p" value="onlineteam"><input type="hidden" name="lane" value="<?= h($lane) ?>"><input type="hidden" name="led" value="<?= h($led) ?>"><input type="hidden" name="range" value="<?= h($P['key']) ?>"><input type="hidden" name="month" value="<?= h($P['month']) ?>"><input name="q" value="<?= h($q) ?>" placeholder="Search this sheet" style="max-width:260px"><button class="btn btn--sm btn--ghost">Search</button><span class="muted tiny" style="align-self:center"><?= count($ledRows) ?> rows<?= isset($LD['date']) ? ' · ' . h($P['label']) : ' · latest 200' ?></span></form>
<div class="tblwrap"><table class="tbl"><thead><tr><?php foreach ($LD['fields'] as $fd): ?><th class="<?= in_array($fd[2], ['num', 'int'], true) ? 'r' : '' ?>"><?= h($fd[1]) ?></th><?php endforeach; ?><th></th></tr></thead><tbody>
<?php foreach ($ledRows as $r): ?><tr><?php foreach ($LD['fields'] as $fd): [$c, , $ty] = $fd; $x = $r[$c] ?? ''; ?><td class="<?= in_array($ty, ['num', 'int'], true) ? 'r' : '' ?>" style="<?= in_array($ty, ['long', 'text'], true) ? 'white-space:normal;max-width:240px' : '' ?>"><?php
 if ($ty === 'bool') { echo $x ? 'Yes' : 'No'; } elseif ($ty === 'num' || $ty === 'int') { echo (float)$x != 0 ? h(number_format((float)$x, 2, '.', ',')) : '-'; } elseif ($ty === 'url') { echo $x !== '' ? '<a href="' . h((string)$x) . '" target="_blank" rel="noopener noreferrer">Open</a>' : ''; } else { echo h((string)$x); } ?></td><?php endforeach; ?>
<td style="white-space:nowrap"><a class="btn btn--sm btn--ghost" href="<?= h(url('onlineteam', ['lane' => $lane, 'led' => $led, 'edit' => $r['_id'], 'range' => $P['key'], 'month' => $P['month']])) ?>">Edit</a>
<form method="post" style="display:inline" data-confirm-submit="Remove this row?"><?= csrf_field() ?><input type="hidden" name="action" value="led_del"><input type="hidden" name="led" value="<?= h($led) ?>"><input type="hidden" name="rid" value="<?= (int)$r['_id'] ?>"><button class="btn btn--sm btn--ghost">Remove</button></form></td></tr>
<?php endforeach; if (!$ledRows): ?><tr><td colspan="<?= count($LD['fields']) + 1 ?>" class="muted">No rows yet. Add the first one above.</td></tr><?php endif; ?></tbody></table></div></section>
<?php endif; ?>

<?php if ($isAdm): $assigned = ot_assigned($lane); $emps = $pdo->query("SELECT id, name, designation FROM users WHERE active = 1 AND role IN ('employee','admin') ORDER BY name")->fetchAll(); $kinds = ot_lane_kinds($lane); ?>
<section class="card"><div class="card__h"><h2>Assign this dashboard</h2><span class="muted tiny">tick the people who fill it · people with a matching designation are included automatically</span></div>
<form method="post"><?= csrf_field() ?><input type="hidden" name="action" value="assign"><div class="formrow" style="gap:8px 18px"><?php foreach ($emps as $em): ?><label style="display:inline-flex;gap:8px;align-items:center"><input type="checkbox" name="people[]" value="<?= (int)$em['id'] ?>" <?= in_array((int)$em['id'], $assigned, true) ? 'checked' : '' ?> style="width:auto;min-height:0"><?= h($em['name']) ?><?= $em['designation'] ? ' <span class="muted tiny">' . h($em['designation']) . '</span>' : '' ?></label><?php endforeach; ?></div><p style="margin:14px 0 0"><button class="btn btn--sm">Save people</button></p></form>
</section>
<?php endif; ?>

<?php if ($canFill($lane)): ?>
<section class="card"><div class="card__h"><h2>Add work</h2><span class="muted tiny">one line for each piece of work · paste the link so everyone can open it</span></div>
<form method="post"><?= csrf_field() ?><input type="hidden" name="action" value="work_add"><div class="formrow">
<label class="field"><span>Day</span><input type="date" name="day" value="<?= h($ed) ?>" max="<?= h($today) ?>"></label>
<label class="field grow"><span><?= h($LG['title']) ?></span><input name="title" maxlength="160" required></label>
<label class="field grow"><span><?= h($LG['link']) ?></span><input name="link" placeholder="https://"></label></div>
<div class="formrow" style="margin-top:12px">
<label class="field"><span><?= h($LG['c1'][0]) ?></span><select name="c1"><?php foreach ($LG['c1'][1] as $o): ?><option><?= h($o) ?></option><?php endforeach; ?></select></label>
<label class="field"><span><?= h($LG['c2'][0]) ?></span><select name="c2"><?php foreach ($LG['c2'][1] as $o): ?><option><?= h($o) ?></option><?php endforeach; ?></select></label>
<label class="field"><span>Status</span><select name="status"><?php foreach ($LG['status'] as $o): ?><option><?= h($o) ?></option><?php endforeach; ?></select></label>
<label class="field"><span><?= h($LG['qty']) ?></span><input name="qty" inputmode="decimal" value="1"></label>
<?php if ($LG['hours']): ?><label class="field"><span>Hours spent</span><input name="hours" inputmode="decimal"></label><?php endif; ?>
<?php foreach ($LG['n'] as $i => $lb): ?><label class="field"><span><?= h($lb) ?></span><input name="n<?= $i + 1 ?>" inputmode="decimal"></label><?php endforeach; ?></div>
<div class="formrow" style="margin-top:12px"><label class="field grow"><span>Note (optional)</span><input name="note" maxlength="300"></label><button class="btn">Add work</button></div></form></section>
<?php endif; ?>

<?php $wk = $pdo->prepare('SELECT w.*, u.name who FROM ot_work w JOIN users u ON u.id = w.user_id WHERE w.lane = ? AND w.day BETWEEN ? AND ? ORDER BY w.day DESC, w.id DESC LIMIT 80'); $wk->execute([$lane, $f, $t]); $wk = $wk->fetchAll(); ?>
<section class="card"><div class="card__h"><h2>Work log</h2><span class="muted tiny"><?= h($P['label']) ?> · latest 80 lines</span></div><?php if (!$wk): ?><p class="muted">No work added in this period yet.</p><?php else: ?><div class="tblwrap"><table class="tbl"><thead><tr><th>Day</th><th>Who</th><th><?= h($LG['title']) ?></th><th><?= h($LG['c1'][0]) ?></th><th><?= h($LG['c2'][0]) ?></th><th>Status</th><th class="r"><?= h($LG['qty']) ?></th><?php if ($LG['hours']): ?><th class="r">Hours</th><?php endif; ?><?php foreach ($LG['n'] as $lb): ?><th class="r"><?= h($lb) ?></th><?php endforeach; ?><th></th></tr></thead><tbody>
<?php foreach ($wk as $w): $own = $isAdm || (int)$w['user_id'] === (int)$me['id']; $isDone = in_array($w['status'], $LG['done'], true); ?><tr><td><?= h(fmt_date($w['day'])) ?></td><td><?= h($w['who']) ?></td><td style="white-space:normal;min-width:220px"><strong><?= h($w['title']) ?></strong><?php if ($w['link']): ?><br><a href="<?= h($w['link']) ?>" target="_blank" rel="noopener noreferrer">Open link</a><?php endif; ?><?= $w['note'] ? '<br><span class="muted tiny">' . h($w['note']) . '</span>' : '' ?></td><td><?= h($w['c1']) ?></td><td><?= h($w['c2']) ?></td>
<td><?php if ($own): ?><form method="post"><?= csrf_field() ?><input type="hidden" name="action" value="work_status"><input type="hidden" name="id" value="<?= (int)$w['id'] ?>"><select name="status" data-autosubmit><?php foreach ($LG['status'] as $o): ?><option <?= $o === $w['status'] ? 'selected' : '' ?>><?= h($o) ?></option><?php endforeach; ?></select></form><?php else: ?><span class="chip <?= $isDone ? '' : 'chip--warn' ?>"><?= h($w['status']) ?></span><?php endif; ?></td>
<td class="r"><?= h((string)(float)$w['qty']) ?></td><?php if ($LG['hours']): ?><td class="r"><?= (float)$w['hours'] ?: '-' ?></td><?php endif; ?><?php foreach ($LG['n'] as $i => $lb): $nv = (float)$w['n' . ($i + 1)]; ?><td class="r"><?= $nv ? h(number_format($nv)) : '-' ?></td><?php endforeach; ?>
<td><?php if ($own): ?><form method="post" data-confirm-submit="Remove this line?"><?= csrf_field() ?><input type="hidden" name="action" value="work_del"><input type="hidden" name="id" value="<?= (int)$w['id'] ?>"><button class="btn btn--sm btn--ghost">Remove</button></form><?php endif; ?></td></tr><?php endforeach; ?></tbody></table></div><?php endif; ?></section>

<?php if ($canFill($lane) && ($lane === 'market' || !empty(OT_FIELDS[$lane]))): ?>
<section class="card"><div class="card__h"><h2>Daily numbers</h2><span class="muted tiny">a number you type replaces the sheet figure for that day · leave empty to keep what is there</span></div>
<form method="post"><?= csrf_field() ?><input type="hidden" name="action" value="numbers"><div class="formrow"><label class="field"><span>Day</span><input type="date" name="day" value="<?= h($ed) ?>" max="<?= h($today) ?>"></label></div>
<?php if ($lane === 'market'): $ex = $pdo->prepare('SELECT * FROM ecom_daily WHERE day = ?'); $ex->execute([$ed]); $ex = array_column($ex->fetchAll(), null, 'platform'); ?>
<div class="tblwrap" style="margin-top:12px"><table class="tbl"><thead><tr><th>Platform</th><?php foreach (OT_MARKET_FIELDS as $lb): ?><th><?= h($lb) ?></th><?php endforeach; ?></tr></thead><tbody>
<?php foreach (ECOM_PLATFORMS as $pk => $pv): ?><tr><td><strong><?= h($pv[0]) ?></strong></td><?php foreach (OT_MARKET_FIELDS as $fk => $lb): $cv = isset($ex[$pk]) ? (float)$ex[$pk][$fk] : null; ?><td><input name="mk[<?= h($pk) ?>][<?= h($fk) ?>]" inputmode="decimal" style="width:110px" value="<?= $cv !== null ? h((string)$cv) : '' ?>"></td><?php endforeach; ?></tr><?php endforeach; ?></tbody></table></div>
<?php else: $cu = $pdo->prepare('SELECT k, SUM(v) v FROM okpi_log WHERE day = ? AND user_id = ? GROUP BY k'); $cu->execute([$ed, (int)$me['id']]); $cur = []; foreach ($cu->fetchAll() as $cr) { if (strncmp($cr['k'], $lane . ':', strlen($lane) + 1) === 0) { $cur[substr($cr['k'], strlen($lane) + 1)] = $cr['v']; } } ?>
<div class="formrow" style="margin-top:12px"><?php foreach (OT_FIELDS[$lane] as $k => [$lb, $kd]): ?><label class="field"><span><?= h($lb) ?></span><input name="v[<?= h($k) ?>]" inputmode="decimal" value="<?= isset($cur[$k]) ? h((string)(float)$cur[$k]) : '' ?>"></label><?php endforeach; ?></div>
<?php endif; ?>
<p style="margin:14px 0 0"><button class="btn">Save numbers</button></p></form></section><?php endif; ?>

<?php if ($lane === 'market'): $rows = $pdo->prepare('SELECT platform, SUM(sales) s, SUM(orders) o, SUM(units) u, SUM(spend) sp FROM ecom_daily WHERE day BETWEEN ? AND ? GROUP BY platform ORDER BY s DESC'); $rows->execute([$f, $t]); $rows = $rows->fetchAll(); $tot = array_sum(array_column($rows, 's')); ?>
<section class="card"><div class="card__h"><h2>By platform</h2></div><div class="tblwrap"><table class="tbl"><thead><tr><th>Platform</th><th class="r">Sales</th><th class="r">Share</th><th class="r">Orders</th><th class="r">Units</th><th class="r">Ad spend</th><th class="r">Return</th></tr></thead><tbody><?php foreach ($rows as $r): ?><tr><td><strong><?= h(ECOM_PLATFORMS[$r['platform']][0] ?? $r['platform']) ?></strong></td><td class="r"><?= h(ot_fmt((float)$r['s'], 'money')) ?></td><td class="r"><?= $tot > 0 ? round($r['s'] * 100 / $tot) . '%' : '-' ?></td><td class="r"><?= (int)$r['o'] ?></td><td class="r"><?= (int)$r['u'] ?></td><td class="r"><?= h(ot_fmt((float)$r['sp'], 'money')) ?></td><td class="r"><?= $r['sp'] > 0 ? round($r['s'] / $r['sp'], 2) . 'x' : '-' ?></td></tr><?php endforeach; if (!$rows): ?><tr><td colspan="7" class="muted">No platform data in this period.</td></tr><?php endif; ?></tbody></table></div></section>
<?php elseif ($lane === 'influ'): $rows = $pdo->prepare("SELECT o.code, COALESCE(NULLIF(c.name,''), NULLIF(c.disp,''), o.code) who, COUNT(*) n, SUM(o.amount) s FROM inf_order o LEFT JOIN inf_code c ON c.code = o.code WHERE o.kind = 'sale' AND o.day BETWEEN ? AND ? GROUP BY o.code ORDER BY s DESC LIMIT 15"); $rows->execute([$f, $t]); $rows = $rows->fetchAll(); if ($rows): ?>
<section class="card"><div class="card__h"><h2>Top codes</h2></div><div class="tblwrap"><table class="tbl"><thead><tr><th>Code</th><th>Influencer or affiliate</th><th class="r">Orders</th><th class="r">Sales</th></tr></thead><tbody><?php foreach ($rows as $r): ?><tr><td><?= h($r['code']) ?></td><td><?= h($r['who']) ?></td><td class="r"><?= (int)$r['n'] ?></td><td class="r"><?= h(ot_fmt((float)$r['s'], 'money')) ?></td></tr><?php endforeach; ?></tbody></table></div></section><?php endif; ?>
<?php endif; ?>
<?php if ($pp): ?><section class="card"><div class="card__h"><h2>Who does this</h2></div><p><?= h(implode(', ', array_map(fn($u) => $u['name'] . ' (' . ($u['designation'] ?: 'Team') . ')', $pp))) ?></p></section><?php endif; ?>
<?php endif; ?>
<?php endif; ?>
<?php layout_foot();
