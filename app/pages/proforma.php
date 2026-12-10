<?php
defined('DD') or exit;
$pdo = db(); $me = user(); $today = today();
if (!pf_can_use($me)) {
    http_response_code(403); layout_head('Not allowed');
    echo '<div class="card"><h1>Not allowed</h1><p class="muted">Proformas are for the offline team.</p><p><a class="btn" href="' . h(home_for($me)) . '">Back</a></p></div>';
    layout_foot(); exit;
}
$all = pf_sees_all($me);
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
    if (ctype_digit($idp)) { $inv = pf_load((int)$idp); if (!$inv || (!$all && (int)$inv['seller_id'] !== (int)$me['id'] && (int)$inv['created_by'] !== (int)$me['id'])) { flash('error', 'Proforma not found.'); redirect(url('proforma')); } }
    $old = $_SESSION['pf_old'] ?? null; unset($_SESSION['pf_old']);
    $pre = ['cust_name' => (string)($_GET['name'] ?? ''), 'phone' => (string)($_GET['phone'] ?? ''), 'city' => (string)($_GET['city'] ?? '')];
    $v = fn(string $k, string $d = '') => $old ? (string)($old[$k] ?? $d) : ($inv ? (string)($inv[$k] ?? $d) : ($pre[$k] ?? $d));
    $items = $old ? array_map(null, (array)($old['item'] ?? []), (array)($old['flavour'] ?? []), (array)($old['hsn'] ?? []), (array)($old['gst'] ?? []), (array)($old['mrp'] ?? []), (array)($old['rate'] ?? []), (array)($old['qty'] ?? []))
        : ($inv ? array_map(fn($r) => [$r['item'], $r['flavour'], $r['hsn'], $r['gst'], $r['mrp'], $r['rate'], $r['qty']], $inv['items']) : [['', '', '', 5, 0, 0, 1]]);
    $pays = $inv ? $inv['pays'] : [];
    if (!$pays) { $pays = [['id' => 0, 'day' => $today, 'ref' => '', 'amount' => '', 'status' => 'new', 'shot' => '']]; } // always show a payment row with the screenshot box
    if ($old) { $pays = array_map(fn($r) => ['id' => (int)($r['id'] ?? 0), 'day' => $r['day'] ?? '', 'ref' => $r['ref'] ?? '', 'amount' => $r['amount'] ?? '', 'status' => 'pending', 'shot' => ''], array_values((array)($old['pay'] ?? []))); }
    $ps = $inv ? pf_pay_sums($inv) : ['approved' => 0, 'pending' => 0, 'rejected' => 0];
    $sellers = $all ? array_values(array_filter($q("SELECT id, name, role, designation FROM users WHERE active = 1 ORDER BY name"), fn($u) => ct_person_for($u) !== '')) : [];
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
    <div class="kpi"><div class="kpi__top"><span class="kpi__l">Discount</span></div><div class="kpi__v" id="pf-d">0.00</div></div>
    <div class="kpi"><div class="kpi__top"><span class="kpi__l">Payments entered</span></div><div class="kpi__v" id="pf-a">0.00</div><div class="kpi__s">Approved Rs. <?= pf_num((float)$ps['approved']) ?></div></div>
    <div class="kpi"><div class="kpi__top"><span class="kpi__l">Balance due</span></div><div class="kpi__v" id="pf-b">0.00</div></div></div>
  <div class="actions"><button class="btn" type="submit"><?= $inv ? 'Save changes' : 'Create proforma' ?></button>
    <?php if ($inv && $adm): ?><button class="btn btn--ghost" type="submit" name="action" value="delete" formnovalidate onclick="return confirm('Delete this proforma for good?')">Delete</button><?php endif; ?></div>
</form>
<script>
(function(){
  var prod=<?= json_encode($prod, JSON_UNESCAPED_UNICODE | JSON_HEX_TAG) ?>, cust=<?= json_encode($cust, JSON_UNESCAPED_UNICODE | JSON_HEX_TAG) ?>;
  var f=document.getElementById('pf'), tb=document.querySelector('#pf-items tbody');
  var n=function(v){v=parseFloat(String(v).replace(/,/g,''));return isNaN(v)?0:v;}, fm=function(v){return v.toLocaleString('en-IN',{minimumFractionDigits:2,maximumFractionDigits:2});};
  function calc(){var t=0,m=0;tb.querySelectorAll('tr').forEach(function(r){var i=r.querySelectorAll('input'),q=Math.max(0,n(i[6].value)),l=n(i[5].value)*q;r.querySelector('.pf-line').textContent=fm(l);t+=l;m+=n(i[4].value)*q;});
    var a=0;f.querySelectorAll('.pf-pay').forEach(function(x){a+=n(x.value);});
    document.getElementById('pf-t').textContent=fm(t);document.getElementById('pf-d').textContent=fm(m-t);document.getElementById('pf-a').textContent=fm(a);document.getElementById('pf-b').textContent=fm(t-a);}
  f.addEventListener('input',function(e){var r=e.target.closest('#pf-items tr');
    if(r&&e.target.name==='item[]'&&prod[e.target.value]){var p=prod[e.target.value],i=r.querySelectorAll('input');i[1].value=p.flavours.length===1?p.flavours[0]:'';i[2].value=p.hsn;i[3].value=p.gst;i[4].value=p.mrp;}
    calc();});
  document.getElementById('pf-add').onclick=function(){var c=tb.lastElementChild.cloneNode(true);c.querySelectorAll('input').forEach(function(i){i.value='';});var q=c.querySelectorAll('input');q[3].value=5;q[4].value=0;q[5].value=0;q[6].value=1;tb.appendChild(c);calc();};
  tb.addEventListener('click',function(e){if(e.target.classList.contains('pf-del')&&tb.children.length>1){e.target.closest('tr').remove();calc();}});
  f.addEventListener('focusin',function(e){if(e.target.name==='flavour[]'){var p=prod[e.target.closest('tr').querySelector('input[name="item[]"]').value],d=document.getElementById('pf-fl');d.innerHTML='';(p?p.flavours:[]).forEach(function(x){var o=document.createElement('option');o.value=x;d.appendChild(o);});}});
  var pn=document.querySelectorAll('#pf-pays tbody tr').length;
  document.getElementById('pf-addpay').onclick=function(){var b=document.querySelector('#pf-pays tbody'),t=document.createElement('tr');
    t.innerHTML='<td><input type="date" name="pay['+pn+'][day]" value="<?= h($today) ?>"><input type="hidden" name="pay['+pn+'][id]" value="0"></td><td><input name="pay['+pn+'][ref]"></td><td><input name="pay['+pn+'][amount]" inputmode="decimal" class="pf-pay" style="width:100px"></td><td><input type="file" name="pay_shot['+pn+']" accept="image/*" style="max-width:190px"></td><td><span class="chip">New</span></td>';b.appendChild(t);pn++;};
  document.getElementById('pf-phone').addEventListener('change',function(){var c=cust[this.value.replace(/\D/g,'')];if(!c)return;['cust_name','email','gstin','address','pin','city','district','state'].forEach(function(k){var i=f.elements[k];if(i&&!i.value)i.value=c[k]||'';});});

  /* Payment screenshot: read the date, UPI reference and amount from the picture (in the browser, nothing is sent anywhere) and fill the row. The caller can still correct them. */
  var ocrLoad=null;function loadOcr(){if(window.Tesseract)return Promise.resolve();if(!ocrLoad)ocrLoad=new Promise(function(ok,no){var sc=document.createElement('script');sc.src='https://cdn.jsdelivr.net/npm/tesseract.js@5/dist/tesseract.min.js';sc.onload=ok;sc.onerror=no;document.head.appendChild(sc);});return ocrLoad;}
  var MON={jan:1,feb:2,mar:3,apr:4,may:5,jun:6,jul:7,aug:8,sep:9,oct:10,nov:11,dec:12};
  function pad(n){return (n<10?'0':'')+n;}
  function readPay(t){var o={};t=t.replace(/₹/g,'Rs ').replace(/[|]/g,' ');
    var m=t.match(/(?:UPI\s*Ref(?:erence)?(?:\s*(?:No|ID|Number)\.?)?|UTR(?:\s*(?:No|Number)\.?)?|Transaction\s*ID|Ref(?:erence)?\s*(?:No|ID|Number)\.?)\s*[:#\-]?\s*([A-Za-z0-9]{8,30})/i);
    if(m){o.ref=m[1];}else{var d=t.match(/\b\d{12}\b/);if(d)o.ref=d[0];}
    var am=t.match(/(?:Rs\.?|INR|₹|₹)\s*([0-9][0-9,]*(?:\.\d{1,2})?)/i);
    if(!am){var all=(t.match(/\b\d{1,3}(?:,\d{2,3})+(?:\.\d{1,2})?\b|\b\d{2,7}\.\d{2}\b/g)||[]).map(function(x){return parseFloat(x.replace(/,/g,''));}).filter(function(x){return x>0&&x<10000000;});if(all.length)o.amount=Math.max.apply(null,all);}
    else{o.amount=parseFloat(am[1].replace(/,/g,''));}
    var ds=t.match(/\b(\d{1,2})\s*(?:st|nd|rd|th)?[\s\-\/,]+(jan|feb|mar|apr|may|jun|jul|aug|sep|oct|nov|dec)[a-z]*[\s\-\/,]+(\d{4})\b/i),y,mo,da;
    if(ds){da=+ds[1];mo=MON[ds[2].toLowerCase()];y=+ds[3];}
    else{ds=t.match(/\b(jan|feb|mar|apr|may|jun|jul|aug|sep|oct|nov|dec)[a-z]*\s+(\d{1,2})(?:st|nd|rd|th)?,?\s+(\d{4})\b/i);
      if(ds){mo=MON[ds[1].toLowerCase()];da=+ds[2];y=+ds[3];}
      else{ds=t.match(/\b(\d{1,2})[\/\-.](\d{1,2})[\/\-.](\d{4})\b/);if(ds){da=+ds[1];mo=+ds[2];y=+ds[3];}}}
    if(y&&mo&&da&&mo<=12&&da<=31){var iso=y+'-'+pad(mo)+'-'+pad(da);if(iso<='<?= h($today) ?>')o.day=iso;}
    return o;}
  f.addEventListener('change',function(e){var inp=e.target;if(!inp||inp.type!=='file'||inp.name.indexOf('pay_shot')!==0||!inp.files[0])return;
    var tr=inp.closest('tr'),note=tr.querySelector('.pf-ocr');if(!note){note=document.createElement('div');note.className='pf-ocr muted tiny';inp.parentNode.appendChild(note);}
    note.textContent='Reading the screenshot…';
    loadOcr().then(function(){return Tesseract.recognize(inp.files[0],'eng');}).then(function(r){var o=readPay(r.data.text||'');
      var day=tr.querySelector('input[type=date]'),ref=tr.querySelector('input[name$="[ref]"]'),amt=tr.querySelector('input[name$="[amount]"]'),got=[];
      if(o.day&&day){day.value=o.day;got.push('date');}if(o.ref&&ref){ref.value=o.ref;got.push('UPI reference');}if(o.amount&&amt){amt.value=o.amount;got.push('amount');}
      note.textContent=got.length?'Filled from the screenshot: '+got.join(', ')+'. Please check them.':'Could not read this screenshot. Please type the amount, date and reference.';calc();})
    .catch(function(){note.textContent='Could not read the screenshot here. Please type the amount, date and reference.';});});
  calc();
})();
</script>
<?php layout_foot(); exit; }

/* ----- list ----- */
$ym = preg_match('/^\d{4}-\d{2}$/', (string)($_GET['month'] ?? '')) ? (string)$_GET['month'] : substr($today, 0, 7);
$from = $ym . '-01'; $to = date('Y-m-t', strtotime($from));
$sid = $all ? (int)($_GET['seller'] ?? 0) : (int)$me['id'];
$where = 'day BETWEEN ? AND ?' . ($sid ? ' AND seller_id = ' . $sid : '');
$rows = $q("SELECT i.*, COALESCE((SELECT SUM(amount) FROM pf_pay p WHERE p.invoice_id = i.id AND p.status = 'approved'), 0) appr, COALESCE((SELECT SUM(amount) FROM pf_pay p WHERE p.invoice_id = i.id AND p.status = 'pending'), 0) pend FROM pf_invoice i WHERE $where ORDER BY day DESC, id DESC", [$from, $to]);
foreach ($rows as &$r) { $r['pay_state'] = pf_pay_state((float)$r['total'], (float)$r['appr'], (float)$r['pend']); } unset($r);
$live = array_filter($rows, fn($r) => $r['status'] === 'active');
$rev = array_sum(array_column($live, 'total')); $adv = array_sum(array_column($live, 'appr')); $pend = array_sum(array_column($live, 'pend'));
$pf = (string)($_GET['pay'] ?? ''); if (isset(PF_PAY_LABEL[$pf])) { $rows = array_values(array_filter($rows, fn($r) => $r['pay_state'] === $pf && $r['status'] === 'active')); } else { $pf = ''; }
$bySeller = $all && !$sid ? pf_sales($from, $to) : [];
$sellers = $all ? $q("SELECT DISTINCT seller_id, seller FROM pf_invoice ORDER BY seller") : [];
$kpi = fn(string $l, string $v, string $s = '') => '<div class="kpi"><div class="kpi__top"><span class="kpi__l">' . h($l) . '</span></div><div class="kpi__v">' . h($v) . '</div><div class="kpi__s">' . h($s) . '</div></div>';
layout_head('Proformas');
?>
<div class="pagehead"><div><h1>Proformas</h1><p class="muted">Offline team orders · <?= h(date('F Y', strtotime($from))) ?><?= $all ? '' : ' · your sales' ?></p></div>
  <div class="pagehead__r"><a class="btn btn--ghost" href="<?= h(url('pfreport')) ?>">Reports</a><a class="btn" href="<?= h(url('proforma', ['id' => 'new'])) ?>">+ New proforma</a></div></div>
<form method="get" class="filters" style="margin:0 0 12px"><input type="hidden" name="p" value="proforma">
  <input type="month" name="month" value="<?= h($ym) ?>" onchange="this.form.submit()">
  <select name="pay" onchange="this.form.submit()"><option value="">All payment states</option><?php foreach (PF_PAY_LABEL as $k => $l): ?><option value="<?= h($k) ?>" <?= $pf === $k ? 'selected' : '' ?>><?= h($l) ?></option><?php endforeach; ?></select>
  <?php if ($all): ?><select name="seller" onchange="this.form.submit()"><option value="0">Everyone</option><?php foreach ($sellers as $s): ?><option value="<?= (int)$s['seller_id'] ?>" <?= $sid === (int)$s['seller_id'] ? 'selected' : '' ?>><?= h($s['seller']) ?></option><?php endforeach; ?></select><?php endif; ?></form>
<div class="kpis">
  <?= $kpi('Sale booked', 'Rs. ' . pf_num($rev), count($live) . ' proformas') ?>
  <?= $kpi('Received (approved)', 'Rs. ' . pf_num($adv), $rev > 0 ? round($adv / $rev * 100) . '% of sale' : '') ?>
  <?= $kpi('Awaiting finance', 'Rs. ' . pf_num($pend), 'screenshots to approve') ?>
  <?= $kpi('Balance to collect', 'Rs. ' . pf_num($rev - $adv), 'booked minus approved') ?>
  <?= $kpi('RTO / cancelled', (string)(count($rows) - count($live)), 'not counted in sale') ?>
</div>
<?php if ($bySeller): ?><div class="card card--wide"><h2 style="margin-top:0">Seller-wise sale</h2><div class="tblwrap"><table class="tbl"><thead><tr><th>Seller</th><th class="r">Proformas</th><th class="r">Booked</th><th class="r">Approved</th><th class="r">Awaiting</th><th class="r">Balance</th><th>Share</th></tr></thead><tbody>
<?php foreach ($bySeller as $s): ?><tr><td><?= h($s['seller']) ?></td><td class="r"><?= (int)$s['n'] ?></td><td class="r"><strong>Rs. <?= pf_num((float)$s['rev']) ?></strong></td><td class="r">Rs. <?= pf_num((float)$s['appr']) ?></td><td class="r">Rs. <?= pf_num((float)$s['pend']) ?></td><td class="r">Rs. <?= pf_num((float)$s['rev'] - (float)$s['appr']) ?></td><td><?= $rev > 0 ? round($s['rev'] / $rev * 100, 1) : 0 ?>%</td></tr><?php endforeach; ?></tbody></table></div></div><?php endif; ?>
<div class="card card--wide"><div class="tblwrap"><table class="tbl"><thead><tr><th>No</th><th>Date</th><th>Customer</th><th>Seller</th><th class="r">Total</th><th class="r">Approved</th><th class="r">Balance</th><th>Payment</th><th></th></tr></thead><tbody>
<?php if (!$rows): ?><tr><td colspan="9" class="muted">No proformas this month.</td></tr><?php endif; ?>
<?php foreach ($rows as $r): ?><tr><td><a href="<?= h(url('proforma', ['id' => $r['id']])) ?>"><?= h($r['no']) ?></a></td><td><?= h(fmt_date($r['day'])) ?></td><td><?= h($r['cust_name']) ?> <span class="muted tiny"><?= h($r['phone']) ?></span></td><td><?= h($r['seller']) ?></td>
  <td class="r">Rs. <?= pf_num((float)$r['total']) ?></td><td class="r">Rs. <?= pf_num((float)$r['appr']) ?><?= (float)$r['pend'] > 0 ? '<div class="muted tiny">+ ' . pf_num((float)$r['pend']) . ' waiting</div>' : '' ?></td><td class="r">Rs. <?= pf_num((float)$r['total'] - (float)$r['appr']) ?></td>
  <td><?php if ($r['status'] !== 'active'): ?><span class="chip chip--warn"><?= h(PF_STATUS[$r['status']] ?? $r['status']) ?></span><?php else: ?><span class="chip <?= $r['pay_state'] === 'paid' ? 'chip--ok' : ($r['pay_state'] === 'none' ? 'chip--warn' : '') ?>"><?= h(PF_PAY_LABEL[$r['pay_state']]) ?></span><?php endif; ?></td>
  <td><a class="btn btn--sm btn--ghost" href="<?= h(url('pfpdf', ['id' => $r['id']])) ?>">PDF</a></td></tr><?php endforeach; ?></tbody></table></div></div>
<?php layout_foot();
