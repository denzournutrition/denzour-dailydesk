<?php
defined('DD') or exit;
$pdo = db(); $me = user();
if (!pf_is_finance($me)) { http_response_code(403); layout_head('Not allowed'); echo '<div class="card"><h1>Not allowed</h1><p class="muted">Payment approval is for the finance team.</p></div>'; layout_foot(); exit; }
if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    csrf_verify();
    $pid = (int)($_POST['pid'] ?? 0); $act = (string)($_POST['action'] ?? ''); $note = mb_substr(trim((string)($_POST['note'] ?? '')), 0, 200);
    $st = $pdo->prepare('SELECT rowid AS id, invoice_id, status FROM pf_pay WHERE rowid = ?'); $st->execute([$pid]); $p = $st->fetch();
    if (!$p) { flash('error', 'Payment not found.'); }
    elseif ($act === 'reject' && $note === '') { flash('error', 'Write a short reason so the seller knows what to fix.'); }
    elseif ($act === 'approve' && !(int)$pdo->query('SELECT pi_ok FROM pf_invoice WHERE id = ' . (int)$p['invoice_id'])->fetchColumn()) { flash('error', 'The manager has not approved this PI yet.'); }
    elseif (in_array($act, ['approve', 'reject', 'undo'], true)) {
        $new = ['approve' => 'approved', 'reject' => 'rejected', 'undo' => 'pending'][$act];
        $pdo->prepare('UPDATE pf_pay SET status = ?, approved_by = ?, approved_at = ?, note = ? WHERE rowid = ?')->execute([$new, $act === 'undo' ? '' : $me['name'], $act === 'undo' ? '' : date('Y-m-d H:i:s'), $act === 'reject' ? $note : '', $pid]);
        $pdo->prepare("UPDATE pf_invoice SET advance = COALESCE((SELECT SUM(amount) FROM pf_pay WHERE invoice_id = ? AND status IN ('approved','pending')), 0) WHERE id = ?")->execute([$p['invoice_id'], $p['invoice_id']]);
        flash('success', ['approved' => 'Payment approved.', 'rejected' => 'Payment sent back to the seller.', 'pending' => 'Moved back to waiting.'][$new]);
    }
    redirect(url('pfapprove', ['tab' => (string)($_GET['tab'] ?? 'pending')]));
}
$tab = in_array($_GET['tab'] ?? '', ['pending', 'approved', 'rejected'], true) ? $_GET['tab'] : 'pending';
$P = period_pick(); $f = $P['from']; $t = $P['to'];
$one = function (string $sql, array $a = []) use ($pdo) { $st = $pdo->prepare($sql); $st->execute($a); return $st->fetchAll(); };
$wait = $one("SELECT COUNT(*) n, COALESCE(SUM(amount),0) s FROM pf_pay WHERE status = 'pending' AND amount > 0 AND invoice_id IN (SELECT id FROM pf_invoice WHERE pi_ok = 1)")[0];
$ok = $one("SELECT COUNT(*) n, COALESCE(SUM(amount),0) s FROM pf_pay WHERE status = 'approved' AND substr(approved_at,1,10) BETWEEN ? AND ?", [$f, $t])[0];
$bk = $one("SELECT COUNT(*) n, COALESCE(SUM(amount),0) s FROM pf_pay WHERE status = 'rejected' AND substr(approved_at,1,10) BETWEEN ? AND ?", [$f, $t])[0];
$by = $one("SELECT i.seller, COUNT(*) n, SUM(p.amount) s FROM pf_pay p JOIN pf_invoice i ON i.id = p.invoice_id WHERE p.status = 'approved' AND substr(p.approved_at,1,10) BETWEEN ? AND ? GROUP BY i.seller ORDER BY s DESC", [$f, $t]);
$when = $tab === 'pending' ? '' : ' AND substr(p.approved_at,1,10) BETWEEN ? AND ?';
$rows = $one('SELECT p.rowid AS id, p.*, i.no, i.cust_name, i.seller, i.total, i.card_fee FROM pf_pay p JOIN pf_invoice i ON i.id = p.invoice_id WHERE i.pi_ok = 1 AND p.status = ? AND p.amount > 0' . $when . ' ORDER BY ' . ($tab === 'pending' ? 'p.day' : 'p.approved_at') . ' DESC, p.rowid DESC LIMIT 300', $tab === 'pending' ? [$tab] : [$tab, $f, $t]);
$kpi = fn(string $l, string $v, string $s = '') => '<div class="kpi"><div class="kpi__top"><span class="kpi__l">' . h($l) . '</span></div><div class="kpi__v">' . h($v) . '</div><div class="kpi__s">' . h($s) . '</div></div>';
layout_head('Payment approval');
?>
<div class="pagehead"><div><h1>Payment approval</h1><p class="muted">Check the screenshot against the amount, then approve. Only approved money counts as received.</p></div></div>
<div style="margin:0 0 12px"><?= period_bar('pfapprove', $P, ['tab' => $tab]) ?></div>
<div class="kpis">
  <?= $kpi('Waiting for approval', 'Rs. ' . pf_num((float)$wait['s']), $wait['n'] . ' payments') ?>
  <?= $kpi('Approved · ' . $P['label'], 'Rs. ' . pf_num((float)$ok['s']), $ok['n'] . ' payments') ?>
  <?= $kpi('Sent back · ' . $P['label'], (string)$bk['n'], 'Rs. ' . pf_num((float)$bk['s'])) ?>
</div>
<?php if ($by): ?><div class="card card--wide"><h2 style="margin-top:0">Approved by seller · <?= h($P['label']) ?></h2><div class="tblwrap"><table class="tbl"><thead><tr><th>Seller</th><th class="r">Payments</th><th class="r">Approved</th></tr></thead><tbody><?php foreach ($by as $r): ?><tr><td><?= h($r['seller']) ?></td><td class="r"><?= (int)$r['n'] ?></td><td class="r"><strong>Rs. <?= pf_num((float)$r['s']) ?></strong></td></tr><?php endforeach; ?></tbody></table></div></div><?php endif; ?>
<div class="tabs" style="margin-bottom:12px"><?php foreach (['pending' => 'Waiting', 'approved' => 'Approved', 'rejected' => 'Sent back'] as $k => $l): ?><a class="tab <?= $tab === $k ? 'is-on' : '' ?>" href="<?= h(url('pfapprove', ['tab' => $k, 'range' => $P['key'], 'from' => $P['from'], 'to' => $P['to'], 'month' => $P['month']])) ?>"><?= h($l) ?> (<?= (int)($cnt[$k] ?? 0) ?>)</a> <?php endforeach; ?></div>
<div class="card card--wide"><div class="tblwrap"><table class="tbl"><thead><tr><th><?= $tab === 'pending' ? 'Paid on' : 'Approved on' ?></th><th>Proforma</th><th>Customer</th><th>Seller</th><th>UPI ref</th><th class="r">Amount</th><th>Screenshot</th><th>Action</th></tr></thead><tbody>
<?php if (!$rows): ?><tr><td colspan="8" class="muted"><?= $tab === 'pending' ? 'You are all caught up. No payments are waiting.' : 'Nothing here yet.' ?></td></tr><?php endif; ?>
<?php foreach ($rows as $r): ?><tr><td><?= h(fmt_date($tab === 'pending' ? $r['day'] : substr($r['approved_at'], 0, 10))) ?><?php if ($tab !== 'pending'): ?><div class="muted tiny">paid <?= h(fmt_date($r['day'])) ?></div><?php endif; ?></td><td><a href="<?= h(url('proforma', ['id' => $r['invoice_id']])) ?>"><?= h($r['no']) ?></a><div class="muted tiny">Total Rs. <?= pf_num((float)$r['total'] + (float)$r['card_fee']) ?><?= (float)$r['card_fee'] > 0 ? '<div class="muted tiny">incl. ' . PF_CARD_FEE . '% card charge</div>' : '' ?></div></td><td><?= h($r['cust_name']) ?></td><td><?= h($r['seller']) ?></td><td><?= h($r['ref'] ?: '--') ?></td>
  <td class="r"><strong>Rs. <?= pf_num((float)$r['amount']) ?></strong></td>
  <td><?php if ($r['shot'] !== ''): ?><a href="<?= h(url('pfshot', ['id' => $r['id']])) ?>" target="_blank"><img src="<?= h(url('pfshot', ['id' => $r['id']])) ?>" alt="Payment screenshot" style="height:56px;width:auto;border:1px solid var(--line,#ddd);border-radius:4px"></a><?php else: ?><span class="chip chip--warn">No screenshot</span><?php endif; ?></td>
  <td><form method="post" action="<?= h(url('pfapprove', ['tab' => $tab])) ?>" style="display:flex;gap:6px;align-items:center;flex-wrap:wrap"><?= csrf_field() ?><input type="hidden" name="pid" value="<?= (int)$r['id'] ?>">
   <?php if ($tab === 'pending'): ?><button class="btn btn--sm" name="action" value="approve">Approve</button><input name="note" placeholder="Reason, if sending back" style="width:170px"><button class="btn btn--sm btn--ghost" name="action" value="reject">Send back</button>
   <?php else: ?><span class="muted tiny"><?= h($r['approved_by']) ?><?= $r['approved_at'] ? ' · ' . h(fmt_date(substr($r['approved_at'], 0, 10))) : '' ?><?= $r['note'] !== '' ? ' · ' . h($r['note']) : '' ?></span><button class="btn btn--sm btn--ghost" name="action" value="undo">Move back to waiting</button><?php endif; ?></form></td></tr><?php endforeach; ?>
</tbody></table></div></div>
<?php layout_foot();
