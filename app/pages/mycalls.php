<?php
defined('DD') or exit;
/* The calling team's own dashboard: Today (follow-ups first) and Call mode (one lead at a time). Same data as the Calling tracker. */
$pdo = db(); $me = user(); $today = today();
$person = ct_person_for($me);
$isAdmin = in_array($me['role'] ?? '', ['admin', 'ceo'], true);
if ($isAdmin && $person === '' && !isset($_GET['who'])) { $person = ct_callers()[0]; }
if ($isAdmin && isset($_GET['who']) && in_array($_GET['who'], ct_callers(), true)) { $person = (string)$_GET['who']; }
if ($person === '') {
    http_response_code(403); layout_head('Not allowed');
    echo '<div class="card"><h1>Not allowed</h1><p class="muted">My calls is for the offline calling team.</p><p><a class="btn" href="' . h(home_for($me)) . '">Back</a></p></div>';
    layout_foot(); exit;
}
ct_sync_proformas();
$tab = in_array($_GET['tab'] ?? '', ['call', 'search', 'sheet'], true) ? (string)$_GET['tab'] : 'today';
$day = valid_date($_GET['d'] ?? '') && $_GET['d'] <= $today && $_GET['d'] >= add_days($today, -14) ? (string)$_GET['d'] : $today;
$who = $isAdmin ? $person : null;
$self = url('mycalls', array_filter(['tab' => $tab !== 'today' ? $tab : null, 'q' => $tab === 'search' ? (string)($_GET['q'] ?? '') : null, 'd' => $day !== $today ? $day : null, 'who' => $who]));
$q = function (string $sql, array $a = []) use ($pdo) { $st = $pdo->prepare($sql); $st->execute($a); return $st->fetchAll(); };

if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    csrf_verify();
    $act = (string)($_POST['action'] ?? '');
    if ($act === 'add') {
        $err = ct_app_save($person, (string)($_POST['day'] ?? $day), (string)($_POST['name'] ?? ''), (string)($_POST['phone'] ?? ''), (string)($_POST['city'] ?? ''), (string)($_POST['remark'] ?? ''), (string)($_POST['note'] ?? ''), (string)($_POST['due'] ?? ''), (string)($_POST['kind'] ?? ''));
        flash($err === '' ? 'ok' : 'error', $err === '' ? 'Call saved.' . (isset($_POST['next']) ? ' Next lead is ready.' : '') : $err);
        if ($err !== '' && isset($_POST['next'])) { redirect(url('mycalls', array_filter(['tab' => 'call', 'lead' => (string)($_POST['phone'] ?? ''), 'who' => $who]))); }
    } elseif ($act === 'sheet') {
        $sd = valid_date((string)($_POST['day'] ?? '')) && $_POST['day'] <= $today && $_POST['day'] >= add_days($today, -14) ? (string)$_POST['day'] : $today;
        $f = fn(string $k, int $i) => trim((string)(((array)($_POST[$k] ?? []))[$i] ?? ''));
        $okc = 0; $okl = 0; $bad = [];
        foreach (array_keys((array)($_POST['phone'] ?? [])) as $i) {
            $ph = $f('phone', $i); $rm = $f('remark', $i);
            if ($ph === '' && $f('name', $i) === '' && $rm === '') { continue; }
            if ($rm !== '') {
                $err = ct_app_save($person, $sd, $f('name', $i), $ph, $f('city', $i), $rm, $f('note', $i), $f('due', $i), $f('kind', $i));
                if ($err === '') { $okc++; } else { $bad[] = 'Row ' . ($i + 1) . ': ' . $err; }
            } else {
                $p10 = ct_phone($ph);
                if ($p10 === '') { $bad[] = 'Row ' . ($i + 1) . ': enter a valid 10-digit phone number.'; continue; }
                $ex = $pdo->prepare('SELECT 1 FROM ct_call WHERE phone = ?'); $ex->execute([$p10]);
                if ($ex->fetchColumn()) { $bad[] = 'Row ' . ($i + 1) . ': ' . $p10 . ' is already in the system (add a remark to log a call).'; continue; }
                $n = (int)$pdo->query("SELECT COALESCE(MAX(rown), 999999) FROM ct_call WHERE person = " . $pdo->quote($person) . " AND rown >= 1000000")->fetchColumn() + 1;
                $pdo->prepare("INSERT INTO ct_call (person, day, rown, name, phone, city, cat, disp, remark, due, hint, kind) VALUES (?, '', ?, ?, ?, ?, 'todo', '', '', '', 'added in sheet', ?)")->execute([$person, $n, mb_substr($f('name', $i), 0, 120), $p10, mb_substr($f('city', $i), 0, 80), ct_kind_for($person, $p10, $f('kind', $i))]); $okl++;
            }
        }
        flash($bad ? 'error' : 'ok', ($okc ? $okc . ' calls saved. ' : '') . ($okl ? $okl . ' numbers added to call later. ' : '') . implode(' ', array_slice($bad, 0, 5)));
        redirect(url('mycalls', array_filter(['d' => $sd !== $today ? $sd : null, 'tab' => $bad ? 'sheet' : null, 'who' => $who])));
    } elseif ($act === 'dnc') {
        $ph = ct_phone((string)($_POST['phone'] ?? ''));
        if ($ph !== '') { $pdo->prepare('INSERT OR REPLACE INTO ct_dnc (phone, reason, by_name, at) VALUES (?,?,?,?)')->execute([$ph, mb_substr(trim((string)($_POST['reason'] ?? 'Asked not to be called')), 0, 120), (string)$me['name'], date('Y-m-d H:i:s')]); flash('ok', 'Marked do-not-call. It will not come up again.'); }
        redirect(url('mycalls', array_filter(['tab' => 'call', 'who' => $who])));
    } elseif ($act === 'del') {
        $pdo->prepare('DELETE FROM ct_call WHERE person = ? AND rown = ? AND rown >= 1000000')->execute([$person, (int)($_POST['rown'] ?? 0)]);
        flash('ok', 'Call removed.');
    }
    redirect($self);
}

$cat = CT_CATS; $wa = fn(string $p) => 'https://wa.me/91' . preg_replace('/\D/', '', $p);
$st = ct_day_stats($person, $today);
$mFrom = substr($today, 0, 7) . '-01';
$mc = array_column($q("SELECT cat, COUNT(*) n FROM ct_call WHERE person = ? AND day >= ? AND day <= ? AND cat != 'todo' AND hint NOT LIKE 'pf:%' GROUP BY cat", [$person, $mFrom, $today]), 'n', 'cat');
$mOrders = (int)($mc['deal'] ?? 0) + (int)$q("SELECT COUNT(*) n FROM ct_call WHERE person = ? AND day >= ? AND day <= ? AND hint LIKE 'pf:%'", [$person, $mFrom, $today])[0]['n'];
$cur = ct_cur_sql();
$open = "x.person = ? AND x.cat NOT IN ('notint','wrong','todo','deal') AND x.phone NOT IN (SELECT phone FROM ct_dnc)";
$overdue = $q("SELECT * FROM ($cur) x WHERE $open AND x.due != '' AND x.due < ? ORDER BY x.due DESC, x.day DESC LIMIT 40", [$person, $today]); // newest first; the old backlog sits behind "show all"
$overdueAll = (int)($q("SELECT COUNT(*) n FROM ($cur) x WHERE $open AND x.due != '' AND x.due < ?", [$person, $today])[0]['n'] ?? 0);
$upc = $q("SELECT * FROM ($cur) x WHERE $open AND x.due >= ? AND x.due <= ? ORDER BY x.due, x.day LIMIT 80", [$person, $today, add_days($today, 7)]);
$dueToday = array_values(array_filter($upc, fn($r) => $r['due'] === $today)); $next7 = array_values(array_filter($upc, fn($r) => $r['due'] > $today));
$fu = array_merge($overdue, $upc);
$pending = (int)($q("SELECT COUNT(*) n FROM ($cur) x WHERE x.person = ? AND x.disp IN ('Order Pending','Payment Pending')", [$person])[0]['n'] ?? 0);
$fill = ct_fill_status()[$person] ?? null;
$sale = pf_sales($mFrom, $today, (int)$me['id'])[0] ?? null;
$pUid = 0; foreach ($pdo->query('SELECT * FROM users WHERE active = 1')->fetchAll() as $uu) { if (ct_person_for($uu) === $person) { $pUid = (int)$uu['id']; break; } }
$kpi = fn(string $l, string $v, string $s = '') => '<div class="cd-k"><span>' . h($l) . '</span><b>' . h($v) . '</b>' . ($s !== '' ? '<small>' . h($s) . '</small>' : '') . '</div>';
$lbl = fn(array $r) => $r['disp'] !== '' ? $r['disp'] : ($cat[$r['cat']] ?? $r['cat']);
layout_head('My calls');
?>
<style>
.cd{--bl:#2563EB;--bh:#1D4ED8;--ln:#E5E7EB;--hv:#F2F2EE;--mu:#667085;--ok:#15803D;--okb:#ECFDF3;--wn:#B45309;--wnb:#FFFAEB;--bd:#B42318;--bdb:#FEF3F2;font-variant-numeric:tabular-nums}
.cd-top{display:flex;align-items:center;gap:12px;flex-wrap:wrap;margin-bottom:12px}.cd-top h1{font-size:20px;margin:0}.cd-top .r{margin-left:auto;display:flex;gap:8px;flex-wrap:wrap}
.cd-btn{height:34px;padding:0 14px;border-radius:6px;border:1px solid var(--ln);background:#fff;display:inline-flex;align-items:center;gap:6px;font-size:13px;font-weight:500;color:inherit;text-decoration:none;cursor:pointer}.cd-btn:hover{background:var(--hv)}.cd-btn.p{background:var(--bl);border-color:var(--bl);color:#fff}.cd-btn.p:hover{background:var(--bh)}
.cd-seg{display:inline-flex;background:var(--hv);border-radius:99px;padding:3px}.cd-seg a{padding:4px 14px;border-radius:99px;font-size:13px;color:var(--mu);text-decoration:none}.cd-seg a.on{background:#fff;color:#16181D;font-weight:500;box-shadow:0 0 0 1px var(--ln)}
.cd-strip{display:flex;border:1px solid var(--ln);border-radius:8px;overflow-x:auto;margin-bottom:12px;background:#fff}.cd-k{padding:12px 20px;border-right:1px solid var(--ln);min-width:150px}.cd-k:last-child{border:0}.cd-k span{display:block;font-size:12px;color:var(--mu)}.cd-k b{font-size:18px;font-weight:600}.cd-k small{display:block;font-size:11.5px;color:var(--mu)}
.cd-g{display:grid;grid-template-columns:1fr 320px;gap:12px;align-items:start}@media(max-width:900px){.cd-g{grid-template-columns:1fr}}
.cd-p{border:1px solid var(--ln);border-radius:8px;background:#fff;overflow:hidden;margin-bottom:12px}.cd-p h3{font-size:12px;color:var(--mu);font-weight:600;margin:0;padding:10px 14px;letter-spacing:.02em}
.cd-band{background:var(--hv);padding:6px 16px;font-size:12px;font-weight:600;color:var(--mu);border-bottom:1px solid var(--ln)}.cd-band.red{color:var(--bd)}.cd-band.amb{color:var(--wn)}
.cd-row{display:flex;align-items:center;gap:12px;padding:10px 16px;border-bottom:1px solid var(--ln)}.cd-row:hover{background:var(--hv)}.cd-row .w{flex:1;min-width:0}.cd-row .w b{font-weight:500}.cd-row .w small,.cd-row .l{color:var(--mu);font-size:12px}.cd-row .l{display:block;overflow:hidden;text-overflow:ellipsis;white-space:nowrap}
.cd-ch{align-self:flex-start;font-size:12px;font-weight:500;padding:1px 8px;border-radius:99px;white-space:nowrap;background:var(--hv);color:var(--mu)}.cd-ch.bad{background:var(--bdb);color:var(--bd)}.cd-ch.warn{background:var(--wnb);color:var(--wn)}.cd-ch.ok{background:var(--okb);color:var(--ok)}
.cd-ic{width:32px;height:32px;border:1px solid var(--ln);border-radius:6px;display:grid;place-items:center;background:#fff;color:#475467;text-decoration:none;font-size:12px;font-weight:600}.cd-ic.c{color:var(--ok)}.cd-ic:hover{background:var(--hv)}
.cd-q{width:340px;flex:none;border:1px solid var(--ln);border-radius:8px;background:#fff;max-height:78vh;overflow:auto}.cd-qi{display:block;padding:10px 14px;border-bottom:1px solid var(--ln);text-decoration:none;color:inherit}.cd-qi.sel{background:#EEF3FE;box-shadow:inset 2px 0 0 var(--bl)}.cd-qi small{color:var(--mu);display:block;font-size:12px}
.cd-big{font-size:30px;font-weight:600}.cd-call{display:flex;height:52px;width:100%;border-radius:8px;background:var(--bl);color:#fff;font-size:16px;font-weight:600;align-items:center;justify-content:center;text-decoration:none}.cd-call:hover{background:var(--bh)}
.cd-lb{font-size:12px;font-weight:600;color:var(--mu);margin:16px 0 8px;display:block}
.cd-rem{display:flex;flex-wrap:wrap;gap:6px}.cd-rem label{cursor:pointer}.cd-rem input{position:absolute;opacity:0}.cd-rem span{display:inline-block;border:1px solid var(--ln);background:#fff;border-radius:99px;padding:3px 10px;font-size:12.5px}.cd-rem input:checked+span{background:#EEF3FE;border-color:var(--bl);color:var(--bl);font-weight:500}.cd-rem input:focus-visible+span{box-shadow:0 0 0 3px rgba(37,99,235,.35)}
.cd-in{width:100%;border:1px solid var(--ln);border-radius:6px;padding:8px 10px;font:inherit}
.cd-foot{position:sticky;bottom:0;background:#fff;border-top:1px solid var(--ln);padding:12px 16px;display:flex;gap:12px;align-items:center;justify-content:flex-end}
.cd-pb{height:6px;border-radius:99px;background:var(--hv);overflow:hidden;margin:6px 0}.cd-pb i{display:block;height:100%;background:var(--bl)}
</style>
<div class="cd">
<div class="cd-top"><h1><?= $tab === 'call' ? 'Call mode' : ($tab === 'search' ? 'Search leads' : ($tab === 'sheet' ? 'Daily call sheet' : 'Today')) ?></h1><span class="muted"><?= h(date('l, F j', strtotime($today))) ?> · <?= h($person) ?></span>
  <div class="cd-seg"><a class="<?= $tab === 'today' ? 'on' : '' ?>" href="<?= h(url('mycalls', array_filter(['who' => $who]))) ?>">Today</a><a class="<?= $tab === 'call' ? 'on' : '' ?>" href="<?= h(url('mycalls', array_filter(['tab' => 'call', 'who' => $who]))) ?>">Call mode</a><a class="<?= $tab === 'search' ? 'on' : '' ?>" href="<?= h(url('mycalls', array_filter(['tab' => 'search', 'who' => $who]))) ?>">Search</a></div>
  <div class="r"><?php if ($isAdmin): foreach (ct_callers() as $pp): ?><a class="cd-btn" style="<?= $pp === $person ? 'background:#EEF3FE' : '' ?>" href="<?= h(url('mycalls', array_filter(['tab' => $tab !== 'today' ? $tab : null, 'who' => $pp]))) ?>"><?= h($pp) ?></a><?php endforeach; endif; ?>
  <a class="cd-btn" href="<?= h(url('mycalls', array_filter(['tab' => 'sheet', 'who' => $who]))) ?>">Daily call sheet</a><a class="cd-btn p" href="<?= h(url('proforma', ['id' => 'new'])) ?>">+ New proforma</a></div></div>
<div class="cd-strip">
  <?= $kpi('Calls today', (string)$st['calls'], $st['picked'] . ' picked up') ?><?= $kpi('Interested', (string)$st['interested']) ?><?= $kpi('Orders pending', (string)$pending, 'order or payment pending') ?>
  <?= $kpi('Orders today', (string)$st['orders']) ?><?= $kpi('Calls this month', (string)array_sum($mc), $mOrders . ' orders') ?>
  <?= $isAdmin ? '' : $kpi('My sale this month', 'Rs. ' . pf_num((float)($sale['rev'] ?? 0)), 'Rs. ' . pf_num((float)($sale['appr'] ?? 0)) . ' approved · Rs. ' . pf_num((float)($sale['pend'] ?? 0)) . ' waiting') ?></div>
<?php
if ($tab === 'call') { require __DIR__ . '/mycalls_call.php'; }
elseif ($tab === 'search') { require __DIR__ . '/mycalls_search.php'; }
elseif ($tab === 'sheet') { require __DIR__ . '/mycalls_sheet.php'; }
else { require __DIR__ . '/mycalls_today.php'; }
?>
</div>
<?php layout_foot();
