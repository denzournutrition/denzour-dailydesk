<?php
defined('DD') or exit;
/* Online sales team: five lanes, each with its own KPIs, targets and dashboard. */

const OT_LANES = [
    'market'  => ['Marketplaces and quick commerce', 'Blinkit, Myntra, Tata 1mg, Hyugalife', 'E-commerce Specialist', 'ecomdash'],
    'recover' => ['Abandoned carts and callbacks', 'Call team that recovers carts and follows up', 'Inside Sales', 'salesdash'],
    'influ'   => ['Influencer and affiliate', 'Influencer codes, affiliates, barter and payouts', 'Influencer Marketing Manager', 'infdash'],
    'orders'  => ['Order processing', 'Confirmation, dispatch, cancellations and RTO', 'Order Processing', 'kbdash'],
    'growth'  => ['Growth and creative', 'Performance ads, video, graphics and SEO', 'Performance Marketer', 'perfdash'],
];
/** Everything a person types each day in their own dashboard. lane => [key => [label, kind]]. Blank = not entered, so the sheet figure (if any) is used for that day. */
const OT_FIELDS = [
    'recover' => ['calls' => ['Calls made', 'int'], 'connected' => ['Calls picked up', 'int'], 'orders' => ['Orders from calls', 'int'], 'value' => ['Order value (Rs.)', 'money'],
                  'ac_calls' => ['Abandoned-cart calls', 'int'], 'ac_recovered' => ['Carts recovered (orders)', 'int'], 'ac_value' => ['Recovered value (Rs.)', 'money']],
    'influ'   => ['sales' => ['Code and affiliate sales (Rs.)', 'money'], 'orders' => ['Orders from codes', 'int'], 'codes' => ['Codes that sold', 'int'], 'lost' => ['Lost or cancelled orders', 'int'],
                  'new_inf' => ['New influencers or affiliates onboarded', 'int'], 'posts' => ['Posts or reels delivered', 'int']],
    'orders'  => ['n' => ['Orders handled', 'int'], 'val' => ['Order value (Rs.)', 'money'], 'del' => ['Delivered', 'int'], 'rto' => ['RTO', 'int'], 'can' => ['Cancelled', 'int'], 'cod' => ['Full COD orders', 'int'], 'part' => ['Partial COD orders', 'int']],
    'growth'  => ['m_spend' => ['Meta ad spend (Rs.)', 'money'], 'm_sales' => ['Meta sales (Rs.)', 'money'], 'g_spend' => ['Google ad spend (Rs.)', 'money'], 'g_sales' => ['Google sales (Rs.)', 'money'],
                  'shop' => ['Shopify sales (Rs.)', 'money'], 'sessions' => ['Site sessions', 'int'], 'web_orders' => ['Shopify orders', 'int'],
                  'videos' => ['Videos delivered', 'int'], 'gfx' => ['Graphics delivered', 'int'],
                  'seo_top10' => ['SEO: keywords in top 10', 'int'], 'seo_pages' => ['SEO: pages or blogs published', 'int'], 'seo_links' => ['SEO: backlinks built', 'int'], 'seo_clicks' => ['SEO: organic clicks', 'int']],
];
const OT_MARKET_FIELDS = ['sales' => 'Sales (Rs.)', 'orders' => 'Orders', 'units' => 'Units', 'spend' => 'Ad spend (Rs.)'];

function ot_migrate(PDO $pdo): void
{
    $pdo->exec("CREATE TABLE IF NOT EXISTS okpi_log (day TEXT NOT NULL, user_id INTEGER NOT NULL, k TEXT NOT NULL, v REAL NOT NULL DEFAULT 0, updated_at TEXT NOT NULL DEFAULT '', PRIMARY KEY (day, user_id, k))");
}
function ot_targets(): array { $j = json_decode((string)setting('ot_targets', '{}'), true); return is_array($j) ? $j : []; }
/** Monthly target scaled to the days in the chosen period. */
function ot_scaled(string $key, string $from, string $to): float
{
    $m = (float)(ot_targets()[$key] ?? 0); if ($m <= 0) { return 0.0; }
    $days = (int)round((strtotime($to) - strtotime($from)) / 86400) + 1;
    return $m * min(1, $days / 30);
}
const OT_WHO = ['market' => ['e-commerce', 'ecommerce'], 'recover' => ['inside sales'], 'influ' => ['influencer', 'affiliate'], 'orders' => ['order'], 'growth' => ['performance', 'video', 'graphic', 'design', 'seo', 'creative']];
function ot_lane_people(string $lane): array
{
    $o = []; foreach (db()->query("SELECT id, name, designation FROM users WHERE active = 1 AND role IN ('employee','admin') ORDER BY name")->fetchAll() as $u) {
        foreach (OT_WHO[$lane] as $kw) { if (stripos((string)$u['designation'], $kw) !== false) { $o[] = $u; break; } }
    } return $o;
}
function ot_in_lane(array $u, string $lane): bool { foreach (OT_WHO[$lane] as $kw) { if (stripos((string)($u['designation'] ?? ''), $kw) !== false) { return true; } } return false; }
function ot_may_view(array $u): bool { return in_array($u['role'] ?? '', ['admin', 'ceo'], true) || !empty($u['dash_access']); }
function ot_ymd(string $col = 'ym', string $dcol = 'day'): string { return "($col || '-' || printf('%02d', $dcol))"; }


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
    } elseif ($lane === 'growth') {
        $run("SELECT $ymd d, m_spend, m_sales, g_spend, g_sales, shop, sessions, orders FROM perf_daily WHERE $ymd BETWEEN ? AND ?", [$f, $t],
            function ($r) use (&$o) { $o[$r['d']] = ['m_spend' => (float)$r['m_spend'], 'm_sales' => (float)$r['m_sales'], 'g_spend' => (float)$r['g_spend'], 'g_sales' => (float)$r['g_sales'], 'shop' => (float)$r['shop'], 'sessions' => (float)$r['sessions'], 'web_orders' => (float)$r['orders']]; });
        $run("SELECT delivered d, COUNT(*) n FROM cr_log WHERE status = 'Done' AND delivered BETWEEN ? AND ? GROUP BY delivered", [$f, $t], function ($r) use (&$o) { $o[$r['d']]['videos'] = (float)$r['n']; });
        $run("SELECT day d, COUNT(*) n FROM gw_log WHERE status = 'Done' AND day BETWEEN ? AND ? GROUP BY day", [$f, $t], function ($r) use (&$o) { $o[$r['d']]['gfx'] = (float)$r['n']; });
    }
    return $o;
}
/** Figures typed in the dashboard. day => metric => value (summed over people) */
function ot_entry_daily(string $lane, string $f, string $t): array
{
    $keys = array_keys(OT_FIELDS[$lane] ?? []); if (!$keys) { return []; } $o = [];
    $st = db()->prepare('SELECT day, k, SUM(v) v FROM okpi_log WHERE day BETWEEN ? AND ? GROUP BY day, k'); $st->execute([$f, $t]);
    foreach ($st->fetchAll() as $r) { if (strncmp($r['k'], $lane . ':', strlen($lane) + 1) === 0 && in_array(substr($r['k'], strlen($lane) + 1), $keys, true)) { $o[$r['day']][substr($r['k'], strlen($lane) + 1)] = (float)$r['v']; } }
    return $o;
}
/** What the dashboard uses: typed figures win for the days and numbers they cover; the sheet fills the rest. */
function ot_daily(string $lane, string $f, string $t): array
{
    $d = ot_sheet_daily($lane, $f, $t);
    foreach (ot_entry_daily($lane, $f, $t) as $day => $m) { foreach ($m as $k => $v) { $d[$day][$k] = $v; } }
    ksort($d); return $d;
}
function ot_sum(array $daily): array { $s = []; foreach ($daily as $m) { foreach ($m as $k => $v) { $s[$k] = ($s[$k] ?? 0) + $v; } } return $s; }
/** Days with a typed figure for this lane today (the "filled today" tick). */
function ot_filled_today(string $lane): bool
{
    if ($lane === 'market') { $r = db()->prepare("SELECT 1 FROM ecom_daily WHERE day = ? AND src = 'entry' LIMIT 1"); $r->execute([today()]); return (bool)$r->fetchColumn(); }
    $in = "'" . implode("','", array_map(fn($k) => $lane . ':' . $k, array_keys(OT_FIELDS[$lane]))) . "'"; $r = db()->prepare("SELECT 1 FROM okpi_log WHERE day = ? AND k IN ($in) LIMIT 1"); $r->execute([today()]); return (bool)$r->fetchColumn();
}
/** Save the typed numbers of one day for a lane. */
function ot_save_entry(string $lane, string $day, int $uid, array $post): void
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

function ot_kpis(string $lane, string $f, string $t): array
{
    $div = fn($a, $b) => $b > 0 ? $a / $b : 0.0;
    if ($lane === 'market') {
        $st = db()->prepare('SELECT COALESCE(SUM(sales),0) s, COALESCE(SUM(orders),0) o, COALESCE(SUM(units),0) u, COALESCE(SUM(spend),0) sp FROM ecom_daily WHERE day BETWEEN ? AND ?'); $st->execute([$f, $t]); $r = $st->fetch();
        return [['sales', 'Sales', (float)$r['s'], 'money', '', 'market_sales'], ['orders', 'Orders', (float)$r['o'], 'int', '', 'market_orders'], ['units', 'Units sold', (float)$r['u'], 'int', '', null],
                ['spend', 'Ad spend', (float)$r['sp'], 'money', '', null], ['roas', 'Return on ad spend', $div($r['s'], $r['sp']), 'x', 'sales / ad spend', 'market_roas'], ['aov', 'Average order', $div($r['s'], $r['o']), 'money', '', null]];
    }
    $s = ot_sum(ot_daily($lane, $f, $t)); $g = fn($k) => (float)($s[$k] ?? 0);
    if ($lane === 'recover') {
        return [['calls', 'Calls made', $g('calls'), 'int', '', 'recover_calls'], ['conn', 'Picked up', $div($g('connected') * 100, $g('calls')), 'pct', (int)$g('connected') . ' calls', null],
                ['orders', 'Orders from the call team', $g('orders'), 'int', '', 'recover_orders'], ['val', 'Order value', $g('value'), 'money', '', 'recover_value'], ['c2o', 'Call to order', $div($g('orders') * 100, $g('connected')), 'pct', 'orders / picked-up calls', null],
                ['ac_calls', 'Abandoned-cart calls', $g('ac_calls'), 'int', '', null], ['ac_rec', 'Carts recovered', $g('ac_recovered'), 'int', $g('ac_calls') > 0 ? round($g('ac_recovered') * 100 / $g('ac_calls')) . '% of calls' : '', 'recover_carts'], ['ac_val', 'Recovered value', $g('ac_value'), 'money', '', null]];
    }
    if ($lane === 'influ') {
        return [['sales', 'Code and affiliate sales', $g('sales'), 'money', '', 'influ_sales'], ['orders', 'Orders', $g('orders'), 'int', '', 'influ_orders'], ['codes', 'Codes that sold (best day)', max(array_column(ot_daily($lane, $f, $t), 'codes') ?: [0]), 'int', '', 'influ_codes'],
                ['aov', 'Average order', $div($g('sales'), $g('orders')), 'money', '', null], ['lost', 'Lost or cancelled orders', $g('lost'), 'int', '', null], ['new', 'New influencers or affiliates', $g('new_inf'), 'int', '', 'influ_new'], ['posts', 'Posts or reels delivered', $g('posts'), 'int', '', null]];
    }
    if ($lane === 'orders') {
        $valid = $g('n') - $g('can');
        return [['n', 'Orders handled', $g('n'), 'int', '', 'orders_handled'], ['val', 'Order value', $g('val'), 'money', 'excluding cancelled', null], ['del', 'Delivered', $div($g('del') * 100, $valid), 'pct', (int)$g('del') . ' orders', 'orders_delivered'],
                ['rto', 'RTO rate', $div($g('rto') * 100, $valid), 'pct', (int)$g('rto') . ' orders', 'orders_rto'], ['can', 'Cancelled', $div($g('can') * 100, $g('n')), 'pct', (int)$g('can') . ' orders', null], ['cod', 'Full COD share', $div($g('cod') * 100, $g('n')), 'pct', (int)$g('part') . ' partial COD', null]];
    }
    $sp = $g('m_spend') + $g('g_spend'); $sl = $g('m_sales') + $g('g_sales');
    return [['spend', 'Ad spend (Meta and Google)', $sp, 'money', '', null], ['roas', 'Ad return', $div($sl, $sp), 'x', 'ad sales / spend', 'growth_roas'], ['shop', 'Shopify sales', $g('shop'), 'money', '', 'growth_shop'],
            ['cvr', 'Site conversion', $div($g('web_orders') * 100, $g('sessions')), 'pct', number_format($g('sessions')) . ' sessions', null],
            ['vid', 'Videos delivered', $g('videos'), 'int', '', 'growth_videos'], ['gfx', 'Graphics delivered', $g('gfx'), 'int', '', 'growth_graphics'],
            ['seo_top10', 'Keywords in top 10 (latest)', (float)(array_values(array_filter(array_column(ot_daily($lane, $f, $t), 'seo_top10')) ?: [0])[count(array_filter(array_column(ot_daily($lane, $f, $t), 'seo_top10'))) - 1] ?? 0), 'int', '', null],
            ['seo_pages', 'SEO pages published', $g('seo_pages'), 'int', '', 'growth_seo_pages'], ['seo_links', 'Backlinks built', $g('seo_links'), 'int', '', null], ['seo_clicks', 'Organic clicks', $g('seo_clicks'), 'int', '', null]];
}
function ot_fmt(float $v, string $kind): string
{
    return match ($kind) { 'money' => 'Rs. ' . number_format($v, 0, '.', ','), 'pct' => round($v, 1) . '%', 'x' => round($v, 2) . 'x', default => number_format($v, 0, '.', ',') };
}
/** Day-by-day series for the lane's main number. */
function ot_series(string $lane, string $f, string $t): array
{
    if ($lane === 'market') { $st = db()->prepare('SELECT day d, SUM(sales) v FROM ecom_daily WHERE day BETWEEN ? AND ? GROUP BY day'); $st->execute([$f, $t]); return ['Sales', array_column($st->fetchAll(), 'v', 'd')]; }
    $key = ['recover' => ['Orders', 'orders'], 'influ' => ['Sales', 'sales'], 'orders' => ['Orders', 'n'], 'growth' => ['Ad spend', null]][$lane]; $o = [];
    foreach (ot_daily($lane, $f, $t) as $d => $m) { $o[$d] = $key[1] ? ($m[$key[1]] ?? 0) : (($m['m_spend'] ?? 0) + ($m['g_spend'] ?? 0)); }
    return [$key[0], array_filter($o, fn($v) => $v > 0)];
}
