<?php
defined('DD') or exit;
/* Today tab (Glacier design): next lead hero, follow-ups grouped Overdue / Due today / Next 7 days, and the right-hand cards. */
$ini = fn(string $s) => strtoupper(mb_substr(preg_replace('/[^A-Za-z0-9 ]/', '', $s) ?: '#', 0, 1) . (mb_substr(trim((string)(explode(' ', trim($s))[1] ?? '')), 0, 1)));
$leadU = fn(array $r) => url('mycalls', array_filter(['tab' => 'call', 'lead' => $r['phone'], 'who' => $who]));
$acts = fn(array $r) => '<div class="cd-acts"><a class="cd-ic c" href="tel:+91' . h($r['phone']) . '" title="Call">' . $IC['call'] . '</a><a class="cd-ic w" href="' . h($wa($r['phone'])) . '" target="_blank" rel="noopener" title="WhatsApp">' . $IC['wa'] . '</a><a class="cd-ic" href="' . h($leadU($r)) . '" title="Log this call">' . $IC['log'] . '</a></div>';
$group = function (string $title, string $cls, array $rows, int $total = 0) use ($today, $lbl, $ini, $acts) {
    if (!$rows) { return; }
    echo '<div class="cd-band ' . $cls . '"><i></i>' . h($title) . '<small>' . ($total > count($rows) ? 'latest ' . count($rows) . ' of ' . $total : count($rows)) . '</small></div>';
    foreach ($rows as $r) {
        $diff = (int)round((strtotime($today) - strtotime($r['due'])) / 86400);
        $chip = $r['due'] < $today ? '<span class="cd-ch bad">' . $diff . ' day' . ($diff === 1 ? '' : 's') . ' late</span>' : ($r['due'] === $today ? '<span class="cd-ch warn">Today</span>' : '<span class="cd-ch">' . h(date('D j M', strtotime($r['due']))) . '</span>');
        $nm = $r['name'] !== '' ? $r['name'] : $r['phone'];
        echo '<div class="cd-row"><div class="av">' . h($ini($nm)) . '</div><div class="w"><b>' . h($nm) . '</b><span class="l">' . ($r['kind'] !== '' ? h($r['kind']) . ', ' : '') . ($r['city'] !== '' ? h($r['city']) . '. ' : '') . h($lbl($r)) . ($r['remark'] !== '' ? ', ' . h(mb_substr($r['remark'], 0, 80)) : '') . '</span></div>' . $chip . $acts($r) . '</div>';
    }
};
$mine = $q("SELECT * FROM ct_call WHERE person = ? AND day = ? AND cat != 'todo' ORDER BY rown DESC", [$person, $day]);
$recent = $q('SELECT i.id, i.no, i.cust_name, i.total, i.card_fee, COALESCE((SELECT SUM(amount) FROM pf_pay p WHERE p.invoice_id = i.id AND p.status = \'approved\'), 0) appr FROM pf_invoice i WHERE i.seller_id = ? ORDER BY i.id DESC LIMIT 4', [(int)$me['id']]);
$hero = $overdue[0] ?? ($dueToday[0] ?? null); $heroNew = false;
if (!$hero) { $nw = $q("SELECT * FROM ($cur) x WHERE x.person = ? AND x.cat = 'todo' ORDER BY x.rown LIMIT 1", [$person]); $hero = $nw[0] ?? null; $heroNew = (bool)$hero; }
$board = ct_month_board($mFrom, $today);
$togo = max(0, $tg['calls'] - (int)$st['calls']); $rp = $tg['calls'] > 0 ? min(100, $st['calls'] * 100 / $tg['calls']) : 0;
?>
<div class="cd-g"><div>
  <?php if ($hero): $hn = $hero['name'] !== '' ? $hero['name'] : $hero['phone']; $hd = $hero['due'] !== '' ? (int)round((strtotime($today) - strtotime($hero['due'])) / 86400) : 0; ?>
  <div class="cd-next"><div class="who"><span class="ch"><?= $heroNew ? 'New number' : ($hd > 0 ? 'Overdue ' . $hd . ' day' . ($hd === 1 ? '' : 's') : 'Due today') ?></span><h2><?= h($hn) ?></h2><div class="ph"><?= h($hero['phone']) ?></div>
    <div class="sb"><?= h(trim(($hero['kind'] !== '' ? $hero['kind'] . '. ' : '') . ($hero['city'] !== '' ? $hero['city'] . '. ' : '') . ($heroNew ? 'Not called yet.' : 'Last: ' . $lbl($hero) . ($hero['remark'] !== '' ? ', ' . mb_substr($hero['remark'], 0, 70) : '')))) ?></div></div>
    <div class="go"><a class="cd-startb" href="tel:+91<?= h($hero['phone']) ?>"><?= $IC['call'] ?>Start call</a><div class="alt"><a class="wa" href="<?= h($wa($hero['phone'])) ?>" target="_blank" rel="noopener"><?= $IC['wa'] ?>WhatsApp</a><a href="<?= h($leadU($hero)) ?>">Log call</a></div></div></div>
  <?php endif; ?>
  <?php if (!$fu): ?><div class="cd-p"><div class="cd-row"><div class="w"><b>No follow-ups due.</b><span class="l" style="white-space:normal">Open Call mode to start on numbers you have not called yet.</span></div><a class="cd-btn p" href="<?= h(url('mycalls', array_filter(['tab' => 'call', 'who' => $who]))) ?>">Start calling</a></div></div><?php endif; ?>
  <?php if ($fu): ?><div class="cd-p"><?php $group('Overdue', 'red', $overdue, $overdueAll); $group('Due today', 'amb', $dueToday); $group('Next 7 days', 'blu', $next7); ?></div><?php endif; ?>

  <div class="cd-p"><h3>This month by customer type <span class="muted" style="font-weight:400">(<?= h($person) ?>)</span></h3><?= ct_matrix_html(ct_matrix($person, $mFrom, $today)) ?></div>

  <details class="cd-p" id="callform" <?= isset($_GET['name']) || isset($_GET['phone']) ? 'open' : '' ?>><summary style="padding:18px 22px;cursor:pointer;font-weight:650;font-size:15px">Add a call I made earlier (or missed days)</summary>
  <form method="post" action="<?= h($self) ?>" style="padding:0 22px 20px"><?= csrf_field() ?><input type="hidden" name="action" value="add">
    <div class="cd-fgrid">
      <label>Date<input class="cd-in" type="date" name="day" value="<?= h($day) ?>" max="<?= h($today) ?>" min="<?= h(add_days($today, -14)) ?>" required></label>
      <label>Shop / customer<input class="cd-in" name="name" value="<?= h((string)($_GET['name'] ?? '')) ?>" maxlength="120"></label>
      <label>Phone<input class="cd-in" name="phone" inputmode="tel" value="<?= h((string)($_GET['phone'] ?? '')) ?>" required></label>
      <label>City<input class="cd-in" name="city" value="<?= h((string)($_GET['city'] ?? '')) ?>" maxlength="80"></label>
      <label>Customer type<select class="cd-in" name="kind"><option value="">Same as before</option><?php foreach (CT_KINDS as $k): ?><option><?= h($k) ?></option><?php endforeach; ?></select></label>
      <label>How it went<select class="cd-in" name="remark" required><option value="">Choose...</option><?php foreach (array_keys(CT_REMARKS) as $r): ?><option><?= h($r) ?></option><?php endforeach; ?></select></label>
      <label>Call again on<input class="cd-in" type="date" name="due" min="<?= h($day) ?>"></label>
      <label>Note<input class="cd-in" name="note" maxlength="300"></label></div>
    <div style="margin-top:14px"><button class="cd-btn p" type="submit">Save call</button></div></form></details>
  <style>.cd-fgrid{display:grid;grid-template-columns:repeat(4,1fr);gap:12px}.cd-fgrid label{font-size:13px;color:var(--mu);font-weight:550;display:flex;flex-direction:column;gap:6px;min-width:0}@media(max-width:1000px){.cd-fgrid{grid-template-columns:1fr 1fr}}@media(max-width:560px){.cd-fgrid{grid-template-columns:1fr}}</style>

  <div class="cd-p"><h3>Calls on <?= h(fmt_date($day)) ?></h3>
    <div style="padding:8px 22px 12px;display:flex;gap:6px;flex-wrap:wrap"><?php for ($i = 0; $i < 4; $i++): $dd = add_days($today, -$i); ?><a class="cd-btn sm <?= $dd === $day ? 'on' : '' ?>" href="<?= h(url('mycalls', array_filter(['d' => $dd !== $today ? $dd : null, 'who' => $who]))) ?>"><?= $i === 0 ? 'Today' : ($i === 1 ? 'Yesterday' : h(fmt_date($dd))) ?></a><?php endfor; ?></div>
    <?php if (!$mine): ?><div class="cd-row muted">No calls entered for this day yet.</div><?php endif; ?>
    <?php foreach ($mine as $r): $nm = $r['name'] !== '' ? $r['name'] : $r['phone']; ?><div class="cd-row"><div class="av"><?= h($ini($nm)) ?></div><div class="w"><b><?= h($nm) ?></b><span class="l"><?= h(trim($r['city'] . ($r['remark'] !== '' ? '. ' . $r['remark'] : ''), '. ')) ?></span></div><span class="cd-ch <?= in_array($r['cat'], ['deal', 'hot', 'connected'], true) ? 'ok' : '' ?>"><?= h($lbl($r)) ?></span><?= $r['due'] !== '' ? '<span class="muted" style="font-size:12.5px;white-space:nowrap">next ' . h(fmt_date($r['due'])) . '</span>' : '' ?>
      <div class="cd-acts"><a class="cd-ic w" href="<?= h($wa($r['phone'])) ?>" target="_blank" rel="noopener" title="WhatsApp"><?= $IC['wa'] ?></a><?php if ((int)$r['rown'] >= 1000000): ?><form method="post" action="<?= h($self) ?>" data-confirm-submit="Remove this call?" style="margin:0"><?= csrf_field() ?><input type="hidden" name="action" value="del"><input type="hidden" name="rown" value="<?= (int)$r['rown'] ?>"><button class="cd-btn sm" style="height:38px">Remove</button></form><?php endif; ?></div></div><?php endforeach; ?></div>
</div>
<div>
  <?php if ($tg['calls'] > 0): ?><div class="cd-p"><h3>Today's target</h3><div class="cd-tgt"><div class="cd-ring"><svg viewBox="0 0 36 36"><circle cx="18" cy="18" r="15.5" fill="none" class="rt"/><circle cx="18" cy="18" r="15.5" fill="none" class="rf" stroke-linecap="round" stroke-dasharray="<?= round($rp) ?> 100" pathLength="100"/></svg><div><b><?= $togo > 0 ? $togo . ' to go' : 'Done' ?></b><span><?= (int)$st['calls'] ?> of <?= (int)$tg['calls'] ?> calls made</span></div></div>
    <?php if ($tg['revenue'] > 0): $rv = min(100, $revT * 100 / $tg['revenue']); ?><div style="margin-top:16px;font-size:13px;display:flex;justify-content:space-between"><span class="muted">Revenue</span><span><b>Rs. <?= h(pf_num($revT)) ?></b> / <?= h(pf_num($tg['revenue'])) ?></span></div><div class="cd-pb"><i style="width:<?= round($rv) ?>%"></i></div><?php endif; ?></div></div><?php endif; ?>
  <?php if ($fill && !$fill['ok']): ?><div class="cd-p" style="background:var(--wnt);border-color:transparent"><h3 style="color:var(--wn)">Missing days</h3><div style="padding:0 22px 18px;color:var(--wn);font-size:13.5px">No calls entered for <?= h(implode(', ', array_map('fmt_date', $fill['missing']))) ?>. Use "Add a call I made earlier" to fill them.</div></div><?php endif; ?>
  <div class="cd-p"><h3>Team this month</h3><?php foreach ($board as $i => $b): ?><div class="cd-lbrow <?= $b['person'] === $person ? 'me' : '' ?>"><span><?= $i + 1 ?></span><div><b><?= h($b['person']) ?></b><small><?= (int)$b['calls'] ?> calls, <?= (int)$b['orders'] ?> orders</small></div><b>Rs. <?= h(number_format($b['revenue'])) ?></b></div><?php endforeach; ?></div>
  <div class="cd-p"><h3>Recent proformas</h3><?php if (!$recent): ?><div class="cd-mini muted">No proformas yet.</div><?php endif; ?>
    <?php foreach ($recent as $r): $bal = (float)$r['total'] + (float)$r['card_fee'] - (float)$r['appr']; ?><div class="cd-mini"><div class="w"><b><?= h($r['cust_name']) ?></b><small><?= h($r['no']) ?>, Rs. <?= pf_num((float)$r['total']) ?></small></div><span class="cd-ch <?= $bal <= 0 ? 'ok' : 'warn' ?>"><?= $bal <= 0 ? 'Paid' : 'Balance ' . pf_num($bal) ?></span><a class="cd-ic txt" href="<?= h(url('pfpdf', ['id' => $r['id']])) ?>" title="Download PDF">PDF</a></div><?php endforeach; ?>
    <div style="padding:12px 22px 16px"><a href="<?= h(url('pfreport')) ?>" style="color:var(--ac);font-weight:600;text-decoration:none">My sales reports</a></div></div>
</div></div>
