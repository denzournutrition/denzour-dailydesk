<?php
defined('DD') or exit;
/* Today tab: follow-ups grouped Overdue / Due today / Next 7 days, plus the day's calls and the right-hand cards. */
$group = function (string $title, string $cls, array $rows, int $total = 0) use ($today, $wa, $lbl, $who) {
    if (!$rows) { return; }
    echo '<div class="cd-band ' . $cls . '">' . h($title) . ' · ' . ($total > count($rows) ? 'latest ' . count($rows) . ' of ' . $total : count($rows)) . '</div>';
    foreach ($rows as $r) {
        $diff = (int)round((strtotime($today) - strtotime($r['due'])) / 86400);
        $chip = $r['due'] < $today ? '<span class="cd-ch bad">Overdue ' . $diff . 'd</span>' : ($r['due'] === $today ? '<span class="cd-ch warn">Today</span>' : '<span class="cd-ch">' . h(date('D j M', strtotime($r['due']))) . '</span>');
        echo '<div class="cd-row"><div class="w"><b>' . h($r['name'] !== '' ? $r['name'] : $r['phone']) . '</b> <small>' . h($r['city']) . '</small><span class="l">' . ($r['kind'] !== '' ? h($r['kind']) . ' · ' : '') . h($lbl($r)) . ($r['remark'] !== '' ? ' · ' . h(mb_substr($r['remark'], 0, 90)) : '') . ' · ' . h(fmt_date($r['day'])) . '</span></div>'
            . $chip . '<a class="cd-ic c" href="tel:+91' . h($r['phone']) . '" title="Call">Call</a><a class="cd-ic" href="' . h($wa($r['phone'])) . '" target="_blank" rel="noopener" title="WhatsApp">WA</a>'
            . '<a class="cd-ic" href="' . h(url('mycalls', array_filter(['tab' => 'call', 'lead' => $r['phone'], 'who' => $who]))) . '" title="Log this call">Log</a></div>';
    }
};
$mine = $q("SELECT * FROM ct_call WHERE person = ? AND day = ? AND cat != 'todo' ORDER BY rown DESC", [$person, $day]);
$recent = $q('SELECT i.id, i.no, i.cust_name, i.total, COALESCE((SELECT SUM(amount) FROM pf_pay p WHERE p.invoice_id = i.id AND p.status = \'approved\'), 0) appr FROM pf_invoice i WHERE i.seller_id = ? ORDER BY i.id DESC LIMIT 4', [(int)$me['id']]);
?>
<div class="cd-g"><div>
  <?php if (!$fu): ?><div class="cd-p"><div class="cd-row"><div class="w"><b>No follow-ups due.</b><span class="l">Open Call mode to start on numbers you have not called yet.</span></div><a class="cd-btn p" href="<?= h(url('mycalls', array_filter(['tab' => 'call', 'who' => $who]))) ?>">Start calling</a></div></div><?php endif; ?>
  <div class="cd-p"><?php $group('Overdue', 'red', $overdue, $overdueAll); $group('Due today', 'amb', $dueToday); $group('Next 7 days', '', $next7); ?></div>

  <div class="cd-p"><h3>THIS MONTH BY CUSTOMER TYPE <span style="font-weight:400">(<?= h($person) ?>)</span></h3><?= ct_matrix_html(ct_matrix($person, $mFrom, $today)) ?></div>

  <details class="cd-p" id="callform" <?= isset($_GET['name']) || isset($_GET['phone']) ? 'open' : '' ?>><summary style="padding:10px 14px;cursor:pointer;font-weight:600">Add a call I made earlier (or missed days)</summary>
  <form method="post" action="<?= h($self) ?>" style="padding:0 14px 14px"><?= csrf_field() ?><input type="hidden" name="action" value="add">
    <div class="upform" style="flex-wrap:wrap;gap:10px">
      <label class="field"><span>Date</span><input type="date" name="day" value="<?= h($day) ?>" max="<?= h($today) ?>" min="<?= h(add_days($today, -14)) ?>" required></label>
      <label class="field grow"><span>Shop / customer</span><input name="name" value="<?= h((string)($_GET['name'] ?? '')) ?>" maxlength="120"></label>
      <label class="field"><span>Phone</span><input name="phone" inputmode="tel" value="<?= h((string)($_GET['phone'] ?? '')) ?>" required></label>
      <label class="field"><span>City</span><input name="city" value="<?= h((string)($_GET['city'] ?? '')) ?>" maxlength="80"></label>
      <label class="field"><span>Customer type</span><select name="kind"><option value="">Same as before</option><?php foreach (CT_KINDS as $k): ?><option><?= h($k) ?></option><?php endforeach; ?></select></label>
      <label class="field"><span>Remark</span><select name="remark" required><option value="">Choose…</option><?php foreach (array_keys(CT_REMARKS) as $r): ?><option><?= h($r) ?></option><?php endforeach; ?></select></label>
      <label class="field"><span>Call again on</span><input type="date" name="due" min="<?= h($day) ?>"></label>
      <label class="field grow"><span>Note</span><input name="note" maxlength="300"></label><button class="cd-btn p" type="submit">Save call</button></div></form></details>

  <div class="cd-p"><h3>CALLS ON <?= h(strtoupper(fmt_date($day))) ?></h3>
    <div style="padding:0 14px 8px;display:flex;gap:6px"><?php for ($i = 0; $i < 4; $i++): $dd = add_days($today, -$i); ?><a class="cd-btn" style="height:28px;<?= $dd === $day ? 'background:#EEF3FE' : '' ?>" href="<?= h(url('mycalls', array_filter(['d' => $dd !== $today ? $dd : null, 'who' => $who]))) ?>"><?= $i === 0 ? 'Today' : ($i === 1 ? 'Yesterday' : h(fmt_date($dd))) ?></a><?php endfor; ?></div>
    <?php if (!$mine): ?><div class="cd-row muted">No calls entered for this day yet.</div><?php endif; ?>
    <?php foreach ($mine as $r): ?><div class="cd-row"><div class="w"><b><?= h($r['name'] !== '' ? $r['name'] : $r['phone']) ?></b> <small><?= h($r['city']) ?></small><span class="l"><?= h($r['remark']) ?></span></div><span class="cd-ch <?= in_array($r['cat'], ['deal', 'hot', 'connected'], true) ? 'ok' : '' ?>"><?= h($lbl($r)) ?></span><span class="muted tiny"><?= $r['due'] !== '' ? 'next ' . h(fmt_date($r['due'])) : '' ?></span>
      <?php if ((int)$r['rown'] >= 1000000): ?><form method="post" action="<?= h($self) ?>" onsubmit="return confirm('Remove this call?')"><?= csrf_field() ?><input type="hidden" name="action" value="del"><input type="hidden" name="rown" value="<?= (int)$r['rown'] ?>"><button class="cd-btn" style="height:28px">Remove</button></form><?php endif; ?></div><?php endforeach; ?></div>
</div>
<div>
  <div class="cd-p"><h3>YOUR DAY</h3><div style="padding:0 14px 12px"><div style="display:flex;justify-content:space-between"><span>Daily calls</span><span class="cd-ch <?= $st['calls'] > 0 ? 'ok' : 'warn' ?>"><?= $st['calls'] > 0 ? 'Entered' : 'Not entered yet' ?></span></div><div class="cd-pb"><i style="width:<?= min(100, $st['calls'] * 100 / 40) ?>%"></i></div><small class="muted"><?= (int)$st['calls'] ?> calls today · <?= count($dueToday) + $overdueAll ?> follow-ups due</small></div></div>
  <?php $tg = ct_target_for($person); $revT = 0.0; if ($pUid) { foreach (pf_sales($today, $today, $pUid) as $rr) { $revT += (float)$rr['rev']; } }
    $bar = function (string $l, float $v, float $t, string $fmt = '') { if ($t <= 0) { return; } $pc = min(100, $v * 100 / $t); echo '<div style="margin-bottom:10px"><div style="display:flex;justify-content:space-between;font-size:13px"><span>' . h($l) . '</span><span><b>' . h(number_format($v)) . '</b> / ' . h(number_format($t)) . '</span></div><div class="cd-pb"><i style="width:' . round($pc) . '%;' . ($pc >= 100 ? 'background:#15803D' : '') . '"></i></div></div>'; }; ?>
  <?php if ($tg['calls'] > 0 || $tg['orders'] > 0 || $tg['revenue'] > 0): ?><div class="cd-p"><h3>TODAY'S TARGET</h3><div style="padding:0 14px 8px"><?php $bar('Calls', (float)$st['calls'], (float)$tg['calls']); $bar('Orders', (float)$st['orders'], (float)$tg['orders']); $bar('Revenue (Rs.)', $revT, $tg['revenue']); ?></div></div><?php endif; ?>
  <?php $board = ct_month_board($mFrom, $today); ?>
  <div class="cd-p"><h3>TEAM THIS MONTH</h3><?php foreach ($board as $i => $b): ?><div class="cd-row" style="padding:8px 14px;<?= $b['person'] === $person ? 'background:#EEF3FE' : '' ?>"><span class="muted" style="width:16px"><?= $i + 1 ?></span><div class="w"><b><?= h($b['person']) ?></b><span class="l"><?= (int)$b['calls'] ?> calls · <?= (int)$b['interested'] ?> interested · <?= (int)$b['orders'] ?> orders</span></div><b>Rs. <?= h(number_format($b['revenue'])) ?></b></div><?php endforeach; ?></div>
  <?php if ($fill && !$fill['ok']): ?><div class="cd-p"><h3>WARNING</h3><div style="padding:0 14px 12px;color:var(--wn);font-size:13px">No calls entered for <?= h(implode(', ', array_map('fmt_date', $fill['missing']))) ?>. Use "Add a call I made earlier" to fill them.</div></div><?php endif; ?>
  <div class="cd-p"><h3>RECENT PROFORMAS</h3><?php if (!$recent): ?><div class="cd-row muted">No proformas yet.</div><?php endif; ?>
    <?php foreach ($recent as $r): ?><div class="cd-row"><div class="w"><b><?= h($r['no']) ?></b> <small><?= h($r['cust_name']) ?></small><span class="l">Rs. <?= pf_num((float)$r['total']) ?> · approved Rs. <?= pf_num((float)$r['appr']) ?> · balance Rs. <?= pf_num((float)$r['total'] - (float)$r['appr']) ?></span></div><a class="cd-ic" href="<?= h(url('pfpdf', ['id' => $r['id']])) ?>" title="Download PDF">PDF</a></div><?php endforeach; ?>
    <div style="padding:10px 14px"><a href="<?= h(url('pfreport')) ?>">My sales reports</a></div></div>
</div></div>
