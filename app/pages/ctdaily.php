<?php
defined('DD') or exit;
/* Calling team daily numbers, per caller per day: what they filled on their Daily report, or the figures worked out from their call log. */
$pdo = db(); $today = today();
$to = valid_date($_GET['to'] ?? '') ? (string)$_GET['to'] : $today;
$from = valid_date($_GET['from'] ?? '') ? (string)$_GET['from'] : add_days($to, -6);
if ($from > $to) { [$from, $to] = [$to, $from]; }
if ((strtotime($to) - strtotime($from)) / 86400 > 92) { $from = add_days($to, -92); }
$uid = []; foreach ($pdo->query("SELECT * FROM users WHERE active = 1")->fetchAll() as $u) { $p = ct_person_for($u); if ($p !== '' && !isset($uid[$p])) { $uid[$p] = (int)$u['id']; } }
$callers = ct_callers(); $rows = []; $tot = array_fill_keys(['calls', 'picked', 'interested', 'orders', 'revenue', 'due_total', 'due_done'], 0);
for ($d = $to; $d >= $from; $d = add_days($d, -1)) {
    if (!is_working_day($d)) { continue; }
    foreach ($callers as $c) {
        $n = ct_daily_numbers($c, $d, $uid[$c] ?? null);
        if (!$n['calls'] && !$n['revenue'] && !$n['orders']) { $rows[] = ['day' => $d, 'p' => $c, 'n' => null]; continue; }
        $rows[] = ['day' => $d, 'p' => $c, 'n' => $n];
        foreach ($tot as $k => $_) { $tot[$k] += $n[$k]; }
    }
}
layout_head('Calling daily numbers');
?>
<div class="pagehead"><div><h1>Calling daily numbers</h1><p class="muted">Worked out automatically from each caller's Daily call sheet and proformas. Nobody types these numbers.</p></div></div>
<form method="get" class="card" style="display:flex;gap:10px;align-items:end;flex-wrap:wrap;margin-bottom:12px"><input type="hidden" name="p" value="ctdaily">
  <label class="field"><span>From</span><input type="date" name="from" value="<?= h($from) ?>"></label><label class="field"><span>To</span><input type="date" name="to" value="<?= h($to) ?>" max="<?= h($today) ?>"></label><button class="btn" type="submit">Show</button></form>
<div class="card" style="overflow-x:auto"><table class="tbl" style="width:100%"><thead><tr><th>Date</th><th>Caller</th><th>Calls</th><th>Picked up</th><th>Interested</th><th>Converted</th><th>Revenue (Rs.)</th><th>Follow-ups due</th><th>Done</th><th>Source</th></tr></thead><tbody>
<?php foreach ($rows as $r): $n = $r['n']; ?><tr><td><?= h(fmt_date($r['day'])) ?></td><td><?= h($r['p']) ?></td>
<?php if (!$n): ?><td colspan="8" class="muted">Nothing filled</td><?php else: ?><td><?= $n['calls'] ?></td><td><?= $n['picked'] ?></td><td><?= $n['interested'] ?></td><td><?= $n['orders'] ?></td><td><?= number_format($n['revenue']) ?></td><td><?= $n['due_total'] ?></td><td><?= $n['due_done'] ?></td><td>Auto<?= $n['note'] !== '' ? ' · ' . h($n['note']) : '' ?></td><?php endif; ?></tr>
<?php endforeach; ?></tbody>
<tfoot><tr><th colspan="2">Total</th><th><?= $tot['calls'] ?></th><th><?= $tot['picked'] ?></th><th><?= $tot['interested'] ?></th><th><?= $tot['orders'] ?></th><th><?= number_format($tot['revenue']) ?></th><th><?= $tot['due_total'] ?></th><th><?= $tot['due_done'] ?></th><th></th></tr></tfoot></table></div>
<div class="card" style="margin-top:12px"><h3 style="margin-top:0">By customer type, <?= h(fmt_date($from)) ?> to <?= h(fmt_date($to)) ?></h3><?= ct_matrix_html(ct_matrix(null, $from, $to)) ?></div>
<?php layout_foot();
