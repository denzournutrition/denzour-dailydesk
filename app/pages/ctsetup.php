<?php
defined('DD') or exit;
/* Calling setup (admin / CEO): daily targets, WhatsApp templates, call script, moving leads between callers, do-not-call list. */
$pdo = db(); $me = user(); $today = today();
if (!in_array($me['role'] ?? '', ['admin', 'ceo'], true)) { http_response_code(403); layout_head('Not allowed'); echo '<div class="card"><h1>Not allowed</h1></div>'; layout_foot(); exit; }
$callers = ct_callers();
if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    csrf_verify();
    $a = (string)($_POST['action'] ?? '');
    if ($a === 'targets') {
        $t = [];
        foreach (array_merge(['*'], $callers) as $i => $c) { $k = 'm' . $i; $t[$c] = ['calls' => max(0, (int)($_POST["calls_$k"] ?? 0)), 'orders' => max(0, (int)($_POST["orders_$k"] ?? 0)), 'revenue' => max(0, (float)str_replace(',', '', (string)($_POST["revenue_$k"] ?? 0)))]; }
        set_setting('ct_targets', json_encode($t)); flash('ok', 'Daily targets saved.');
    } elseif ($a === 'texts') {
        set_setting('ct_wa', mb_substr(trim((string)($_POST['wa'] ?? '')), 0, 4000)); set_setting('ct_script', mb_substr(trim((string)($_POST['script'] ?? '')), 0, 4000)); flash('ok', 'WhatsApp templates and call script saved.');
    } elseif ($a === 'move') {
        $from = (string)($_POST['from'] ?? ''); $to = (string)($_POST['to'] ?? ''); $what = (string)($_POST['what'] ?? 'new');
        if (!in_array($from, $callers, true) || !in_array($to, $callers, true) || $from === $to) { flash('error', 'Choose two different callers.'); }
        else {
            $cur = ct_cur_sql();
            $cond = $what === 'overdue' ? "x.cat NOT IN ('notint','wrong','todo','deal') AND x.due != '' AND x.due < ?" : "x.cat = 'todo' AND ? = ?";
            $args = $what === 'overdue' ? [$from, $today] : [$from, 1, 1];
            $q = $pdo->prepare("SELECT DISTINCT x.phone FROM ($cur) x WHERE x.person = ? AND $cond AND EXISTS (SELECT 1 FROM ct_call y WHERE y.person = x.person AND y.phone = x.phone AND y.rown >= 1000000) LIMIT " . max(1, min(2000, (int)($_POST['count'] ?? 200))));
            $q->execute($args); $phones = $q->fetchAll(PDO::FETCH_COLUMN);
            $next = (int)$pdo->query("SELECT COALESCE(MAX(rown), 999999) FROM ct_call WHERE person = " . $pdo->quote($to) . " AND rown >= 1000000")->fetchColumn() + 1;
            $mv = $pdo->prepare('UPDATE ct_call SET person = ?, rown = ? WHERE person = ? AND phone = ? AND rown = ?'); $rows = $pdo->prepare('SELECT rown FROM ct_call WHERE person = ? AND phone = ? AND rown >= 1000000 ORDER BY rown');
            $pdo->beginTransaction();
            foreach ($phones as $ph) { $rows->execute([$from, $ph]); foreach ($rows->fetchAll(PDO::FETCH_COLUMN) as $rn) { $mv->execute([$to, $next++, $from, $ph, $rn]); } }
            $pdo->commit();
            flash('ok', 'Moved ' . count($phones) . ' leads from ' . $from . ' to ' . $to . ' with their history.' . ($phones ? '' : ' (Only leads added inside DailyDesk can be moved; numbers that come from a Google Sheet stay with that sheet.)'));
        }
    } elseif ($a === 'dnc_add') {
        $n = 0; foreach (preg_split('/[\s,;]+/', (string)($_POST['numbers'] ?? '')) as $x) { $ph = ct_phone($x); if ($ph !== '') { $pdo->prepare('INSERT OR REPLACE INTO ct_dnc (phone, reason, by_name, at) VALUES (?,?,?,?)')->execute([$ph, 'Added by manager', (string)$me['name'], date('Y-m-d H:i:s')]); $n++; } }
        flash('ok', $n . ' numbers added to do-not-call.');
    } elseif ($a === 'dnc_del') { $pdo->prepare('DELETE FROM ct_dnc WHERE phone = ?')->execute([(string)($_POST['phone'] ?? '')]); flash('ok', 'Removed from do-not-call.'); }
    redirect(url('ctsetup'));
}
$tg = ct_targets(); $dnc = $pdo->query('SELECT * FROM ct_dnc ORDER BY at DESC LIMIT 100')->fetchAll();
layout_head('Calling setup');
?>
<div class="pagehead"><div><h1>Calling setup</h1><p class="muted">Targets, WhatsApp messages, the call script, moving leads between callers and the do-not-call list.</p></div></div>
<form method="post" class="card" style="margin-bottom:12px"><?= csrf_field() ?><input type="hidden" name="action" value="targets"><h3 style="margin-top:0">Daily targets</h3>
  <p class="muted">The first row is used for every caller who has no row of their own. Leave a number at 0 to hide that target.</p>
  <table class="tbl" style="width:100%"><tr><th>Caller</th><th>Calls / day</th><th>Orders / day</th><th>Revenue / day (Rs.)</th></tr>
  <?php foreach (array_merge(['*'], $callers) as $i => $c): $r = $tg[$c] ?? ($c === '*' ? ['calls' => 50, 'orders' => 0, 'revenue' => 0] : ['calls' => 0, 'orders' => 0, 'revenue' => 0]); ?>
  <tr><td><?= $c === '*' ? '<b>Everyone (default)</b>' : h($c) ?></td><?php foreach (['calls', 'orders', 'revenue'] as $f): ?><td><input type="text" inputmode="numeric" name="<?= $f ?>_m<?= $i ?>" value="<?= h((string)round((float)$r[$f])) ?>" style="width:110px"></td><?php endforeach; ?></tr><?php endforeach; ?></table>
  <p><button class="btn" type="submit">Save targets</button></p></form>
<form method="post" class="card" style="margin-bottom:12px"><?= csrf_field() ?><input type="hidden" name="action" value="texts"><h3 style="margin-top:0">WhatsApp messages and call script</h3>
  <label class="field"><span>WhatsApp templates: one per line as <b>Button name | message</b>. Use {name} for the shop name and {me} for the caller's name.</span><textarea name="wa" rows="6" style="width:100%"><?= h(setting('ct_wa', CT_WA_DEFAULT)) ?></textarea></label>
  <label class="field"><span>Call script shown to callers in Call mode</span><textarea name="script" rows="7" style="width:100%"><?= h(ct_script()) ?></textarea></label>
  <p><button class="btn" type="submit">Save</button></p></form>
<form method="post" class="card" style="margin-bottom:12px"><?= csrf_field() ?><input type="hidden" name="action" value="move"><h3 style="margin-top:0">Move leads to another caller</h3>
  <div style="display:flex;gap:10px;flex-wrap:wrap;align-items:end"><label class="field"><span>From</span><select name="from"><?php foreach ($callers as $c): ?><option><?= h($c) ?></option><?php endforeach; ?></select></label>
  <label class="field"><span>To</span><select name="to"><?php foreach ($callers as $c): ?><option><?= h($c) ?></option><?php endforeach; ?></select></label>
  <label class="field"><span>Which leads</span><select name="what"><option value="new">Numbers not called yet</option><option value="overdue">Overdue follow-ups</option></select></label>
  <label class="field"><span>How many (max)</span><input type="number" name="count" value="200" min="1" max="2000" style="width:90px"></label><button class="btn" type="submit">Move</button></div>
  <p class="muted" style="margin-bottom:0">Works for leads added inside DailyDesk (uploaded or typed). Leads that come from a caller's Google Sheet stay with that sheet.</p></form>
<div class="card"><h3 style="margin-top:0">Do-not-call list <span class="muted" style="font-weight:400">(<?= count($dnc) ?>)</span></h3>
  <form method="post" style="display:flex;gap:10px;align-items:end;margin-bottom:10px"><?= csrf_field() ?><input type="hidden" name="action" value="dnc_add"><label class="field grow" style="flex:1"><span>Add numbers (separate with spaces, commas or new lines)</span><textarea name="numbers" rows="2" style="width:100%"></textarea></label><button class="btn" type="submit">Add</button></form>
  <table class="tbl" style="width:100%"><?php foreach ($dnc as $d): ?><tr><td><?= h($d['phone']) ?></td><td><?= h($d['reason']) ?></td><td class="muted"><?= h($d['by_name']) ?> · <?= h(fmt_date(substr($d['at'], 0, 10))) ?></td><td><form method="post"><?= csrf_field() ?><input type="hidden" name="action" value="dnc_del"><input type="hidden" name="phone" value="<?= h($d['phone']) ?>"><button class="btn btn--sm">Remove</button></form></td></tr><?php endforeach; ?></table></div>
<?php layout_foot();
