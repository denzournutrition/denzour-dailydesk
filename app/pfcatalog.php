<?php
defined('DD') or exit;
/* Proforma product list (MRP set by managers), and who may manage products / approve payments. */

const PF_SEED = <<<'TXT'
Den Roar Pre Workout 300g|2400|Watermelon,Lychee,Strawberry Mango,Blueberry
Denzour BCAA Powder Intra Workout|1499|Watermelon,Strawberry Mango,Blueberry,Lychee
Denzour BCAA-XT 390g with Glutamine & Citrulline|1776|Watermelon,Lychee
Denzour EAA Powder Post Workout|2149|Strawberry Mango,Blueberry,Watermelon,Lychee
Denzour Creatine MonoHydrate Powder|1399|
Denzour Glutamine Powder 300g for Muscle Recovery|1423|
Denzour Multivitamin 100 Capsules|1049|
Denzour L-Arginine Capsules 1000mg 100 Capsules|1049|
Denzour Fat Burner Capsules 250mg Caffeine|1699|
Denzour Omega 3 Fish Oil 100 Softgels|1099|
Denzour L-Citrulline Powder 300g|1599|
Denzour Caffeine Capsules 250mg 60 Capsules|1200|
Whey Supreme Protein 2.14kg 65 Sachets|8559|Pista Kulfi,Belgium Chocolate,Mango,Cafe Latte,Boomer,Shahi Kheer
Ultra 6 Whey Protein Blend 2.08kg|7850|Belgium Chocolate,Pista Kulfi,Mango Blast
Whey Supreme Isolate 1kg|4254|Dark Chocolate,Pista Kulfi
Ultra 6 Whey Protein Blend 1.05kg|3799|Dark Chocolate,Pista Kulfi
Denz Whey Isolate Protein 1kg|5500|Pista Kulfi,Dark Chocolate
Denz-Charge Isotonic Powder 1kg|636|Tangy Orange,Lychee,Lemon
Iso-Whey Matrix 2.04kg|8559|Belgium Chocolate,Pista Kulfi
Iso-Whey Matrix 4.09kg|13197|Belgium Chocolate,Pista Kulfi
Whey Protein Isolate 2.04kg|11999|Belgium Chocolate,Café Latte,American Ice Cream
Denz-Pro Whey Protein 2kg|8499|Dark Chocolate,Pista Kulfi
Denz-Pro Mass Gainer 3kg|3303|Pista Kulfi,Dark Chocolate
Denz-Pro Mass Gainer 5kg|5893|Dark Chocolate,Pista Kulfi
Denz-Whey Protein 1.08kg|3790|French Vanilla,Belgium Chocolate,Mango Mania,Café Mocha,Pista Kulfi
Denz-Start Beginner Whey Protein 1kg|2449|Belgium Chocolate,Mango Mania,Pista Kulfi
Denz-Lean Whey Protein 1kg|2989|Belgium Chocolate,Mango Mania,Pista Kulfi
Denz-Xpert Whey Protein|9999|Belgium Chocolate,Boomer,Coconut Kulfi,Pista Kulfi,Shahi Kheer
Denz-Xpert Whey Protein Trial Pack 180g|722|
Micronised Creatine Monohydrate 100g Unflavoured|622|
Flavoured Micronised Creatine 122g 1 Month|749|Fruit Punch,Tropical Tango
Flavoured Micronised Creatine 122g 2 Month|1498|Fruit Punch,Tropical Tango,Fruit Punch + Tropical Tango
Bee HP Pre Workout 10 Days|755|Watermelon,Lychee,Blueberry
Bee HP Pre Workout 1 Month|2224|Watermelon,Lychee,Blueberry
Bee HP Pre Workout with Creatine|1377|Watermelon,Lychee,Blue Berry
Denz-Intra BCAA + EAA 10 Days|622|Watermelon,Lychee,Blueberry
Denz-Intra BCAA + EAA 1 Month|1779|Watermelon,Lychee,Blueberry
Denz-Intra BCAA + EAA with L-Arginine|1244|Watermelon,Blueberry,Lychee
Denzour Mass Gainer 1kg|1523|Dark Chocolate,Mango,Pista Kulfi
Denzour Mass Gainer 1.5kg|1656|Dark Chocolate,Mango,Pista Kulfi
Denzour Weight Gainer 3kg|3303|Dark Chocolate,Mango,Pista Kulfi
Denzour Mass Gainer 5kg|5923|Dark Chocolate,Mango,Pista Kulfi
Chocolate Mass Gainer 1.5kg|1334|
Denz-Vita Multivitamin 60 Capsules|622|
Denzour L-Arginine Capsules 60 Capsules|622|
Denzour Omega 3 Fish Oil 60 Capsules|622|
Denzour Ashwagandha 1000mg|699|
Denzour Beetroot Extract 1000mg|699|
Denzour Nano Curcumin 1000mg|1299|
Denzour Detox Liver Support|699|
Denzour Oxygen Booster 500mg|799|
Sleep Denz Melatonin 10mg|799|
Denzour Organic Moringa 1000mg|699|
Denzour Testosterone Booster|1299|
Denzour Veecyto Women's Health Supplement|1299|
Fish Oil and Creatine Powder Combo|1244|
Fish Oil and Multivitamin Combo|1244|
Moringa + Nano Curcumin Combo|1998|
Ashwagandha + Nano Curcumin Combo|1998|
Micronised Creatine + Mass Gainer|1956|
Pre Workout and Mass Gainer Combo|2089|Watermelon,Lychee,Blueberry
Pre Workout and Creatine Combo|2846|Watermelon,Lychee,Blueberry
Mass Gainer and Nano Curcumin Combo|2633|
Bee HP Pre Workout and BCAA Combo|4003|Watermelon,Lychee,Blueberry
Bee HP Pre Workout 300g with Shaker|2224|Watermelon,Lychee,Blueberry
Whey Protein and Pre Workout Combo|5373|French Vanilla,Belgium Chocolate,Mango Mania,Cafe Mocha,Pista Kulfi
Denz Whey 1.08kg + Denz Intra BCAA 300g|4928|French Vanilla,Belgium Chocolate,Mango Mania,Cafe Mocha,Pista Kulfi
Denz-Xpert Whey and Pre Workout Combo|9342|Belgium Chocolate,Boomer,Coconut Kulfi,Pista Kulfi,Shahi Kheer
Denz-Xpert Whey + Denz Intra BCAA Watermelon 300g|8897|Belgium Chocolate,Boomer,Coconut Kulfi,Pista Kulfi,Shahi Kheer
Denz-Xpert Whey Stack with Creatine, Multivitamin & Fish Oil|13093|Belgium Chocolate,Boomer,Coconut Kulfi,Pista Kulfi,Shahi Kheer
Mass Gainer 3kg Combo with Creatine, Shaker, Ashwagandha & Liver Detox|5323|Pista Kulfi,Dark Chocolate
Mass Gainer 5kg Muscle Gain Combo|10160|Dark Chocolate,Pista Kulfi
Beginner Gym Stack with Whey & Creatine|5818|Belgium Chocolate,Mango Mania,Pista Kulfi
Lean Whey Stack with Creatine, Shaker & Multivitamin|5787|Belgium Chocolate,Mango Mania,Pista Kulfi
Ultra 6 Whey Stack with Pre Workout, L-Arginine & Ashwagandha|11395|Belgium Chocolate,Pista Kulfi,Mango Blast
Whey Isolate Stack with Creatine, Glutamine & L-Citrulline|14447|Belgium Chocolate,Café Latte,American Ice Cream
Denzour Protein Shaker 650ml|799|
Denzour Gym Duffle Bag|1199|
Denzour Nutrition Hoodie|1499|L,XL,XXL
TXT;

function pfc_migrate(PDO $pdo): void
{
    $pdo->exec("CREATE TABLE IF NOT EXISTS pf_product (
        id INTEGER PRIMARY KEY AUTOINCREMENT, name TEXT NOT NULL UNIQUE, flavours TEXT NOT NULL DEFAULT '', hsn TEXT NOT NULL DEFAULT '',
        gst REAL NOT NULL DEFAULT 5, mrp REAL NOT NULL DEFAULT 0, active INTEGER NOT NULL DEFAULT 1, updated_by TEXT NOT NULL DEFAULT '', updated_at TEXT NOT NULL DEFAULT '')");
    if (!setting('pf_products_seeded')) {
        $ins = $pdo->prepare('INSERT OR IGNORE INTO pf_product (name, flavours, mrp, updated_by, updated_at) VALUES (?,?,?,?,?)');
        foreach (explode("\n", PF_SEED) as $ln) {
            $p = explode('|', trim($ln)); if (count($p) < 2 || $p[0] === '') { continue; }
            $ins->execute([$p[0], $p[2] ?? '', (float)$p[1], 'Shopify list', date('Y-m-d H:i:s')]);
        }
        set_setting('pf_products_seeded', '1');
    }
}

function pf_ids(string $key): array { $j = json_decode((string)setting($key), true); return is_array($j) ? array_map('intval', $j) : []; }
/** Managers (and admin / CEO) can change MRP and the product list. */
function pf_is_manager(array $u): bool { return in_array($u['role'] ?? '', ['admin', 'ceo'], true) || strcasecmp((string)($u['designation'] ?? ''), 'Offline Manager') === 0 || in_array((int)$u['id'], pf_ids('pf_managers'), true); }
/** Finance (and admin / CEO) approve payment screenshots. */
function pf_is_finance(array $u): bool { return in_array($u['role'] ?? '', ['admin', 'ceo'], true) || in_array((int)$u['id'], pf_ids('pf_finance'), true); }

function pf_products(bool $onlyActive = true): array
{
    return db()->query('SELECT * FROM pf_product' . ($onlyActive ? ' WHERE active = 1' : '') . ' ORDER BY name')->fetchAll();
}

function pf_pending_count(): int { return (int)db()->query("SELECT COUNT(*) FROM pf_pay p JOIN pf_invoice i ON i.id = p.invoice_id WHERE p.status = 'pending' AND p.amount > 0 AND i.pi_ok = 1")->fetchColumn(); }

/** Payment state of one proforma: none | pending | advance | paid. */
function pf_pay_state(float $total, float $appr, float $pend): string
{
    if ($total > 0 && $appr >= $total - 0.5) { return 'paid'; }
    if ($appr > 0) { return 'advance'; }
    return $pend > 0 ? 'pending' : 'none';
}
const PF_PAY_LABEL = ['none' => 'No payment yet', 'pending' => 'Awaiting approval', 'advance' => 'Advance received', 'paid' => 'Fully paid'];
