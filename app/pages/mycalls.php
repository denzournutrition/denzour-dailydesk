<?php
defined('DD') or exit;
/* My calls: the caller types each call here (no sheet needed). Same data feeds the Calling tracker and the reminders. */
$pdo = db(); $me = user(); $today = today();
$person = ct_person_for($me);
$isAdmin = ($me['role'] ?? '') === 'admin';
if ($isAdmin && isset($_GET['who'])) { foreach (CT_SHEETS as [$l]) { $pp = trim(preg_replace('/^Calling\s*[·\-:]\s*/u', '', $l)); if ($pp === $_GET['who']) { $person = $pp; } } }
if ($person === '') {
    http_response_code(403); layout_head('Not allowed');
    echo '<div class="card"><h1>Not allowed</h1><p class="muted">My calls is for the offline calling team.</p><p><a class="btn" href="' . h(home_for($me)) . '">Back</a></p></div>';
    layout_foot(); exit;
}
$day = valid_date($_GET['d'] ?? '') && $_GET['d'] <= $today && $_GET['d'] >= add_days($today, -14) ? (string)$_GET['d'] : $today;
$self = url('mycalls', array_filter(['d' => $day !== $today ? $day : null, 'who' => $isAdmin ? $person : null]));
$q = fn(string $sql, array $a = []) => (function () use ($pdo, $sql, $a) { $st = $pdo->prepare($sql); $st->execute($a); return $st->fetchAll(); })();

if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    csrf_verify();
    $act = (string)($_POST['action'] ?? '');
    if ($act === 'add') {
        $d = (string)($_POST['day'] ?? $day);
        $err = ct_app_save($person, $d, (string)($_POST['name'] ?? ''), (string)($_POST['phone'] ?? ''), (string)($_POST['city'] ?? ''), (string)($_POST['remark'] ?? ''), (string)($_POST['note'] ?? ''), (string)($_POST['due'] ?? ''));
        flash($err === '' ? 'ok' : 'error', $err === '' ? 'Call saved.' : $err);
    } elseif ($act === 'del') {
        $pdo->prepare('DELETE FROM ct_call WHERE person = ? AND rown = ? AND rown >= 1000000')->execute([$person, (int)($_POST['rown'] ?? 0)]);
        flash('ok', 'Call removed.');
    }
    redirect($self);
}

$cat = CT_CATS;
$mine = $q("SELECT * FROM ct_call WHERE person = ? AND day = ? AND cat != 'todo' ORDER BY rown DESC", [$person, $day]);
$st = ct_day_stats($person, $day);
$mFrom = substr($today, 0, 7) . '-01';
$mon = $q("SELECT cat, COUNT(*) n FROM ct_call WHERE person = ? AND day >= ? AND day <= ? AND cat != 'todo' GROUP BY cat", [$person, $mFrom, $today]);
$mc = array_column($mon, 'n', 'cat'); $mCalls = array_sum($mc);
$due = $q('SELECT * FROM (' . ct_cur_sql() . ") x WHERE x.person = ? AND x.due != '' AND x.due <= ? AND x.cat NOT IN ('notint','wrong','todo','deal') ORDER BY x.due, x.day LIMIT 40", [$person, $today]);
$fill = ct_fill_status()[$person] ?? null;
$sale = pf_sales($mFrom, $today, (int)$me['id'])[0] ?? null;
$pre = ['name' => (string)($_GET['name'] ?? ''), 'phone' => (string)($_GET['phone'] ?? ''), 'city' => (string)($_GET['city'] ?? '')];
$kpi = fn(string $l, string $v, string $s = '') => '<div class="kpi"><div class="kpi__top"><span class="kpi__l">' . h($l) . '</span></div><div class="kpi__v">' . h($v) . '</div><div class="kpi__s">' . h($s) . '</div></div>';
layout_head('My calls');
?>
<div class="pagehead">
  <div><h1>My calls</h1><p class="muted"><?= h($person) ?> · type each call here, it shows in the Calling tracker straight away</p></div>
  <div class="pagehead__r">
    <?php if ($isAdmin): foreach (CT_SHEETS as [$l]): $pp = trim(preg_replace('/^Calling\s*[·\-:]\s*/u', '', $l)); ?><a class="btn btn--sm <?= $pp === $person ? '' : 'btn--ghost' ?>" href="<?= h(url('mycalls', ['who' => $pp])) ?>"><?= h($pp) ?></a><?php endforeach; endif; ?>
  </div>
</div>
<?php if ($fill && !$fill['ok']): ?>
<div class="card" style="border-left:4px solid var(--bad,#c0392b)"><strong>No calls entered for <?= h(implode(', ', array_map('fmt_date', $fill['missing']))) ?>.</strong> <span class="muted">Add them below, pick the date at the top of the form.</span></div>
<?php endif; ?>
<div class="kpis">
  <?= $kpi('Calls ' . ($day === $today ? 'today' : fmt_date($day)), (string)$st['calls'], $st['picked'] . ' picked up') ?>
  <?= $kpi('Interested', (string)$st['interested'], 'on this day') ?>
  <?= $kpi('Orders confirmed', (string)$st['orders'], 'on this day') ?>
  <?= $kpi('Calls this month', (string)$mCalls, ((int)($mc['deal'] ?? 0)) . ' orders') ?>
  <?= $isAdmin ? '' : $kpi('My sale this month', 'Rs. ' . pf_num((float)($sale['rev'] ?? 0)), (int)($sale['n'] ?? 0) . ' proformas · Rs. ' . pf_num((float)($sale['appr'] ?? 0)) . ' approved') ?>
  <?= $kpi('Calls due now', (string)count($due), 'call-backs and follow-ups') ?>
</div>

<form method="post" action="<?= h($self) ?>" class="card card--wide" id="callform">
  <?= csrf_field() ?><input type="hidden" name="action" value="add">
  <h2 style="margin-top:0">Add a call</h2>
  <div class="upform" style="flex-wrap:wrap;gap:10px">
    <label class="field"><span>Date</span><input type="date" name="day" value="<?= h($day) ?>" max="<?= h($today) ?>" min="<?= h(add_days($today, -14)) ?>" required></label>
    <label class="field grow"><span>Shop / customer name</span><input name="name" value="<?= h($pre['name']) ?>" maxlength="120"></label>
    <label class="field"><span>Phone</span><input name="phone" inputmode="tel" value="<?= h($pre['phone']) ?>" placeholder="10 digit number" required></label>
    <label class="field"><span>City</span><input name="city" value="<?= h($pre['city']) ?>" maxlength="80"></label>
    <label class="field"><span>Remark</span><select name="remark" required><option value="">Choose…</option><?php foreach (array_keys(CT_REMARKS) as $r): ?><option><?= h($r) ?></option><?php endforeach; ?></select></label>
    <label class="field"><span>Call again on</span><input type="date" name="due" min="<?= h($day) ?>"></label>
    <label class="field grow" style="min-width:260px"><span>Note (what the customer said)</span><input name="note" maxlength="300"></label>
    <button class="btn" type="submit">Save call</button>
  </div>
  <p class="muted tiny" style="margin-bottom:0">Leave "Call again on" empty and the next call date is set from the remark (for example Call Back = tomorrow). Not Interested, Wrong Number and Order Confirmed need no next call.</p>
</form>

<?php if ($due): ?>
<div class="card card--wide"><h2 style="margin-top:0">Call these today</h2>
  <div class="tblwrap"><table class="tbl"><thead><tr><th>Customer</th><th>Phone</th><th>City</th><th>Last remark</th><th>Due</th><th></th></tr></thead><tbody>
  <?php foreach ($due as $r): $overdue = $r['due'] < $today; ?>
    <tr><td><?= h($r['name'] !== '' ? $r['name'] : '–') ?></td><td><a href="tel:+91<?= h($r['phone']) ?>"><?= h($r['phone']) ?></a></td><td><?= h($r['city'] !== '' ? $r['city'] : '–') ?></td>
      <td><span class="chip"><?= h($r['disp'] !== '' ? $r['disp'] : ($cat[$r['cat']] ?? $r['cat'])) ?></span> <span class="muted tiny"><?= h(mb_substr($r['remark'], 0, 60)) ?></span></td>
      <td><?= $overdue ? '<strong style="color:var(--bad,#c0392b)">Overdue</strong> ' : '<strong>Today</strong> ' ?><span class="muted tiny"><?= h(fmt_date($r['due'])) ?></span></td>
      <td><a class="btn btn--sm btn--ghost" href="<?= h(url('mycalls', array_filter(['who' => $isAdmin ? $person : null, 'name' => $r['name'], 'phone' => $r['phone'], 'city' => $r['city']])) . '#callform') ?>">Log call</a></td></tr>
  <?php endforeach; ?></tbody></table></div></div>
<?php endif; ?>

<div class="card card--wide"><h2 style="margin-top:0">Calls on <?= h(fmt_date($day)) ?></h2>
  <div class="pagehead__r" style="margin-bottom:8px"><?php for ($i = 0; $i < 4; $i++): $dd = add_days($today, -$i); ?><a class="btn btn--sm <?= $dd === $day ? '' : 'btn--ghost' ?>" href="<?= h(url('mycalls', array_filter(['d' => $dd !== $today ? $dd : null, 'who' => $isAdmin ? $person : null]))) ?>"><?= $i === 0 ? 'Today' : ($i === 1 ? 'Yesterday' : fmt_date($dd)) ?></a><?php endfor; ?></div>
  <?php if (!$mine): ?><p class="muted">No calls entered for this day yet.</p><?php else: ?>
  <div class="tblwrap"><table class="tbl"><thead><tr><th>Customer</th><th>Phone</th><th>City</th><th>Remark</th><th>Note</th><th>Next call</th><th></th></tr></thead><tbody>
  <?php foreach ($mine as $r): ?>
    <tr><td><?= h($r['name'] !== '' ? $r['name'] : '–') ?></td><td><?= h($r['phone']) ?></td><td><?= h($r['city'] !== '' ? $r['city'] : '–') ?></td>
      <td><span class="chip <?= in_array($r['cat'], ['noanswer', 'off', 'wrong', 'notint'], true) ? 'chip--warn' : '' ?>"><?= h($r['disp'] !== '' ? $r['disp'] : ($cat[$r['cat']] ?? $r['cat'])) ?></span></td>
      <td class="tiny"><?= h($r['remark']) ?></td><td><?= $r['due'] !== '' ? h(fmt_date($r['due'])) : '–' ?></td>
      <td><?php if ((int)$r['rown'] >= 1000000): ?><form method="post" action="<?= h($self) ?>" onsubmit="return confirm('Remove this call?')"><?= csrf_field() ?><input type="hidden" name="action" value="del"><input type="hidden" name="rown" value="<?= (int)$r['rown'] ?>"><button class="btn btn--sm btn--ghost" type="submit">Remove</button></form><?php else: ?><span class="muted tiny">from sheet</span><?php endif; ?></td></tr>
  <?php endforeach; ?></tbody></table></div><?php endif; ?>
</div>
<?php layout_foot();
