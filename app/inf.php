<?php
defined('DD') or exit;

/* Influencers: the influencer workbook (handled by Bhanu Verma from December 2026) (influencer-code orders by month, cost and realisation, affiliate list, payouts, barter).
   Bank, UPI, PAN, phone and address columns in that workbook are never read. */

const INF_SHEET_ID = '18KpmD704i8LmFQ0Y9-g4hgu2U-wkFeijWJ_oSx81jdA';

function inf_migrate(PDO $pdo): void
{
    $pdo->exec("CREATE TABLE IF NOT EXISTS inf_order (month TEXT NOT NULL, day TEXT NOT NULL, oid TEXT NOT NULL DEFAULT '', code TEXT NOT NULL DEFAULT '', amount REAL NOT NULL DEFAULT 0,
        status TEXT NOT NULL DEFAULT '', kind TEXT NOT NULL DEFAULT 'sale', value REAL NOT NULL DEFAULT 0, cogs REAL NOT NULL DEFAULT 0, ship REAL NOT NULL DEFAULT 0, products TEXT NOT NULL DEFAULT '')");
    $have = array_column($pdo->query('PRAGMA table_info(inf_order)')->fetchAll(), 'name');
    foreach (['qty' => 'REAL', 'tot' => 'REAL', 'realv' => 'REAL'] as $c => $t) { if (!in_array($c, $have, true)) { $pdo->exec("ALTER TABLE inf_order ADD COLUMN $c $t NOT NULL DEFAULT 0"); } }
    try { $pdo->prepare("UPDATE gsync_links SET label = ? WHERE sheet_id = ? AND label = ?")->execute(['Influencers (Bhanu Verma)', INF_SHEET_ID, 'Influencers (Sourabh)']); } catch (Throwable $e) { /* never block start-up */ }
    $pdo->exec("CREATE TABLE IF NOT EXISTS inf_line (month TEXT NOT NULL, oid TEXT NOT NULL DEFAULT '', product TEXT NOT NULL, cogs REAL NOT NULL DEFAULT 0)");
    $pdo->exec("CREATE TABLE IF NOT EXISTS inf_code (code TEXT PRIMARY KEY, disp TEXT NOT NULL DEFAULT '', name TEXT NOT NULL DEFAULT '', insta TEXT NOT NULL DEFAULT '', stack TEXT NOT NULL DEFAULT '', comm TEXT NOT NULL DEFAULT '')");
    $pdo->exec("CREATE TABLE IF NOT EXISTS inf_perf (month TEXT PRIMARY KEY, sales REAL NOT NULL DEFAULT 0, spend REAL NOT NULL DEFAULT 0)");
    $pdo->exec("CREATE TABLE IF NOT EXISTS inf_pay (block TEXT NOT NULL DEFAULT '', name TEXT NOT NULL DEFAULT '', code TEXT NOT NULL DEFAULT '', total REAL NOT NULL DEFAULT 0, net REAL NOT NULL DEFAULT 0, comm REAL NOT NULL DEFAULT 0, paid INTEGER NOT NULL DEFAULT 0)");
    $pdo->exec("CREATE TABLE IF NOT EXISTS inf_barter (grp TEXT NOT NULL DEFAULT '', name TEXT NOT NULL DEFAULT '', code TEXT NOT NULL DEFAULT '', insta TEXT NOT NULL DEFAULT '', product TEXT NOT NULL DEFAULT '', reel TEXT NOT NULL DEFAULT '')");
    offline_seed_link($pdo);
    $pdo->exec("CREATE TABLE IF NOT EXISTS inf_meta (k TEXT PRIMARY KEY, v TEXT NOT NULL DEFAULT '')");
    try {
        if (!$pdo->query("SELECT 1 FROM settings WHERE k = 'seed_inf_sheet'")->fetchColumn()) {
            $has = $pdo->prepare('SELECT 1 FROM gsync_links WHERE sheet_id = ?'); $has->execute([INF_SHEET_ID]);
            if (!$has->fetchColumn()) {
                $pdo->prepare("INSERT INTO gsync_links (label, kind, user_id, sheet_id, url, every_min, created_at, month) VALUES (?,?,?,?,?,?,?,?)")
                    ->execute(['Influencers (Bhanu Verma)', 'inf', 0, INF_SHEET_ID, 'https://docs.google.com/spreadsheets/d/' . INF_SHEET_ID . '/edit', 5, date('Y-m-d H:i:s'), '']);
            }
            $pdo->exec("INSERT OR REPLACE INTO settings (k, v) VALUES ('seed_inf_sheet', '1')");
        }
    } catch (Throwable $e) { /* never block start-up */ }
}

/** Offline team invoice sheet (Shajadi, Md Shabik, Ankit Yadav, Tanya Chauhan, Bivakar Anand): linked once, read every 5 minutes. */
function offline_seed_link(PDO $pdo): void
{
    $id = '1c6GTDIXTp9faNUgdWhpzhfCs4PsO09LsUZ-lm4wHgtI';
    try {
        if (!$pdo->query("SELECT 1 FROM settings WHERE k = 'seed_off_sheet'")->fetchColumn()) {
            $has = $pdo->prepare('SELECT 1 FROM gsync_links WHERE sheet_id = ?'); $has->execute([$id]);
            if (!$has->fetchColumn()) {
                $pdo->prepare("INSERT INTO gsync_links (label, kind, user_id, sheet_id, url, every_min, created_at, month) VALUES (?,?,?,?,?,?,?,?)")
                    ->execute(['Offline team invoices', 'offline', 0, $id, 'https://docs.google.com/spreadsheets/d/' . $id . '/edit', 5, date('Y-m-d H:i:s'), '']);
            }
            $pdo->exec("INSERT OR REPLACE INTO settings (k, v) VALUES ('seed_off_sheet', '1')");
        }
    } catch (Throwable $e) { /* never block start-up */ }
}

function inf_has_data(): bool
{
    try { return (bool)db()->query('SELECT 1 FROM inf_order LIMIT 1')->fetchColumn(); } catch (Throwable $e) { return false; }
}

/** A day number in the tab's month from "01/11/2026", "1st April", "3rd", "2/1/2026" or a date serial. Returns Y-m-d or ''. */
function inf_day($v, string $ym): string
{
    $M = (int)substr($ym, 5, 2); $d = 0;
    if (is_float($v) || is_int($v) || (is_string($v) && preg_match('/^\d{5}(\.\d+)?$/', trim($v)))) {
        $ts = ((int)floor((float)$v) - 25569) * 86400; if ($ts <= 0) { return ''; }
        $dd = (int)gmdate('j', $ts); $mm = (int)gmdate('n', $ts);
        $d = $mm === $M ? $dd : ($dd === $M ? $mm : $dd);
    } else {
        $t = trim((string)$v);
        if (preg_match('~^(\d{1,2})\s*[/.\-]\s*(\d{1,2})(?:\s*[/.\-]\s*\d{2,4})?~', $t, $m)) {
            $a = (int)$m[1]; $b = (int)$m[2]; $d = $b === $M ? $a : ($a === $M ? $b : $a);
        } elseif (preg_match('/^(\d{1,2})/', $t, $m)) { $d = (int)$m[1]; }
    }
    return ($d >= 1 && checkdate($M, $d, (int)substr($ym, 0, 4))) ? sprintf('%s-%02d', $ym, $d) : '';
}

function inf_status(string $s, float $amount): array
{
    $t = strtolower(trim($s));
    if ($t === '') { return ['prepaid', 'sale']; }
    if (preg_match('/^(prepaid|paid)/', $t)) { return ['prepaid', 'sale']; }
    if (preg_match('/^del/', $t)) { return ['delivered', 'sale']; }
    if ($t === 'cod') { return ['cod', 'sale']; }
    if (preg_match('/transit/', $t)) { return ['transit', 'sale']; }
    if (preg_match('/partial/', $t)) { return ['partially paid', 'pending']; }
    if ($t === 'rto') { return ['rto', 'lost']; }
    if (preg_match('/cancel/', $t)) { return ['cancelled', 'lost']; }
    if (preg_match('/return/', $t)) { return ['return', 'lost']; }
    if (preg_match('/void/', $t)) { return ['voided', 'lost']; }
    if (preg_match('/dnp|not av|not reach|undeliver/', $t)) { return ['not reached', 'lost']; }
    return ['other', $amount > 0 ? 'sale' : 'skip'];
}

function inf_import(string $path): string
{
    $tabs = xlsx_read($path);
    $num = fn($v) => is_numeric($v) ? (float)$v : (float)preg_replace('/[^0-9.]/', '', (string)$v);
    $cell = fn(array $r, int $i) => trim((string)($r[$i] ?? ''));
    $mn = fn(string $n) => b2b_month_no(preg_replace('/^\s*(\d+\s*)?/', '', $n));
    $curY = (int)substr(today(), 0, 4);

    // 1. work out which tab is which month
    $cand = []; // ym => [tabIndex, hasCogs, orders]
    foreach ($tabs as $ti => $t) {
        $name = strtolower(trim((string)$t['name']));
        if (!preg_match('/datewise|date wise|^sep cogs/', $name)) { continue; }
        $mon = $mn($name); if ($mon < 1) { continue; }
        // header row
        $hi = -1; $h = [];
        foreach (array_slice($t['rows'], 0, 6, true) as $i => $r) {
            $hh = array_map(fn($c) => strtolower(trim((string)$c)), $r); $hasOrd = false; $hasCode = false;
            foreach ($hh as $c) { if (preg_match('/^order\s*i/', $c)) { $hasOrd = true; } if (str_contains($c, 'code')) { $hasCode = true; } }
            if ($hasOrd && $hasCode) { $hi = $i; $h = $hh; break; }
        }
        if ($hi < 0) { continue; }
        $col = ['date' => -1, 'oid' => -1, 'code' => -1, 'amt' => -1, 'st' => -1, 'transit' => -1, 'prod' => -1, 'cogs' => -1, 'ship' => -1, 'total' => -1, 'qty' => -1, 'real' => -1];
        foreach ($h as $i => $c) {
            if (preg_match('/^date/', $c)) { $col['date'] = $i; }
            elseif (str_contains($c, 'transit')) { $col['transit'] = $i; }
            elseif (preg_match('/^order\s*i/', $c)) { $col['oid'] = $i; }
            elseif (str_contains($c, 'code')) { $col['code'] = $i; }
            elseif (preg_match('/^amount/', $c)) { $col['amt'] = $i; }
            elseif (preg_match('/^status/', $c)) { $col['st'] = $i; }
            elseif (preg_match('/^product/', $c)) { $col['prod'] = $i; }
            elseif ($c === 'cogs') { $col['cogs'] = $i; }
            elseif (preg_match('/^shipping/', $c)) { $col['ship'] = $i; }
            elseif ($c === 'total') { $col['total'] = $i; }
            elseif (preg_match('/^(quantity|qty)/', $c)) { $col['qty'] = $i; }
            elseif (str_contains($c, 'realis')) { $col['real'] = $i; }
        }
        if ($col['date'] < 0) { $col['date'] = 0; }   // a tab whose date header is blank or odd (the date sits in the first column)
        if ($col['oid'] < 0 || $col['code'] < 0 || $col['amt'] < 0) { continue; }
        $year = 0;
        foreach (array_slice($t['rows'], $hi + 1, 40) as $r) { if ($col['date'] >= 0 && preg_match('~(?:[/.\-])(20\d\d)\b~', (string)($r[$col['date']] ?? ''), $m)) { $year = (int)$m[1]; break; } }
        if ($year === 0) { $year = preg_match('/^(oct|nov|dec)\s+datewise/', $name) ? 2025 : $curY; }
        $ym = sprintf('%04d-%02d', $year, $mon);
        $orders = 0; foreach (array_slice($t['rows'], $hi + 1) as $r) { if ($cell($r, $col['oid']) !== '' && $num($r[$col['amt']] ?? 0) > 0) { $orders++; } }
        $score = ($col['cogs'] >= 0 ? 100000 : 0) + $orders;
        if ($orders > 0 && (!isset($cand[$ym]) || $score > $cand[$ym]['score'])) { $cand[$ym] = ['ti' => $ti, 'hi' => $hi, 'col' => $col, 'score' => $score]; }
    }
    if (!$cand) { return 'No order tabs found (expected tabs like "November datewise orders").'; }

    // 2. orders and product lines
    $orders = []; $lines = []; $codeSeen = [];
    foreach ($cand as $ym => $c) {
        $col = $c['col']; $rows = $tabs[$c['ti']]['rows']; $cur = null; $day = '';
        $flush = function () use (&$cur, &$orders) { if ($cur !== null) { $orders[] = $cur; $cur = null; } };
        foreach ($rows as $i => $r) {
            if ($i <= $c['hi']) { continue; }
            if ($col['date'] >= 0 && trim((string)($r[$col['date']] ?? '')) !== '') { $d = inf_day($r[$col['date']], $ym); if ($d !== '') { $day = $d; } }
            $oid = $cell($r, $col['oid']); $code = strtolower(preg_replace('/\s+/', '', (string)($r[$col['code']] ?? '')));
            $prod = $col['prod'] >= 0 ? trim((string)($r[$col['prod']] ?? '')) : '';
            $cg = $col['cogs'] >= 0 ? $num($r[$col['cogs']] ?? 0) : 0.0;
            if ($oid !== '' || $code !== '') {
                $flush();
                if ($day === '') { continue; }
                $amount = $num($r[$col['amt']] ?? 0); [$st, $kind] = inf_status($col['st'] >= 0 ? (string)($r[$col['st']] ?? '') : '', $amount);
                $tv = $col['transit'] >= 0 ? $num($r[$col['transit']] ?? 0) : 0.0;
                $cur = ['month' => $ym, 'day' => $day, 'oid' => $oid, 'code' => $code, 'amount' => $amount, 'status' => $st, 'kind' => $kind, 'value' => $kind === 'sale' ? $amount : max($tv, $amount),
                        'cogs' => 0.0, 'ship' => $col['ship'] >= 0 ? $num($r[$col['ship']] ?? 0) : 0.0, 'products' => [],
                        'tot' => $col['total'] >= 0 ? $num($r[$col['total']] ?? 0) : 0.0, 'realv' => $col['real'] >= 0 ? $num($r[$col['real']] ?? 0) : 0.0, 'qty' => 0.0];
                if ($code !== '' && !isset($codeSeen[$code])) { $codeSeen[$code] = trim((string)($r[$col['code']] ?? '')); }
            }
            if ($cur === null) { continue; }
            if ($prod !== '' || $cg > 0) {
                $cur['cogs'] += $cg;
                if ($col['qty'] >= 0) { $cur['qty'] += $num($r[$col['qty']] ?? 0); }
                foreach (preg_split('/\R/', $prod) as $p) {
                    $p = trim(preg_replace('/^\d+\s*[.)]\s*/', '', trim($p))); if ($p === '') { continue; }
                    $cur['products'][] = $p; $lines[] = [$ym, $oid, mb_strtolower(preg_replace('/\s+/', ' ', $p)), $p === trim($prod) ? $cg : 0.0];
                }
                if ($prod === '' && $cg > 0) { $lines[] = [$ym, $oid, 'unnamed item', $cg]; }
            }
        }
        $flush();
    }

    // 3. influencer list (Affiliate 12M Analysis): code, Instagram, stack and commission flags
    $codes = []; $aff = null;
    foreach ($tabs as $t) { if (str_contains(strtolower((string)$t['name']), 'affiliate')) { $aff = $t['rows']; break; } }
    foreach ($aff ?? [] as $i => $r) {
        if ($i === 0) { continue; }
        $code = strtolower(preg_replace('/\s+/', '', $cell($r, 1))); if ($code === '') { continue; }
        $link = $cell($r, 0); $codes[$code] = ['disp' => $cell($r, 1), 'name' => '', 'insta' => preg_match('~^(https?://)?(www\.)?instagram\.com~i', $link) ? mb_substr($link, 0, 200) : '', 'stack' => strtolower($cell($r, 5)), 'comm' => strtolower($cell($r, 6))];
    }
    // names from the code-orders and payments tabs (names only)
    foreach ($tabs as $t) {
        $nm = strtolower(trim((string)$t['name']));
        if ($nm === 'code orders') { foreach ($t['rows'] as $i => $r) { $code = strtolower(preg_replace('/\s+/', '', $cell($r, 2))); if ($i > 0 && $code !== '' && $cell($r, 1) !== '') { $codes[$code]['name'] = $cell($r, 1); $codes[$code]['disp'] ??= $cell($r, 2); } } }
    }
    $pays = []; $blk = 'Payments';
    foreach ($tabs as $t) {
        if (strtolower(trim((string)$t['name'])) !== 'payments') { continue; }
        foreach ($t['rows'] as $r) {
            $c0 = $cell($r, 0);
            if (strtolower($c0) === 'name') { continue; }
            if ($c0 !== '' && $cell($r, 1) === '' && count(array_filter($r, fn($x) => trim((string)$x) !== '')) === 1) { $blk = ucfirst($c0); continue; }
            $code = strtolower(preg_replace('/\s+/', '', $cell($r, 1)));
            if ($c0 === '' || $code === '' || $num($r[2] ?? 0) <= 0) { continue; }
            $paid = 0; foreach (array_slice($r, 5) as $x) { if (preg_match('/^done$/i', trim((string)$x))) { $paid = 1; } }
            $pays[] = [$blk, $c0, $code, $num($r[2] ?? 0), $num($r[3] ?? 0), $num($r[4] ?? 0), $paid];
            $codes[$code]['name'] = $c0; $codes[$code]['disp'] ??= $cell($r, 1);
        }
    }
    foreach ($codeSeen as $k => $orig) { $codes[$k]['disp'] ??= $orig; $codes[$k] += ['name' => '', 'insta' => '', 'stack' => '', 'comm' => '']; }

    // 4. performance (sales and spend by month, Sep 2025 onwards)
    $perf = [];
    foreach ($tabs as $t) {
        if (strtolower(trim((string)$t['name'])) !== 'performance') { continue; }
        $y = 2025; $m0 = 0;
        foreach ($t['rows'] as $r) {
            $mon = $mn($cell($r, 1)); if ($mon < 1) { continue; }
            if ($m0 && $mon < $m0) { $y++; } $m0 = $mon;
            $s = $num($r[2] ?? 0); $sp = $num($r[3] ?? 0);
            if ($s > 0 || $sp > 0) { $perf[sprintf('%04d-%02d', $y, $mon)] = [$s, $sp]; }
        }
    }
    // 5. barter (names, codes, products, reel links only)
    $barter = []; $grp = '';
    foreach ($tabs as $t) {
        if (strtolower(trim((string)$t['name'])) !== 'barter') { continue; }
        foreach ($t['rows'] as $i => $r) {
            if ($i === 0) { continue; }
            $c0 = $cell($r, 0);
            if ($c0 !== '' && $cell($r, 1) === '' && $cell($r, 2) === '') { $grp = ucfirst($c0); continue; }
            if ($c0 === '' || $cell($r, 1) === '') { continue; }
            $reel = $cell($r, 6); if ($reel !== '' && !preg_match('~^(https?://|www\.)~i', $reel)) { $reel = ''; }
            $barter[] = [$grp, mb_substr($c0, 0, 80), mb_substr($cell($r, 1), 0, 40), mb_substr($cell($r, 2), 0, 200), mb_substr(preg_replace('/\s+/', ' ', $cell($r, 5)), 0, 160), mb_substr($reel, 0, 200)];
        }
    }

    $pdo = db(); $pdo->beginTransaction();
    try {
        foreach (['inf_order', 'inf_line', 'inf_code', 'inf_perf', 'inf_pay', 'inf_barter', 'inf_meta'] as $tb) { $pdo->exec("DELETE FROM $tb"); }
        $io = $pdo->prepare('INSERT INTO inf_order (month, day, oid, code, amount, status, kind, value, cogs, ship, products, qty, tot, realv) VALUES (?,?,?,?,?,?,?,?,?,?,?,?,?,?)');
        foreach ($orders as $o) { if ($o['kind'] === 'skip') { continue; } $io->execute([$o['month'], $o['day'], $o['oid'], $o['code'], $o['amount'], $o['status'], $o['kind'], $o['value'], $o['cogs'], $o['ship'], mb_substr(implode('; ', $o['products']), 0, 300), $o['qty'], $o['tot'], $o['realv']]); }
        $il = $pdo->prepare('INSERT INTO inf_line (month, oid, product, cogs) VALUES (?,?,?,?)'); foreach ($lines as $l) { $il->execute([$l[0], $l[1], mb_substr($l[2], 0, 100), $l[3]]); }
        $ic = $pdo->prepare('INSERT OR REPLACE INTO inf_code (code, disp, name, insta, stack, comm) VALUES (?,?,?,?,?,?)'); foreach ($codes as $k => $c) { $ic->execute([$k, $c['disp'] ?? $k, $c['name'] ?? '', $c['insta'] ?? '', $c['stack'] ?? '', $c['comm'] ?? '']); }
        $ip = $pdo->prepare('INSERT INTO inf_perf (month, sales, spend) VALUES (?,?,?)'); foreach ($perf as $ym => $p) { $ip->execute([$ym, $p[0], $p[1]]); }
        $iy = $pdo->prepare('INSERT INTO inf_pay (block, name, code, total, net, comm, paid) VALUES (?,?,?,?,?,?,?)'); foreach ($pays as $p) { $iy->execute($p); }
        $ib = $pdo->prepare('INSERT INTO inf_barter (grp, name, code, insta, product, reel) VALUES (?,?,?,?,?,?)'); foreach ($barter as $b) { $ib->execute($b); }
        $pdo->prepare('INSERT OR REPLACE INTO inf_meta (k, v) VALUES (?,?)')->execute(['synced_at', date('Y-m-d H:i:s')]);
        $pdo->commit();
    } catch (Throwable $e) { $pdo->rollBack(); throw $e; }
    return 'Read ' . count($orders) . ' influencer orders across ' . count($cand) . ' months, ' . count($codes) . ' codes, ' . count($pays) . ' payouts, ' . count($barter) . ' barter rows.';
}


/** From December 2026 Bhanu Verma's line on the main sale sheet is Inside Sales + Influencer together. This shows both parts day by day against that line, so a wrong date or amount is easy to spot. */
function bhanu_combined_card(string $month): void
{
    if ($month < '2026-12' || !preg_match('/^\d{4}-\d{2}$/', $month)) { return; }
    $d = track_load($month); $e = null;
    foreach ($d['ents'] as $x) { if (str_starts_with(track_key(track_alias($x['name'])), 'bhanu') || str_starts_with(track_key($x['name']), 'bhanu')) { $e = $x; break; } }
    $pdo = db();
    $uid = (int)$pdo->query("SELECT id FROM users WHERE LOWER(name) LIKE 'bhanu%' ORDER BY id LIMIT 1")->fetchColumn();
    $from = $month . '-01'; $to = date('Y-m-t', strtotime($from));
    $ins = []; $inO = [];
    $st = $pdo->prepare('SELECT order_date d, SUM(amount) s, COUNT(*) n FROM sales_orders WHERE user_id = ? AND order_date BETWEEN ? AND ? GROUP BY order_date'); $st->execute([$uid, $from, $to]);
    foreach ($st as $r) { $ins[$r['d']] = (float)$r['s']; $inO[$r['d']] = (int)$r['n']; }
    $inf = []; $infN = [];
    $st = $pdo->prepare("SELECT day, SUM(amount) s, COUNT(*) n FROM inf_order WHERE kind IN ('sale','pending') AND day BETWEEN ? AND ? GROUP BY day"); $st->execute([$from, $to]);
    foreach ($st as $r) { $inf[$r['day']] = (float)$r['s']; $infN[$r['day']] = (int)$r['n']; }
    $sumI = array_sum($ins); $sumF = array_sum($inf); $together = $sumI + $sumF;
    $line = (float)($e['achieved'] ?? 0); $target = (float)($e['monthly'] ?? 0);
    $asof = (int)($d['asof'] ?? 0);
    ?>
<section class="card" style="margin-bottom:14px">
  <div class="card__h"><h2>Bhanu Verma · Inside Sales + Influencer</h2><span class="muted tiny"><?= h(date('F Y', strtotime($month . '-01'))) ?></span></div>
  <div class="kpis kpis--4">
    <div class="kpi"><div class="kpi__top"><span class="kpi__l">Inside Sales</span></div><strong class="kpi__v"><?= h(inr_short($sumI)) ?></strong><span class="kpi__s"><?= array_sum($inO) ?> orders on his sheet</span></div>
    <div class="kpi"><div class="kpi__top"><span class="kpi__l">Influencer</span></div><strong class="kpi__v"><?= h(inr_short($sumF)) ?></strong><span class="kpi__s"><?= array_sum($infN) ?> code orders</span></div>
    <div class="kpi"><div class="kpi__top"><span class="kpi__l">Together</span></div><strong class="kpi__v"><?= h(inr_short($together)) ?></strong><span class="kpi__s">main sale sheet says <?= h(inr_short($line)) ?></span></div>
    <div class="kpi"><div class="kpi__top"><span class="kpi__l">Target</span></div><strong class="kpi__v"><?= $target > 0 ? h(inr_short($target)) : '–' ?></strong><span class="kpi__s"><?= $target > 0 ? round($line / $target * 100) . '% reached' : 'not set' ?></span></div>
  </div>
  <div class="tblwrap" style="margin-top:12px"><table class="tbl tbl--tight">
    <thead><tr><th>Date</th><th class="r">Inside Sales</th><th class="r">Influencer</th><th class="r">Together</th><th class="r">Main sale sheet</th><th class="r">Difference</th></tr></thead><tbody>
    <?php for ($i = 1; $i <= (int)date('t', strtotime($from)); $i++):
        $dt = sprintf('%s-%02d', $month, $i); $a = $ins[$dt] ?? 0.0; $b = $inf[$dt] ?? 0.0; $m = $e['days'][$i]['a'] ?? null;
        if ($m === null && $a == 0 && $b == 0 && $i > $asof) { continue; }
        $t = $a + $b; $df = $m === null ? null : $m - $t; ?>
      <tr><td><?= h(date('D, j M', strtotime($dt))) ?></td><td class="r num"><?= h(inr($a)) ?> <span class="muted tiny">· <?= (int)($inO[$dt] ?? 0) ?></span></td><td class="r num"><?= h(inr($b)) ?> <span class="muted tiny">· <?= (int)($infN[$dt] ?? 0) ?></span></td><td class="r num"><strong><?= h(inr($t)) ?></strong></td><td class="r num"><?= $m === null ? '–' : h(inr((float)$m)) ?></td>
        <td class="r num <?= $df === null || abs($df) < 50 ? '' : 'bad' ?>"><?= $df === null ? '' : (abs($df) < 50 ? '<span class="chip chip--ok">Matches</span>' : ($df > 0 ? '+' : '−') . h(inr(abs($df)))) ?></td></tr>
    <?php endfor; ?></tbody></table></div>
  <p class="muted tiny" style="margin:8px 0 0">Inside Sales comes from Bhanu's order sheet, Influencer from the influencer sheet (amount received, partly paid orders included). A difference means the main sale sheet and the order sheets disagree for that date.</p>
</section>
<?php
}
