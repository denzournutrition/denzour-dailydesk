<?php
defined('DD') or exit;
$pdo = db(); $me = user(); $today = today();
if (!pf_can_use($me)) {
    http_response_code(403); layout_head('Not allowed');
    echo '<div class="card"><h1>Not allowed</h1><p class="muted">Proformas are for the offline team.</p><p><a class="btn" href="' . h(home_for($me)) . '">Back</a></p></div>';
    layout_foot(); exit;
}
$all = pf_sees_all($me) || om_is_manager($me); $tm = pf_team_ids($me);
$q = fn(string $sql, array $a = []) => (function () use ($pdo, $sql, $a) { $st = $pdo->prepare($sql); $st->execute($a); return $st->fetchAll(); })();
$idp = (string)($_GET['id'] ?? '');

if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    csrf_verify();
    $id = (int)($_POST['id'] ?? 0);
    if ($id > 0) { $ex = pf_load($id); if (!$ex || !pf_can_edit($me, $ex)) { flash('error', 'You cannot change this proforma.'); redirect(url('proforma')); } }
    if (($_POST['action'] ?? '') === 'delete' && $id > 0 && ($me['role'] ?? '') === 'admin') {
        foreach (['pf_item', 'pf_pay'] as $t) { $pdo->prepare("DELETE FROM $t WHERE invoice_id = ?")->execute([$id]); }
        $pdo->prepare('DELETE FROM pf_invoice WHERE id = ?')->execute([$id]); flash('ok', 'Proforma deleted.'); redirect(url('proforma'));
    }
    [$nid, $err] = pf_save($_POST, $me, $id);
    if ($err !== '') { flash('error', $err); $_SESSION['pf_old'] = $_POST; redirect(url('proforma', ['id' => $id > 0 ? $id : 'new'])); }
    flash('ok', 'Proforma saved. Use "Download PDF" to get the file.');
    redirect(url('proforma', ['id' => $nid]));
}

/* ----- form ----- */
if ($idp === 'new' || ctype_digit($idp)) {
    $inv = null;
    if (ctype_digit($idp)) { $inv = pf_load((int)$idp); if (!$inv || ($tm !== null && om_is_manager($me) && !pf_team_has($me, (int)$inv['seller_id']) && (int)$inv['created_by'] !== (int)$me['id']) || (!$all && (int)$inv['seller_id'] !== (int)$me['id'] && (int)$inv['created_by'] !== (int)$me['id'])) { flash('error', 'Proforma not found.'); redirect(url('proforma')); } }
    $old = $_SESSION['pf_old'] ?? null; unset($_SESSION['pf_old']);
    $pre = ['cust_name' => (string)($_GET['name'] ?? ''), 'phone' => (string)($_GET['phone'] ?? ''), 'city' => (string)($_GET['city'] ?? '')];
    $v = fn(string $k, string $d = '') => $old ? (string)($old[$k] ?? $d) : ($inv ? (string)($inv[$k] ?? $d) : ($pre[$k] ?? $d));
    $items = $old ? array_map(null, (array)($old['item'] ?? []), (array)($old['flavour'] ?? []), (array)($old['hsn'] ?? []), (array)($old['gst'] ?? []), (array)($old['mrp'] ?? []), (array)($old['rate'] ?? []), (array)($old['qty'] ?? []))
        : ($inv ? array_map(fn($r) => [$r['item'], $r['flavour'], $r['hsn'], $r['gst'], $r['mrp'], $r['rate'], $r['qty']], $inv['items']) : [['', '', '', 5, 0, 0, 1]]);
    $pays = $inv ? $inv['pays'] : [];
    if (!$pays) { $pays = [['id' => 0, 'day' => $today, 'ref' => '', 'amount' => '', 'status' => 'new', 'shot' => '']]; } // always show a payment row with the screenshot box
    if ($old) { $pays = array_map(fn($r) => ['id' => (int)($r['id'] ?? 0), 'day' => $r['day'] ?? '', 'ref' => $r['ref'] ?? '', 'amount' => $r['amount'] ?? '', 'status' => 'pending', 'shot' => ''], array_values((array)($old['pay'] ?? []))); }
    $ps = $inv ? pf_pay_sums($inv) : ['approved' => 0, 'pending' => 0, 'rejected' => 0];
    $sellers = $all ? array_values(array_filter($q("SELECT id, name, role, designation FROM users WHERE active = 1 ORDER BY name"), fn($u) => ct_person_for($u) !== '' && ($tm === null || in_array((int)$u['id'], $tm, true)))) : [];
    $prod = []; foreach (pf_products() as $r) { $prod[$r['name']] = ['flavours' => $r['flavours'] === '' ? [] : explode(',', $r['flavours']), 'hsn' => $r['hsn'], 'gst' => (float)$r['gst'], 'mrp' => (float)$r['mrp']]; }
    $mgr = pf_is_manager($me);
    $cust = []; foreach ($q('SELECT cust_name, phone, email, gstin, address, pin, city, district, state FROM pf_invoice WHERE id IN (SELECT MAX(id) FROM pf_invoice GROUP BY phone)') as $r) { $cust[$r['phone']] = $r; }
    $adm = ($me['role'] ?? '') === 'admin';
    layout_head($inv ? $inv['no'] : 'New proforma');
    ?>
<div class="pagehead"><div><h1><?= $inv ? h($inv['no']) : 'New proforma' ?></h1><p class="muted">Order proforma · prices include GST</p></div>
  <div class="pagehead__r"><?php if ($inv): ?><a class="btn" href="<?= h(url('pfpdf', ['id' => $inv['id']])) ?>"><?= icon('download') ?>Download PDF</a><?php endif; ?><a class="btn btn--ghost" href="<?= h(url('proforma')) ?>">All proformas</a></div></div>
<form method="post" action="<?= h(url('proforma', ['id' => $inv ? $inv['id'] : 'new'])) ?>" class="card card--wide" id="pf" enctype="multipart/form-data">
  <?= csrf_field() ?><input type="hidden" name="id" value="<?= $inv ? (int)$inv['id'] : 0 ?>">
  <h2 style="margin-top:0">Customer</h2>
  <div class="upform" style="flex-wrap:wrap;gap:10px">
    <label class="field"><span>Date</span><input type="date" name="day" value="<?= h($v('day', $today)) ?>" max="<?= h($today) ?>"></label>
    <label class="field"><span>Phone *</span><input name="phone" id="pf-phone" inputmode="tel" value="<?= h($v('phone')) ?>" required></label>
    <label class="field grow"><span>Shop / customer name *</span><input name="cust_name" value="<?= h($v('cust_name')) ?>" required></label>
    <label class="field"><span>Email</span><input name="email" value="<?= h($v('email')) ?>"></label>
    <label class="field"><span>GSTIN</span><input name="gstin" value="<?= h($v('gstin')) ?>"></label>
    <label class="field grow" style="min-width:100%"><span>Address</span><input name="address" value="<?= h($v('address')) ?>"></label>
    <label class="field"><span>PIN code</span><input name="pin" inputmode="numeric" value="<?= h($v('pin')) ?>"></label>
    <label class="field"><span>City / area</span><input name="city" value="<?= h($v('city')) ?>"></label>
    <label class="field"><span>District</span><input name="district" value="<?= h($v('district')) ?>"></label>
    <label class="field"><span>State</span><input name="state" value="<?= h($v('state')) ?>"></label>
  </div>
  <h2>Sale</h2>
  <div class="upform" style="flex-wrap:wrap;gap:10px">
    <?php if ($sellers): $cur = (int)($old['seller_id'] ?? ($inv['seller_id'] ?? $me['id'])); ?>
    <label class="field"><span>Sold by</span><select name="seller_id"><?php foreach ($sellers as $s): ?><option value="<?= (int)$s['id'] ?>" <?= (int)$s['id'] === $cur ? 'selected' : '' ?>><?= h($s['name']) ?></option><?php endforeach; ?></select></label>
    <?php endif; ?>
    <label class="field"><span>Certificate</span><input name="certificate" list="pf-cert" value="<?= h($v('certificate', 'Yes - Authentic')) ?>"><datalist id="pf-cert"><option value="Yes - Authentic"><option value="No"></datalist></label>
    <label class="field"><span>Customer pays by</span><select name="pay_mode" id="pf-mode"><option value="">UPI / bank transfer / cash</option><option value="card" <?= $v('pay_mode', !empty($inv['card_pay']) ? 'card' : '') === 'card' ? 'selected' : '' ?>>Credit card (+<?= PF_CARD_FEE ?>% charge)</option></select></label>
    <?php $sl = pf_schemes_live(); $curS = (string)$v('scheme', $inv['scheme'] ?? ''); if ($sl || $curS !== ''): ?><label class="field"><span>Special scheme</span><select name="scheme" id="pf-scheme"><option value="">No scheme</option><?php foreach ($sl as $sc): ?><option value="<?= h($sc['name']) ?>" <?= $curS === $sc['name'] ? 'selected' : '' ?>><?= h($sc['name']) ?></option><?php endforeach; ?><?php if ($curS !== '' && !in_array($curS, array_column($sl, 'name'), true)): ?><option value="<?= h($curS) ?>" selected><?= h($curS) ?></option><?php endif; ?></select></label><?php endif; ?>
    <label class="field"><span>Sample</span><input name="sample" value="<?= h($v('sample')) ?>" placeholder="e.g. Yes - 1-1PP"></label>
    <label class="field"><span>Status</span><select name="status"><?php foreach (PF_STATUS as $k => $l): ?><option value="<?= h($k) ?>" <?= $v('status', 'active') === $k ? 'selected' : '' ?>><?= h($l) ?></option><?php endforeach; ?></select></label>
  </div>
  <h2>Items</h2>
  <datalist id="pf-fl"></datalist><datalist id="pf-prod"><?php foreach ($prod as $nm => $_): ?><option value="<?= h($nm) ?>"><?php endforeach; ?></datalist>
  <div class="tblwrap"><table class="tbl" id="pf-items"><thead><tr><th>Item</th><th>Flavour</th><th>HSN</th><th>GST %</th><th>MRP</th><th>Rate</th><th>Qty</th><th class="r">Total</th><th></th></tr></thead><tbody>
  <?php foreach ($items as $it): ?>
    <tr><td><input name="item[]" list="pf-prod" value="<?= h((string)$it[0]) ?>" style="min-width:210px"></td><td><input name="flavour[]" list="pf-fl" value="<?= h((string)$it[1]) ?>" style="width:120px"></td><td><input name="hsn[]" value="<?= h((string)$it[2]) ?>" style="width:70px"></td>
      <td><input name="gst[]" inputmode="decimal" value="<?= h((string)$it[3]) ?>" style="width:56px"></td><td><input name="mrp[]" inputmode="decimal" value="<?= h((string)$it[4]) ?>" style="width:80px" <?= $mgr ? '' : 'readonly title="MRP is set by your manager"' ?>></td>
      <td><input name="rate[]" inputmode="decimal" value="<?= h((string)$it[5]) ?>" style="width:80px"></td><td><input name="qty[]" inputmode="numeric" value="<?= h((string)$it[6]) ?>" style="width:56px"></td><td class="r pf-line">0.00</td><td><button type="button" class="btn btn--sm btn--ghost pf-del">×</button></td></tr>
  <?php endforeach; ?></tbody></table></div>
  <p><button type="button" class="btn btn--sm btn--ghost" id="pf-add">+ Add item</button></p>
  <h2>Payment screenshot (advance / token)</h2>
  <p class="muted tiny" style="margin:0 0 8px">Upload the customer's payment screenshot. The date, UPI reference and amount are read from it automatically (check them before saving). The finance team approves each payment; only approved money counts as received and prints on the PDF.</p>
  <div class="tblwrap"><table class="tbl" id="pf-pays"><thead><tr><th>Date</th><th>UPI reference</th><th>Amount</th><th>Payment screenshot</th><th>Finance</th></tr></thead><tbody>
  <?php foreach ($pays as $n => $p): $ap = ($p['status'] ?? '') === 'approved'; $pid = (int)($p['id'] ?? 0); ?>
    <tr><td><?php if ($ap): ?><?= h(fmt_date($p['day'])) ?><?php else: ?><input type="date" name="pay[<?= $n ?>][day]" value="<?= h((string)$p['day']) ?>"><?php endif; ?><input type="hidden" name="pay[<?= $n ?>][id]" value="<?= $pid ?>"></td>
      <td><?php if ($ap): ?><?= h($p['ref']) ?><?php else: ?><input name="pay[<?= $n ?>][ref]" value="<?= h((string)$p['ref']) ?>"><?php endif; ?></td>
      <td><?php if ($ap): ?>Rs. <?= pf_num((float)$p['amount']) ?><?php else: ?><input name="pay[<?= $n ?>][amount]" inputmode="decimal" value="<?= h((string)$p['amount']) ?>" class="pf-pay" style="width:100px"><?php endif; ?></td>
      <td><?php if (($p['shot'] ?? '') !== '' && $pid): ?><a href="<?= h(url('pfshot', ['id' => $pid])) ?>" target="_blank">View</a> <?php endif; ?><?php if (!$ap): ?><input type="file" name="pay_shot[<?= $n ?>]" accept="image/*" style="max-width:190px"><?php endif; ?></td>
      <td><?php $st = $p['status'] ?? 'pending'; ?><span class="chip <?= $st === 'approved' ? 'chip--ok' : ($st === 'rejected' ? 'chip--warn' : '') ?>"><?= $st === 'approved' ? 'Approved' : ($st === 'rejected' ? 'Rejected' : ($pid ? 'Waiting' : 'New')) ?></span><?php if ($st === 'rejected' && ($p['note'] ?? '') !== ''): ?> <span class="muted tiny"><?= h($p['note']) ?></span><?php endif; ?></td></tr>
  <?php endforeach; ?></tbody></table></div>
  <p><button type="button" class="btn btn--sm btn--ghost" id="pf-addpay">+ Add payment</button></p>
  <label class="field"><span>Notes (printed on the PDF)</span><input name="notes" value="<?= h($v('notes')) ?>" maxlength="400"></label>
  <div class="kpis" style="margin-top:14px"><div class="kpi"><div class="kpi__top"><span class="kpi__l">Item total</span></div><div class="kpi__v" id="pf-t">0.00</div></div>
    <div class="kpi" id="pf-feebox" style="display:none"><div class="kpi__top"><span class="kpi__l">Credit card charge (<?= PF_CARD_FEE ?>%)</span></div><div class="kpi__v" id="pf-f">0.00</div><div class="kpi__s">customer pays this extra</div></div>
    <div class="kpi"><div class="kpi__top"><span class="kpi__l">Discount</span></div><div class="kpi__v" id="pf-d">0.00</div></div>
    <div class="kpi"><div class="kpi__top"><span class="kpi__l">Payments entered</span></div><div class="kpi__v" id="pf-a">0.00</div><div class="kpi__s">Approved Rs. <?= pf_num((float)$ps['approved']) ?></div></div>
    <div class="kpi"><div class="kpi__top"><span class="kpi__l">Balance due (incl. card charge)</span></div><div class="kpi__v" id="pf-b">0.00</div></div></div>
  <div class="actions"><button class="btn" type="submit"><?= $inv ? 'Save changes' : 'Create proforma' ?></button>
    <?php if ($inv && $adm): ?><button class="btn btn--ghost" type="submit" name="action" value="delete" formnovalidate data-confirm="Delete this proforma for good?">Delete</button><?php endif; ?></div>
</form>
<script type="application/json" id="pf-data"><?= json_encode(['prod' => $prod, 'cust' => $cust, 'fee' => PF_CARD_FEE, 'schemes' => array_map(fn($x) => ['n' => $x['name'], 'p' => $x['product'], 'k' => $x['kind'], 'v' => (float)$x['value'], 'm' => (int)$x['min_qty'], 'note' => $x['note']], pf_schemes_live()), 'today' => $today, 'base' => $GLOBALS['BASE'] . '/assets/ocr/'], JSON_UNESCAPED_UNICODE | JSON_HEX_TAG | JSON_HEX_AMP | JSON_UNESCAPED_SLASHES) ?></script>
<script src="<?= h(asset('proforma.js')) ?>" defer></script>
<?php layout_foot(); exit; }

/* ----- list ----- */
$ym = preg_match('/^\d{4}-\d{2}$/', (string)($_GET['month'] ?? '')) ? (string)$_GET['month'] : substr($today, 0, 7);
$from = $ym . '-01'; $to = date('Y-m-t', strtotime($from));
$sid = $all ? (int)($_GET['seller'] ?? 0) : (int)$me['id'];
$where = 'day BETWEEN ? AND ?' . ($sid ? ' AND seller_id = ' . $sid : '') . ($tm !== null && $all ? ' AND seller_id IN (' . ($tm ? implode(',', $tm) : '0') . ')' : '');
$rows = $q("SELECT i.*, COALESCE((SELECT SUM(amount) FROM pf_pay p WHERE p.invoice_id = i.id AND p.status = 'approved'), 0) appr, COALESCE((SELECT SUM(amount) FROM pf_pay p WHERE p.invoice_id = i.id AND p.status = 'pending'), 0) pend FROM pf_invoice i WHERE $where ORDER BY day DESC, id DESC", [$from, $to]);
foreach ($rows as &$r) { $r['pay_state'] = pf_pay_state((float)$r['total'] + (float)$r['card_fee'], (float)$r['appr'], (float)$r['pend']); } unset($r);
$live = array_filter($rows, fn($r) => $r['status'] === 'active');
$rev = array_sum(array_column($live, 'total')); $feeT = array_sum(array_column($live, 'card_fee')); $adv = array_sum(array_column($live, 'appr')); $pend = array_sum(array_column($live, 'pend'));
$pf = (string)($_GET['pay'] ?? ''); if (isset(PF_PAY_LABEL[$pf])) { $rows = array_values(array_filter($rows, fn($r) => $r['pay_state'] === $pf && $r['status'] === 'active')); } else { $pf = ''; }
$bySeller = $all && !$sid ? array_values(array_filter(pf_sales($from, $to), fn($r) => $tm === null || in_array((int)$r['seller_id'], $tm, true))) : [];
$sellers = $all ? array_values(array_filter($q("SELECT DISTINCT seller_id, seller FROM pf_invoice ORDER BY seller"), fn($r) => $tm === null || in_array((int)$r["seller_id"], $tm, true))) : [];
$kpi = fn(string $l, string $v, string $s = '') => '<div class="kpi"><div class="kpi__top"><span class="kpi__l">' . h($l) . '</span></div><div class="kpi__v">' . h($v) . '</div><div class="kpi__s">' . h($s) . '</div></div>';
layout_head('Proformas');
?>
<div class="pagehead"><div><h1>Proformas</h1><p class="muted">Offline team orders · <?= h(date('F Y', strtotime($from))) ?><?= $all ? '' : ' · your sales' ?></p></div>
  <div class="pagehead__r"><a class="btn btn--ghost" href="<?= h(url('pfreport')) ?>">Reports</a><a class="btn" href="<?= h(url('proforma', ['id' => 'new'])) ?>">+ New proforma</a></div></div>
<form method="get" class="filters" style="margin:0 0 12px"><input type="hidden" name="p" value="proforma">
  <input type="month" name="month" value="<?= h($ym) ?>" data-autosubmit>
  <select name="pay" data-autosubmit><option value="">All payment states</option><?php foreach (PF_PAY_LABEL as $k => $l): ?><option value="<?= h($k) ?>" <?= $pf === $k ? 'selected' : '' ?>><?= h($l) ?></option><?php endforeach; ?></select>
  <?php if ($all): ?><select name="seller" data-autosubmit><option value="0">Everyone</option><?php foreach ($sellers as $s): ?><option value="<?= (int)$s['seller_id'] ?>" <?= $sid === (int)$s['seller_id'] ? 'selected' : '' ?>><?= h($s['seller']) ?></option><?php endforeach; ?></select><?php endif; ?></form>
<div class="kpis">
  <?= $kpi('Sale booked', 'Rs. ' . pf_num($rev), count($live) . ' proformas') ?>
  <?= $kpi('Received (approved)', 'Rs. ' . pf_num($adv), $rev > 0 ? round($adv / $rev * 100) . '% of sale' : '') ?>
  <?= $kpi('Awaiting finance', 'Rs. ' . pf_num($pend), 'screenshots to approve') ?>
  <?= $kpi('Balance to collect', 'Rs. ' . pf_num($rev + $feeT - $adv), 'booked' . ($feeT > 0 ? ' + card charge' : '') . ' minus approved') ?>
  <?= $kpi('RTO / cancelled', (string)(count($rows) - count($live)), 'not counted in sale') ?>
</div>
<?php if ($bySeller): ?><div class="card card--wide"><h2 style="margin-top:0">Seller-wise sale</h2><div class="tblwrap"><table class="tbl"><thead><tr><th>Seller</th><th class="r">Proformas</th><th class="r">Booked</th><th class="r">Approved</th><th class="r">Awaiting</th><th class="r">Balance</th><th>Share</th></tr></thead><tbody>
<?php foreach ($bySeller as $s): ?><tr><td><?= h($s['seller']) ?></td><td class="r"><?= (int)$s['n'] ?></td><td class="r"><strong>Rs. <?= pf_num((float)$s['rev']) ?></strong></td><td class="r">Rs. <?= pf_num((float)$s['appr']) ?></td><td class="r">Rs. <?= pf_num((float)$s['pend']) ?></td><td class="r">Rs. <?= pf_num((float)$s['rev'] - (float)$s['appr']) ?></td><td><?= $rev > 0 ? round($s['rev'] / $rev * 100, 1) : 0 ?>%</td></tr><?php endforeach; ?></tbody></table></div></div><?php endif; ?>
<div class="card card--wide"><div class="tblwrap"><table class="tbl"><thead><tr><th>No</th><th>Date</th><th>Customer</th><th>Seller</th><th class="r">Total</th><th class="r">Approved</th><th class="r">Balance</th><th>Payment</th><th></th></tr></thead><tbody>
<?php if (!$rows): ?><tr><td colspan="9" class="muted">No proformas this month.</td></tr><?php endif; ?>
<?php foreach ($rows as $r): ?><tr><td><a href="<?= h(url('proforma', ['id' => $r['id']])) ?>"><?= h($r['no']) ?></a></td><td><?= h(fmt_date($r['day'])) ?></td><td><?= h($r['cust_name']) ?> <span class="muted tiny"><?= h($r['phone']) ?></span></td><td><?= h($r['seller']) ?></td>
  <td class="r">Rs. <?= pf_num((float)$r['total']) ?><?= (float)$r['card_fee'] > 0 ? '<div class="muted tiny">+ ' . pf_num((float)$r['card_fee']) . ' card charge</div>' : '' ?></td><td class="r">Rs. <?= pf_num((float)$r['appr']) ?><?= (float)$r['pend'] > 0 ? '<div class="muted tiny">+ ' . pf_num((float)$r['pend']) . ' waiting</div>' : '' ?></td><td class="r">Rs. <?= pf_num(max(0, (float)$r['total'] + (float)$r['card_fee'] - (float)$r['appr'])) ?></td>
  <td><?php if ((int)($r['pi_ok'] ?? 1) !== 1 && $r['status'] === 'active'): ?><span class="chip chip--warn"><?= (int)$r['pi_ok'] === 2 ? 'Sent back by manager' : 'Waiting for manager' ?></span><?php elseif ($r['status'] !== 'active'): ?><span class="chip chip--warn"><?= h(PF_STATUS[$r['status']] ?? $r['status']) ?></span><?php else: ?><span class="chip <?= $r['pay_state'] === 'paid' ? 'chip--ok' : ($r['pay_state'] === 'none' ? 'chip--warn' : '') ?>"><?= h(PF_PAY_LABEL[$r['pay_state']]) ?></span><?php endif; ?></td>
  <td><a class="btn btn--sm btn--ghost" href="<?= h(url('pfpdf', ['id' => $r['id']])) ?>">PDF</a></td></tr><?php endforeach; ?></tbody></table></div></div>
<?php layout_foot();
