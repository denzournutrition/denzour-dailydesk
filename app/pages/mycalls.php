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
$lbl = fn(array $r) => $r['disp'] !== '' ? $r['disp'] : ($cat[$r['cat']] ?? $r['cat']);
$tg = ct_target_for($person); $revT = 0.0; $apprT = 0.0;
if ($pUid) { foreach (pf_sales($today, $today, $pUid) as $rr) { $revT += (float)$rr['rev']; $apprT += (float)($rr['appr'] ?? 0); } }
$IC = [
 'call' => '<svg viewBox="0 0 24 24"><path d="M5 4h4l2 5-2.5 1.5a11 11 0 0 0 5 5L15 13l5 2v4a2 2 0 0 1-2 2A16 16 0 0 1 3 6a2 2 0 0 1 2-2z"/></svg>',
 'wa' => '<svg viewBox="0 0 24 24" class="fill"><path d="M12.04 2a9.9 9.9 0 0 0-8.5 14.9L2 22l5.25-1.38A9.9 9.9 0 1 0 12.04 2zm0 1.8a8.1 8.1 0 1 1-4.3 14.97l-.3-.19-3.1.82.83-3.02-.2-.31A8.1 8.1 0 0 1 12.04 3.8zM8.6 7.3c-.2 0-.5.07-.76.35-.26.28-1 1-1 2.45s1.03 2.85 1.18 3.05c.14.2 2 3.2 4.95 4.36 2.45.96 2.95.77 3.48.72.53-.05 1.7-.7 1.94-1.37.24-.67.24-1.25.17-1.37-.07-.12-.26-.2-.55-.34-.29-.14-1.7-.84-1.97-.93-.26-.1-.46-.14-.65.14-.19.29-.74.93-.9 1.12-.17.2-.33.22-.62.07-.29-.14-1.22-.45-2.32-1.43-.86-.77-1.44-1.7-1.6-1.99-.17-.29-.02-.45.13-.59.13-.13.29-.34.43-.5.14-.17.19-.29.29-.48.1-.2.05-.36-.02-.5-.07-.15-.64-1.6-.9-2.18-.23-.52-.47-.5-.65-.51h-.55z"/></svg>',
 'today' => '<svg viewBox="0 0 24 24"><rect x="3" y="3" width="7" height="9" rx="2"/><rect x="14" y="3" width="7" height="5" rx="2"/><rect x="14" y="12" width="7" height="9" rx="2"/><rect x="3" y="16" width="7" height="5" rx="2"/></svg>',
 'sheet' => '<svg viewBox="0 0 24 24"><rect x="3" y="4" width="18" height="16" rx="2"/><path d="M3 10h18M9 4v16"/></svg>',
 'search' => '<svg viewBox="0 0 24 24"><circle cx="11" cy="11" r="7"/><path d="m20 20-3.5-3.5"/></svg>',
 'pf' => '<svg viewBox="0 0 24 24"><path d="M7 3h8l4 4v14H7z"/><path d="M15 3v4h4M10 12h6M10 16h6"/></svg>',
 'num' => '<svg viewBox="0 0 24 24"><path d="M4 20V10M10 20V4M16 20v-7M22 20H2"/></svg>',
 'log' => '<svg viewBox="0 0 24 24"><path d="M12 5v14M5 12h14"/></svg>',
];
$dueN = count($dueToday) + $overdueAll;
$hr = (int)date('G'); $greet = $hr < 12 ? 'Good morning' : ($hr < 17 ? 'Good afternoon' : 'Good evening');
$first = trim(explode(' ', trim(preg_replace('/^(md|mr|mrs|ms)\.?\s+/i', '', $person)))[0]);
$title = $tab === 'call' ? 'Call mode' : ($tab === 'search' ? 'Search leads' : ($tab === 'sheet' ? 'Daily call sheet' : $greet . ', ' . $first));
$sub = $tab === 'call' ? 'One lead at a time. Save the call and the next lead opens.' : ($tab === 'search' ? 'Find any shop by name, number or city and see every call with it.' : ($tab === 'sheet' ? 'Type each call once. Your numbers, follow-ups and reports update from here.' : $dueN . ' follow-up' . ($dueN === 1 ? ' is' : 's are') . ' waiting.' . ($tg['calls'] > 0 ? ' ' . ($st['calls'] >= $tg['calls'] ? 'You have reached today\'s call target.' : 'You are ' . ($tg['calls'] - $st['calls']) . ' calls away from today\'s target.') : '')));
$nav = fn(string $k, string $label, string $href, bool $on, string $badge = '') => '<a class="' . ($on ? 'on' : '') . '" href="' . h($href) . '">' . $IC[$k] . '<span class="f">' . h($label) . '</span><span class="s">' . h(['Call mode' => 'Call', 'Daily call sheet' => 'Sheet', 'Proformas' => 'Proforma', 'My numbers' => 'Numbers'][$label] ?? $label) . '</span>' . ($badge !== '' ? '<em>' . h($badge) . '</em>' : '') . '</a>';
layout_head('My calls');
?>
<style>
.cd{--bg:#EAF0F6;--sf:#fff;--sf2:#F1F5F9;--ink:#0B2239;--ink2:#2B4258;--mu:#5F7489;--fa:#93A4B5;--ln:#E0E8F0;--ac:#0C9B8A;--act:rgba(12,155,138,.12);--bad:#C73A2B;--badt:#FDECE9;--wn:#B7690B;--wnt:#FEF2DD;--ok:#0C7E5A;--okt:#E2F5EE;--inf:#2D5BC4;--inft:#E8EFFD;--wa:#25D366;--sh:0 1px 2px rgba(11,34,57,.04),0 12px 32px -16px rgba(11,34,57,.18);
 font-variant-numeric:tabular-nums;color:var(--ink);background:var(--bg);margin:-12px;padding:14px 18px 40px;border-radius:0;min-height:80vh;line-height:1.45}
.cd *{box-sizing:border-box}.cd svg{width:18px;height:18px;stroke:currentColor;fill:none;stroke-width:1.7;stroke-linecap:round;stroke-linejoin:round;flex:none}.cd svg.fill{fill:currentColor;stroke:none}
:where(.cd) a{color:inherit}.cd :focus-visible{outline:2px solid var(--ac);outline-offset:2px}
.cd-nav{position:sticky;top:8px;z-index:20;display:flex;gap:4px;padding:6px;background:var(--sf);border:1px solid var(--ln);border-radius:99px;box-shadow:var(--sh);width:max-content;max-width:100%;margin:0 auto 22px;overflow-x:auto;scrollbar-width:none}.cd-nav::-webkit-scrollbar{display:none}
.cd-nav a{display:flex;align-items:center;gap:8px;height:38px;padding:0 16px;border-radius:99px;color:var(--ink2);font-weight:560;font-size:14px;text-decoration:none;white-space:nowrap}.cd-nav a:hover{background:var(--sf2)}.cd-nav a.on{background:var(--ac);color:#fff}.cd-nav a.on em{background:#fff}.cd-nav .s{display:none}.cd-nav em{font-style:normal;font-size:12px;background:var(--act);color:var(--ac);border-radius:99px;padding:0 7px;font-weight:700}
.cd-top{display:flex;align-items:center;gap:14px;flex-wrap:wrap;margin-bottom:22px}.cd-top h1{font-size:30px;margin:0;letter-spacing:-.02em;font-weight:700;line-height:1.15}.cd-top p{color:var(--mu);margin:4px 0 0;font-size:14.5px}.cd-top .r{margin-left:auto;display:flex;gap:10px;flex-wrap:wrap;align-items:center}
.cd-btn{height:40px;padding:0 16px;border-radius:14px;border:1px solid var(--ln);background:var(--sf);display:inline-flex;align-items:center;justify-content:center;gap:8px;font-size:14px;font-weight:560;color:var(--ink);text-decoration:none;cursor:pointer;white-space:nowrap;font-family:inherit}.cd-btn:hover{background:var(--sf2)}.cd-btn.p{background:var(--ac);border-color:var(--ac);color:#fff}.cd-btn.p:hover{filter:brightness(.94)}.cd-btn.sm{height:30px;padding:0 12px;font-size:13px;border-radius:10px}.cd-btn.on{background:var(--act);border-color:var(--ac)}
.cd-p,.cd-card{background:var(--sf);border:1px solid var(--ln);border-radius:24px;box-shadow:var(--sh);overflow:hidden;margin-bottom:20px}
.cd-p>h3{font-size:15px;font-weight:650;margin:0;padding:18px 22px 6px;color:var(--ink)}
.cd-strip{display:grid;grid-template-columns:repeat(4,1fr);margin-bottom:20px;background:linear-gradient(120deg,#fff,#F3FBF9)}.cd-strip .cd-k{padding:20px 24px;border-right:1px solid var(--ln);min-width:0}.cd-strip .cd-k:last-child{border:0}
.cd-k span{display:block;font-size:13px;color:var(--mu)}.cd-k b{display:block;font-size:32px;font-weight:650;letter-spacing:-.02em;line-height:1.2;margin-top:4px}.cd-k b em{font-style:normal;color:var(--fa);font-weight:500;font-size:18px}.cd-k small{display:block;font-size:13px;color:var(--mu);margin-top:2px}
.cd-pb{height:6px;border-radius:9px;background:var(--sf2);overflow:hidden;margin-top:10px}.cd-pb i{display:block;height:100%;background:var(--ac);border-radius:9px}
.cd-g{display:grid;grid-template-columns:minmax(0,1fr) 340px;gap:20px;align-items:start}.cd-g>div{min-width:0}
.cd-next{background:linear-gradient(135deg,#0B2239,#16395A);color:#fff;border-radius:24px;padding:24px;display:flex;gap:24px;align-items:center;margin-bottom:20px;box-shadow:var(--sh)}.cd-next .who{flex:1;min-width:0}.cd-next h2{font-size:22px;font-weight:650;margin:12px 0 0;letter-spacing:-.015em;color:#fff}.cd-next .ph{font-size:34px;font-weight:600;letter-spacing:-.02em;margin:8px 0 6px;white-space:nowrap}.cd-next .sb{color:#A9BDD0;font-size:14px}
.cd .cd-next .ch{background:rgba(255,255,255,.14);color:#FFD2CB;display:inline-flex;align-items:center;height:24px;padding:0 10px;border-radius:99px;font-size:12.5px;font-weight:560}.cd-next .go{display:flex;flex-direction:column;gap:10px;align-items:stretch;min-width:230px}
.cd-startb{height:56px;padding:0 28px;border-radius:99px;background:#fff;color:#0B2239;border:0;font-weight:650;font-size:17px;display:inline-flex;align-items:center;justify-content:center;gap:10px;text-decoration:none;white-space:nowrap}.cd-startb:hover{background:#EAF0F6}.cd-next .alt{display:flex;gap:8px}.cd-next .alt a{flex:1;padding:0 12px;white-space:nowrap;height:38px;border-radius:99px;border:1px solid rgba(255,255,255,.28);color:#fff;display:inline-flex;align-items:center;justify-content:center;gap:8px;font-size:13.5px;text-decoration:none;font-weight:560}.cd-next .alt a:hover{background:rgba(255,255,255,.1)}.cd-next .alt .wa svg{color:var(--wa)}
.cd-band{display:flex;align-items:center;gap:10px;padding:14px 22px 10px;font-weight:620;font-size:14px;background:var(--sf2);border-top:1px solid var(--ln)}.cd-band:first-child{border-top:0}.cd-band i{width:8px;height:8px;border-radius:50%;background:var(--ln)}.cd-band.red i{background:var(--bad)}.cd-band.amb i{background:var(--wn)}.cd-band.blu i{background:var(--inf)}.cd-band small{font-weight:600;font-size:12px;padding:1px 9px;border-radius:99px;background:var(--sf);color:var(--ink2)}.cd-band.red small{background:var(--badt);color:var(--bad)}.cd-band.amb small{background:var(--wnt);color:var(--wn)}.cd-band.blu small{background:var(--inft);color:var(--inf)}
.cd-row{display:flex;align-items:center;gap:14px;padding:13px 22px;border-top:1px solid var(--ln)}.cd-row:hover{background:var(--sf2)}.cd-row .av{width:38px;height:38px;border-radius:50%;background:var(--sf2);display:grid;place-items:center;font-weight:600;font-size:12.5px;color:var(--ink2);flex:none}.cd-row .w{flex:1;min-width:0}.cd-row .w b{font-weight:600;display:block;line-height:1.25;overflow:hidden;text-overflow:ellipsis;white-space:nowrap}.cd-row .w small{font-weight:400;color:var(--mu)}.cd-row .l{display:block;color:var(--mu);font-size:13px;overflow:hidden;text-overflow:ellipsis;white-space:nowrap}
.cd-ch,.cd .ch{display:inline-flex;align-items:center;gap:6px;height:24px;padding:0 10px;border-radius:99px;font-size:12.5px;font-weight:560;background:var(--sf2);color:var(--ink2);white-space:nowrap}.cd-ch.bad,.ch.bad{background:var(--badt);color:var(--bad)}.cd-ch.warn{background:var(--wnt);color:var(--wn)}.cd-ch.ok{background:var(--okt);color:var(--ok)}.cd-ch.inf{background:var(--inft);color:var(--inf)}
.cd-ic{width:38px;height:38px;border:1px solid var(--ln);border-radius:12px;display:grid;place-items:center;background:var(--sf);color:var(--ink2);text-decoration:none;font-size:12px;font-weight:600;flex:none}.cd-ic:hover{background:var(--sf2)}.cd-ic.c{background:var(--okt);border-color:transparent;color:var(--ok)}.cd-ic.w{color:#128C4A;background:#E7F9EE;border-color:transparent}.cd-ic.w:hover{background:#D3F3E1}.cd-ic.txt{width:auto;padding:0 12px}
.cd-acts{display:flex;gap:6px;flex:none}
.cd-tgt{padding:0 22px 20px}.cd-ring{display:flex;align-items:center;gap:20px;margin-top:10px}.cd-ring svg{width:92px;height:92px;transform:rotate(-90deg);stroke-width:4}.cd-ring .rt{stroke:var(--sf2)}.cd-ring .rf{stroke:var(--ac)}.cd-ring b{font-size:26px;display:block;letter-spacing:-.02em;line-height:1.1}.cd-ring span{color:var(--mu);font-size:14px}
.cd-lbrow{display:grid;grid-template-columns:20px 1fr auto;gap:10px;align-items:center;padding:10px 22px;border-top:1px solid var(--ln)}.cd-lbrow.me{background:var(--act)}.cd-lbrow>span{color:var(--fa);font-weight:600}.cd-lbrow small{display:block;color:var(--mu);font-size:12.5px}
.cd-mini{display:flex;align-items:center;gap:10px;padding:10px 22px;border-top:1px solid var(--ln)}.cd-mini .w{flex:1;min-width:0}.cd-mini small{display:block;color:var(--mu);font-size:12.5px}
.cd-cm{display:grid;grid-template-columns:272px minmax(0,1fr) 392px;gap:20px;align-items:start}
.cd-q{background:var(--sf);border:1px solid var(--ln);border-radius:24px;box-shadow:var(--sh);max-height:calc(100vh - 150px);overflow:auto}.cd-qh{padding:16px 18px;border-bottom:1px solid var(--ln)}.cd-qh b{display:block}.cd-qh small{color:var(--mu);font-size:13px}
.cd-qi{display:block;padding:13px 18px;border-top:1px solid var(--ln);border-left:3px solid transparent;text-decoration:none;color:inherit}.cd-qi:first-of-type{border-top:0}.cd-qi:hover{background:var(--sf2)}.cd-qi.sel{background:var(--act);border-left-color:var(--ac)}.cd-qi b{font-weight:600;display:flex;justify-content:space-between;gap:8px;align-items:center}.cd-qi small{display:block;color:var(--mu);font-size:12.5px}
.cd-stage{padding:26px}.cd-stage .chips{display:flex;gap:8px;margin-bottom:14px;flex-wrap:wrap}.cd-stage h2{font-size:26px;letter-spacing:-.02em;font-weight:650;margin:0}.cd-stage .ct{color:var(--mu)}.cd-big{font-size:40px;font-weight:600;letter-spacing:-.03em;margin:16px 0 18px;line-height:1.05;white-space:nowrap}
.cd-callrow{display:flex;gap:12px}.cd-call{flex:1;display:flex;height:64px;border-radius:99px;background:var(--ink);color:#fff;font-size:18px;font-weight:650;align-items:center;justify-content:center;gap:10px;text-decoration:none;box-shadow:0 14px 28px -10px rgba(11,34,57,.5);min-width:0;overflow:hidden}.cd-call:hover{filter:brightness(1.15)}.cd-call svg{stroke:#fff;stroke-width:2}.cd-wab{width:64px;height:64px;border-radius:50%;background:var(--wa);color:#fff;display:grid;place-items:center;text-decoration:none;flex:none;box-shadow:0 14px 28px -12px rgba(37,211,102,.7)}.cd-wab svg{width:30px;height:30px}.cd-wab:hover{filter:brightness(.94)}
.cd-lb{font-size:13.5px;color:var(--mu);font-weight:550;margin:24px 0 10px;display:block}
.cd-pills{display:flex;gap:8px;flex-wrap:wrap}.cd-pills a{display:inline-flex;align-items:center;gap:6px;height:34px;padding:0 14px;border-radius:99px;border:1px solid var(--ln);background:var(--sf);font-weight:520;font-size:14px;text-decoration:none}.cd-pills a:hover{background:var(--sf2)}.cd-pills a svg{width:15px;height:15px;color:var(--wa)}
.cd-tl{border-left:2px solid var(--ln);margin-left:6px;padding-left:18px;display:flex;flex-direction:column;gap:14px}.cd-tl div{position:relative}.cd-tl div::before{content:"";position:absolute;left:-25px;top:6px;width:8px;height:8px;border-radius:50%;background:var(--sf);border:2px solid var(--fa)}.cd-tl b{font-weight:600}.cd-tl small{display:block;color:var(--mu);font-size:13px}
.cd-log{position:sticky;top:76px;max-height:calc(100vh - 96px);display:flex;flex-direction:column;overflow:hidden;margin:0}.cd-log .body{padding:22px;overflow:auto;flex:1}.cd-og{margin-bottom:16px}.cd-og>small{display:flex;align-items:center;gap:8px;font-size:13px;color:var(--mu);margin-bottom:7px;font-weight:550}.cd-og>small i{width:8px;height:8px;border-radius:50%;background:var(--c,transparent)}
.cd-rem{display:flex;flex-wrap:wrap;gap:6px}.cd-rem label{cursor:pointer;margin:0}.cd-rem input{position:absolute;opacity:0;pointer-events:none}.cd-rem span{display:inline-flex;align-items:center;height:32px;padding:0 12px;border:1px solid var(--ln);background:var(--sf);border-radius:10px;font-size:13.5px;font-weight:520}.cd-rem span:hover{background:var(--sf2)}.cd-rem input:checked+span{background:var(--c,var(--ac));border-color:var(--c,var(--ac));color:#fff}.cd-rem input:focus-visible+span{box-shadow:0 0 0 3px rgba(12,155,138,.35)}
.cd-in{width:100%;border:1px solid var(--ln);border-radius:14px;padding:10px 12px;background:var(--sf);font:inherit;color:inherit;outline:none}.cd-in:focus{border-color:var(--ac);box-shadow:0 0 0 4px var(--act)}
.cd-foot{background:var(--sf);border-top:1px solid var(--ln);padding:14px 22px;display:flex;gap:10px;align-items:center;justify-content:flex-end}.cd-foot .p{flex:1;height:46px}
.cd-sheet{width:100%;min-width:1180px;border-collapse:separate;border-spacing:0;table-layout:fixed}.cd-sheet th{background:var(--sf2);font-weight:550;font-size:13px;color:var(--mu);text-align:left;padding:0 12px;height:40px;border-bottom:1px solid var(--ln);border-right:1px solid var(--ln)}.cd-sheet td{padding:0;border-bottom:1px solid var(--ln);border-right:1px solid var(--ln);height:46px}.cd-sheet td.n{text-align:center;color:var(--fa);font-size:13px;background:var(--sf2)}
.cd-sheet input,.cd-sheet select{width:100%;height:46px;border:0;background:transparent;padding:0 12px;outline:none;font:inherit;font-size:14.5px;color:inherit;border-radius:0}.cd-sheet input:focus,.cd-sheet select:focus{box-shadow:inset 0 0 0 2px var(--ac);background:var(--sf)}
.cd-sheetbar{position:sticky;bottom:12px;display:flex;align-items:center;gap:12px;padding:12px 16px;margin:0}
.cd-tools{display:flex;gap:14px;align-items:center;flex-wrap:wrap;padding:16px 22px;border-bottom:1px solid var(--ln);color:var(--mu);font-size:13px}
.cd .muted{color:var(--mu)}
@media(max-width:1200px){.cd-cm{grid-template-columns:260px minmax(0,1fr)}.cd-cm .cd-log{grid-column:1/-1;position:static;max-height:none}.cd-g{grid-template-columns:1fr}}
@media(max-width:820px){.cd{margin:-8px;padding:10px 12px 90px}
 .cd-nav{position:fixed;left:10px;right:10px;bottom:10px;top:auto;width:auto;margin:0;justify-content:space-around;padding:6px;z-index:60;box-shadow:0 12px 30px -8px rgba(11,34,57,.35)}.cd-nav a{flex-direction:column;gap:2px;height:48px;padding:0 6px;font-size:11px;flex:1;justify-content:center;border-radius:16px;position:relative}.cd-nav .f{display:none}.cd-nav .s{display:inline}.cd-nav a em{position:absolute;top:2px;right:6px;font-size:10px;padding:0 5px}
 .cd-top h1{font-size:24px}.cd-top .r{margin-left:0;width:100%}.cd-top .r .cd-btn{flex:1}
 .cd-strip{grid-template-columns:1fr 1fr}.cd-strip .cd-k{padding:16px;border-bottom:1px solid var(--ln)}.cd-strip .cd-k:nth-child(2n){border-right:0}.cd-strip .cd-k:nth-last-child(-n+2){border-bottom:0}.cd-k b{font-size:26px}
 .cd-next{flex-direction:column;align-items:stretch;padding:20px;gap:16px}.cd-next .ph{font-size:30px}.cd-next .go{min-width:0}
 .cd-row{padding:12px 14px;gap:10px;flex-wrap:wrap}.cd-row .av{display:none}.cd-row .cd-ch{order:3}.cd-ic{width:44px;height:44px}.cd-band{padding:12px 14px 8px}
 .cd-cm{grid-template-columns:1fr}.cd-q{max-height:none}.cd-q .cd-qlist{display:flex;overflow-x:auto}.cd-q .cd-qi{min-width:200px;border-top:0;border-left:0;border-right:1px solid var(--ln)}.cd-q .cd-qi.sel{box-shadow:inset 0 -3px 0 var(--ac)}
 .cd-stage{padding:20px}.cd-big{font-size:34px}.cd-call{height:60px;font-size:17px}.cd-wab{width:60px;height:60px}.cd-log .body{padding:16px}.cd-foot{position:sticky;bottom:78px;z-index:5;padding:12px 14px}.cd-rem span{height:38px}
 .cd-p>h3{padding:16px 14px 6px}.cd-lbrow,.cd-mini{padding-left:14px;padding-right:14px}.cd-tgt{padding:0 14px 16px}}
@media(prefers-reduced-motion:reduce){.cd *{transition:none!important}}
</style>
<div class="cd">
<nav class="cd-nav" aria-label="Calling desk">
  <?= $nav('today', 'Today', url('mycalls', array_filter(['who' => $who])), $tab === 'today', $dueN > 0 ? (string)min(999, $dueN) : '') ?>
  <?= $nav('call', 'Call mode', url('mycalls', array_filter(['tab' => 'call', 'who' => $who])), $tab === 'call') ?>
  <?= $nav('sheet', 'Daily call sheet', url('mycalls', array_filter(['tab' => 'sheet', 'who' => $who])), $tab === 'sheet') ?>
  <?= $nav('search', 'Search', url('mycalls', array_filter(['tab' => 'search', 'who' => $who])), $tab === 'search') ?>
  <?= $nav('pf', 'Proformas', url('proforma'), false) ?>
  <?= $nav('num', 'My numbers', url('pfreport'), false) ?>
</nav>
<div class="cd-top"><div><h1><?= h($title) ?></h1><p><?= h($sub) ?></p></div>
  <div class="r"><?php if ($isAdmin): foreach (ct_callers() as $pp): ?><a class="cd-btn sm <?= $pp === $person ? 'on' : '' ?>" href="<?= h(url('mycalls', array_filter(['tab' => $tab !== 'today' ? $tab : null, 'who' => $pp]))) ?>"><?= h($pp) ?></a><?php endforeach; endif; ?>
  <?php if ($tab !== 'sheet'): ?><a class="cd-btn" href="<?= h(url('mycalls', array_filter(['tab' => 'sheet', 'who' => $who]))) ?>">Daily call sheet</a><?php endif; ?><a class="cd-btn p" href="<?= h(url('proforma', ['id' => 'new'])) ?>">New proforma</a></div></div>
<?php if ($tab === 'today'): $cp = $tg['calls'] > 0 ? min(100, $st['calls'] * 100 / $tg['calls']) : 0; $op = $tg['orders'] > 0 ? min(100, $st['orders'] * 100 / $tg['orders']) : 0; ?>
<div class="cd-p cd-strip">
  <div class="cd-k"><span>Calls today</span><b><?= (int)$st['calls'] ?><?= $tg['calls'] > 0 ? '<em> / ' . $tg['calls'] . '</em>' : '' ?></b><?php if ($tg['calls'] > 0): ?><div class="cd-pb"><i style="width:<?= round($cp) ?>%"></i></div><?php else: ?><small><?= (int)$st['picked'] ?> picked up</small><?php endif; ?></div>
  <div class="cd-k"><span>Interested</span><b><?= (int)$st['interested'] ?></b><small><?= (int)$st['picked'] ?> picked up</small></div>
  <div class="cd-k"><span>Orders today</span><b><?= (int)$st['orders'] ?><?= $tg['orders'] > 0 ? '<em> / ' . $tg['orders'] . '</em>' : '' ?></b><?php if ($tg['orders'] > 0): ?><div class="cd-pb"><i style="width:<?= round($op) ?>%"></i></div><?php else: ?><small><?= $pending ?> order or payment pending</small><?php endif; ?></div>
  <div class="cd-k"><span><?= $isAdmin ? 'Calls this month' : 'Revenue today' ?></span><b><?= $isAdmin ? (int)array_sum($mc) : 'Rs. ' . h(pf_num($revT)) ?></b><small><?= $isAdmin ? $mOrders . ' orders' : 'Rs. ' . h(pf_num($apprT)) . ' approved' ?></small></div>
</div>
<?php endif;
if ($tab === 'call') { require __DIR__ . '/mycalls_call.php'; }
elseif ($tab === 'search') { require __DIR__ . '/mycalls_search.php'; }
elseif ($tab === 'sheet') { require __DIR__ . '/mycalls_sheet.php'; }
else { require __DIR__ . '/mycalls_today.php'; }
?>
</div>
<script src="<?= h(asset('calls.js')) ?>" defer></script>
<?php layout_foot();
