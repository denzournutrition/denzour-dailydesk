<?php
defined('DD') or exit;

/* Creative team trackers (video editor, graphic designer): one Google Sheet each with a "Log" tab, one row per video or design. */

const CR_SHEETS = [
    ['Video Editor', '10R9IbIHK4FmlAq9hMXvIYUEqUI8rMUQfsBmLOVJFBOE'],
];

function cr_migrate(PDO $pdo): void
{
    $pdo->exec("CREATE TABLE IF NOT EXISTS cr_log (
        person TEXT NOT NULL, rown INTEGER NOT NULL DEFAULT 0, requested TEXT NOT NULL DEFAULT '', title TEXT NOT NULL DEFAULT '', type TEXT NOT NULL DEFAULT '', platform TEXT NOT NULL DEFAULT '',
        len INTEGER NOT NULL DEFAULT 0, due TEXT NOT NULL DEFAULT '', delivered TEXT NOT NULL DEFAULT '', rev INTEGER NOT NULL DEFAULT 0, status TEXT NOT NULL DEFAULT '',
        hours REAL NOT NULL DEFAULT 0, hook REAL NOT NULL DEFAULT 0)");
    $pdo->exec('CREATE INDEX IF NOT EXISTS cr_log_p ON cr_log (person, delivered, requested)');
    try {
        foreach (CR_SHEETS as [$label, $id]) {
            $k = 'seed_cr_' . substr($id, 0, 8);
            if (!$pdo->query("SELECT 1 FROM settings WHERE k = " . $pdo->quote($k))->fetchColumn()) {
                $has = $pdo->prepare('SELECT 1 FROM gsync_links WHERE sheet_id = ?'); $has->execute([$id]);
                if (!$has->fetchColumn()) {
                    $pdo->prepare('INSERT INTO gsync_links (label, kind, user_id, sheet_id, url, every_min, created_at, month) VALUES (?,?,?,?,?,?,?,?)')
                        ->execute([$label, 'creative', 0, $id, 'https://docs.google.com/spreadsheets/d/' . $id . '/edit', 5, date('Y-m-d H:i:s'), '']);
                }
                $pdo->exec("INSERT OR REPLACE INTO settings (k, v) VALUES (" . $pdo->quote($k) . ", '1')");
            }
        }
    } catch (Throwable $e) { /* never block start-up */ }
}

function cr_status(string $s): string
{
    $t = strtolower(trim($s));
    if ($t === '') { return ''; }
    if (preg_match('/done|deliver|complete|final|approved|live/', $t)) { return 'Done'; }
    if (preg_match('/review|check|feedback|revis/', $t)) { return 'Review'; }
    if (preg_match('/progress|working|edit|wip|start/', $t)) { return 'In progress'; }
    return 'To do';
}

function cr_import(string $path, string $person): string
{
    $rows = [];
    foreach (xlsx_read($path) as $t) {
        $n = strtolower(trim((string)$t['name']));
        if ($n === 'log' || (!$rows && str_contains($n, 'log'))) { $rows = $t['rows']; }
    }
    if (!$rows) { throw new RuntimeException('No "Log" tab found in this sheet.'); }
    $hi = null; $m = [];
    foreach (array_slice($rows, 0, 6, true) as $i => $r) {
        $mm = [];
        foreach ($r as $ci => $c) { $k = strtolower(preg_replace('/[^a-z]/i', '', (string)$c)); if ($k !== '' && !isset($mm[$k])) { $mm[$k] = $ci; } }
        if (isset($mm['video']) || isset($mm['design']) || isset($mm['title'])) { $hi = $i; $m = $mm; break; }
    }
    if ($hi === null) { throw new RuntimeException('The Log tab needs a header row with Requested, Video, Type, Platform, Due, Delivered, Status.'); }
    $col = function (array $names) use ($m) { foreach ($names as $n) { foreach ($m as $k => $ci) { if ($k === $n || strpos($k, $n) === 0) { return $ci; } } } return null; };
    $c = ['req' => $col(['requested', 'request']), 'title' => $col(['video', 'design', 'title']), 'type' => $col(['type']), 'plat' => $col(['platform']), 'len' => $col(['length', 'size']),
        'due' => $col(['due']), 'del' => $col(['delivered', 'delivery']), 'rev' => $col(['revisions', 'revision']), 'st' => $col(['status']), 'hrs' => $col(['hours']), 'hook' => $col(['hookrate', 'hook'])];
    $g = fn(array $r, ?int $i) => $i === null ? '' : ($r[$i] ?? '');
    $out = []; $skip = 0;
    foreach (array_slice($rows, $hi + 1, null, true) as $ri => $r) {
        $title = trim((string)$g($r, $c['title']));
        if ($title === '') { continue; }
        if (stripos($title, '(example)') !== false) { $skip++; continue; }
        $num = fn($v) => is_numeric($v) ? (float)$v : (float)preg_replace('/[^0-9.]/', '', (string)$v);
        $hook = $g($r, $c['hook']); $hv = is_string($hook) && str_contains($hook, '%') ? $num($hook) : (float)$num($hook); if ($hv > 0 && $hv <= 1 && !(is_string($hook) && str_contains($hook, '%'))) { $hv *= 100; }
        $del = s_date($g($r, $c['del'])) ?? '';
        $st = cr_status((string)$g($r, $c['st']));
        if ($st === '') { $st = $del !== '' ? 'Done' : 'To do'; }
        $out[] = [$person, $ri, s_date($g($r, $c['req'])) ?? '', mb_substr($title, 0, 160), mb_substr(trim((string)$g($r, $c['type'])), 0, 60), mb_substr(trim((string)$g($r, $c['plat'])), 0, 60),
            (int)$num($g($r, $c['len'])), s_date($g($r, $c['due'])) ?? '', $del, (int)$num($g($r, $c['rev'])), $st, $num($g($r, $c['hrs'])), $hv];
    }
    $pdo = db(); $pdo->beginTransaction();
    $pdo->prepare('DELETE FROM cr_log WHERE person = ?')->execute([$person]);
    $ins = $pdo->prepare('INSERT INTO cr_log (person, rown, requested, title, type, platform, len, due, delivered, rev, status, hours, hook) VALUES (?,?,?,?,?,?,?,?,?,?,?,?,?)');
    foreach ($out as $o) { $ins->execute($o); }
    $pdo->commit();
    $done = count(array_filter($out, fn($o) => $o[10] === 'Done'));
    return 'Read ' . count($out) . ' ' . strtolower($person) . ' rows (' . $done . ' done).' . ($skip ? ' Ignored ' . $skip . ' example row(s).' : '');
}

/* Graphic designers' daily work trackers: Date, Task, Status (Hours optional), one row per piece of work. */
const GW_SHEETS = [
    ['Zafar', '12Sl13aGpE6_62MHODi9eO6IpF5znLzVSbIrd1aObviU'],
    ['Piyush', '1I2eFR8iymuDNfcnjn_D-V97_tGiu9fBqtReLiUiweWw'],
];

function gw_migrate(PDO $pdo): void
{
    $pdo->exec("CREATE TABLE IF NOT EXISTS gw_log (
        person TEXT NOT NULL, rown INTEGER NOT NULL DEFAULT 0, day TEXT NOT NULL DEFAULT '', task TEXT NOT NULL DEFAULT '',
        cat TEXT NOT NULL DEFAULT '', status TEXT NOT NULL DEFAULT '', hours REAL NOT NULL DEFAULT 0)");
    $pdo->exec('CREATE INDEX IF NOT EXISTS gw_log_p ON gw_log (person, day)');
    try {
        foreach (GW_SHEETS as [$name, $id]) {
            $k = 'seed_gw_' . substr($id, 0, 8);
            if (!$pdo->query('SELECT 1 FROM settings WHERE k = ' . $pdo->quote($k))->fetchColumn()) {
                $has = $pdo->prepare('SELECT 1 FROM gsync_links WHERE sheet_id = ?'); $has->execute([$id]);
                if (!$has->fetchColumn()) {
                    $pdo->prepare('INSERT INTO gsync_links (label, kind, user_id, sheet_id, url, every_min, created_at, month) VALUES (?,?,?,?,?,?,?,?)')
                        ->execute(['Graphic work · ' . $name, 'worklog', 0, $id, 'https://docs.google.com/spreadsheets/d/' . $id . '/edit', 5, date('Y-m-d H:i:s'), '']);
                }
                $pdo->exec('INSERT OR REPLACE INTO settings (k, v) VALUES (' . $pdo->quote($k) . ", '1')");
            }
        }
    } catch (Throwable $e) { /* never block start-up */ }
}

function gw_cat(string $t): string
{
    $t = strtolower($t);
    if (preg_match('/meta|\bads?\b|static|creative|\bad\b/', $t)) { return 'Meta ads'; }
    if (preg_match('/label|can\b|pack|box|pouch|sachet|bottle/', $t)) { return 'Labels and packaging'; }
    if (preg_match('/poster|standee|canopy|print|banner|hoarding|flex|stand|signage/', $t)) { return 'Print and offline'; }
    if (preg_match('/carou|carsou|post|reel|story|thumbnail|social|insta/', $t)) { return 'Social posts'; }
    if (preg_match('/letter|stamp|pdf|guideline|templ|brand|deck|ppt|catalog|brochure|invoice/', $t)) { return 'Documents and brand'; }
    return 'Other';
}

function gw_status(string $s): string
{
    $t = strtolower(trim($s));
    if ($t === '' || preg_match('/done|complete|deliver|final|finish/', $t)) { return 'Done'; }
    if (preg_match('/process|progress|working|wip|start|partial/', $t)) { return 'In process'; }
    return 'To do';
}

function gw_import(string $path, string $person): string
{
    $rows = [];
    foreach (xlsx_read($path) as $t) { if (count($t['rows']) > count($rows)) { $rows = $t['rows']; } }
    if (!$rows) { throw new RuntimeException('The sheet is empty.'); }
    $hi = null; $m = [];
    foreach (array_slice($rows, 0, 6, true) as $i => $r) {
        $mm = [];
        foreach ($r as $ci => $c) { $k = strtolower(preg_replace('/[^a-z]/i', '', (string)$c)); if ($k !== '' && !isset($mm[$k])) { $mm[$k] = $ci; } }
        if (isset($mm['date']) && (isset($mm['task']) || isset($mm['work']))) { $hi = $i; $m = $mm; break; }
    }
    if ($hi === null) { throw new RuntimeException('The first row needs the headings Date, Task, Status.'); }
    $cD = $m['date']; $cT = $m['task'] ?? $m['work']; $cS = $m['status'] ?? null; $cH = $m['hours'] ?? ($m['hrs'] ?? null);
    $out = []; $bad = 0;
    foreach (array_slice($rows, $hi + 1, null, true) as $ri => $r) {
        $task = trim((string)($r[$cT] ?? ''));
        if ($task === '') { continue; }
        $day = s_date($r[$cD] ?? '');
        if ($day === null) { $bad++; continue; }
        $hrs = $cH === null ? 0 : (is_numeric($r[$cH] ?? '') ? (float)$r[$cH] : (float)preg_replace('/[^0-9.]/', '', (string)($r[$cH] ?? '')));
        $out[] = [$person, $ri, $day, mb_substr($task, 0, 160), gw_cat($task), gw_status((string)($cS === null ? '' : ($r[$cS] ?? ''))), $hrs];
    }
    $pdo = db(); $pdo->beginTransaction();
    $pdo->prepare('DELETE FROM gw_log WHERE person = ?')->execute([$person]);
    $ins = $pdo->prepare('INSERT INTO gw_log (person, rown, day, task, cat, status, hours) VALUES (?,?,?,?,?,?,?)');
    foreach ($out as $o) { $ins->execute($o); }
    $pdo->commit();
    return 'Read ' . count($out) . ' tasks for ' . $person . ' (' . count(array_unique(array_column($out, 2))) . ' days).' . ($bad ? ' Skipped ' . $bad . ' rows with an unreadable date.' : '');
}

/** Who filled their work tracker: last day with work and the working days in the last 7 with none. Today counts after 6 pm. */
function gw_fill_status(): array
{
    $pdo = db(); $today = today(); $out = [];
    $after = date('H:i') >= '18:00';
    foreach (GW_SHEETS as [$p, $sid]) {
        $st = $pdo->prepare('SELECT day, COUNT(*) n FROM gw_log WHERE person = ? AND day >= ? GROUP BY day');
        $st->execute([$p, add_days($today, -7)]);
        $have = []; foreach ($st->fetchAll() as $r) { $have[$r['day']] = (int)$r['n']; }
        $l = $pdo->prepare('SELECT MAX(day) FROM gw_log WHERE person = ? AND day <= ?'); $l->execute([$p, $today]);
        $missing = [];
        for ($d = add_days($today, -7); $d <= $today; $d = add_days($d, 1)) {
            if (!is_working_day($d) || isset($have[$d])) { continue; }
            if ($d === $today && !$after) { continue; }
            $missing[] = $d;
        }
        $out[$p] = ['person' => $p, 'sheet' => 'https://docs.google.com/spreadsheets/d/' . $sid . '/edit', 'last' => (string)$l->fetchColumn(), 'today' => (int)($have[$today] ?? 0), 'missing' => $missing, 'ok' => !$missing];
    }
    return $out;
}

function gw_person_for(array $u): string
{
    $w = mb_strtolower(trim(explode(' ', trim((string)($u['name'] ?? '')))[0] ?? ''));
    if (mb_strlen($w) < 3) { return ''; }
    foreach (GW_SHEETS as [$p]) { $pl = mb_strtolower($p); if ($pl === $w || strpos($pl, $w) === 0 || strpos($w, $pl) === 0) { return $p; } }
    return '';
}
