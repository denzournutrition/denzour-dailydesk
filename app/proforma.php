<?php
defined('DD') or exit;
/* Order proformas (PI) for the offline team: made in DailyDesk, downloaded as a PDF, and counted as each seller's sale. */

const PF_CARD_FEE = 2.5; // % extra the customer pays when settling by credit card
const PF_STATUS = ['active' => 'Active', 'rto' => 'RTO', 'cancelled' => 'Cancelled'];
const PF_FIRST_NO = 565; // PI-2026-0565 was the last one made before DailyDesk, so numbering carries on from 0566

function pf_migrate(PDO $pdo): void
{
    $pdo->exec("CREATE TABLE IF NOT EXISTS pf_invoice (
        id INTEGER PRIMARY KEY AUTOINCREMENT, no TEXT NOT NULL UNIQUE, day TEXT NOT NULL, placed_at TEXT NOT NULL DEFAULT '',
        seller_id INTEGER NOT NULL DEFAULT 0, seller TEXT NOT NULL DEFAULT '', prepared_by TEXT NOT NULL DEFAULT '', created_by INTEGER NOT NULL DEFAULT 0,
        cust_name TEXT NOT NULL DEFAULT '', phone TEXT NOT NULL DEFAULT '', email TEXT NOT NULL DEFAULT '', gstin TEXT NOT NULL DEFAULT '',
        address TEXT NOT NULL DEFAULT '', pin TEXT NOT NULL DEFAULT '', city TEXT NOT NULL DEFAULT '', district TEXT NOT NULL DEFAULT '', state TEXT NOT NULL DEFAULT '',
        certificate TEXT NOT NULL DEFAULT '', sample TEXT NOT NULL DEFAULT '', notes TEXT NOT NULL DEFAULT '',
        mrp_total REAL NOT NULL DEFAULT 0, total REAL NOT NULL DEFAULT 0, advance REAL NOT NULL DEFAULT 0,
        status TEXT NOT NULL DEFAULT 'active', created_at TEXT NOT NULL DEFAULT '', updated_at TEXT NOT NULL DEFAULT '')");
    $pdo->exec("CREATE TABLE IF NOT EXISTS pf_item (
        invoice_id INTEGER NOT NULL, line INTEGER NOT NULL DEFAULT 0, item TEXT NOT NULL DEFAULT '', flavour TEXT NOT NULL DEFAULT '', hsn TEXT NOT NULL DEFAULT '',
        gst REAL NOT NULL DEFAULT 5, mrp REAL NOT NULL DEFAULT 0, rate REAL NOT NULL DEFAULT 0, qty INTEGER NOT NULL DEFAULT 1)");
    $pdo->exec("CREATE TABLE IF NOT EXISTS pf_pay (invoice_id INTEGER NOT NULL, line INTEGER NOT NULL DEFAULT 0, day TEXT NOT NULL DEFAULT '', ref TEXT NOT NULL DEFAULT '', amount REAL NOT NULL DEFAULT 0)");
    $have = array_column($pdo->query('PRAGMA table_info(pf_pay)')->fetchAll(), 'name');
    foreach (['status' => "TEXT NOT NULL DEFAULT 'pending'", 'shot' => "TEXT NOT NULL DEFAULT ''", 'shot_hash' => "TEXT NOT NULL DEFAULT ''", 'approved_by' => "TEXT NOT NULL DEFAULT ''", 'approved_at' => "TEXT NOT NULL DEFAULT ''", 'note' => "TEXT NOT NULL DEFAULT ''", 'added_by' => 'INTEGER NOT NULL DEFAULT 0'] as $c => $d) {
        if (!in_array($c, $have, true)) { $pdo->exec("ALTER TABLE pf_pay ADD COLUMN $c $d"); }
    }
    $ih = array_column($pdo->query('PRAGMA table_info(pf_invoice)')->fetchAll(), 'name');
    foreach (['card_pay' => 'INTEGER NOT NULL DEFAULT 0', 'card_fee' => 'REAL NOT NULL DEFAULT 0'] as $c => $d) { if (!in_array($c, $ih, true)) { $pdo->exec("ALTER TABLE pf_invoice ADD COLUMN $c $d"); } }
    foreach ($pdo->query("SELECT rowid r, shot FROM pf_pay WHERE shot != '' AND shot_hash = ''")->fetchAll() as $r) { // fingerprint screenshots uploaded before duplicate checking existed
        $f = dirname(__DIR__) . '/data/uploads/pay/' . $r['shot']; if (preg_match('/^[a-f0-9]{20}\.(png|jpg|webp)$/', $r['shot']) && is_file($f)) { $pdo->prepare('UPDATE pf_pay SET shot_hash = ? WHERE rowid = ?')->execute([sha1_file($f), $r['r']]); }
    }
    $pdo->exec('CREATE INDEX IF NOT EXISTS pf_inv_day ON pf_invoice (day, seller_id)');
    $pdo->exec('CREATE INDEX IF NOT EXISTS pf_item_i ON pf_item (invoice_id)');
    $pdo->exec('CREATE INDEX IF NOT EXISTS pf_pay_i ON pf_pay (invoice_id)');
}

/** Who may see every proforma: admins, CEO and people given dashboard access. Everyone else sees only their own. */
function pf_sees_all(array $u): bool { return in_array($u['role'] ?? '', ['admin', 'ceo'], true) || !empty($u['dash_access']); }
function pf_can_use(array $u): bool { return pf_sees_all($u) || om_is_manager($u) || ct_person_for($u) !== ''; }
function pf_can_edit(array $u, array $inv): bool { return in_array($u['role'] ?? '', ['admin'], true) || (int)$inv['seller_id'] === (int)$u['id'] || (int)$inv['created_by'] === (int)$u['id'] || (om_is_manager($u) && pf_team_has($u, (int)$inv['seller_id'])); }

function pf_next_no(): string
{
    $y = date('Y');
    $max = (int)db()->query("SELECT COALESCE(MAX(CAST(SUBSTR(no, -4) AS INTEGER)), 0) FROM pf_invoice WHERE no LIKE 'PI-$y-%'")->fetchColumn();
    return sprintf('PI-%s-%04d', $y, max(PF_FIRST_NO, $max) + 1);
}

/** Totals from item rows [item, mrp, rate, qty, gst]. Rates already include GST, as on the printed PI. */
function pf_calc(array $items, float $advance, string $state, bool $card = false): array
{
    $mrp = 0.0; $tot = 0.0; $taxable = 0.0; $tax = []; $grp = [];
    foreach ($items as $it) {
        $q = max(0, (int)$it['qty']); $line = round((float)$it['rate'] * $q, 2);
        $mrp += (float)$it['mrp'] * $q; $tot += $line; $grp[(string)(float)$it['gst']] = ($grp[(string)(float)$it['gst']] ?? 0.0) + $line;
    }
    foreach ($grp as $g => $sum) { $base = (float)$g > 0 ? round($sum / (1 + (float)$g / 100), 2) : $sum; $taxable += $base; $tax[$g] = $sum - $base; }
    $local = (bool)preg_match('/delhi/i', $state);
    $fee = $card ? round($tot * PF_CARD_FEE / 100, 2) : 0.0; $pay = round($tot + $fee, 2);
    return ['fee' => $fee, 'payable' => $pay, 'card' => $card, 'mrp' => round($mrp, 2), 'discount' => round($mrp - $tot, 2), 'total' => round($tot, 2), 'taxable' => round($taxable, 2), 'tax' => $tax, 'local' => $local, 'advance' => round($advance, 2), 'balance' => round($pay - $advance, 2)];
}

function pf_inr(float $v): string { return number_format($v, 2); }
function pf_num(float $v): string { $n = (int)$v; $s = (string)$n; if (strlen($s) > 3) { $l = substr($s, -3); $r = substr($s, 0, -3); $r = preg_replace('/\B(?=(\d{2})+(?!\d))/', ',', $r); $s = $r . ',' . $l; } return $s; }

function pf_words(float $amt): string
{
    $ones = ['', 'One', 'Two', 'Three', 'Four', 'Five', 'Six', 'Seven', 'Eight', 'Nine', 'Ten', 'Eleven', 'Twelve', 'Thirteen', 'Fourteen', 'Fifteen', 'Sixteen', 'Seventeen', 'Eighteen', 'Nineteen'];
    $tens = ['', '', 'Twenty', 'Thirty', 'Forty', 'Fifty', 'Sixty', 'Seventy', 'Eighty', 'Ninety'];
    $two = fn(int $n) => $n < 20 ? $ones[$n] : trim($tens[intdiv($n, 10)] . ' ' . $ones[$n % 10]);
    $three = fn(int $n) => trim(($n >= 100 ? $ones[intdiv($n, 100)] . ' Hundred ' : '') . $two($n % 100));
    $rs = (int)floor($amt); $ps = (int)round(($amt - $rs) * 100);
    if ($rs === 0 && $ps === 0) { return 'Zero Rupees Only'; }
    $parts = [];
    foreach ([[10000000, 'Crore'], [100000, 'Lakh'], [1000, 'Thousand']] as [$d, $nm]) { if ($rs >= $d) { $parts[] = $two(intdiv($rs, $d)) . ' ' . $nm; $rs %= $d; } }
    if ($rs > 0) { $parts[] = $three($rs); }
    $s = trim(implode(' ', $parts)) . ' Rupees';
    if ($ps > 0) { $s .= ' and ' . $two($ps) . ' Paise'; }
    return preg_replace('/\s+/', ' ', $s) . ' Only';
}

function pf_load(int $id): ?array
{
    $pdo = db();
    $st = $pdo->prepare('SELECT * FROM pf_invoice WHERE id = ?'); $st->execute([$id]); $inv = $st->fetch();
    if (!$inv) { return null; }
    $st = $pdo->prepare('SELECT * FROM pf_item WHERE invoice_id = ? ORDER BY line'); $st->execute([$id]); $inv['items'] = $st->fetchAll();
    $st = $pdo->prepare('SELECT rowid AS id, * FROM pf_pay WHERE invoice_id = ? ORDER BY line'); $st->execute([$id]); $inv['pays'] = $st->fetchAll();
    return $inv;
}

/** Saves a proforma from form input. Returns [id, error]. */
function pf_save(array $in, array $u, int $id = 0): array
{
    $pdo = db();
    $name = trim((string)($in['cust_name'] ?? '')); $phone = preg_replace('/\D/', '', (string)($in['phone'] ?? ''));
    if ($name === '') { return [0, 'Enter the customer name.']; }
    if (strlen($phone) < 10) { return [0, 'Enter a valid phone number.']; }
    $items = []; $cat = [];
    foreach (pf_products(false) as $pr) { $cat[mb_strtolower($pr['name'])] = $pr; }
    $mgr = pf_is_manager($u);
    foreach ((array)($in['item'] ?? []) as $i => $nm) {
        $nm = trim((string)$nm); if ($nm === '') { continue; }
        $pr = $cat[mb_strtolower($nm)] ?? null;
        if (!$pr && !$mgr) { return [0, '"' . mb_substr($nm, 0, 60) . '" is not in the product list. Pick a Denzour product from the list.']; }
        $mrp = $pr && !$mgr ? (float)$pr['mrp'] : max(0, (float)($in['mrp'][$i] ?? 0)); // only a manager may type a different MRP here
        if ($pr && $mrp <= 0) { $mrp = (float)$pr['mrp']; }
        $items[] = ['item' => mb_substr($pr ? $pr['name'] : $nm, 0, 160), 'flavour' => mb_substr(trim((string)($in['flavour'][$i] ?? '')), 0, 60), 'hsn' => mb_substr(trim((string)($in['hsn'][$i] ?? '')) ?: ($pr['hsn'] ?? ''), 0, 20),
            'gst' => max(0, min(40, (float)($in['gst'][$i] ?? ($pr['gst'] ?? 5)))), 'mrp' => $mrp, 'rate' => max(0, (float)($in['rate'][$i] ?? 0)), 'qty' => max(1, (int)($in['qty'][$i] ?? 1))];
    }
    if (!$items) { return [0, 'Add at least one item.']; }
    $state = trim((string)($in['state'] ?? ''));
    $exist = [];
    if ($id > 0) { foreach ($pdo->query('SELECT rowid AS id, * FROM pf_pay WHERE invoice_id = ' . (int)$id)->fetchAll() as $r) { $exist[(int)$r['id']] = $r; } }
    $pays = []; $keep = []; $held = 0.0; $seenHash = []; $seenRef = [];
    foreach ((array)($in['pay'] ?? []) as $i => $row) {
        $pid = (int)($row['id'] ?? 0);
        if ($pid && isset($exist[$pid]) && $exist[$pid]['status'] === 'approved') { $keep[$pid] = 1; $held += (float)$exist[$pid]['amount']; continue; } // approved by finance: never changed here
        $a = (float)str_replace(',', '', (string)($row['amount'] ?? 0));
        $up = $_FILES['pay_shot'] ?? null;
        if ($a <= 0 && $up && isset($up['error'][$i]) && $up['error'][$i] === UPLOAD_ERR_OK) { return [0, 'You uploaded a payment screenshot but the amount is empty. Type the amount shown in the screenshot.']; }
        if ($a <= 0) { continue; }
        $d = (string)($row['day'] ?? ''); if (!valid_date($d)) { $d = today(); }
        $shot = ''; $hash = '';
        $f = $_FILES['pay_shot'] ?? null;
        $ref = mb_substr(trim((string)($row['ref'] ?? '')), 0, 60);
        $dupe = fn(string $col, string $val) => $pdo->prepare("SELECT i.no FROM pf_pay p JOIN pf_invoice i ON i.id = p.invoice_id WHERE lower(p.$col) = lower(?) AND p.status != 'rejected' AND p.rowid != ? LIMIT 1");
        if ($f && isset($f['error'][$i]) && $f['error'][$i] === UPLOAD_ERR_OK) {
            $hash = (string)@sha1_file($f['tmp_name'][$i]);
            if ($hash !== '') { $q = $dupe('shot_hash', $hash); $q->execute([$hash, $pid]); if ($no = $q->fetchColumn()) { return [0, 'This payment screenshot was already uploaded on proforma ' . $no . '. A screenshot can be used only once.']; } if (isset($seenHash[$hash])) { return [0, 'You added the same screenshot twice. A screenshot can be used only once.']; } $seenHash[$hash] = 1; }
            $shot = pf_save_shot($f['tmp_name'][$i], (int)$f['size'][$i]); if ($shot === null) { return [0, 'Screenshot must be a JPG, PNG or WebP image under 5 MB.']; }
        }
        if (strlen($ref) >= 8) { $q = $dupe('ref', $ref); $q->execute([$ref, $pid]); if ($no = $q->fetchColumn()) { return [0, 'UPI reference ' . $ref . ' is already used on proforma ' . $no . '. The same payment cannot be added twice.']; } if (isset($seenRef[strtolower($ref)])) { return [0, 'The same UPI reference is entered twice.']; } $seenRef[strtolower($ref)] = 1; }
        if ($pid && isset($exist[$pid])) { $keep[$pid] = 1; }
        $pays[] = ['id' => $pid && isset($exist[$pid]) ? $pid : 0, 'day' => $d, 'ref' => $ref, 'amount' => $a, 'shot' => $shot, 'hash' => $hash];
    }
    $adv = $held; foreach ($pays as $p) { $adv += $p['amount']; }
    $card = (($in['pay_mode'] ?? '') === 'card');
    $c = pf_calc($items, $adv, $state, $card);
    if ($adv > $c['payable'] + 0.01) { return [0, 'Payments are more than the amount payable (Rs. ' . pf_inr($c['payable']) . ($card ? ' including the ' . PF_CARD_FEE . '% credit card charge' : '') . ').']; }
    $sellerId = (int)($in['seller_id'] ?? 0); $sellerName = '';
    if ($sellerId > 0 && $sellerId !== (int)$u['id'] && pf_team_has($u, $sellerId) || (pf_sees_all($u) && $sellerId > 0)) { $st = $pdo->prepare('SELECT id, name FROM users WHERE id = ? AND active = 1'); $st->execute([$sellerId]); if ($r = $st->fetch()) { $sellerName = (string)$r['name']; } else { $sellerId = 0; } }
    if ($sellerId <= 0 || $sellerName === '') { $sellerId = (int)$u['id']; $sellerName = (string)$u['name']; }
    $status = isset(PF_STATUS[$in['status'] ?? '']) ? $in['status'] : 'active';
    $day = valid_date((string)($in['day'] ?? '')) ? (string)$in['day'] : today();
    $f = [$day, $sellerId, $sellerName, $name, $phone, mb_substr(trim((string)($in['email'] ?? '')), 0, 120), mb_substr(trim((string)($in['gstin'] ?? '')), 0, 20),
        mb_substr(trim((string)($in['address'] ?? '')), 0, 400), mb_substr(trim((string)($in['pin'] ?? '')), 0, 10), mb_substr(trim((string)($in['city'] ?? '')), 0, 80), mb_substr(trim((string)($in['district'] ?? '')), 0, 80), mb_substr($state, 0, 80),
        mb_substr(trim((string)($in['certificate'] ?? '')), 0, 80), mb_substr(trim((string)($in['sample'] ?? '')), 0, 80), mb_substr(trim((string)($in['notes'] ?? '')), 0, 400), $c['mrp'], $c['total'], $adv, $status, date('Y-m-d H:i:s')];
    $pdo->beginTransaction();
    try {
        if ($id > 0) {
            $pdo->prepare('UPDATE pf_invoice SET day=?, seller_id=?, seller=?, cust_name=?, phone=?, email=?, gstin=?, address=?, pin=?, city=?, district=?, state=?, certificate=?, sample=?, notes=?, mrp_total=?, total=?, advance=?, status=?, updated_at=? WHERE id=?')->execute(array_merge($f, [$id]));
            $pdo->prepare('DELETE FROM pf_item WHERE invoice_id = ?')->execute([$id]);
            foreach ($exist as $eid => $er) { if (!isset($keep[$eid]) && $er['status'] !== 'approved') { $pdo->prepare('DELETE FROM pf_pay WHERE rowid = ?')->execute([$eid]); if ($er['shot'] !== '') { pf_drop_shot($er['shot']); } } }
        } else {
            $no = pf_next_no();
            $pdo->prepare('INSERT INTO pf_invoice (no, placed_at, prepared_by, created_by, day, seller_id, seller, cust_name, phone, email, gstin, address, pin, city, district, state, certificate, sample, notes, mrp_total, total, advance, status, created_at, updated_at) VALUES (?,?,?,?,?,?,?,?,?,?,?,?,?,?,?,?,?,?,?,?,?,?,?,?,?)')
                ->execute(array_merge([$no, date('Y-m-d H:i:s'), (string)$u['name'], (int)$u['id']], $f, [date('Y-m-d H:i:s')]));
            $id = (int)$pdo->lastInsertId();
            $pdo->prepare('UPDATE pf_invoice SET pi_ok = CASE WHEN CAST(? AS INTEGER) = 1 THEN 1 WHEN (SELECT reports_to FROM users WHERE id = ?) > 0 THEN 0 ELSE 1 END WHERE id = ?')->execute([(om_is_manager($u) && $sellerId !== (int)$u['id']) ? 1 : 0, $sellerId, $id]);
        }
        $ii = $pdo->prepare('INSERT INTO pf_item (invoice_id, line, item, flavour, hsn, gst, mrp, rate, qty) VALUES (?,?,?,?,?,?,?,?,?)');
        foreach ($items as $n => $it) { $ii->execute([$id, $n, $it['item'], $it['flavour'], $it['hsn'], $it['gst'], $it['mrp'], $it['rate'], $it['qty']]); }
        $n0 = (int)$pdo->query('SELECT COALESCE(MAX(line), -1) + 1 FROM pf_pay WHERE invoice_id = ' . (int)$id)->fetchColumn();
        foreach ($pays as $k => $p) {
            if ($p['id']) { // edited while still waiting: goes back to finance
                $old = $exist[$p['id']];
                if ($p['shot'] !== '' && $old['shot'] !== '') { pf_drop_shot($old['shot']); }
                $pdo->prepare("UPDATE pf_pay SET day=?, ref=?, amount=?, shot=?, shot_hash=?, status='pending', note='' WHERE rowid=?")->execute([$p['day'], $p['ref'], $p['amount'], $p['shot'] !== '' ? $p['shot'] : $old['shot'], $p['shot'] !== '' ? $p['hash'] : ($old['shot_hash'] ?? ''), $p['id']]);
            } else {
                $pdo->prepare("INSERT INTO pf_pay (invoice_id, line, day, ref, amount, status, shot, shot_hash, added_by) VALUES (?,?,?,?,?, 'pending', ?, ?, ?)")->execute([$id, $n0 + $k, $p['day'], $p['ref'], $p['amount'], $p['shot'], $p['hash'], (int)$u['id']]);
            }
        }
        $pdo->prepare('UPDATE pf_invoice SET card_pay = ?, card_fee = ?, scheme = ? WHERE id = ?')->execute([$card ? 1 : 0, $c['fee'], mb_substr(trim((string)($in['scheme'] ?? '')), 0, 80), $id]);
        $pdo->commit();
    } catch (Throwable $e) { $pdo->rollBack(); return [0, 'Could not save: ' . $e->getMessage()]; }
    return [$id, ''];
}

/** Stores a payment screenshot (JPG/PNG/WebP, max 5 MB) outside the web root's public files. Returns the file name, or null if not acceptable. */
function pf_save_shot(string $tmp, int $size): ?string
{
    $info = $size > 0 && $size <= 5 * 1024 * 1024 ? @getimagesize($tmp) : false;
    $ext = $info ? [IMAGETYPE_PNG => 'png', IMAGETYPE_JPEG => 'jpg', IMAGETYPE_WEBP => 'webp'][$info[2]] ?? null : null;
    if (!$ext) { return null; }
    $dir = dirname(__DIR__) . '/data/uploads/pay';
    if (!is_dir($dir)) { @mkdir($dir, 0750, true); }
    $name = bin2hex(random_bytes(10)) . '.' . $ext;
    return move_uploaded_file($tmp, $dir . '/' . $name) ? $name : null;
}
function pf_drop_shot(string $name): void { if (preg_match('/^[a-f0-9]{20}\.(png|jpg|webp)$/', $name)) { @unlink(dirname(__DIR__) . '/data/uploads/pay/' . $name); } }

/** Approved / waiting / rejected payment totals of one loaded proforma. */
function pf_pay_sums(array $inv): array
{
    $t = ['approved' => 0.0, 'pending' => 0.0, 'rejected' => 0.0];
    foreach ($inv['pays'] as $p) { $t[$p['status']] = ($t[$p['status']] ?? 0) + (float)$p['amount']; }
    return $t;
}

/** Sales per seller for a date range (cancelled and RTO proformas are left out).
 *  rev = booked proforma value, appr = advance/payments approved by finance, pend = waiting for finance. */
function pf_sales(string $from, string $to, ?int $sellerId = null): array
{
    $sum = fn(string $st) => "COALESCE(SUM((SELECT SUM(p.amount) FROM pf_pay p WHERE p.invoice_id = i.id AND p.status = '$st')), 0)";
    $sql = "SELECT i.seller_id, i.seller, COUNT(*) n, SUM(i.total) rev, SUM(i.advance) adv, " . $sum('approved') . ' appr, ' . $sum('pending') . " pend
        FROM pf_invoice i WHERE i.status = 'active' AND i.pi_ok = 1 AND i.day BETWEEN ? AND ?" . ($sellerId ? ' AND i.seller_id = ' . (int)$sellerId : '') . ' GROUP BY i.seller_id, i.seller ORDER BY rev DESC';
    $st = db()->prepare($sql); $st->execute([$from, $to]);
    return $st->fetchAll();
}

function pf_pdf(array $inv): string
{
    $pdf = new MiniPdf(); $M = 40.0; $W = MiniPdf::W - 2 * $M; $O = [242, 140, 30]; $G = [60, 60, 60];
    $inv['pays'] = array_values(array_filter($inv['pays'], fn($p) => ($p['status'] ?? 'approved') === 'approved')); // the customer's PDF shows only payments finance has approved
    $inv['advance'] = array_sum(array_column($inv['pays'], 'amount'));
    $c = pf_calc($inv['items'], (float)$inv['advance'], (string)$inv['state'], !empty($inv['card_pay']));
    $logo = dirname(__DIR__) . '/assets/logo-light.png';
    $pdf->text($M, 52, $inv['no'], 10, true);
    $pdf->text($M, 52, 'ORDER PROFORMA', 10, true, 'c', $W);
    if (function_exists('imagecreatefrompng') && is_file($logo) && ($im = @imagecreatefrompng($logo))) {
        ob_start(); imagejpeg($im, null, 90); $jp = (string)ob_get_clean(); $px = imagesx($im); $py = imagesy($im);
        $pdf->jpeg($jp, $px, $py, MiniPdf::W - $M - 140, 28, 140, 140 * $py / $px);
    }
    $y = 104;
    $pdf->text($M, $y, 'Proforma Invoice for Order #' . $inv['no'], 11, true); $y += 17;
    $pdf->text($M, $y, 'Issued on : ' . date('d M Y', strtotime($inv['day'])), 10); $y += 15;
    $pdf->text($M, $y, 'Order placed at : ' . date('d M Y, h:i:s A', strtotime($inv['placed_at'] ?: $inv['day'])) . ' IST', 10); $y += 15;
    $pdf->text($M, $y, 'Prepared by : ' . $inv['prepared_by'], 10); $y += 14;
    $pdf->text($M, $y, 'Denzour Nutrition', 7, false, 'l', 0, [120, 120, 120]); $y += 17;
    $pdf->text($M, $y, 'Quotation only - not a demand for payment. Prices valid 100 days.', 9, true); $y += 22;
    $pdf->text($M, $y, 'Name & Address', 9, true); $y += 13;
    $pdf->text($M, $y, $inv['cust_name'], 9); $y += 12;
    $addr = trim($inv['address']);
    foreach ($pdf->wrap($addr, $W, 9) as $l) { if ($l !== '') { $pdf->text($M, $y, $l, 9); $y += 12; } }
    $loc = array_filter(['State : ' . $inv['state'], $inv['city'] !== '' ? 'City : ' . $inv['city'] : '', $inv['district'] !== '' ? 'District : ' . $inv['district'] : '', $inv['pin'] !== '' ? 'PIN code : ' . $inv['pin'] : ''], fn($v) => $v !== 'State : ');
    if ($loc) { $pdf->text($M, $y, implode('   ', $loc), 9); $y += 12; }
    $pdf->text($M, $y, $inv['phone'], 9); $y += 12;
    if ($inv['email'] !== '') { $pdf->text($M, $y, $inv['email'], 9); $y += 12; }
    if ($inv['gstin'] !== '') { $pdf->text($M, $y, 'GSTIN : ' . $inv['gstin'], 9); $y += 12; }
    $y += 8;
    $pdf->text($M, $y, 'Sold By: ' . $inv['seller'], 9); $y += 12;
    if ($inv['certificate'] !== '') { $pdf->text($M, $y, 'Certificate: ' . $inv['certificate'], 9); $y += 12; }
    if (!empty($inv['scheme'])) { $pdf->text($M, $y, 'Scheme: ' . $inv['scheme'], 9); $y += 12; }
    if ($inv['sample'] !== '') { $pdf->text($M, $y, 'Sample: ' . $inv['sample'], 9); $y += 12; }
    $y += 12;
    $pdf->text($M, $y, 'Order Details', 9, true); $y += 8;
    $cols = [['Item', 205, 'l'], ['Flavour', 62, 'l'], ['HSN', 42, 'l'], ['GST', 30, 'l'], ['MRP', 42, 'r'], ['Rate', 48, 'r'], ['Qty', 28, 'r'], ['Total (Rs.)', 58, 'r']];
    $draw = function (float $yy) use ($pdf, $cols, $M, $O) { $pdf->rect($M, $yy, 515.28, 20, $O, $O); $x = $M; foreach ($cols as [$h, $w, $a]) { $pdf->text($x + 5, $yy + 13.5, $h, 8, true, $a, $w - 10, [255, 255, 255]); $x += $w; } };
    $draw($y); $y += 20;
    foreach ($inv['items'] as $it) {
        $lines = $pdf->wrap((string)$it['item'], 195, 8); $h = max(22, count($lines) * 10 + 12);
        if ($y + $h > 780) { $pdf->addPage(); $y = 50; $draw($y); $y += 20; }
        $pdf->rect($M, $y, 515.28, $h, null, [210, 210, 210], 0.5);
        $vals = [null, $it['flavour'] !== '' ? $it['flavour'] : '-', $it['hsn'] !== '' ? $it['hsn'] : '-', rtrim(rtrim(number_format((float)$it['gst'], 2), '0'), '.') . '%', pf_num((float)$it['mrp']), pf_inr((float)$it['rate']), (string)$it['qty'], pf_inr((float)$it['rate'] * (int)$it['qty'])];
        $x = $M;
        foreach ($cols as $k => [$hh, $w, $a]) {
            if ($k === 0) { foreach ($lines as $li => $l) { $pdf->text($x + 5, $y + 14 + $li * 10, $l, 8); } }
            else { $pdf->text($x + 5, $y + 14, (string)$vals[$k], 8, false, $a, $w - 10); }
            $x += $w;
        }
        $y += $h;
    }
    $y += 20;
    if ($y > 610) { $pdf->addPage(); $y = 50; }
    $pdf->text($M, $y, 'Order Summary', 9, true); $y += 8;
    $rows = [['Total MRP', 'Rs. ' . pf_inr($c['mrp']), false], ['Discount', '- Rs. ' . pf_inr($c['discount']), false], ['Item Total', 'Rs. ' . pf_inr($c['total']), false], ['Taxable Value', 'Rs. ' . pf_inr($c['taxable']), false]];
    foreach ($c['tax'] as $g => $amt) {
        $g = rtrim(rtrim(number_format((float)$g, 2), '0'), '.');
        if ($c['local']) { $rows[] = ['CGST @ ' . ($g / 2) . '% (included)', 'Rs. ' . pf_inr($amt / 2), false]; $rows[] = ['SGST @ ' . ($g / 2) . '% (included)', 'Rs. ' . pf_inr($amt / 2), false]; }
        else { $rows[] = ['IGST @ ' . $g . '% (included)', 'Rs. ' . pf_inr($amt), false]; }
    }
    $rows[] = ['Grand Total', 'Rs. ' . pf_inr($c['total']), true];
    if ($c['card']) { $rows[] = ['Credit card charge @ ' . PF_CARD_FEE . '%', '+ Rs. ' . pf_inr($c['fee']), false]; $rows[] = ['Amount payable by credit card', 'Rs. ' . pf_inr($c['payable']), true]; }
    $rows[] = ['Advance received', '- Rs. ' . pf_inr($c['advance']), false]; $rows[] = ['Balance due', 'Rs. ' . pf_inr($c['balance']), true];
    foreach ($rows as [$l, $v, $b]) { $pdf->rect($M, $y, 515.28, 21, null, [210, 210, 210], 0.5); $pdf->text($M + 6, $y + 14, $l, 8.5, $b); $pdf->text($M + 6, $y + 14, $v, 8.5, $b, 'r', 503); $y += 21; }
    $y += 20;
    if ($y > 690) { $pdf->addPage(); $y = 50; }
    $pdf->text($M, $y, 'Token / Advance payments received', 9, true); $y += 8;
    $pdf->rect($M, $y, 515.28, 21, [238, 238, 238], [210, 210, 210], 0.5);
    foreach ([['Date', 0, 'l'], ['UPI Reference', 172, 'l'], ['Amount (Rs.)', 344, 'r']] as [$h, $dx, $a]) { $pdf->text($M + $dx + 6, $y + 14, $h, 8.5, true, $a, $a === 'r' ? 165 : 160); }
    $y += 21;
    foreach ($inv['pays'] as $p) {
        $pdf->rect($M, $y, 515.28, 21, null, [210, 210, 210], 0.5);
        $pdf->text($M + 6, $y + 14, date('d M Y', strtotime($p['day'])), 8.5); $pdf->text($M + 178, $y + 14, (string)$p['ref'], 8.5); $pdf->text($M + 350, $y + 14, pf_inr((float)$p['amount']), 8.5, false, 'r', 159); $y += 21;
    }
    $pdf->rect($M, $y, 515.28, 21, null, [210, 210, 210], 0.5); $pdf->text($M + 178, $y + 14, 'Total advance', 8.5); $pdf->text($M + 350, $y + 14, pf_inr($c['advance']), 8.5, false, 'r', 159); $y += 21;
    $y += 20;
    $pdf->text($M, $y, 'Amount in words:', 9, true); $pdf->text($M + 82, $y, pf_words($c['payable']), 9); $y += 18;
    if ($inv['notes'] !== '') { foreach ($pdf->wrap('Notes: ' . $inv['notes'], $W, 8) as $l) { $pdf->text($M, $y, $l, 8); $y += 11; } $y += 4; }
    foreach ($pdf->wrap('This is a proforma invoice issued for quotation purposes only. It is not a demand for payment and is not valid for claiming input tax credit. Prices are inclusive of GST and valid for 100 days from the date above. All amounts in INR.', $W, 7) as $l) { $pdf->text($M, $y, $l, 7, false, 'l', 0, [110, 110, 110]); $y += 9; }
    return $pdf->output();
}
