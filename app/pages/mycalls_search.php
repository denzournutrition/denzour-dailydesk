<?php
defined('DD') or exit;
/* Search tab: find any shop by name, number or city and see the whole history with this team. */
$qs = trim((string)($_GET['q'] ?? ''));
$hits = [];
if ($qs !== '') {
    $like = '%' . str_replace(['%', '_'], ['\%', '\_'], $qs) . '%';
    $ph = $q("SELECT DISTINCT phone FROM ct_call WHERE person = ? AND (name LIKE ? ESCAPE '\\' OR phone LIKE ? ESCAPE '\\' OR city LIKE ? ESCAPE '\\') LIMIT 30", [$person, $like, $like, $like]);
    foreach ($ph as $r) { $hits[$r['phone']] = $q("SELECT * FROM ct_call WHERE person = ? AND phone = ? ORDER BY CASE WHEN day = '' THEN 1 ELSE 0 END, day DESC, rown DESC", [$person, $r['phone']]); }
}
?>
<form method="get" action="<?= h(url('mycalls')) ?>" class="cd-p" style="padding:16px 18px;display:flex;gap:10px;flex-wrap:wrap"><input type="hidden" name="p" value="mycalls"><input type="hidden" name="tab" value="search"><?php if ($who): ?><input type="hidden" name="who" value="<?= h($who) ?>"><?php endif; ?>
  <input class="cd-in" style="flex:1;min-width:200px" name="q" value="<?= h($qs) ?>" placeholder="Shop name, phone number or city" autofocus><button class="cd-btn p" type="submit">Search</button></form>
<?php if ($qs !== '' && !$hits): ?><div class="cd-p"><div class="cd-row muted">Nothing found for "<?= h($qs) ?>" in <?= h($person) ?>'s leads.</div></div><?php endif; ?>
<?php foreach ($hits as $phone => $hist): $last = $hist[0]; $real = array_values(array_filter($hist, fn($r) => $r['cat'] !== 'todo')); $cur = $real[0] ?? $last; ?>
<div class="cd-p"><div class="cd-row" style="border-top:0"><div class="w"><b><?= h($last['name'] !== '' ? $last['name'] : $phone) ?></b>
  <span class="l"><?= h(trim($last['city'] . ' ' . $phone)) ?>. <?= h($real ? $lbl($cur) . ', ' . count($real) . ' call(s), last ' . fmt_date($cur['day']) : 'Not called yet') ?><?= ct_dnc_has($phone) ? '. DO NOT CALL' : '' ?></span></div>
  <?php if ($real && $cur['due'] !== ''): ?><span class="cd-ch <?= $cur['due'] < $today ? 'bad' : 'warn' ?>">Next <?= h(fmt_date($cur['due'])) ?></span><?php endif; ?>
  <div class="cd-acts"><a class="cd-ic c" href="tel:+91<?= h($phone) ?>" title="Call"><?= $IC['call'] ?></a><a class="cd-ic w" href="<?= h($wa($phone)) ?>" target="_blank" rel="noopener" title="WhatsApp"><?= $IC['wa'] ?></a><a class="cd-ic" href="<?= h(url('mycalls', array_filter(['tab' => 'call', 'lead' => $phone, 'who' => $who]))) ?>" title="Log a call"><?= $IC['log'] ?></a></div></div>
  <?php foreach ($real as $t): ?><div style="padding:9px 22px;border-top:1px solid var(--ln);font-size:13.5px"><b><?= h(fmt_date($t['day'])) ?></b>, <?= h($lbl($t)) ?><?= $t['remark'] !== '' ? '. ' . h(mb_substr($t['remark'], 0, 160)) : '' ?><?= $t['due'] !== '' ? ' <span class="muted">Next ' . h(fmt_date($t['due'])) . '</span>' : '' ?></div><?php endforeach; ?></div>
<?php endforeach; ?>
