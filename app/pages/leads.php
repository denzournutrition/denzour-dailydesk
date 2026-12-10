<?php
defined('DD') or exit;
/* Upload leads: the numbers the calling team used to put on a Google Sheet first. They show up in Call mode as "new to call". */
$pdo = db(); $me = user(); $today = today();
$mine = ct_person_for($me);
$isAdmin = in_array($me['role'] ?? '', ['admin', 'ceo'], true);
if ($mine === '' && !$isAdmin) { http_response_code(403); layout_head('Not allowed'); echo '<div class="card"><h1>Not allowed</h1><p class="muted">Upload leads is for the calling team.</p></div>'; layout_foot(); exit; }
$callers = $isAdmin ? ct_callers() : [$mine];
$q = function (string $sql, array $a = []) use ($pdo) { $st = $pdo->prepare($sql); $st->execute($a); return $st->fetchAll(); };

if (isset($_GET['sample'])) {
    header('Content-Type: text/csv; charset=utf-8'); header('Content-Disposition: attachment; filename="leads-sample.csv"');
    echo "Shop name,Phone,City\nFit Zone Gym,9876543210,Delhi\nGold Supplements,9811122233,Gurgaon\n"; exit;
}

/** Turns pasted text or an uploaded CSV/xlsx into [name, phone, city] rows. */
if (!function_exists("leads_rows_from")) { function leads_rows_from(array $cellRows): array
{
    $out = [];
    foreach ($cellRows as $cells) {
        $cells = array_values(array_map(fn($c) => is_scalar($c) ? trim((string)$c) : '', (array)$cells));
        $ph = ''; $pi = -1;
        foreach ($cells as $i => $c) { $p = ct_phone(is_numeric($c) ? (float)$c : $c); if ($p !== '') { $ph = $p; $pi = $i; break; } }
        if ($ph === '') { $out[] = ['', '', '', $cells ? implode(' ', $cells) : '']; continue; }
        $rest = array_values(array_filter($cells, fn($c, $i) => $i !== $pi && $c !== '', ARRAY_FILTER_USE_BOTH));
        $out[] = [mb_substr($rest[0] ?? '', 0, 120), $ph, mb_substr($rest[1] ?? '', 0, 80), ''];
    }
    return $out;
} }

$result = null;
if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    csrf_verify();
    $act = (string)($_POST['action'] ?? 'upload');
    if ($act === 'undo') {
        $p = (string)($_POST['person'] ?? ''); $b = (string)($_POST['batch'] ?? '');
        if (in_array($p, $callers, true) && str_starts_with($b, 'lead batch ')) {
            $st = $pdo->prepare("DELETE FROM ct_call WHERE person = ? AND hint = ? AND cat = 'todo' AND rown >= 1000000 AND NOT EXISTS (SELECT 1 FROM ct_call n WHERE n.person = ct_call.person AND n.phone = ct_call.phone AND n.cat != 'todo')");
            $st->execute([$p, $b]); flash('ok', 'Removed ' . $st->rowCount() . ' numbers nobody has called yet.');
        }
        redirect(url('leads'));
    }
    $cells = [];
    if (!empty($_FILES['file']['tmp_name']) && is_uploaded_file($_FILES['file']['tmp_name'])) {
        $f = $_FILES['file'];
        if ($f['size'] > 5 * 1024 * 1024) { flash('error', 'File is too big (limit 5 MB).'); redirect(url('leads')); }
        $ext = strtolower(pathinfo((string)$f['name'], PATHINFO_EXTENSION));
        try {
            if ($ext === 'xlsx') { $tabs = xlsx_read($f['tmp_name']); $cells = $tabs[0]['rows'] ?? []; foreach ($tabs as $t) { if (count($t['rows']) > count($cells)) { $cells = $t['rows']; } } }
            elseif (in_array($ext, ['csv', 'txt', 'tsv'], true)) { $h = fopen($f['tmp_name'], 'r'); while (($r = fgetcsv($h, 0, $ext === 'tsv' ? "\t" : ',')) !== false) { $cells[] = $r; } fclose($h); }
            else { flash('error', 'Upload a .xlsx or .csv file, or paste the numbers below.'); redirect(url('leads')); }
        } catch (Throwable $e) { flash('error', 'Could not read that file: ' . $e->getMessage()); redirect(url('leads')); }
    }
    $paste = trim((string)($_POST['paste'] ?? ''));
    if ($paste !== '') { foreach (preg_split('/\R/', $paste) as $line) { $cells[] = preg_split('/\t|,|\|/', $line); } }
    $rows = leads_rows_from($cells);
    if (count($rows) > 5000) { $rows = array_slice($rows, 0, 5000); }
    $target = (string)($_POST['person'] ?? '');
    $targets = $isAdmin ? ($target === '*' ? $callers : (in_array($target, $callers, true) ? [$target] : [])) : [$mine];
    if (!$targets) { flash('error', 'Choose who these numbers are for.'); redirect(url('leads')); }
    if (!$rows) { flash('error', 'Paste some numbers or choose a file first.'); redirect(url('leads')); }
    $have = array_flip($pdo->query('SELECT DISTINCT phone FROM ct_call')->fetchAll(PDO::FETCH_COLUMN));
    $batch = 'lead batch ' . date('Y-m-d H:i'); $add = []; $dup = 0; $bad = 0; $seen = [];
    foreach ($rows as [$nm, $ph, $ct, $junk]) {
        if ($ph === '') { if ($junk !== '' && !preg_match('/^(name|shop|phone|mobile|city)/i', $junk)) { $bad++; } continue; }
        if (isset($have[$ph]) || isset($seen[$ph])) { $dup++; continue; }
        $seen[$ph] = 1; $add[] = [$nm, $ph, $ct];
    }
    $ins = $pdo->prepare("INSERT INTO ct_call (person, day, rown, name, phone, city, cat, disp, remark, due, hint) VALUES (?, '', ?, ?, ?, ?, 'todo', '', '', '', ?)");
    $next = []; $per = [];
    $pdo->beginTransaction();
    foreach ($add as $i => [$nm, $ph, $ct]) {
        $p = $targets[$i % count($targets)];
        if (!isset($next[$p])) { $next[$p] = (int)$q("SELECT COALESCE(MAX(rown), 999999) m FROM ct_call WHERE person = ? AND rown >= 1000000", [$p])[0]['m'] + 1; }
        $ins->execute([$p, $next[$p]++, $nm, $ph, $ct, $batch]); $per[$p] = ($per[$p] ?? 0) + 1;
    }
    $pdo->commit();
    $result = ['added' => count($add), 'dup' => $dup, 'bad' => $bad, 'per' => $per];
}

$stats = [];
foreach ($callers as $c) {
    $r = $q("SELECT COUNT(*) n FROM (" . ct_cur_sql() . ") x WHERE x.person = ? AND x.cat = 'todo'", [$c]);
    $stats[$c] = (int)$r[0]['n'];
}
$batches = $q("SELECT person, hint, COUNT(*) total, SUM(CASE WHEN NOT EXISTS (SELECT 1 FROM ct_call n WHERE n.person = c.person AND n.phone = c.phone AND n.cat != 'todo') THEN 1 ELSE 0 END) left_n FROM ct_call c WHERE hint LIKE 'lead batch %' AND cat = 'todo' AND person IN (" . implode(',', array_fill(0, count($callers), '?')) . ") GROUP BY person, hint ORDER BY hint DESC LIMIT 20", $callers);
layout_head('Upload leads');
?>
<style>.lp{max-width:900px}.lp .cd-btn{height:34px;padding:0 14px;border-radius:6px;border:1px solid #E5E7EB;background:#fff;display:inline-flex;align-items:center;font-size:13px;font-weight:500;color:inherit;text-decoration:none;cursor:pointer}.lp .p{background:#2563EB;border-color:#2563EB;color:#fff}.lp textarea{width:100%;border:1px solid #E5E7EB;border-radius:6px;padding:8px 10px;font:inherit}.lp table{width:100%;border-collapse:collapse}.lp td,.lp th{padding:8px 10px;border-bottom:1px solid #E5E7EB;text-align:left;font-size:13px}.lp .ok{color:#15803D}.lp .bad{color:#B42318}</style>
<div class="lp">
<div style="display:flex;align-items:center;gap:12px;margin-bottom:12px"><h1 style="font-size:20px;margin:0">Upload leads</h1><a class="cd-btn" style="margin-left:auto" href="<?= h(url('mycalls', $isAdmin ? [] : [])) ?>">Back to calls</a></div>
<?php if ($result): ?><div class="card" style="margin-bottom:12px"><b class="ok"><?= (int)$result['added'] ?> new numbers added.</b>
  <?php foreach ($result['per'] as $p => $n): ?> <?= h($p) ?>: <?= (int)$n ?>.<?php endforeach; ?>
  <?= $result['dup'] ? ' <span class="muted">' . (int)$result['dup'] . ' skipped because they are already in the system.</span>' : '' ?>
  <?= $result['bad'] ? ' <span class="bad">' . (int)$result['bad'] . ' lines had no valid 10-digit number.</span>' : '' ?></div><?php endif; ?>
<form method="post" enctype="multipart/form-data" class="card" style="margin-bottom:12px"><?= csrf_field() ?><input type="hidden" name="action" value="upload">
  <p class="muted" style="margin-top:0">Add the numbers you would have put on the Google Sheet. One shop per line: <b>shop name, phone, city</b> (city is optional; a line with only a phone number works too). Numbers already in the system are skipped, so two callers never get the same shop.</p>
  <textarea name="paste" rows="7" placeholder="Fit Zone Gym, 9876543210, Delhi&#10;Gold Supplements, 9811122233, Gurgaon"></textarea>
  <div style="display:flex;gap:12px;align-items:center;flex-wrap:wrap;margin-top:10px">
    <label>or file (.xlsx / .csv) <input type="file" name="file" accept=".xlsx,.csv,.tsv,.txt"></label><a href="<?= h(url('leads', ['sample' => 1])) ?>">Sample file</a>
    <?php if ($isAdmin): ?><label>Give to <select name="person" required><option value="">Choose…</option><option value="*">Split equally among all callers</option><?php foreach ($callers as $c): ?><option><?= h($c) ?></option><?php endforeach; ?></select></label><?php endif; ?>
    <button class="cd-btn p" type="submit" style="margin-left:auto">Add leads</button></div></form>
<div class="card" style="margin-bottom:12px"><h3 style="margin-top:0">Numbers waiting to be called</h3><table><tr><th>Caller</th><th>Not called yet</th></tr>
  <?php foreach ($stats as $c => $n): ?><tr><td><?= h($c) ?></td><td><?= $n ?></td></tr><?php endforeach; ?></table></div>
<?php if ($batches): ?><div class="card"><h3 style="margin-top:0">Recent uploads</h3><table><tr><th>When</th><th>Caller</th><th>Added</th><th>Still uncalled</th><th></th></tr>
  <?php foreach ($batches as $b): ?><tr><td><?= h(substr($b['hint'], 11)) ?></td><td><?= h($b['person']) ?></td><td><?= (int)$b['total'] ?></td><td><?= (int)$b['left_n'] ?></td>
  <td><?php if ((int)$b['left_n'] > 0): ?><form method="post" onsubmit="return confirm('Remove the uncalled numbers of this upload?')"><?= csrf_field() ?><input type="hidden" name="action" value="undo"><input type="hidden" name="person" value="<?= h($b['person']) ?>"><input type="hidden" name="batch" value="<?= h($b['hint']) ?>"><button class="cd-btn">Remove uncalled</button></form><?php endif; ?></td></tr><?php endforeach; ?></table></div><?php endif; ?>
</div>
<?php layout_foot();
