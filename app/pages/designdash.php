<?php
defined('DD') or exit;
/* Graphic designers: daily work trackers (Date, Task, Status) read from each designer's Google Sheet. */
$pdo = db(); $today = today();
$names = array_column(GW_SHEETS, 0);
$who = (string)($_GET['who'] ?? 'all'); if ($who !== 'all' && !in_array($who, $names, true)) { $who = 'all'; }
$P = period_pick(); [$f, $t] = [$P['from'], min($P['to'], $today)];
$sel = $who === 'all' ? $names : [$who];
$st = $pdo->prepare('SELECT * FROM gw_log WHERE day >= ? AND day <= ? ORDER BY day DESC, person, rown');
$st->execute([$f, $t]); $all = $st->fetchAll();
$rows = array_values(array_filter($all, fn($r) => in_array($r['person'], $sel, true)));
$openSt = $pdo->query("SELECT * FROM gw_log WHERE status != 'Done' ORDER BY day DESC");
$open = array_values(array_filter($openSt->fetchAll(), fn($r) => in_array($r['person'], $sel, true)));
$meta = $pdo->query("SELECT label, last_run, last_ok, last_msg FROM gsync_links WHERE kind = 'worklog' ORDER BY id")->fetchAll();
$latest = ''; foreach ($meta as $m) { if ($m['last_ok'] && $m['last_run'] > $latest) { $latest = $m['last_run']; } }
$done = array_values(array_filter($rows, fn($r) => $r['status'] === 'Done'));
$days = array_unique(array_column($rows, 'day'));
$wd = 0; for ($d = $f; $d <= $t; $d = add_days($d, 1)) { if (is_working_day($d)) { $wd++; } }
$hrs = array_sum(array_map(fn($r) => (float)$r['hours'], $rows));
$cats = []; foreach ($done as $r) { $cats[$r['cat']] = ($cats[$r['cat']] ?? 0) + 1; } arsort($cats);
$kpi = fn(string $l, string $v, string $s = '', string $ic = 'trend', string $cls = '') => '<div class="kpi"><div class="kpi__top"><span class="kpi__l">' . h($l) . '</span><span class="kpi__ic ' . $cls . '">' . icon($ic) . '</span></div><strong class="kpi__v">' . $v . '</strong><span class="kpi__s">' . $s . '</span></div>';
$fill = gw_fill_status();
$keepP = ['range' => $_GET['range'] ?? null, 'from' => $_GET['from'] ?? null, 'to' => $_GET['to'] ?? null, 'month' => $_GET['month'] ?? null];
layout_head('Graphic designers');
?>
<div class="pagehead">
  <div><h1>Graphic designers</h1><p class="muted">Tasks finished each day from the designers' own sheets · <?= h($P['label']) ?><?= $latest !== '' ? ' · sheets read ' . h(fmt_date(substr($latest, 0, 10))) . ' ' . h(substr($latest, 11, 5)) : '' ?></p></div>
  <div class="pagehead__r">
    <a class="btn btn--sm <?= $who === 'all' ? '' : 'btn--ghost' ?>" href="<?= h(url('designdash', array_filter(['who' => 'all'] + $keepP))) ?>">Everyone</a>
    <?php foreach ($names as $n): ?><a class="btn btn--sm <?= $who === $n ? '' : 'btn--ghost' ?>" href="<?= h(url('designdash', array_filter(['who' => $n] + $keepP))) ?>"><?= h($n) ?></a> <?php endforeach; ?>
    <?= period_bar('designdash', $P, ['who' => $who]) ?>
  </div>
</div>
<?php foreach ($meta as $m): if (!$m['last_ok'] && $m['last_msg'] !== ''): ?><p class="tiny" style="color:var(--bad,#c0392b)"><?= h($m['label']) ?>: <?= h($m['last_msg']) ?></p><?php endif; endforeach; ?>

<div class="kpis kpis--4">
  <?= $kpi('Tasks finished', (string)count($done), count($days) . ' of ' . $wd . ' working days with work', 'check', 'kpi__ic--ok') ?>
  <?= $kpi('Still in process', (string)count($open), $open ? 'not marked Done yet' : 'nothing pending', 'target', $open ? 'kpi__ic--warn' : '') ?>
  <?= $kpi('Avg tasks per day', $days ? number_format(count($done) / max(1, count($days)), 1) : '–', 'on days they filled the sheet', 'trend') ?>
  <?= $kpi('Meta ad creatives', (string)($cats['Meta ads'] ?? 0), 'statics and carousels for ads', 'bag') ?>
  <?= $kpi('Labels and packaging', (string)($cats['Labels and packaging'] ?? 0), 'labels, cans, packs', 'bag') ?>
  <?= $kpi('Print and offline', (string)($cats['Print and offline'] ?? 0), 'posters, standees, canopy', 'users') ?>
  <?= $kpi('Social posts', (string)($cats['Social posts'] ?? 0), 'carousels, posts, reels', 'users') ?>
  <?= $kpi('Hours logged', $hrs > 0 ? number_format($hrs, 1) . ' h' : '–', $hrs > 0 ? 'typed in the Hours column' : 'Hours column is empty', 'trend') ?>
</div>

<section class="card"><div class="card__h"><h2>Sheet filled?</h2><span class="muted tiny">last 7 days, working days only · today counts after 6 pm</span></div>
  <div class="tblwrap"><table class="tbl"><thead><tr><th>Designer</th><th>Today</th><th>Last day with work</th><th>Days with nothing entered</th><th></th></tr></thead><tbody>
  <?php foreach ($fill as $fs): ?><tr><td><strong><?= h($fs['person']) ?></strong></td>
    <td><?= $fs['today'] > 0 ? '<span class="chip">' . $fs['today'] . ' tasks</span>' : '<span class="chip chip--warn">Not filled</span>' ?></td>
    <td><?= $fs['last'] !== '' ? h(fmt_date($fs['last'])) : 'Never' ?></td>
    <td><?= $fs['missing'] ? '<span style="color:var(--bad,#c0392b)">' . h(implode(', ', array_map(fn($d) => date('D j M', strtotime($d)), $fs['missing']))) . '</span>' : '<span class="muted">None</span>' ?></td>
    <td class="tiny"><a href="<?= h($fs['sheet']) ?>" target="_blank" rel="noopener">Open sheet</a></td></tr><?php endforeach; ?></tbody></table></div>
  <p class="muted tiny" style="margin-top:8px">Each designer also sees a reminder on their own dashboard while days are missing.</p></section>

<?php if ($who === 'all'): ?>
<section class="card"><div class="card__h"><h2>By designer</h2><span class="muted tiny"><?= h($P['label']) ?></span></div>
  <div class="tblwrap"><table class="tbl"><thead><tr><th>Designer</th><th class="r">Finished</th><th class="r">In process</th><th class="r">Days worked</th><th class="r">Meta ads</th><th class="r hm">Labels</th><th class="r hm">Print</th><th class="r hm">Social</th><th class="r hm">Documents</th></tr></thead><tbody>
  <?php foreach ($names as $n):
    $mine = array_filter($rows, fn($r) => $r['person'] === $n); $md = array_filter($mine, fn($r) => $r['status'] === 'Done');
    $c = fn($k) => count(array_filter($md, fn($r) => $r['cat'] === $k)); ?>
    <tr><td><strong><a href="<?= h(url('designdash', array_filter(['who' => $n] + $keepP))) ?>"><?= h($n) ?></a></strong></td><td class="r"><?= count($md) ?></td><td class="r"><?= count(array_filter($open, fn($r) => $r['person'] === $n)) ?></td>
      <td class="r"><?= count(array_unique(array_column($mine, 'day'))) ?></td><td class="r"><?= $c('Meta ads') ?></td><td class="r hm"><?= $c('Labels and packaging') ?></td><td class="r hm"><?= $c('Print and offline') ?></td><td class="r hm"><?= $c('Social posts') ?></td><td class="r hm"><?= $c('Documents and brand') ?></td></tr>
  <?php endforeach; ?></tbody></table></div></section>
<?php endif; ?>

<section class="card"><div class="card__h"><h2>Date by date</h2><span class="muted tiny"><?= h($P['label']) ?> · every working day, what was done</span></div>
  <div class="tblwrap"><table class="tbl"><thead><tr><th>Date</th><?php foreach ($sel as $n): ?><th><?= h($n) ?></th><?php endforeach; ?><th class="r">Total</th></tr></thead><tbody>
  <?php $byDay = []; foreach ($rows as $r) { $byDay[$r['day']][$r['person']][] = $r; }
  $any = false;
  for ($d = $t; $d >= $f; $d = add_days($d, -1)):
    $wk = is_working_day($d); if (!$wk && empty($byDay[$d])) { continue; }
    $any = true; $tot = 0; foreach ($sel as $n) { $tot += count($byDay[$d][$n] ?? []); } ?>
    <tr><td><strong><?= h(date('D, j M', strtotime($d))) ?></strong></td>
    <?php foreach ($sel as $n): $its = $byDay[$d][$n] ?? []; ?>
      <td><?php if (!$its): ?><span class="chip chip--warn"><?= $d > $today || ($d === $today && date('H:i') < '18:00') ? '–' : 'Nothing entered' ?></span><?php else: foreach ($its as $r): ?><div class="tiny"><?= $r['status'] === 'Done' ? '✓' : '…' ?> <?= h(trim($r['task'])) ?><?= $r['hours'] > 0 ? ' · ' . h(rtrim(rtrim(number_format((float)$r['hours'], 1), '0'), '.')) . 'h' : '' ?></div><?php endforeach; endif; ?></td>
    <?php endforeach; ?>
    <td class="r"><strong><?= $tot ?></strong></td></tr>
  <?php endfor; if (!$any): ?><tr><td colspan="<?= count($sel) + 2 ?>" class="muted">No work in these dates.</td></tr><?php endif; ?></tbody></table></div></section>

<?php if ($cats): $mx = max($cats); ?>
<section class="card"><div class="card__h"><h2>What they made</h2><span class="muted tiny"><?= h($P['label']) ?> · finished tasks by kind</span></div><div class="hbars">
  <?php foreach ($cats as $k => $n): ?><div class="hbar hbar--w"><span class="hbar__l"><?= h($k) ?></span><span class="hbar__t"><i style="width:<?= round($n / $mx * 100) ?>%"></i></span><span class="hbar__v"><?= $n ?></span></div><?php endforeach; ?></div></section>
<?php endif; ?>

<?php if ($open): ?>
<section class="card"><div class="card__h"><h2>Still in process · <?= count($open) ?></h2></div>
  <div class="tblwrap"><table class="tbl"><thead><tr><th>Designer</th><th>Started</th><th>Task</th><th>Status</th></tr></thead><tbody>
  <?php foreach ($open as $r): ?><tr><td><?= h($r['person']) ?></td><td><?= h(fmt_date($r['day'])) ?></td><td><strong><?= h($r['task']) ?></strong></td><td><span class="chip"><?= h($r['status']) ?></span></td></tr><?php endforeach; ?></tbody></table></div></section>
<?php endif; ?>
<p class="muted tiny">Source: each designer's Work Tracker sheet (Date, Task, Status, optional Hours), read every 5 minutes. Kinds are worked out from the task name.</p>
<?php layout_foot();
