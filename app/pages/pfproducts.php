<?php
defined('DD') or exit;
$pdo = db(); $me = user();
if (!pf_is_manager($me)) { http_response_code(403); layout_head('Not allowed'); echo '<div class="card"><h1>Not allowed</h1><p class="muted">Only managers can change products and MRP.</p></div>'; layout_foot(); exit; }
$admin = in_array($me['role'], ['admin', 'ceo'], true);
if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    csrf_verify(); $act = (string)($_POST['action'] ?? ''); $now = date('Y-m-d H:i:s');
    if ($act === 'save') {
        $id = (int)$_POST['id']; $mrp = (float)$_POST['mrp'];
        if ($mrp <= 0) { flash('error', 'Enter a MRP above zero.'); }
        else { $pdo->prepare('UPDATE pf_product SET mrp=?, gst=?, hsn=?, flavours=?, active=?, updated_by=?, updated_at=? WHERE id=?')->execute([$mrp, max(0, min(40, (float)$_POST['gst'])), mb_substr(trim((string)$_POST['hsn']), 0, 20), mb_substr(trim((string)$_POST['flavours']), 0, 400), empty($_POST['inactive']) ? 1 : 0, $me['name'], $now, $id]); flash('success', 'Saved. New proformas use this MRP.'); }
    } elseif ($act === 'add') {
        $nm = mb_substr(trim((string)$_POST['name']), 0, 160); $mrp = (float)$_POST['mrp'];
        if ($nm === '' || $mrp <= 0) { flash('error', 'Enter the product name and MRP.'); }
        else { $pdo->prepare('INSERT OR IGNORE INTO pf_product (name, flavours, mrp, updated_by, updated_at) VALUES (?,?,?,?,?)')->execute([$nm, mb_substr(trim((string)$_POST['flavours']), 0, 400), $mrp, $me['name'], $now]); flash('success', 'Product added.'); }
    } elseif ($act === 'roles' && $admin) {
        set_setting('pf_managers', json_encode(array_values(array_map('intval', (array)($_POST['mgr'] ?? [])))));
        set_setting('pf_finance', json_encode(array_values(array_map('intval', (array)($_POST['fin'] ?? [])))));
        flash('success', 'Saved.');
    }
    redirect(url('pfproducts', ['q' => (string)($_GET['q'] ?? '')]));
}
$qs = trim((string)($_GET['q'] ?? ''));
$prods = array_values(array_filter(pf_products(false), fn($p) => $qs === '' || stripos($p['name'], $qs) !== false));
$users = $pdo->query("SELECT id, name, designation FROM users WHERE active = 1 ORDER BY name")->fetchAll();
$mg = pf_ids('pf_managers'); $fn = pf_ids('pf_finance');
layout_head('Products & MRP');
?>
<div class="pagehead"><div><h1>Products &amp; MRP</h1><p class="muted"><?= count($prods) ?> products · callers pick from this list and cannot change the MRP</p></div></div>
<?php if ($admin): ?><form method="post" class="card card--wide"><?= csrf_field() ?><input type="hidden" name="action" value="roles"><h2 style="margin-top:0">Who can do what</h2>
 <div style="display:flex;gap:32px;flex-wrap:wrap"><div><strong>Managers</strong> <span class="muted tiny">(change MRP and products)</span><br><?php foreach ($users as $u): ?><label style="display:block"><input type="checkbox" name="mgr[]" value="<?= (int)$u['id'] ?>" <?= in_array((int)$u['id'], $mg, true) ? 'checked' : '' ?>> <?= h($u['name']) ?></label><?php endforeach; ?></div>
 <div><strong>Finance team</strong> <span class="muted tiny">(approve payments)</span><br><?php foreach ($users as $u): ?><label style="display:block"><input type="checkbox" name="fin[]" value="<?= (int)$u['id'] ?>" <?= in_array((int)$u['id'], $fn, true) ? 'checked' : '' ?>> <?= h($u['name']) ?></label><?php endforeach; ?></div></div>
 <p class="muted tiny">Admins and the CEO can always do both.</p><button class="btn">Save</button></form><?php endif; ?>
<form method="get" class="filters" style="margin:12px 0"><input type="hidden" name="p" value="pfproducts"><input name="q" value="<?= h($qs) ?>" placeholder="Search product" onchange="this.form.submit()"></form>
<form method="post" class="card card--wide"><?= csrf_field() ?><input type="hidden" name="action" value="add"><div class="upform" style="flex-wrap:wrap;gap:10px"><label class="field grow"><span>New product name</span><input name="name"></label><label class="field"><span>MRP</span><input name="mrp" inputmode="decimal" style="width:100px"></label><label class="field grow"><span>Flavours (comma separated)</span><input name="flavours"></label><button class="btn">Add product</button></div></form>
<div class="card card--wide"><div class="tblwrap"><table class="tbl"><thead><tr><th>Product</th><th>Flavours</th><th>HSN</th><th>GST %</th><th>MRP</th><th>Off</th><th>Last changed</th><th></th></tr></thead><tbody>
<?php foreach ($prods as $p): $fid = 'pf' . (int)$p['id']; ?><tr>
 <td style="white-space:normal;min-width:220px"><?= h($p['name']) ?></td><td><input form="<?= $fid ?>" name="flavours" value="<?= h($p['flavours']) ?>" style="min-width:200px"></td><td><input form="<?= $fid ?>" name="hsn" value="<?= h($p['hsn']) ?>" style="width:70px"></td><td><input form="<?= $fid ?>" name="gst" value="<?= h((string)(float)$p['gst']) ?>" style="width:50px"></td>
 <td><input form="<?= $fid ?>" name="mrp" value="<?= h((string)(float)$p['mrp']) ?>" style="width:90px"></td><td><input form="<?= $fid ?>" type="checkbox" name="inactive" value="1" <?= $p['active'] ? '' : 'checked' ?> title="Hide from the list"></td><td class="muted tiny"><?= h($p['updated_by']) ?><br><?= h(substr($p['updated_at'], 0, 10)) ?></td>
 <td><form id="<?= $fid ?>" method="post" action="<?= h(url('pfproducts', ['q' => $qs])) ?>"><?= csrf_field() ?><input type="hidden" name="action" value="save"><input type="hidden" name="id" value="<?= (int)$p['id'] ?>"><button class="btn btn--sm">Save</button></form></td></tr><?php endforeach; ?>
</tbody></table></div></div>
<?php layout_foot();
