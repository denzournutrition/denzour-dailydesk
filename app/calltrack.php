<?php
defined('DD') or exit;

/* Offline team daily calling trackers (Tanya, Bivakar, Shabik): one Google Sheet each, a date heading per day, then one row per call.
   Columns differ by person and some rows are shifted, so every row is read by content: phone = the number cell, city = a place cell,
   status = the strongest label found, remark = the rest. Later calls to the same number replace earlier ones (that is the live status). */

const CT_SHEETS = [
    ['Calling · Tanya', '1MvFGU0i285f5OwzGThTEjUzamdS6BEEYCOz99I8RLG0'],
    ['Calling · Bivakar', '1uVVu4opLeOXHmWqbZdsTlQEuNDcbxtlCC1QjYNCUlng'],
    ['Calling · Shabik', '1paw9JX2ByTiU3GfYVdtlgPUKNiWiYMIPRcYB8behjnU'],
    ['Calling · Shajadi', '1z9Ok3W-sv4-vhK6AhNl3trezKqWe8N4Yo_MmYFSkSq0'],
    ['Calling · Ankit', '1W0_gP50x1Af5-_2TuR28TVjdvyPHrPl5GaGesJzEHHA'],
];

const CT_CATS = [
    'deal' => 'Order / 100%', 'hot' => 'Interested', 'connected' => 'Details shared', 'callback' => 'Call back',
    'noanswer' => 'No answer', 'off' => 'Switched off', 'notint' => 'Not interested', 'wrong' => 'Wrong number', 'todo' => 'Not called yet',
];

function ct_migrate(PDO $pdo): void
{
    $pdo->exec("CREATE TABLE IF NOT EXISTS ct_call (
        person TEXT NOT NULL, day TEXT NOT NULL DEFAULT '', rown INTEGER NOT NULL DEFAULT 0, name TEXT NOT NULL DEFAULT '', phone TEXT NOT NULL DEFAULT '',
        city TEXT NOT NULL DEFAULT '', cat TEXT NOT NULL DEFAULT 'todo', disp TEXT NOT NULL DEFAULT '', remark TEXT NOT NULL DEFAULT '', due TEXT NOT NULL DEFAULT '', hint TEXT NOT NULL DEFAULT '')");
    $pdo->exec("CREATE TABLE IF NOT EXISTS ct_daily (person TEXT NOT NULL, day TEXT NOT NULL, calls INTEGER NOT NULL DEFAULT 0, picked INTEGER NOT NULL DEFAULT 0, interested INTEGER NOT NULL DEFAULT 0,
        orders INTEGER NOT NULL DEFAULT 0, revenue REAL NOT NULL DEFAULT 0, due_total INTEGER NOT NULL DEFAULT 0, due_done INTEGER NOT NULL DEFAULT 0, note TEXT NOT NULL DEFAULT '', updated_at TEXT NOT NULL DEFAULT '', PRIMARY KEY (person, day))");
    $pdo->exec("CREATE TABLE IF NOT EXISTS ct_dnc (phone TEXT PRIMARY KEY, reason TEXT NOT NULL DEFAULT '', by_name TEXT NOT NULL DEFAULT '', at TEXT NOT NULL DEFAULT '')");
    $pdo->exec('CREATE INDEX IF NOT EXISTS ct_call_p ON ct_call (person, phone, cat, day, rown)');
    $pdo->exec('CREATE INDEX IF NOT EXISTS ct_call_d ON ct_call (person, day)');
    try {
        if (!$pdo->query("SELECT 1 FROM settings WHERE k = 'seed_call_sheets_v2'")->fetchColumn()) {
            foreach (CT_SHEETS as [$label, $id]) {
                $has = $pdo->prepare('SELECT 1 FROM gsync_links WHERE sheet_id = ?'); $has->execute([$id]);
                if (!$has->fetchColumn()) {
                    $pdo->prepare('INSERT INTO gsync_links (label, kind, user_id, sheet_id, url, every_min, created_at, month) VALUES (?,?,?,?,?,?,?,?)')
                        ->execute([$label, 'calltrack', 0, $id, 'https://docs.google.com/spreadsheets/d/' . $id . '/edit', 5, date('Y-m-d H:i:s'), '']);
                }
            }
            $pdo->exec("INSERT OR REPLACE INTO settings (k, v) VALUES ('seed_call_sheets_v2', '1')");
        }
    } catch (Throwable $e) { /* never block start-up */ }
}

function ct_month(string $s): int
{
    static $m = ['jan' => 1, 'feb' => 2, 'mar' => 3, 'apr' => 4, 'may' => 5, 'jun' => 6, 'jul' => 7, 'aug' => 8, 'sep' => 9, 'oct' => 10, 'nov' => 11, 'dec' => 12];
    return $m[strtolower(substr($s, 0, 3))] ?? 0;
}

/** "26th Novemeber 2026" (typos allowed), "26/11/2026" or a date serial in the first cell. Returns Y-m-d or ''. */
function ct_day_head($v): string
{
    if (is_float($v) || is_int($v)) {
        $ts = ((int)floor((float)$v) - 25569) * 86400;
        return ($v > 40000 && $v < 60000 && $ts > 0) ? gmdate('Y-m-d', $ts) : '';
    }
    $t = trim((string)$v);
    if (preg_match('/^(\d{1,2})\s*(?:st|nd|rd|th)?\s+([A-Za-z]{3,})\.?\s*,?\s*(\d{4})$/', $t, $m) && ct_month($m[2]) && checkdate(ct_month($m[2]), (int)$m[1], (int)$m[3])) {
        return sprintf('%04d-%02d-%02d', $m[3], ct_month($m[2]), $m[1]);
    }
    if (preg_match('~^(\d{1,2})[/.\-](\d{1,2})[/.\-](\d{4})$~', $t, $m) && checkdate((int)$m[2], (int)$m[1], (int)$m[3])) {
        return sprintf('%04d-%02d-%02d', $m[3], $m[2], $m[1]);
    }
    return '';
}

function ct_phone($v): string
{
    if (is_float($v) || is_int($v)) { $s = sprintf('%.0f', $v); }
    else { $s = trim((string)$v); if ($s === '' || !preg_match('/^[\d\s+\-()]+$/', $s)) { return ''; } }
    $d = preg_replace('/\D/', '', $s);
    if (strlen($d) < 10 || strlen($d) > 13) { return ''; }
    return substr($d, -10);
}

/** Strongest status label in one cell, '' when the cell is not a status. */
function ct_cat(string $t): string
{
    $t = strtolower(trim($t));
    if ($t === '' || strlen($t) > 48) { return ''; }
    if (preg_match('/not\s+int|deal with other|other brand/', $t)) { return 'notint'; }
    if (str_contains($t, '100%')) { return 'deal'; }
    if (preg_match('/50%|interest|interstead|follow-?\s?up required/', $t)) { return 'hot'; }
    if (str_contains($t, 'connected') || preg_match('/^share details/', $t)) { return 'connected'; }
    if (preg_match('/call\s*back|callback/', $t)) { return 'callback'; }
    if (str_contains($t, 'wrong number')) { return 'wrong'; }
    if (preg_match('/switched off|not reachable|unreachable/', $t)) { return 'off'; }
    if (preg_match('/did not answer|not answering|no answer|ringing|rnr|busy|not picking|ivr/', $t)) { return 'noanswer'; }
    return '';
}

/** When the next call is due. Reads "tomorrow", a weekday, "30th November", "next month", "after 5pm"; otherwise a sensible default. Returns [date, hint]. */
function ct_due(string $cat, string $text, string $day): array
{
    if ($day === '' || in_array($cat, ['notint', 'wrong', 'todo', 'deal'], true)) { return ['', '']; }
    $t = strtolower($text); $base = strtotime($day);
    if (preg_match('/(\d{1,2})\s*(?:st|nd|rd|th)?\s+(jan|feb|mar|apr|may|jun|jul|aug|sep|oct|nov|dec)[a-z]*/', $t, $m)) {
        $mo = ct_month($m[2]); $y = (int)date('Y', $base);
        if (checkdate($mo, (int)$m[1], $y)) {
            $d = sprintf('%04d-%02d-%02d', $y, $mo, $m[1]);
            if ($d < $day) { $d = sprintf('%04d-%02d-%02d', $y + 1, $mo, $m[1]); }
            return [$d, 'date in remark'];
        }
    }
    if (preg_match('/tomorrow|tmrw|tommorow|tommoroow/', $t)) { return [date('Y-m-d', $base + 86400), 'tomorrow']; }
    if (preg_match('/\b(mon|tues?|wed(?:nes)?|thu(?:rs)?|fri|sat(?:ur)?|sun)(?:day)?\b/', $t, $m)) {
        $want = ['mon' => 1, 'tue' => 2, 'wed' => 3, 'thu' => 4, 'fri' => 5, 'sat' => 6, 'sun' => 0][substr($m[1], 0, 3)];
        for ($i = 1; $i <= 7; $i++) { if ((int)date('w', $base + $i * 86400) === $want) { return [date('Y-m-d', $base + $i * 86400), ucfirst($m[0])]; } }
    }
    if (preg_match('/next month/', $t)) { return [date('Y-m-01', strtotime('first day of next month', $base)), 'next month']; }
    if (preg_match('/today|evening|\bafter\s*\d|\d\s*(?:am|pm)\b|free after/', $t)) { return [$day, 'same day']; }
    if (preg_match('/monday|next week/', $t)) { return [date('Y-m-d', strtotime('next monday', $base)), 'next week']; }
    if (in_array($cat, ['hot', 'connected'], true)) { return [date('Y-m-d', $base + 2 * 86400), 'follow up']; }
    return [date('Y-m-d', $base + 86400), $cat === 'callback' ? 'call back' : 'try again'];
}

/** Reads one person's sheet and replaces their saved calls. Returns a status line. */
function ct_import(string $path, string $person): string
{
    $tabs = xlsx_read($path);
    $rows = $tabs[0]['rows'] ?? [];
    foreach ($tabs as $t) { if (count($t['rows']) > count($rows)) { $rows = $t['rows']; } }
    $day = ''; $out = []; $n = 0; $skipped = 0;
    foreach ($rows as $ri => $r) {
        $cells = array_values($r);
        $first = $cells[0] ?? '';
        $rest = array_filter(array_slice($cells, 1, 4), fn($c) => trim((string)$c) !== '');
        $dh = ct_day_head($first);
        if ($dh !== '' && !$rest) { $day = $dh; continue; }
        $name = trim((string)$first);
        $phone = ''; $pi = -1;
        for ($i = 1; $i <= 3; $i++) { $p = ct_phone($cells[$i] ?? ''); if ($p !== '') { $phone = $p; $pi = $i; break; } }
        if ($phone === '') { if (preg_match('/\\w/', $name) && $dh === '' && strtolower($name) !== 'name') { $skipped++; } continue; }
        if ($day === '') { continue; }
        $cat = ''; $dispCell = -1; $city = ''; $texts = [];
        $rank = array_flip(['deal', 'hot', 'connected', 'callback', 'notint', 'wrong', 'off', 'noanswer']);
        for ($i = 1; $i <= 4; $i++) {
            if ($i === $pi) { continue; }
            $c = $cells[$i] ?? ''; if (!is_string($c)) { continue; } $c = trim($c); if ($c === '') { continue; }
            $k = ct_cat($c);
            if ($k !== '') { if ($cat === '' || $rank[$k] < $rank[$cat]) { $cat = $k; $dispCell = $i; } continue; }
            if ($i <= 2 && $city === '' && strlen($c) <= 60 && !preg_match('/call|tomorrow|rnr|whatsapp|will |order/i', $c)) { $city = $c; continue; }
            $texts[] = $c;
        }
        $disp = $dispCell >= 0 ? trim((string)$cells[$dispCell]) : '';
        // other status cells (for example "Ringing" next to a note) are part of the note
        for ($i = 1; $i <= 4; $i++) {
            if ($i === $pi || $i === $dispCell) { continue; }
            $c = $cells[$i] ?? ''; if (is_string($c) && trim($c) !== '' && ct_cat($c) !== '') { array_unshift($texts, trim($c)); }
        }
        $remark = implode(' · ', array_values(array_unique($texts)));
        if ($cat === '') { $cat = $remark !== '' ? 'callback' : 'todo'; if ($remark !== '') { $disp = 'Note only'; } }
        [$due, $hint] = ct_due($cat, $remark . ' ' . $disp, $day);
        $out[] = [$person, $day, $ri, mb_substr($name, 0, 120), $phone, mb_substr($city, 0, 80), $cat, mb_substr($disp, 0, 80), mb_substr($remark, 0, 400), $due, $hint];
        $n++;
    }
    $pdo = db();
    $pdo->beginTransaction();
    $pdo->prepare('DELETE FROM ct_call WHERE person = ? AND rown < 1000000')->execute([$person]); // calls typed in the app (rown 1000000+) are kept
    $ins = $pdo->prepare('INSERT INTO ct_call (person, day, rown, name, phone, city, cat, disp, remark, due, hint) VALUES (?,?,?,?,?,?,?,?,?,?,?)');
    foreach ($out as $o) { $ins->execute($o); }
    $pdo->commit();
    $todo = count(array_filter($out, fn($o) => $o[6] === 'todo'));
    $dials = $n - $todo;
    return 'Read ' . $dials . ' calls' . ($todo ? ' and ' . $todo . ' numbers still to call' : '') . ' for ' . $person . '.' . ($skipped ? ' Skipped ' . $skipped . ' rows with no phone number.' : '');
}

/** SQL for the live record of every number: its latest real call (or the uncalled row when it has never been dialled). */
function ct_cur_sql(): string
{
    return "SELECT c.*, (SELECT COUNT(*) FROM ct_call x WHERE x.person = c.person AND x.phone = c.phone AND x.cat != 'todo') AS tries FROM ct_call c
        WHERE (c.cat != 'todo' AND NOT EXISTS (SELECT 1 FROM ct_call n WHERE n.person = c.person AND n.phone = c.phone AND n.cat != 'todo' AND (n.day > c.day OR (n.day = c.day AND n.rown > c.rown))))
           OR (c.cat = 'todo' AND NOT EXISTS (SELECT 1 FROM ct_call n WHERE n.person = c.person AND n.phone = c.phone AND n.cat != 'todo')
               AND NOT EXISTS (SELECT 1 FROM ct_call n WHERE n.person = c.person AND n.phone = c.phone AND n.cat = 'todo' AND (n.day > c.day OR (n.day = c.day AND n.rown > c.rown))))";
}

/** Which calling-tracker person (if any) is this login? Matches on the first word of the name, either direction. */
const CT_DESIG = 'Calling Team';

/** Every caller: the five on the call sheets, plus any person added on the People page with designation "Calling Team". */
function ct_callers(): array
{
    $o = [];
    foreach (CT_SHEETS as [$label]) { $o[] = trim(preg_replace('/^Calling\s*[·\-:]\s*/u', '', $label)); }
    try {
        $st = db()->prepare("SELECT name FROM users WHERE active = 1 AND designation = ? ORDER BY name");
        $st->execute([CT_DESIG]);
        foreach ($st->fetchAll(PDO::FETCH_COLUMN) as $n) { $n = trim((string)$n); if ($n !== '' && !in_array($n, $o, true)) { $o[] = $n; } }
    } catch (Throwable $e) { /* users table not ready yet */ }
    return $o;
}

function ct_person_for(array $u): string
{
    if (!empty($u['call_person'])) { return (string)$u['call_person']; } // linked to a sheet caller on the People page
    // Designation "Calling Team": the person is their own caller, under their own name.
    if (strcasecmp((string)($u['designation'] ?? ''), CT_DESIG) === 0 && trim((string)($u['name'] ?? '')) !== '') { return trim((string)$u['name']); }
    // Otherwise match any word of the login name ("Md Shabik" -> Shabik) against the caller names on the call sheets.
    foreach (preg_split('/\s+/', mb_strtolower(trim((string)($u['name'] ?? '')))) as $w) {
        if (mb_strlen($w) < 3) { continue; }
        foreach (CT_SHEETS as [$label]) {
            $p = trim(preg_replace('/^Calling\s*[·\-:]\s*/u', '', $label));
            $pl = mb_strtolower($p);
            if ($pl === $w || strpos($pl, $w) === 0 || strpos($w, $pl) === 0) { return $p; }
        }
    }
    return '';
}

/** What this caller actually did on a day, read from their sheet. */
function ct_day_stats(string $person, string $day): array
{
    $st = db()->prepare("SELECT cat, COUNT(*) n FROM ct_call WHERE person = ? AND day = ? AND cat != 'todo' GROUP BY cat");
    $st->execute([$person, $day]);
    $c = array_fill_keys(array_keys(CT_CATS), 0);
    foreach ($st->fetchAll() as $r) { $c[$r['cat']] = (int)$r['n']; }
    $calls = array_sum($c);
    return [
        'calls' => $calls,
        'picked' => $c['deal'] + $c['hot'] + $c['connected'] + $c['callback'] + $c['notint'],
        'interested' => $c['deal'] + $c['hot'] + $c['connected'],
        'orders' => $c['deal'],
        'noans' => $c['noanswer'] + $c['off'] + $c['wrong'],
    ];
}

/** Who has filled their calling sheet: last day with real calls, and the working days in the last 7 with none. Today counts as missing only after 11:00. */
function ct_fill_status(): array
{
    $pdo = db(); $today = today(); $out = [];
    $after = date('H:i') >= '11:00';
    $all = [];
    foreach (CT_SHEETS as [$label, $sid]) { $all[trim(preg_replace('/^Calling\s*[·\-:]\s*/u', '', $label))] = $sid; }
    foreach (ct_callers() as $c) { if (!isset($all[$c])) { $all[$c] = ''; } }
    foreach ($all as $p => $sid) {
        $st = $pdo->prepare("SELECT day, COUNT(*) n FROM ct_call WHERE person = ? AND cat != 'todo' AND day >= ? GROUP BY day");
        $st->execute([$p, add_days($today, -7)]);
        $have = []; foreach ($st->fetchAll() as $r) { $have[$r['day']] = (int)$r['n']; }
        $l = $pdo->prepare("SELECT MAX(day) FROM ct_call WHERE person = ? AND cat != 'todo' AND day <= ?"); $l->execute([$p, $today]);
        $last = (string)$l->fetchColumn();
        $missing = [];
        for ($d = add_days($today, -7); $d <= $today; $d = add_days($d, 1)) {
            if (!is_working_day($d) || isset($have[$d])) { continue; }
            if ($d === $today && !$after) { continue; }
            $missing[] = $d;
        }
        $out[$p] = ['person' => $p, 'sheet' => $sid !== '' ? 'https://docs.google.com/spreadsheets/d/' . $sid . '/edit' : '', 'last' => $last, 'today' => (int)($have[$today] ?? 0), 'missing' => $missing, 'ok' => !$missing];
    }
    return $out;
}


/* ---------- calls typed straight into DailyDesk (no sheet needed) ---------- */
/** Remark shown in the form => [status group used by every report, default follow-up in days (null = none)]. */
const CT_REMARKS = [
    'Interested' => ['hot', 2], 'Highly Interested' => ['hot', 1], 'Not Interested' => ['notint', null], 'Call Back' => ['callback', 1],
    'Busy' => ['noanswer', 1], 'No Response' => ['noanswer', 1], 'Switched Off' => ['off', 1], 'WhatsApp Sent' => ['connected', 2],
    'Wants More Discount' => ['hot', 2], 'Wants Samples' => ['hot', 2], 'Wants Credit' => ['hot', 2], 'Wants Small Order' => ['hot', 2],
    'Wants Dealership' => ['hot', 2], 'Wants Distributorship' => ['hot', 2], 'Wants Monopoly' => ['hot', 2],
    'Price Issue' => ['connected', 3], 'Trust Issue' => ['connected', 3], 'No Current Demand' => ['notint', null],
    'Already Associated' => ['notint', null], 'Existing Customer' => ['connected', 7], 'Order Pending' => ['hot', 1],
    'Payment Pending' => ['hot', 1], 'Order Confirmed' => ['deal', null], 'Follow-up Later' => ['callback', 7],
    'Wrong Number' => ['wrong', null], 'Business Closed' => ['wrong', null], 'Owner Unavailable' => ['callback', 1],
];

function ct_app_save(string $person, string $day, string $name, string $phone, string $city, string $remark, string $note, string $due): string
{
    $pdo = db();
    if (!isset(CT_REMARKS[$remark])) { return 'Choose a remark.'; }
    $ph = ct_phone($phone);
    if ($ph === '') { return 'Enter a valid 10-digit phone number.'; }
    if (!valid_date($day)) { return 'Choose a valid date.'; }
    [$cat, $days] = CT_REMARKS[$remark];
    if ($due !== '' && (!valid_date($due) || $due < $day)) { $due = ''; }
    if ($due === '' && $days !== null) { [$due] = ct_due($cat, $note, $day); $nd = add_days($day, (int)$days); if ($due === '' || $due <= add_days($day, 1)) { $due = $nd; } }
    if ($cat === 'deal') { $due = ''; }
    $n = (int)$pdo->query("SELECT COALESCE(MAX(rown), 999999) FROM ct_call WHERE person = " . $pdo->quote($person) . " AND rown >= 1000000")->fetchColumn() + 1;
    $pdo->prepare('INSERT INTO ct_call (person, day, rown, name, phone, city, cat, disp, remark, due, hint) VALUES (?,?,?,?,?,?,?,?,?,?,?)')
        ->execute([$person, $day, $n, mb_substr(trim($name), 0, 120), $ph, mb_substr(trim($city), 0, 80), $cat, $remark, mb_substr(trim($note), 0, 300), $due, 'typed in DailyDesk']);
    return '';
}


/** The day's calling numbers: what the person typed on their Daily report if anything, otherwise worked out from their call log and proformas. */
function ct_daily_numbers(string $person, string $day, ?int $userId = null): array
{
    $pdo = db();
    $st = ct_day_stats($person, $day);
    $rev = 0.0;
    if ($userId) { foreach (pf_sales($day, $day, $userId) as $r) { $rev += (float)$r['rev']; } }
    $due = 0;
    if ($day === today()) {
        $q = $pdo->prepare("SELECT COUNT(*) FROM (" . ct_cur_sql() . ") x WHERE x.person = ? AND x.cat NOT IN ('notint','wrong','todo','deal') AND x.due != '' AND x.due <= ?");
        $q->execute([$person, $day]); $due = (int)$q->fetchColumn();
    }
    $auto = ['calls' => $st['calls'], 'picked' => $st['picked'], 'interested' => $st['interested'], 'orders' => $st['orders'], 'revenue' => $rev, 'due_total' => $due, 'due_done' => $st['calls'], 'note' => '', 'saved' => false];
    $q = $pdo->prepare('SELECT * FROM ct_daily WHERE person = ? AND day = ?'); $q->execute([$person, $day]);
    if ($r = $q->fetch()) { return ['calls' => (int)$r['calls'], 'picked' => (int)$r['picked'], 'interested' => (int)$r['interested'], 'orders' => (int)$r['orders'], 'revenue' => (float)$r['revenue'], 'due_total' => (int)$r['due_total'], 'due_done' => (int)$r['due_done'], 'note' => (string)$r['note'], 'saved' => true, 'auto' => $auto]; }
    $auto['auto'] = $auto;
    return $auto;
}


/* ---------- calling-CRM extras: targets, WhatsApp templates, call script, do-not-call, leaderboard ---------- */
const CT_WA_DEFAULT = "Intro|Hello {name}, this is {me} from Denzour Nutrition. We supply protein, pre-workout and sports nutrition to gyms and supplement stores. Can I share our catalogue and dealer rates?\nCatalogue|Hi {name}, sharing the Denzour Nutrition product catalogue with dealer prices. Please check and tell me which products you would like to start with.\nFollow-up|Hi {name}, following up on our call. Do you want me to send the proforma invoice for your order?\nThanks|Thank you {name}! Your order is noted. I will share the payment details shortly.";
const CT_SCRIPT_DEFAULT = "1. Greet: Namaste, I am {me} from Denzour Nutrition.\n2. Ask: Do you sell or use protein and sports supplements at your gym/store?\n3. Pitch: Authentic, FSSAI approved, good margins, fast delivery, partial COD available.\n4. Ask for the order: Which products do you want to start with? I can send a proforma right now.\n5. Close: Confirm the follow-up date and send details on WhatsApp.";

function ct_targets(): array
{
    $j = json_decode(setting('ct_targets'), true);
    return is_array($j) ? $j : [];
}
/** Daily targets for one caller: [calls, orders, revenue]; 0 = no target. Falls back to the "*" row, then to 50 calls. */
function ct_target_for(string $person): array
{
    $t = ct_targets(); $r = $t[$person] ?? null;
    if (!$r || ((float)($r['calls'] ?? 0) + (float)($r['orders'] ?? 0) + (float)($r['revenue'] ?? 0)) <= 0) { $r = $t['*'] ?? ['calls' => 50, 'orders' => 0, 'revenue' => 0]; }
    return ['calls' => (int)($r['calls'] ?? 0), 'orders' => (int)($r['orders'] ?? 0), 'revenue' => (float)($r['revenue'] ?? 0)];
}
function ct_wa_templates(): array
{
    $o = [];
    foreach (preg_split('/\R/', trim(setting('ct_wa', CT_WA_DEFAULT))) as $l) { if (strpos($l, '|') !== false) { [$a, $b] = array_map('trim', explode('|', $l, 2)); if ($a !== '' && $b !== '') { $o[] = [$a, $b]; } } }
    return $o;
}
function ct_script(): string { return setting('ct_script', CT_SCRIPT_DEFAULT); }
function ct_fill_text(string $t, string $name, string $me): string { return str_replace(['{name}', '{me}'], [trim($name) !== '' ? trim($name) : 'sir', $me], $t); }
function ct_dnc_has(string $phone): bool { $q = db()->prepare('SELECT 1 FROM ct_dnc WHERE phone = ?'); $q->execute([$phone]); return (bool)$q->fetchColumn(); }

/** This month's board: every caller's calls, interested, orders and proforma revenue. */
function ct_month_board(string $from, string $to): array
{
    $pdo = db(); $uid = [];
    foreach ($pdo->query('SELECT * FROM users WHERE active = 1')->fetchAll() as $u) { $p = ct_person_for($u); if ($p !== '' && !isset($uid[$p])) { $uid[$p] = (int)$u['id']; } }
    $rows = [];
    foreach (ct_callers() as $c) {
        $q = $pdo->prepare("SELECT cat, COUNT(*) n FROM ct_call WHERE person = ? AND day BETWEEN ? AND ? AND cat != 'todo' GROUP BY cat"); $q->execute([$c, $from, $to]);
        $k = array_fill_keys(array_keys(CT_CATS), 0); foreach ($q->fetchAll() as $r) { $k[$r['cat']] = (int)$r['n']; }
        $rev = 0.0; if (isset($uid[$c])) { foreach (pf_sales($from, $to, $uid[$c]) as $r) { $rev += (float)$r['rev']; } }
        $rows[] = ['person' => $c, 'calls' => array_sum($k), 'interested' => $k['deal'] + $k['hot'] + $k['connected'], 'orders' => $k['deal'], 'revenue' => $rev];
    }
    usort($rows, fn($a, $b) => [$b['revenue'], $b['orders'], $b['calls']] <=> [$a['revenue'], $a['orders'], $a['calls']]);
    return $rows;
}
