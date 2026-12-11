<?php
defined('DD') or exit;
/* Offline Manager: a manager who owns a calling team. Team dashboard, team members, targets, MRP access and special schemes. */
const OM_DESIG = 'Offline Manager';

function om_migrate(PDO $pdo): void
{
    $cols = array_column($pdo->query('PRAGMA table_info(users)')->fetchAll(), 'name');
    if (!in_array('reports_to', $cols, true)) { $pdo->exec('ALTER TABLE users ADD COLUMN reports_to INTEGER NOT NULL DEFAULT 0'); }
    $pdo->exec("CREATE TABLE IF NOT EXISTS pf_scheme (
        id INTEGER PRIMARY KEY AUTOINCREMENT, name TEXT NOT NULL, product TEXT NOT NULL DEFAULT '', kind TEXT NOT NULL DEFAULT 'percent',
        value REAL NOT NULL DEFAULT 0, min_qty INTEGER NOT NULL DEFAULT 1, from_day TEXT NOT NULL DEFAULT '', to_day TEXT NOT NULL DEFAULT '',
        note TEXT NOT NULL DEFAULT '', active INTEGER NOT NULL DEFAULT 1, created_by TEXT NOT NULL DEFAULT '', created_at TEXT NOT NULL DEFAULT '')");
    $ih = array_column($pdo->query('PRAGMA table_info(pf_invoice)')->fetchAll(), 'name');
    if ($ih && !in_array('scheme', $ih, true)) { $pdo->exec("ALTER TABLE pf_invoice ADD COLUMN scheme TEXT NOT NULL DEFAULT ''"); }
    // Manager approval of the PI: 1 = approved (all old proformas), 0 = waiting for the manager, 2 = sent back.
    foreach (['pi_ok' => 'INTEGER NOT NULL DEFAULT 1', 'pi_by' => "TEXT NOT NULL DEFAULT ''", 'pi_at' => "TEXT NOT NULL DEFAULT ''", 'pi_note' => "TEXT NOT NULL DEFAULT ''"] as $c => $d) { if ($ih && !in_array($c, $ih, true)) { $pdo->exec("ALTER TABLE pf_invoice ADD COLUMN $c $d"); } }
}
function om_is_admin(array $u): bool { return in_array($u['role'] ?? '', ['admin', 'ceo'], true); }
function om_is_manager(array $u): bool { return om_is_admin($u) || strcasecmp((string)($u['designation'] ?? ''), OM_DESIG) === 0; }

/** The callers in this manager's team (admin / CEO see every caller). Each row: user row + 'person'. */
function om_members(array $m): array
{
    $o = [];
    foreach (db()->query('SELECT * FROM users WHERE active = 1 ORDER BY name')->fetchAll() as $u) {
        $p = ct_person_for($u);
        if ($p === '' || strcasecmp((string)$u['designation'], OM_DESIG) === 0) { continue; }
        if (om_is_admin($m) || (int)$u['reports_to'] === (int)$m['id']) { $u['person'] = $p; $o[] = $u; }
    }
    return $o;
}
/** Active schemes that are valid today. */
function pf_schemes_live(): array
{
    $t = today(); $o = [];
    foreach (db()->query('SELECT * FROM pf_scheme WHERE active = 1 ORDER BY name')->fetchAll() as $s) {
        if (($s['from_day'] !== '' && $s['from_day'] > $t) || ($s['to_day'] !== '' && $s['to_day'] < $t)) { continue; }
        $o[] = $s;
    }
    return $o;
}

/** Seller ids a person may see and edit proformas for: null = everyone (admin / CEO / dashboard access), otherwise the manager's team. */
function pf_team_ids(array $u): ?array
{
    if (pf_sees_all($u)) { return null; }
    if (!om_is_manager($u)) { return [(int)$u['id']]; }
    return array_map(fn($m) => (int)$m['id'], om_members($u));
}
function pf_team_has(array $u, int $sellerId): bool { $t = pf_team_ids($u); return $t === null || in_array($sellerId, $t, true); }

/** The user row behind a caller name (as shown on the boards), or null. */
function om_user_for_person(string $person): ?array
{
    foreach (db()->query('SELECT * FROM users WHERE active = 1')->fetchAll() as $u) { if (ct_person_for($u) === $person) { return $u; } }
    return null;
}
