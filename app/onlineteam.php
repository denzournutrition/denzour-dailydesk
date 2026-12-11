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
/** Numbers a person types in each day because no sheet carries them. key => [lane, label, kind(int|money)] */
const OT_MANUAL = [
    'ac_calls'     => ['recover', 'Abandoned-cart calls made', 'int'],
    'ac_recovered' => ['recover', 'Carts recovered (orders)', 'int'],
    'ac_value'     => ['recover', 'Recovered value (Rs.)', 'money'],
    'seo_top10'    => ['growth', 'Keywords in top 10', 'int'],
    'seo_pages'    => ['growth', 'Pages or blogs published', 'int'],
    'seo_links'    => ['growth', 'Backlinks built', 'int'],
    'seo_clicks'   => ['growth', 'Organic clicks (search console)', 'int'],
];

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

/** The headline numbers of one lane for a period. Each: [key, label, value, kind(int|money|pct|x), note, targetKey|null] */
function ot_kpis(string $lane, string $f, string $t): array
{
    $pdo = db(); $q = function (string $sql, array $a = []) use ($pdo) { $st = $pdo->prepare($sql); $st->execute($a); return $st->fetchAll(); };
    $div = fn($a, $b) => $b > 0 ? $a / $b : 0.0; $o = [];
    if ($lane === 'market') {
        $r = $q('SELECT COALESCE(SUM(sales),0) s, COALESCE(SUM(orders),0) o, COALESCE(SUM(units),0) u, COALESCE(SUM(spend),0) sp FROM ecom_daily WHERE day BETWEEN ? AND ?', [$f, $t])[0];
        $o = [['sales', 'Sales', (float)$r['s'], 'money', '', 'market_sales'], ['orders', 'Orders', (float)$r['o'], 'int', '', 'market_orders'], ['units', 'Units sold', (float)$r['u'], 'int', '', null],
              ['spend', 'Ad spend', (float)$r['sp'], 'money', '', null], ['roas', 'Return on ad spend', $div($r['s'], $r['sp']), 'x', 'sales / ad spend', 'market_roas'], ['aov', 'Average order', $div($r['s'], $r['o']), 'money', '', null]];
    } elseif ($lane === 'recover') {
        $c = $q('SELECT COUNT(*) n, COALESCE(SUM(connected),0) c FROM sales_calls WHERE call_date BETWEEN ? AND ?', [$f, $t])[0];
        $r = $q('SELECT COUNT(*) n, COALESCE(SUM(amount),0) v FROM sales_orders WHERE order_date BETWEEN ? AND ?', [$f, $t])[0];
        $m = $q("SELECT k, SUM(v) v FROM okpi_log WHERE day BETWEEN ? AND ? AND k LIKE 'ac_%' GROUP BY k", [$f, $t]); $mm = array_column($m, 'v', 'k');
        $o = [['calls', 'Calls made', (float)$c['n'], 'int', '', 'recover_calls'], ['conn', 'Connected', $div($c['c'] * 100, $c['n']), 'pct', (int)$c['c'] . ' picked up', null],
              ['orders', 'Orders from the call team', (float)$r['n'], 'int', '', 'recover_orders'], ['val', 'Order value', (float)$r['v'], 'money', '', 'recover_value'], ['c2o', 'Call to order', $div($r['n'] * 100, $c['c']), 'pct', 'orders / connected calls', null],
              ['ac_calls', 'Abandoned-cart calls', (float)($mm['ac_calls'] ?? 0), 'int', 'typed daily', null], ['ac_rec', 'Carts recovered', (float)($mm['ac_recovered'] ?? 0), 'int', $div(($mm['ac_recovered'] ?? 0) * 100, $mm['ac_calls'] ?? 0) ? round($div(($mm['ac_recovered'] ?? 0) * 100, $mm['ac_calls'] ?? 0)) . '% of calls' : 'typed daily', 'recover_carts'], ['ac_val', 'Recovered value', (float)($mm['ac_value'] ?? 0), 'money', 'typed daily', null]];
    } elseif ($lane === 'influ') {
        $r = $q("SELECT COALESCE(SUM(amount),0) s, COUNT(*) n, COUNT(DISTINCT code) c FROM inf_order WHERE kind = 'sale' AND day BETWEEN ? AND ?", [$f, $t])[0];
        $l = $q("SELECT COUNT(*) n, COALESCE(SUM(value),0) v FROM inf_order WHERE kind = 'lost' AND day BETWEEN ? AND ?", [$f, $t])[0];
        $o = [['sales', 'Code and affiliate sales', (float)$r['s'], 'money', '', 'influ_sales'], ['orders', 'Orders', (float)$r['n'], 'int', '', 'influ_orders'], ['codes', 'Codes that sold', (float)$r['c'], 'int', '', 'influ_codes'],
              ['aov', 'Average order', $div($r['s'], $r['n']), 'money', '', null], ['lost', 'Lost or cancelled orders', (float)$l['n'], 'int', 'Rs. ' . number_format((float)$l['v']), null]];
    } elseif ($lane === 'orders') {
        $w = ot_ymd() . ' BETWEEN ? AND ?';
        $r = $q("SELECT COUNT(*) n, COALESCE(SUM(sc != 'can'),0) valid, COALESCE(SUM(CASE WHEN sc != 'can' THEN amt ELSE 0 END),0) val, COALESCE(SUM(sc='del'),0) del, COALESCE(SUM(sc='rto'),0) rto, COALESCE(SUM(sc='can'),0) can, COALESCE(SUM(lower(pay) LIKE 'cod%'),0) cod, COALESCE(SUM(lower(pay) LIKE 'partial%'),0) part FROM kb_conf WHERE day > 0 AND $w", [$f, $t])[0];
        $o = [['n', 'Orders handled', (float)$r['n'], 'int', '', 'orders_handled'], ['val', 'Order value', (float)$r['val'], 'money', 'excluding cancelled', null], ['del', 'Delivered', $div($r['del'] * 100, $r['valid']), 'pct', (int)$r['del'] . ' orders', 'orders_delivered'],
              ['rto', 'RTO rate', $div($r['rto'] * 100, $r['valid']), 'pct', (int)$r['rto'] . ' orders', 'orders_rto'], ['can', 'Cancelled', $div($r['can'] * 100, $r['n']), 'pct', (int)$r['can'] . ' orders', null], ['cod', 'Full COD share', $div($r['cod'] * 100, $r['n']), 'pct', (int)$r['part'] . ' partial COD', null]];
    } else {
        $w = ot_ymd() . ' BETWEEN ? AND ?';
        $p = $q("SELECT COALESCE(SUM(m_spend + g_spend),0) sp, COALESCE(SUM(m_sales + g_sales),0) sl, COALESCE(SUM(shop),0) shop, COALESCE(SUM(sessions),0) se, COALESCE(SUM(orders),0) od FROM perf_daily WHERE $w", [$f, $t])[0];
        $v = $q("SELECT COUNT(*) n, COALESCE(AVG(NULLIF(hook,0)),0) hook FROM cr_log WHERE status = 'Done' AND delivered BETWEEN ? AND ?", [$f, $t])[0];
        $g = $q("SELECT COUNT(*) n FROM gw_log WHERE status = 'Done' AND day BETWEEN ? AND ?", [$f, $t])[0];
        $m = $q("SELECT k, SUM(v) v FROM okpi_log WHERE day BETWEEN ? AND ? AND k LIKE 'seo_%' GROUP BY k", [$f, $t]); $mm = array_column($m, 'v', 'k');
        $o = [['spend', 'Ad spend (Meta and Google)', (float)$p['sp'], 'money', '', null], ['roas', 'Ad return', $div($p['sl'], $p['sp']), 'x', 'ad sales / spend', 'growth_roas'], ['shop', 'Shopify sales', (float)$p['shop'], 'money', '', 'growth_shop'],
              ['cvr', 'Site conversion', $div($p['od'] * 100, $p['se']), 'pct', number_format((float)$p['se']) . ' sessions', null],
              ['vid', 'Videos delivered', (float)$v['n'], 'int', '', 'growth_videos'], ['gfx', 'Graphic tasks done', (float)$g['n'], 'int', '', 'growth_graphics'],
              ['seo_top10', 'Keywords in top 10', (float)($mm['seo_top10'] ?? 0), 'int', 'typed daily', null], ['seo_pages', 'SEO pages published', (float)($mm['seo_pages'] ?? 0), 'int', 'typed daily', 'growth_seo_pages'], ['seo_links', 'Backlinks built', (float)($mm['seo_links'] ?? 0), 'int', 'typed daily', null], ['seo_clicks', 'Organic clicks', (float)($mm['seo_clicks'] ?? 0), 'int', 'typed daily', null]];
    }
    return $o;
}
function ot_fmt(float $v, string $kind): string
{
    return match ($kind) { 'money' => 'Rs. ' . number_format($v, 0, '.', ','), 'pct' => round($v, 1) . '%', 'x' => round($v, 2) . 'x', default => number_format($v, 0, '.', ',') };
}
/** Day-by-day series for the lane's main number. */
function ot_series(string $lane, string $f, string $t): array
{
    $pdo = db(); $sqls = [
        'market' => ['Sales', 'SELECT day d, SUM(sales) v FROM ecom_daily WHERE day BETWEEN ? AND ? GROUP BY day'],
        'recover' => ['Orders', 'SELECT order_date d, COUNT(*) v FROM sales_orders WHERE order_date BETWEEN ? AND ? GROUP BY order_date'],
        'influ' => ['Sales', "SELECT day d, SUM(amount) v FROM inf_order WHERE kind = 'sale' AND day BETWEEN ? AND ? GROUP BY day"],
        'orders' => ['Orders', "SELECT " . ot_ymd() . " d, COUNT(*) v FROM kb_conf WHERE day > 0 AND " . ot_ymd() . " BETWEEN ? AND ? GROUP BY d"],
        'growth' => ['Ad spend', "SELECT " . ot_ymd() . " d, SUM(m_spend + g_spend) v FROM perf_daily WHERE " . ot_ymd() . " BETWEEN ? AND ? GROUP BY d"],
    ]; [$label, $sql] = $sqls[$lane]; $st = $pdo->prepare($sql); $st->execute([$f, $t]);
    return [$label, array_column($st->fetchAll(), 'v', 'd')];
}
