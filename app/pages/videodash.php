<?php
defined('DD') or exit;
/* Video editor dashboard: read from the editor's Google Sheet ("Log" tab). Delivered metrics follow the Delivered date inside the chosen dates. */
$pdo = db(); $today = today();
$q = fn(string $sql, array $a = []) => (function () use ($pdo, $sql, $a) { $st = $pdo->prepare($sql); $st->execute($a); return $st->fetchAll(); })();
$people = array_column($q('SELECT person FROM cr_log GROUP BY person ORDER BY person'), 'person');
$meta = $q("SELECT label, last_run, last_ok, last_msg, url FROM gsync_links WHERE kind = 'creative' ORDER BY id");
if (!$people) { foreach ($meta as $m) { $people[] = $m['label']; } }
$who = (string)($_GET['who'] ?? ($people[0] ?? 'Video Editor')); if (!in_array($who, $people, true)) { $who = $people[0] ?? 'Video Editor'; }
$P = period_pick(); [$f, $t] = [$P['from'], min($P['to'], $today)];
$pct = fn(float $v, float $tt) => $tt > 0 ? round($v / $tt * 100) : 0;
$kpi = fn(string $l, string $v, string $s = '', string $ic = 'trend', string $cls = '') => '<div class="kpi"><div class="kpi__top"><span class="kpi__l">' . h($l) . '</span><span class="kpi__ic ' . $cls . '">' . icon($ic) . '</span></div><strong class="kpi__v">' . $v . '</strong><span class="kpi__s">' . $s . '</span></div>';
$mine = null; foreach ($meta as $m) { if ($m['label'] === $who) { $mine = $m; } } if (!$mine && $meta) { $mine = $meta[0]; }
$latest = ''; foreach ($meta as $m) { if ($m['last_ok'] && $m['last_run'] > $latest) { $latest = $m['last_run']; } }

$rows = $q("SELECT * FROM cr_log WHERE person = ? ORDER BY CASE WHEN delivered = '' THEN 1 ELSE 0 END, delivered DESC, requested DESC, rown DESC", [$who]);
$dRows = array_values(array_filter($rows, fn($r) => $r['status'] === 'Done' && $r['delivered'] !== '' && $r['delivered'] >= $f && $r['delivered'] <= $t));
$open = array_values(array_filter($rows, fn($r) => $r['status'] !== 'Done'));
$reqIn = array_filter($rows, fn($r) => $r['requested'] !== '' && $r['requested'] >= $f && $r['requested'] <= $t);
$nDel = count($dRows);
$withDue = count(array_filter($dRows, fn($r) => $r['due'] !== ''));
$onTimeN = count(array_filter($dRows, fn($r) => $r['due'] !== '' && $r['delivered'] <= $r['due']));
$avg = fn(array $v) => $v ? array_sum($v) / count($v) : 0;
$rev = $avg(array_map(fn($r) => (float)$r['rev'], $dRows));
$turn = $avg(array_map(fn($r) => (float)max(0, (strtotime($r['delivered']) - strtotime($r['requested'])) / 86400), array_filter($dRows, fn($r) => $r['requested'] !== '')));
$hrsV = array_filter($dRows, fn($r) => $r['hours'] > 0); $hrs = $avg(array_map(fn($r) => (float)$r['hours'], $hrsV));
$hookV = array_filter($dRows, fn($r) => $r['hook'] > 0); $hook = $avg(array_map(fn($r) => (float)$r['hook'], $hookV));
$overdue = array_values(array_filter($open, fn($r) => $r['due'] !== '' && $r['due'] < $today));
$lastRow = $q('SELECT MAX(requested) r, MAX(delivered) d FROM cr_log WHERE person = ?', [$who])[0];
$lastEntry = max((string)$lastRow['r'], (string)$lastRow['d']);
$stale = $lastEntry === '' || $lastEntry < add_days($today, -3);

layout_head('Video editor');
?>
<div class="pagehead">
  <div><h1><?= h($who) ?></h1><p class="muted">Videos delivered, on-time delivery, revisions and hook rate · <?= h($P['label']) ?><?= $latest !== '' ? ' · sheet read ' . h(fmt_date(substr($latest, 0, 10))) . ' ' . h(substr($latest, 11, 5)) : '' ?></p></div>
  <div class="pagehead__r"><?php if (count($people) > 1): foreach ($people as $pp): ?><a class="btn btn--sm <?= $pp === $who ? '' : 'btn--ghost' ?>" href="<?= h(url('videodash', ['who' => $pp])) ?>"><?= h($pp) ?></a> <?php endforeach; endif; ?><?= period_bar('videodash', $P, ['who' => $who]) ?><?= $mine ? ' <a class="btn btn--sm btn--ghost" target="_blank" rel="noopener" href="' . h($mine['url']) . '">Open sheet</a>' : '' ?></div>
</div>
<?php foreach ($meta as $m): if (!$m['last_ok'] && $m['last_msg'] !== ''): ?><p class="tiny" style="color:var(--bad,#c0392b)"><?= h($m['label']) ?>: <?= h($m['last_msg']) ?></p><?php endif; endforeach; ?>
<?php if ($stale): ?><section class="card" style="border-left:4px solid var(--bad,#c0392b)"><p><strong>Sheet not updated.</strong> <?= $lastEntry === '' ? 'No videos are entered in the sheet yet.' : 'The last entry in the sheet is from ' . h(fmt_date($lastEntry)) . '.' ?> Add every request and delivery in the Log tab so this dashboard stays current.</p></section><?php endif; ?>

<div class="kpis kpis--4">
  <?= $kpi('Videos delivered', (string)$nDel, count($reqIn) . ' requested in these dates', 'check', 'kpi__ic--ok') ?>
  <?= $kpi('On-time delivery', $withDue ? $pct($onTimeN, $withDue) . '%' : '–', $withDue ? $onTimeN . ' of ' . $withDue . ' on or before the due date · aim 90%+' : 'no due dates in these deliveries', 'target', $withDue && $pct($onTimeN, $withDue) < 70 ? 'kpi__ic--warn' : 'kpi__ic--ok') ?>
  <?= $kpi('Avg revisions per video', $nDel ? number_format($rev, 1) : '–', 'lower is better · above 2 means the brief or first cut is off', 'trend', $rev > 2 ? 'kpi__ic--warn' : '') ?>
  <?= $kpi('Avg turnaround', $nDel ? number_format($turn, 1) . ' days' : '–', 'from requested to delivered', 'trend') ?>
  <?= $kpi('Hours per video', $hrsV ? number_format($hrs, 1) . ' h' : '–', 'editing hours on average', 'users') ?>
  <?= $kpi('Open videos', (string)count($open), count($overdue) . ' overdue', 'target', $overdue ? 'kpi__ic--warn' : '') ?>
  <?= $kpi('Avg hook rate', $hookV ? number_format($hook, 0) . '%' : '–', 'watched past 3 seconds on ads · aim 30%+', 'bag', $hookV && $hook < 30 ? 'kpi__ic--warn' : 'kpi__ic--ok') ?>
  <?= $kpi('Total length', $nDel ? number_format(array_sum(array_map(fn($r) => (int)$r['len'], $dRows)) / 60, 1) . ' min' : '–', 'of finished video in these dates', 'trend') ?>
</div>

<?php if ($open): ?>
<section class="card"><div class="card__h"><h2>Open videos · <?= count($open) ?></h2><span class="muted tiny">not finished yet</span></div>
  <div class="tblwrap"><table class="tbl"><thead><tr><th>Video</th><th>Type</th><th>Platform</th><th>Requested</th><th>Due</th><th>Status</th><th class="r hm">Revisions</th></tr></thead><tbody>
  <?php foreach ($open as $r): $od = $r['due'] !== '' && $r['due'] < $today; ?>
    <tr><td><strong><?= h($r['title']) ?></strong></td><td><?= h($r['type']) ?></td><td><?= h($r['platform']) ?></td><td><?= $r['requested'] !== '' ? h(fmt_date($r['requested'])) : '–' ?></td>
      <td><?= $r['due'] !== '' ? h(fmt_date($r['due'])) . ($od ? ' <span class="chip chip--warn">Overdue ' . (int)floor((strtotime($today) - strtotime($r['due'])) / 86400) . 'd</span>' : '') : '–' ?></td><td><span class="chip"><?= h($r['status']) ?></span></td><td class="r hm"><?= (int)$r['rev'] ?></td></tr>
  <?php endforeach; ?></tbody></table></div></section>
<?php endif; ?>

<section class="card"><div class="card__h"><h2>Delivered · <?= $nDel ?></h2><span class="muted tiny"><?= h($P['label']) ?> · by Delivered date</span></div>
  <div class="tblwrap"><table class="tbl"><thead><tr><th>Delivered</th><th>Video</th><th>Type</th><th>Platform</th><th class="r">Length</th><th>Due</th><th>On time?</th><th class="r">Revisions</th><th class="r">Hours</th><th class="r hm">Hook rate</th></tr></thead><tbody>
  <?php foreach ($dRows as $r): $late = $r['due'] !== '' && $r['delivered'] > $r['due']; ?>
    <tr><td><strong><?= h(fmt_date($r['delivered'])) ?></strong></td><td><?= h($r['title']) ?></td><td><?= h($r['type']) ?></td><td><?= h($r['platform']) ?></td><td class="r"><?= $r['len'] ? (int)$r['len'] . 's' : '–' ?></td>
      <td><?= $r['due'] !== '' ? h(fmt_date($r['due'])) : '–' ?></td><td><?= $r['due'] === '' ? '–' : ($late ? '<span class="chip chip--warn">Late ' . (int)floor((strtotime($r['delivered']) - strtotime($r['due'])) / 86400) . 'd</span>' : '<span class="chip">On time</span>') ?></td>
      <td class="r"><?= (int)$r['rev'] ?></td><td class="r"><?= $r['hours'] > 0 ? number_format((float)$r['hours'], 1) : '–' ?></td><td class="r hm"><?= $r['hook'] > 0 ? number_format((float)$r['hook'], 0) . '%' : '–' ?></td></tr>
  <?php endforeach; if (!$dRows): ?><tr><td colspan="10" class="muted">No videos delivered in these dates.</td></tr><?php endif; ?></tbody></table></div></section>

<?php
$by = function (string $key) use ($dRows) { $o = []; foreach ($dRows as $r) { $k = trim((string)$r[$key]) !== '' ? $r[$key] : 'Other'; $o[$k] = ($o[$k] ?? 0) + 1; } arsort($o); return $o; };
$byT = $by('type'); $byP = $by('platform');
if ($byT || $byP): ?>
<div class="chgrid chgrid--2">
  <?php foreach (['By type' => $byT, 'By platform' => $byP] as $lbl => $arr): if (!$arr) { continue; } $mx = max($arr); ?>
  <section class="card"><div class="card__h"><h2><?= h($lbl) ?></h2></div><div class="hbars"><?php foreach ($arr as $k => $n): ?><div class="hbar hbar--w"><span class="hbar__l"><?= h($k) ?></span><span class="hbar__t"><i style="width:<?= round($n / $mx * 100) ?>%"></i></span><span class="hbar__v"><?= $n ?></span></div><?php endforeach; ?></div></section>
  <?php endforeach; ?>
</div>
<?php endif; ?>
<p class="muted tiny">Source: the "Log" tab of the editor's Google Sheet, read every 5 minutes. Rows marked "(example)" are ignored. Delivered metrics count videos with status Done and a Delivered date inside the chosen dates.</p>
<?php layout_foot();
