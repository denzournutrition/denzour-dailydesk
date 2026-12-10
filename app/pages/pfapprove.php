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
    elseif (in_array($act, ['approve', 'reject', 'undo'], true)) {
        $new = ['approve' => 'approved', 'reject' => 'rejected', 'undo' => 'pending'][$act];
        $pdo->prepare('UPDATE pf_pay SET status = ?, approved_by = ?, approved_at = ?, note = ? WHERE rowid = ?')->execute([$new, $act === 'undo' ? '' : $me['name'], $act === 'undo' ? '' : date('Y-m-d H:i:s'), $act === 'reject' ? $note : '', $pid]);
        $pdo->prepare("UPDATE pf_invoice SET advance = COALESCE((SELECT SUM(amount) FROM pf_pay WHERE invoice_id = ? AND status IN ('approved','pending')), 0) WHERE id = ?")->execute([$p['invoice_id'], $p['invoice_id']]);
        flash('success', ['approved' => 'Payment approved.', 'rejected' => 'Payment sent back to the seller.', 'pending' => 'Moved back to waiting.'][$new]);
    }
    redirect(url('pfapprove', ['tab' => (string)($_GET['tab'] ?? 'pending')]));
}
$tab = in_array($_GET['tab'] ?? '', ['pending', 'approved', 'rejected'], true) ? $_GET['tab'] : 'pending';
$cnt = []; foreach ($pdo->query('SELECT status, COUNT(*) c FROM pf_pay WHERE amount > 0 GROUP BY status')->fetchAll() as $r) { $cnt[$r['status']] = (int)$r['c']; }
$st = $pdo->prepare('SELECT p.rowid AS id, p.*, i.no, i.cust_name, i.seller, i.total FROM pf_pay p JOIN pf_invoice i ON i.id = p.invoice_id WHERE p.status = ? AND p.amount > 0 ORDER BY p.day DESC, p.rowid DESC LIMIT 200');
$st->execute([$tab]); $rows = $st->fetchAll();
layout_head('Payment approval');
?>
<div class="pagehead"><div><h1>Payment approval</h1><p class="muted">Check the screenshot against the amount, then approve. Only approved money counts as received.</p></div></div>
<div class="tabs" style="margin-bottom:12px"><?php foreach (['pending' => 'Waiting', 'approved' => 'Approved', 'rejected' => 'Sent back'] as $k => $l): ?><a class="tab <?= $tab === $k ? 'is-on' : '' ?>" href="<?= h(url('pfapprove', ['tab' => $k])) ?>"><?= h($l) ?> (<?= (int)($cnt[$k] ?? 0) ?>)</a> <?php endforeach; ?></div>
<div class="card card--wide"><div class="tblwrap"><table class="tbl"><thead><tr><th>Date</th><th>Proforma</th><th>Customer</th><th>Seller</th><th>UPI ref</th><th class="r">Amount</th><th>Screenshot</th><th>Action</th></tr></thead><tbody>
<?php if (!$rows): ?><tr><td colspan="8" class="muted"><?= $tab === 'pending' ? 'You are all caught up. No payments are waiting.' : 'Nothing here yet.' ?></td></tr><?php endif; ?>
<?php foreach ($rows as $r): ?><tr><td><?= h(fmt_date($r['day'])) ?></td><td><a href="<?= h(url('proforma', ['id' => $r['invoice_id']])) ?>"><?= h($r['no']) ?></a><div class="muted tiny">Total Rs. <?= pf_num((float)$r['total']) ?></div></td><td><?= h($r['cust_name']) ?></td><td><?= h($r['seller']) ?></td><td><?= h($r['ref'] ?: '--') ?></td>
  <td class="r"><strong>Rs. <?= pf_num((float)$r['amount']) ?></strong></td>
  <td><?php if ($r['shot'] !== ''): ?><a href="<?= h(url('pfshot', ['id' => $r['id']])) ?>" target="_blank"><img src="<?= h(url('pfshot', ['id' => $r['id']])) ?>" alt="Payment screenshot" style="height:56px;width:auto;border:1px solid var(--line,#ddd);border-radius:4px"></a><?php else: ?><span class="chip chip--warn">No screenshot</span><?php endif; ?></td>
  <td><form method="post" action="<?= h(url('pfapprove', ['tab' => $tab])) ?>" style="display:flex;gap:6px;align-items:center;flex-wrap:wrap"><?= csrf_field() ?><input type="hidden" name="pid" value="<?= (int)$r['id'] ?>">
   <?php if ($tab === 'pending'): ?><button class="btn btn--sm" name="action" value="approve">Approve</button><input name="note" placeholder="Reason, if sending back" style="width:170px"><button class="btn btn--sm btn--ghost" name="action" value="reject">Send back</button>
   <?php else: ?><span class="muted tiny"><?= h($r['approved_by']) ?><?= $r['approved_at'] ? ' · ' . h(fmt_date(substr($r['approved_at'], 0, 10))) : '' ?><?= $r['note'] !== '' ? ' · ' . h($r['note']) : '' ?></span><button class="btn btn--sm btn--ghost" name="action" value="undo">Move back to waiting</button><?php endif; ?></form></td></tr><?php endforeach; ?>
</tbody></table></div></div>
<?php layout_foot();
