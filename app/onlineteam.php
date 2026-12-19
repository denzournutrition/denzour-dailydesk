<?php
defined('DD') or exit;
/* Online team: one custom dashboard per role. Each role has (1) daily numbers it types and (2) a work log with links, status and hours. */

/** lane => [title, one line, detailed sheet dashboard (or '')] */
const OT_LANES = [
    'market'  => ['Marketplaces and quick commerce', 'Blinkit, Myntra, Tata 1mg, Hyugalife', 'ecomdash'],
    'recover' => ['Abandoned carts and callbacks', 'Call team that recovers carts and follows up', 'salesdash'],
    'influ'   => ['Influencer and affiliate', 'Influencer codes, affiliates, barter and payouts', 'infdash'],
    'orders'  => ['Order processing', 'Confirmation, dispatch, cancellations and RTO', 'kbdash'],
    'perf'    => ['Performance marketing', 'Meta and Google ads, site sales and tests', 'perfdash'],
    'seo'     => ['SEO', 'Keywords, content, backlinks and organic traffic', ''],
    'video'   => ['Video editor', 'Reels, ads and product videos', 'videodash'],
    'graphic' => ['Graphic designer', 'Ad creatives, banners and listing images', 'designdash'],
    'social'  => ['Social media', 'Posts, reels, reach and followers', ''],
];
/** Words in a person's designation that put them in a lane. One person can be in several lanes. */
const OT_WHO = ['market' => ['e-commerce', 'ecommerce'], 'recover' => ['inside sales', 'bhanu'], 'influ' => ['influencer', 'affiliate', 'inside sales', 'bhanu'], 'orders' => ['order'], 'perf' => ['performance'],
                'seo' => ['seo'], 'video' => ['video'], 'graphic' => ['graphic', 'design'], 'social' => ['social']];

/** Numbers typed each day. lane => [key => [label, kind]]. Blank = not entered, so the sheet figure (if any) is used for that day. */
const OT_FIELDS = [
    'recover' => ['calls' => ['Calls made', 'int'], 'connected' => ['Calls picked up', 'int'], 'orders' => ['Orders from calls', 'int'], 'value' => ['Order value (Rs.)', 'money'],
                  'ac_calls' => ['Abandoned-cart calls', 'int'], 'ac_recovered' => ['Carts recovered (orders)', 'int'], 'ac_value' => ['Recovered value (Rs.)', 'money']],
    'influ'   => ['sales' => ['Code and affiliate sales (Rs.)', 'money'], 'orders' => ['Orders from codes', 'int'], 'codes' => ['Codes that sold', 'int'], 'lost' => ['Lost or cancelled orders', 'int'], 'new_inf' => ['New influencers or affiliates', 'int']],
    'orders'  => ['n' => ['Orders handled', 'int'], 'val' => ['Order value (Rs.)', 'money'], 'del' => ['Delivered', 'int'], 'rto' => ['RTO', 'int'], 'can' => ['Cancelled', 'int'], 'cod' => ['Full COD orders', 'int'], 'part' => ['Partial COD orders', 'int']],
    'perf'    => ['m_spend' => ['Meta ad spend (Rs.)', 'money'], 'm_sales' => ['Meta sales (Rs.)', 'money'], 'g_spend' => ['Google ad spend (Rs.)', 'money'], 'g_sales' => ['Google sales (Rs.)', 'money'], 'shop' => ['Shopify sales (Rs.)', 'money'], 'sessions' => ['Site sessions', 'int'], 'web_orders' => ['Shopify orders', 'int']],
    'seo'     => ['top10' => ['Keywords in top 10', 'int'], 'pages' => ['Pages or blogs published', 'int'], 'links' => ['Backlinks built', 'int'], 'clicks' => ['Organic clicks (search console)', 'int'], 'impr' => ['Impressions (search console)', 'int']],
    'social'  => ['followers' => ['Followers gained', 'int'], 'reach' => ['Total reach today', 'int'], 'dms' => ['DMs and comments answered', 'int']],
];
const OT_MARKET_FIELDS = ['sales' => 'Sales (Rs.)', 'orders' => 'Orders', 'units' => 'Units', 'spend' => 'Ad spend (Rs.)'];

/** The work log of each role. title/link labels, two pick lists, status list (last-but-done = which counts as finished), the numbers it asks for. */
const OT_LOG = [
    'market'  => ['title' => 'Task or listing', 'link' => 'Link (listing, report, sheet)', 'c1' => ['Type', ['Listing update', 'Ad campaign', 'Inventory or PO', 'Promotion or deal', 'Content or A+', 'Issue or ticket', 'Other']], 'c2' => ['Platform', ['Blinkit', 'Myntra', 'Tata 1mg', 'Hyugalife', 'Amazon', 'Flipkart', 'All']],
                  'status' => ['Open', 'In progress', 'Done'], 'done' => ['Done'], 'qty' => 'Items done', 'hours' => true, 'n' => []],
    'recover' => ['title' => 'Customer or batch', 'link' => 'Link (sheet, recording)', 'c1' => ['Type', ['Abandoned cart', 'Callback', 'COD confirmation', 'Upsell', 'Complaint', 'Other']], 'c2' => ['Result', ['Recovered', 'Will pay later', 'Not interested', 'Not reachable']],
                  'status' => ['Open', 'Done'], 'done' => ['Done'], 'qty' => 'Customers', 'hours' => false, 'n' => ['Value (Rs.)']],
    'influ'   => ['title' => 'Influencer or affiliate name', 'link' => 'Post, reel or profile link', 'c1' => ['Deliverable', ['Reel', 'Story', 'Post', 'YouTube video', 'Barter shipment', 'Affiliate onboarding', 'Payout']], 'c2' => ['Platform', ['Instagram', 'YouTube', 'Facebook', 'WhatsApp', 'Other']],
                  'status' => ['Pitched', 'Agreed', 'Posted', 'Paid'], 'done' => ['Posted', 'Paid'], 'qty' => 'Count', 'hours' => false, 'n' => ['Cost (Rs.)', 'Reach', 'Orders from code']],
    'orders'  => ['title' => 'Order ID or issue', 'link' => 'Link (tracking, screenshot)', 'c1' => ['Issue', ['Address problem', 'Payment problem', 'Out of stock', 'Courier delay', 'RTO follow-up', 'Customer call', 'Other']], 'c2' => ['Courier', ['Delhivery', 'Shiprocket', 'Blue Dart', 'India Post', 'Other']],
                  'status' => ['Open', 'Resolved'], 'done' => ['Resolved'], 'qty' => 'Orders', 'hours' => false, 'n' => []],
    'perf'    => ['title' => 'Campaign or test', 'link' => 'Link (ads manager, report)', 'c1' => ['Type', ['New campaign', 'Creative test', 'Audience test', 'Budget change', 'Report', 'Tracking fix', 'Other']], 'c2' => ['Platform', ['Meta', 'Google', 'Shopify', 'Marketplace ads', 'Other']],
                  'status' => ['Planned', 'Running', 'Done'], 'done' => ['Done'], 'qty' => 'Count', 'hours' => true, 'n' => ['Spend (Rs.)', 'Result (orders)']],
    'seo'     => ['title' => 'Keyword, page or task', 'link' => 'URL', 'c1' => ['Type', ['Blog or article', 'On-page fix', 'Backlink', 'Keyword research', 'Technical fix', 'Local or GBP', 'AEO or GEO', 'Other']], 'c2' => ['Site', ['denzournutrition.com', 'denzuu.com', 'Marketplace listing', 'Other']],
                  'status' => ['Planned', 'In progress', 'Published'], 'done' => ['Published'], 'qty' => 'Items', 'hours' => true, 'n' => ['Keyword position', 'Monthly searches']],
    'video'   => ['title' => 'Video name', 'link' => 'Video link (Drive, YouTube, Instagram)', 'c1' => ['Type', ['Reel', 'Ad creative', 'Product video', 'YouTube video', 'Influencer edit', 'Other']], 'c2' => ['Platform', ['Instagram', 'YouTube', 'Meta ad', 'Website', 'Other']],
                  'status' => ['In progress', 'Sent for review', 'Revision', 'Done'], 'done' => ['Done'], 'qty' => 'Videos', 'hours' => true, 'n' => ['Length (seconds)', 'Views']],
    'graphic' => ['title' => 'Design name', 'link' => 'Design link (Drive, Canva, Figma)', 'c1' => ['Type', ['Ad creative', 'Product banner', 'Social post', 'Packaging', 'Listing image', 'Brochure or print', 'Other']], 'c2' => ['For', ['Meta ad', 'Website', 'Marketplace', 'Instagram', 'Offline', 'Other']],
                  'status' => ['In progress', 'Sent for review', 'Revision', 'Done'], 'done' => ['Done'], 'qty' => 'Designs', 'hours' => true, 'n' => ['Versions']],
    'social'  => ['title' => 'Post or reel name', 'link' => 'Post link', 'c1' => ['Format', ['Reel', 'Post', 'Carousel', 'Story', 'Live', 'Boosted post']], 'c2' => ['Platform', ['Instagram', 'Facebook', 'YouTube', 'LinkedIn', 'X', 'Other']],
                  'status' => ['Planned', 'Scheduled', 'Posted'], 'done' => ['Posted'], 'qty' => 'Posts', 'hours' => false, 'n' => ['Reach', 'Likes, comments and shares', 'Followers gained']],
];

function ot_migrate(PDO $pdo): void
{
    $pdo->exec("CREATE TABLE IF NOT EXISTS okpi_log (day TEXT NOT NULL, user_id INTEGER NOT NULL, k TEXT NOT NULL, v REAL NOT NULL DEFAULT 0, updated_at TEXT NOT NULL DEFAULT '', PRIMARY KEY (day, user_id, k))");
    $pdo->exec("CREATE TABLE IF NOT EXISTS ot_work (id INTEGER PRIMARY KEY AUTOINCREMENT, day TEXT NOT NULL, user_id INTEGER NOT NULL, lane TEXT NOT NULL, title TEXT NOT NULL DEFAULT '', link TEXT NOT NULL DEFAULT '',
        c1 TEXT NOT NULL DEFAULT '', c2 TEXT NOT NULL DEFAULT '', status TEXT NOT NULL DEFAULT '', qty REAL NOT NULL DEFAULT 1, hours REAL NOT NULL DEFAULT 0, n1 REAL NOT NULL DEFAULT 0, n2 REAL NOT NULL DEFAULT 0, n3 REAL NOT NULL DEFAULT 0, note TEXT NOT NULL DEFAULT '', created_at TEXT NOT NULL DEFAULT '')");
    $pdo->exec('CREATE INDEX IF NOT EXISTS ot_work_l ON ot_work (lane, day)');
}
function ot_targets(): array { $j = json_decode((string)setting('ot_targets', '{}'), true); return is_array($j) ? $j : []; }
/** Monthly target scaled to the days in the chosen period. */
function ot_scaled(string $key, string $from, string $to): float
{
    $m = (float)(ot_targets()[$key] ?? 0); if ($m <= 0) { return 0.0; }
    $days = (int)round((strtotime($to) - strtotime($from)) / 86400) + 1;
    return $m * min(1, $days / 30);
}
function ot_lane_people(string $lane): array
{
    $o = []; foreach (db()->query("SELECT id, name, designation FROM users WHERE active = 1 AND role IN ('employee','admin') ORDER BY name")->fetchAll() as $u) { if (ot_in_lane($u, $lane)) { $o[] = $u; } }
    return $o;
}
function ot_in_lane(array $u, string $lane): bool { if (in_array((int)($u['id'] ?? 0), ot_assigned($lane), true)) { return true; } foreach (OT_WHO[$lane] as $kw) { if (stripos((string)($u['designation'] ?? ''), $kw) !== false || ($kw === 'bhanu' && stripos((string)($u['name'] ?? ''), $kw) !== false)) { return true; } } return false; }
function ot_my_lanes(array $u): array { return array_values(array_filter(array_keys(OT_LANES), fn($l) => ot_in_lane($u, $l))); }
function ot_may_view(array $u): bool { return in_array($u['role'] ?? '', ['admin', 'ceo'], true) || !empty($u['dash_access']); }
function ot_ymd(string $col = 'ym', string $dcol = 'day'): string { return "($col || '-' || printf('%02d', $dcol))"; }
function ot_url_ok(string $u): string { $u = trim($u); if ($u === '') { return ''; } if (!preg_match('~^https?://~i', $u)) { $u = 'https://' . $u; } return filter_var($u, FILTER_VALIDATE_URL) && strlen($u) <= 500 ? $u : ''; }

/** Day-by-day figures of a lane from the synced sheets (may be empty). day => metric => value */
function ot_sheet_daily(string $lane, string $f, string $t): array
{
    $pdo = db(); $o = []; $run = function (string $sql, array $a, callable $put) use ($pdo) { try { $st = $pdo->prepare($sql); $st->execute($a); foreach ($st->fetchAll() as $r) { $put($r); } } catch (Throwable $e) { /* a missing sheet table must not break the page */ } };
    $ymd = ot_ymd();
    if ($lane === 'recover') {
        $run('SELECT call_date d, COUNT(*) n, COALESCE(SUM(connected),0) c FROM sales_calls WHERE call_date BETWEEN ? AND ? GROUP BY call_date', [$f, $t], function ($r) use (&$o) { $o[$r['d']]['calls'] = (float)$r['n']; $o[$r['d']]['connected'] = (float)$r['c']; });
        $run('SELECT order_date d, COUNT(*) n, COALESCE(SUM(amount),0) v FROM sales_orders WHERE order_date BETWEEN ? AND ? GROUP BY order_date', [$f, $t], function ($r) use (&$o) { $o[$r['d']]['orders'] = (float)$r['n']; $o[$r['d']]['value'] = (float)$r['v']; });
    } elseif ($lane === 'influ') {
        $run("SELECT day d, COUNT(*) n, COALESCE(SUM(amount),0) s, COUNT(DISTINCT code) c FROM inf_order WHERE kind = 'sale' AND day BETWEEN ? AND ? GROUP BY day", [$f, $t], function ($r) use (&$o) { $o[$r['d']]['sales'] = (float)$r['s']; $o[$r['d']]['orders'] = (float)$r['n']; $o[$r['d']]['codes'] = (float)$r['c']; });
        $run("SELECT day d, COUNT(*) n FROM inf_order WHERE kind = 'lost' AND day BETWEEN ? AND ? GROUP BY day", [$f, $t], function ($r) use (&$o) { $o[$r['d']]['lost'] = (float)$r['n']; });
    } elseif ($lane === 'orders') {
        $run("SELECT $ymd d, COUNT(*) n, COALESCE(SUM(CASE WHEN sc != 'can' THEN amt ELSE 0 END),0) v, COALESCE(SUM(sc='del'),0) del, COALESCE(SUM(sc='rto'),0) rto, COALESCE(SUM(sc='can'),0) can, COALESCE(SUM(lower(pay) LIKE 'cod%'),0) cod, COALESCE(SUM(lower(pay) LIKE 'partial%'),0) part FROM kb_conf WHERE day > 0 AND $ymd BETWEEN ? AND ? GROUP BY d", [$f, $t],
            function ($r) use (&$o) { $o[$r['d']] = ['n' => (float)$r['n'], 'val' => (float)$r['v'], 'del' => (float)$r['del'], 'rto' => (float)$r['rto'], 'can' => (float)$r['can'], 'cod' => (float)$r['cod'], 'part' => (float)$r['part']]; });
    } elseif ($lane === 'perf') {
        $run("SELECT $ymd d, m_spend, m_sales, g_spend, g_sales, shop, sessions, orders FROM perf_daily WHERE $ymd BETWEEN ? AND ?", [$f, $t],
            function ($r) use (&$o) { $o[$r['d']] = ['m_spend' => (float)$r['m_spend'], 'm_sales' => (float)$r['m_sales'], 'g_spend' => (float)$r['g_spend'], 'g_sales' => (float)$r['g_sales'], 'shop' => (float)$r['shop'], 'sessions' => (float)$r['sessions'], 'web_orders' => (float)$r['orders']]; });
    } elseif ($lane === 'video') {
        $run("SELECT delivered d, COUNT(*) n, COALESCE(SUM(hours),0) h FROM cr_log WHERE status = 'Done' AND delivered BETWEEN ? AND ? GROUP BY delivered", [$f, $t], function ($r) use (&$o) { $o[$r['d']]['done'] = (float)$r['n']; $o[$r['d']]['hours'] = (float)$r['h']; });
    } elseif ($lane === 'graphic') {
        $run("SELECT day d, COUNT(*) n, COALESCE(SUM(hours),0) h FROM gw_log WHERE status = 'Done' AND day BETWEEN ? AND ? GROUP BY day", [$f, $t], function ($r) use (&$o) { $o[$r['d']]['done'] = (float)$r['n']; $o[$r['d']]['hours'] = (float)$r['h']; });
    }
    return $o;
}
/** Figures typed as daily numbers. day => metric => value (summed over people) */
function ot_entry_daily(string $lane, string $f, string $t): array
{
    $keys = array_keys(OT_FIELDS[$lane] ?? []); if (!$keys) { return []; } $o = [];
    $pre = $lane . ':'; $alt = ($lane === 'perf' || $lane === 'seo') ? 'growth:' : $pre;
    $st = db()->prepare('SELECT day, k, SUM(v) v FROM okpi_log WHERE day BETWEEN ? AND ? GROUP BY day, k'); $st->execute([$f, $t]);
    foreach ($st->fetchAll() as $r) {
        foreach (array_unique([$pre, $alt]) as $p) {
            if (strncmp($r['k'], $p, strlen($p)) !== 0) { continue; }
            $k = substr($r['k'], strlen($p)); if ($p === 'growth:' && $lane === 'seo') { $k = preg_replace('/^seo_/', '', $k); }
            if (in_array($k, $keys, true)) { $o[$r['day']][$k] = (float)$r['v']; }
        }
    }
    return $o;
}
/** Per day from the work log: finished count, quantity, hours, open count, and the three numbers. */
function ot_log_daily(string $lane, string $f, string $t): array
{
    $done = OT_LOG[$lane]['done']; $in = "'" . implode("','", array_map(fn($s) => str_replace("'", '', $s), $done)) . "'"; $o = [];
    $st = db()->prepare("SELECT day, COUNT(*) n, SUM(CASE WHEN status IN ($in) THEN 1 ELSE 0 END) done, SUM(CASE WHEN status IN ($in) THEN qty ELSE 0 END) q, SUM(CASE WHEN status NOT IN ($in) THEN 1 ELSE 0 END) open_n, SUM(hours) h, SUM(CASE WHEN status IN ($in) THEN n1 ELSE 0 END) n1, SUM(CASE WHEN status IN ($in) THEN n2 ELSE 0 END) n2, SUM(CASE WHEN status IN ($in) THEN n3 ELSE 0 END) n3 FROM ot_work WHERE lane = ? AND day BETWEEN ? AND ? GROUP BY day");
    $st->execute([$lane, $f, $t]);
    foreach ($st->fetchAll() as $r) { $o[$r['day']] = ['w_n' => (float)$r['n'], 'w_done' => (float)$r['done'], 'w_qty' => (float)$r['q'], 'w_open' => (float)$r['open_n'], 'w_hours' => (float)$r['h'], 'w_n1' => (float)$r['n1'], 'w_n2' => (float)$r['n2'], 'w_n3' => (float)$r['n3']]; }
    return $o;
}
/** What the dashboard uses: typed figures win for the days they cover; the sheet fills the rest; the work log adds its own numbers. */
function ot_daily(string $lane, string $f, string $t): array
{
    $d = ot_sheet_daily($lane, $f, $t);
    foreach (ot_entry_daily($lane, $f, $t) as $day => $m) { foreach ($m as $k => $v) { $d[$day][$k] = $v; } }
    foreach (ot_log_daily($lane, $f, $t) as $day => $m) {
        foreach ($m as $k => $v) { $d[$day][$k] = $v; }
        if (isset($d[$day]['done']) && $m['w_done'] > 0) { $d[$day]['done'] = $m['w_done']; } elseif ($m['w_done'] > 0) { $d[$day]['done'] = $m['w_done']; }
        if ($m['w_hours'] > 0) { $d[$day]['hours'] = $m['w_hours']; }
    }
    ksort($d); return $d;
}
function ot_sum(array $daily): array { $s = []; foreach ($daily as $m) { foreach ($m as $k => $v) { $s[$k] = ($s[$k] ?? 0) + $v; } } return $s; }
function ot_filled_today(string $lane): bool
{
    $pdo = db(); $d = today();
    if ($lane === 'market') { $r = $pdo->prepare("SELECT 1 FROM ecom_daily WHERE day = ? AND src = 'entry' LIMIT 1"); $r->execute([$d]); if ($r->fetchColumn()) { return true; } }
    $r = $pdo->prepare('SELECT 1 FROM ot_work WHERE lane = ? AND day = ? LIMIT 1'); $r->execute([$lane, $d]); if ($r->fetchColumn()) { return true; }
    if (!empty(OT_FIELDS[$lane])) { $in = "'" . implode("','", array_map(fn($k) => $lane . ':' . $k, array_keys(OT_FIELDS[$lane]))) . "'"; $r = $pdo->prepare("SELECT 1 FROM okpi_log WHERE day = ? AND k IN ($in) LIMIT 1"); $r->execute([$d]); return (bool)$r->fetchColumn(); }
    return false;
}
function ot_save_numbers(string $lane, string $day, int $uid, array $post): void
{
    $pdo = db(); $now = date('Y-m-d H:i:s');
    if ($lane === 'market') {
        foreach (ECOM_PLATFORMS as $pk => $_) {
            $r = $post['mk'][$pk] ?? []; if (!is_array($r) || implode('', array_map('strval', $r)) === '') { continue; }
            $n = fn($k) => max(0, (float)str_replace(',', '', (string)($r[$k] ?? 0)));
            $pdo->prepare("INSERT INTO ecom_daily (platform, day, sales, orders, units, spend, user_id, src, updated_at) VALUES (?,?,?,?,?,?,?,'entry',?) ON CONFLICT(platform, day) DO UPDATE SET sales = excluded.sales, orders = excluded.orders, units = excluded.units, spend = excluded.spend, user_id = excluded.user_id, src = 'entry', updated_at = excluded.updated_at")
                ->execute([$pk, $day, $n('sales'), (int)$n('orders'), (int)$n('units'), $n('spend'), $uid, $now]);
        }
        return;
    }
    $st = $pdo->prepare('INSERT INTO okpi_log (day, user_id, k, v, updated_at) VALUES (?,?,?,?,?) ON CONFLICT(day, user_id, k) DO UPDATE SET v = excluded.v, updated_at = excluded.updated_at');
    foreach (OT_FIELDS[$lane] ?? [] as $k => $_) { if (isset($post['v'][$k]) && $post['v'][$k] !== '') { $st->execute([$day, $uid, $lane . ':' . $k, max(0, (float)str_replace(',', '', (string)$post['v'][$k])), $now]); } }
}
/** Add one line to the work log. Returns an error text or ''. */
function ot_add_work(string $lane, string $day, int $uid, array $p): string
{
    $L = OT_LOG[$lane]; $title = mb_substr(trim((string)($p['title'] ?? '')), 0, 160);
    if ($title === '') { return 'Write what the work was.'; }
    $link = ot_url_ok((string)($p['link'] ?? '')); if (trim((string)($p['link'] ?? '')) !== '' && $link === '') { return 'That link does not look right. Paste the full address.'; }
    $pick = fn($v, array $opts) => in_array((string)$v, $opts, true) ? (string)$v : ($opts[0] ?? '');
    $num = fn($k) => max(0, (float)str_replace(',', '', (string)($p[$k] ?? 0)));
    db()->prepare('INSERT INTO ot_work (day, user_id, lane, title, link, c1, c2, status, qty, hours, n1, n2, n3, note, created_at) VALUES (?,?,?,?,?,?,?,?,?,?,?,?,?,?,?)')
        ->execute([$day, $uid, $lane, $title, $link, $pick($p['c1'] ?? '', $L['c1'][1]), $pick($p['c2'] ?? '', $L['c2'][1]), $pick($p['status'] ?? '', $L['status']), ($p['qty'] ?? '') === '' ? 1 : $num('qty'), $num('hours'), $num('n1'), $num('n2'), $num('n3'), mb_substr(trim((string)($p['note'] ?? '')), 0, 300), date('Y-m-d H:i:s')]);
    return '';
}

/** Headline numbers of one lane. Each: [key, label, value, kind(int|money|pct|x), note, targetKey|null] */
/** Roles that are tracked without monthly targets. */
const OT_NO_TARGET = ['seo', 'video', 'graphic', 'orders', 'social'];
function ot_kpis(string $lane, string $f, string $t): array
{
    $rows = ot_kpis_raw($lane, $f, $t);
    if (in_array($lane, OT_NO_TARGET, true)) { foreach ($rows as &$r) { $r[5] = null; } unset($r); }
    return $rows;
}
function ot_kpis_raw(string $lane, string $f, string $t): array
{
    $div = fn($a, $b) => $b > 0 ? $a / $b : 0.0;
    $daily = ot_daily($lane, $f, $t); $s = ot_sum($daily); $g = fn($k) => (float)($s[$k] ?? 0);
    switch ($lane) {
        case 'market':
            $st = db()->prepare('SELECT COALESCE(SUM(sales),0) s, COALESCE(SUM(orders),0) o, COALESCE(SUM(units),0) u, COALESCE(SUM(spend),0) sp FROM ecom_daily WHERE day BETWEEN ? AND ?'); $st->execute([$f, $t]); $r = $st->fetch();
            return [['sales', 'Sales', (float)$r['s'], 'money', '', 'market_sales'], ['orders', 'Orders', (float)$r['o'], 'int', '', 'market_orders'], ['units', 'Units sold', (float)$r['u'], 'int', '', null], ['spend', 'Ad spend', (float)$r['sp'], 'money', '', null],
                    ['roas', 'Return on ad spend', $div($r['s'], $r['sp']), 'x', 'sales / ad spend', 'market_roas'], ['aov', 'Average order', $div($r['s'], $r['o']), 'money', '', null], ['tasks', 'Tasks done', $g('w_done'), 'int', (int)$g('w_open') . ' still open', 'market_tasks']];
        case 'recover':
            return [['calls', 'Calls made', $g('calls'), 'int', '', 'recover_calls'], ['conn', 'Picked up', $div($g('connected') * 100, $g('calls')), 'pct', (int)$g('connected') . ' calls', null], ['orders', 'Orders from the call team', $g('orders'), 'int', '', 'recover_orders'],
                    ['val', 'Order value', $g('value'), 'money', '', 'recover_value'], ['c2o', 'Call to order', $div($g('orders') * 100, $g('connected')), 'pct', 'orders / picked-up calls', null], ['ac_calls', 'Abandoned-cart calls', $g('ac_calls'), 'int', '', null],
                    ['ac_rec', 'Carts recovered', $g('ac_recovered'), 'int', $g('ac_calls') > 0 ? round($g('ac_recovered') * 100 / $g('ac_calls')) . '% of calls' : '', 'recover_carts'], ['ac_val', 'Recovered value', $g('ac_value'), 'money', '', null]];
        case 'influ':
            return [['sales', 'Code and affiliate sales', $g('sales'), 'money', '', 'influ_sales'], ['orders', 'Orders', $g('orders'), 'int', '', 'influ_orders'], ['codes', 'Codes that sold (best day)', max(array_column($daily, 'codes') ?: [0]), 'int', '', 'influ_codes'],
                    ['aov', 'Average order', $div($g('sales'), $g('orders')), 'money', '', null], ['lost', 'Lost or cancelled orders', $g('lost'), 'int', '', null], ['new', 'New influencers or affiliates', $g('new_inf'), 'int', '', 'influ_new'],
                    ['live', 'Posts live', $g('w_done'), 'int', (int)$g('w_open') . ' in the pipeline', 'influ_posts'], ['cost', 'Influencer cost', $g('w_n1'), 'money', 'from the work log', null]];
        case 'orders':
            $valid = $g('n') - $g('can');
            return [['n', 'Orders handled', $g('n'), 'int', '', 'orders_handled'], ['val', 'Order value', $g('val'), 'money', 'excluding cancelled', null], ['del', 'Delivered', $div($g('del') * 100, $valid), 'pct', (int)$g('del') . ' orders', 'orders_delivered'],
                    ['rto', 'RTO rate', $div($g('rto') * 100, $valid), 'pct', (int)$g('rto') . ' orders', 'orders_rto'], ['can', 'Cancelled', $div($g('can') * 100, $g('n')), 'pct', (int)$g('can') . ' orders', null], ['cod', 'Full COD share', $div($g('cod') * 100, $g('n')), 'pct', (int)$g('part') . ' partial COD', null],
                    ['res', 'Issues resolved', $g('w_done'), 'int', '', 'orders_resolved'], ['open', 'Issues still open', $g('w_open'), 'int', 'from the work log', null]];
        case 'perf':
            $sp = $g('m_spend') + $g('g_spend'); $sl = $g('m_sales') + $g('g_sales');
            return [['spend', 'Ad spend (Meta and Google)', $sp, 'money', '', null], ['roas', 'Ad return', $div($sl, $sp), 'x', 'ad sales / spend', 'perf_roas'], ['shop', 'Shopify sales', $g('shop'), 'money', '', 'perf_shop'], ['cvr', 'Site conversion', $div($g('web_orders') * 100, $g('sessions')), 'pct', number_format($g('sessions')) . ' sessions', null],
                    ['tests', 'Campaigns and tests done', $g('w_done'), 'int', (int)$g('w_open') . ' planned or running', 'perf_tests'], ['hrs', 'Hours logged', $g('w_hours'), 'int', '', null]];
        case 'seo':
            $tops = array_values(array_filter(array_column($daily, 'top10'), fn($v) => $v > 0));
            return [['top10', 'Keywords in top 10 (latest)', (float)($tops ? end($tops) : 0), 'int', '', 'seo_top10'], ['pages', 'Pages or blogs published', $g('pages') + 0, 'int', '', 'seo_pages'], ['links', 'Backlinks built', $g('links'), 'int', '', 'seo_links'], ['clicks', 'Organic clicks', $g('clicks'), 'int', '', 'seo_clicks'],
                    ['impr', 'Impressions', $g('impr'), 'int', '', null], ['done', 'Tasks published', $g('w_qty'), 'int', (int)$g('w_open') . ' in progress or planned', 'seo_tasks'], ['hrs', 'Hours logged', $g('w_hours'), 'int', '', null]];
        case 'video':
            $dn = $g('done');
            return [['done', 'Videos done', $dn, 'int', '', 'video_done'], ['open', 'In progress or review', $g('w_open'), 'int', 'from the work log', null], ['hrs', 'Hours logged', $g('hours'), 'int', '', null], ['avg', 'Hours per video', $div($g('hours'), $dn), 'dec', '', null], ['len', 'Average length (sec)', $div($g('w_n1'), $g('w_done')), 'int', '', null], ['views', 'Views on finished videos', $g('w_n2'), 'int', '', null]];
        case 'graphic':
            $dn = $g('done');
            return [['done', 'Designs done', $dn, 'int', '', 'graphic_done'], ['qty', 'Designs delivered (all versions)', $g('w_qty') + max(0, $dn - $g('w_done')), 'int', '', null], ['open', 'In progress or review', $g('w_open'), 'int', 'from the work log', null], ['hrs', 'Hours logged', $g('hours'), 'int', '', null], ['avg', 'Hours per design', $div($g('hours'), $dn), 'dec', '', null]];
        default:
            $er = $div($g('w_n2') * 100, $g('w_n1'));
            return [['posts', 'Posts published', $g('w_done'), 'int', (int)$g('w_open') . ' planned or scheduled', 'social_posts'], ['reach', 'Reach on posts', $g('w_n1'), 'int', '', 'social_reach'], ['eng', 'Likes, comments, shares', $g('w_n2'), 'int', '', null], ['er', 'Engagement rate', $er, 'pct', 'engagement / reach', 'social_er'],
                    ['fol', 'Followers gained', $g('followers') + $g('w_n3'), 'int', '', 'social_followers'], ['dms', 'DMs and comments answered', $g('dms'), 'int', '', null]];
    }
}
function ot_fmt(float $v, string $kind): string
{
    return match ($kind) { 'money' => 'Rs. ' . number_format($v, 0, '.', ','), 'pct' => round($v, 1) . '%', 'x' => round($v, 2) . 'x', 'dec' => (string)round($v, 1), default => number_format($v, 0, '.', ',') };
}
/** Day-by-day series for the lane's main number. */
function ot_series(string $lane, string $f, string $t): array
{
    if ($lane === 'market') { $st = db()->prepare('SELECT day d, SUM(sales) v FROM ecom_daily WHERE day BETWEEN ? AND ? GROUP BY day'); $st->execute([$f, $t]); return ['Sales', array_column($st->fetchAll(), 'v', 'd')]; }
    $m = ['recover' => ['Orders', 'orders'], 'influ' => ['Sales', 'sales'], 'orders' => ['Orders', 'n'], 'perf' => ['Shopify sales', 'shop'], 'seo' => ['Organic clicks', 'clicks'], 'video' => ['Videos done', 'done'], 'graphic' => ['Designs done', 'done'], 'social' => ['Posts published', 'w_done']][$lane]; $o = [];
    foreach (ot_daily($lane, $f, $t) as $d => $x) { $v = (float)($x[$m[1]] ?? 0); if ($v > 0) { $o[$d] = $v; } }
    return [$m[0], $o];
}
