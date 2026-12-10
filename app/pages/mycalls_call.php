<?php
defined('DD') or exit;
/* Call mode: the queue on the left (follow-ups due first, then numbers never called), the current lead on the right. */
$queue = $q("SELECT * FROM ($cur) x WHERE $open AND x.due != '' AND x.due <= ? ORDER BY x.due DESC, x.day DESC LIMIT 60", [$person, $today]);
$fresh = $q("SELECT * FROM ($cur) x WHERE x.person = ? AND x.cat = 'todo' ORDER BY x.rown LIMIT 40", [$person]);
$all = array_merge($queue, $fresh);
$leadPhone = (string)($_GET['lead'] ?? ''); $lead = null;
foreach ($all as $r) { if ($leadPhone === '' || $r['phone'] === $leadPhone) { $lead = $r; break; } }
if (!$lead && $leadPhone !== '') { $one = $q("SELECT * FROM ($cur) x WHERE x.person = ? AND x.phone = ? LIMIT 1", [$person, $leadPhone]); $lead = $one[0] ?? null; }
$touch = $lead ? $q("SELECT * FROM ct_call WHERE person = ? AND phone = ? AND cat != 'todo' ORDER BY day DESC, rown DESC LIMIT 3", [$person, $lead['phone']]) : [];
$leadUrl = fn(array $r) => url('mycalls', array_filter(['tab' => 'call', 'lead' => $r['phone'], 'who' => $who]));
?>
<div style="display:flex;gap:12px;align-items:flex-start;flex-wrap:wrap">
 <div class="cd-q"><div style="padding:10px 14px;border-bottom:1px solid var(--ln);font-size:12.5px;color:var(--mu)"><b style="color:#16181D"><?= count($queue) ?> due</b> · <?= count($fresh) ?> new to call</div>
  <?php if (!$all): ?><div class="cd-row muted">Nothing in the queue. <a href="<?= h(url('mycalls', array_filter(['tab' => 'sheet', 'who' => $who]))) ?>">Add new numbers in the Daily call sheet</a> to keep calling.</div><?php endif; ?>
  <?php foreach ($all as $r): ?><a class="cd-qi <?= $lead && $r['phone'] === $lead['phone'] ? 'sel' : '' ?>" href="<?= h($leadUrl($r)) ?>"><div style="display:flex;justify-content:space-between;gap:8px"><b style="font-weight:500"><?= h($r['name'] !== '' ? $r['name'] : $r['phone']) ?></b>
    <?php if ($r['cat'] === 'todo'): ?><span class="cd-ch">New</span><?php elseif ($r['due'] < $today): ?><span class="cd-ch bad">Overdue <?= (int)round((strtotime($today) - strtotime($r['due'])) / 86400) ?>d</span><?php else: ?><span class="cd-ch warn">Today</span><?php endif; ?></div><small><?= h($r['city'] !== '' ? $r['city'] : $r['phone']) ?></small></a><?php endforeach; ?></div>

 <div style="flex:1;min-width:300px;border:1px solid var(--ln);border-radius:8px;background:#fff">
 <?php if (!$lead): ?><div style="padding:32px;text-align:center" class="muted">No lead selected. Pick one from the queue.</div>
 <?php else: $ph = $lead['phone']; ?>
  <form method="post" action="<?= h(url('mycalls', array_filter(['tab' => 'call', 'who' => $who]))) ?>" id="cm"><?= csrf_field() ?><input type="hidden" name="action" value="add"><input type="hidden" name="next" value="1"><input type="hidden" name="day" value="<?= h($today) ?>">
   <input type="hidden" name="name" value="<?= h($lead['name']) ?>"><input type="hidden" name="phone" value="<?= h($ph) ?>"><input type="hidden" name="city" value="<?= h($lead['city']) ?>">
   <div style="padding:20px 24px">
    <div style="display:flex;gap:12px;align-items:flex-start"><div style="flex:1"><div style="font-size:20px;font-weight:600"><?= h($lead['name'] !== '' ? $lead['name'] : $ph) ?></div><div class="muted" style="font-size:13px"><?= h($lead['city'] !== '' ? $lead['city'] . ' · ' : '') ?><?= h($lead['cat'] === 'todo' ? 'Not called yet' : $lbl($lead)) ?></div></div>
      <a class="cd-btn" href="<?= h(url('proforma', ['id' => 'new', 'name' => $lead['name'], 'phone' => $ph, 'city' => $lead['city']])) ?>">Make proforma</a></div>
    <div class="cd-big" style="margin:12px 0 8px"><?= h($ph) ?></div>
    <div style="display:flex;gap:8px"><a class="cd-call" href="tel:+91<?= h($ph) ?>">Call <?= h($lead['name'] !== '' ? mb_substr($lead['name'], 0, 24) : '') ?></a><a class="cd-ic" style="width:52px;height:52px" href="<?= h($wa($ph)) ?>" target="_blank" rel="noopener">WA</a></div>
    <span class="cd-lb">LAST TOUCHES</span>
    <?php if (!$touch): ?><div class="muted" style="font-size:12.5px">No calls yet.</div><?php endif; ?>
    <?php foreach ($touch as $t): ?><div style="font-size:12.5px;color:var(--mu);padding:2px 0"><b style="color:#16181D;font-weight:500"><?= h($lbl($t)) ?></b><?= $t['remark'] !== '' ? ' · ' . h(mb_substr($t['remark'], 0, 80)) : '' ?> · <?= h(fmt_date($t['day'])) ?></div><?php endforeach; ?>
    <?php $mn = trim(preg_replace('/^(md|mr|ms)\.?\s+/i', '', (string)$me['name'])); $tpl = ct_wa_templates(); ?>
    <?php if ($tpl): ?><span class="cd-lb">SEND ON WHATSAPP</span><div class="cd-rem"><?php foreach ($tpl as [$tl, $tt]): ?><a class="cd-ch" style="padding:3px 10px;text-decoration:none;border:1px solid var(--ln)" target="_blank" rel="noopener" href="<?= h($wa($ph) . '?text=' . rawurlencode(ct_fill_text($tt, $lead['name'], $mn))) ?>"><?= h($tl) ?></a><?php endforeach; ?></div><?php endif; ?>
    <details style="margin-top:14px"><summary class="cd-lb" style="cursor:pointer;display:inline-block">CALL SCRIPT</summary><div style="white-space:pre-wrap;font-size:13px;background:var(--hv);border-radius:6px;padding:10px 12px"><?= h(ct_fill_text(ct_script(), $lead['name'], $mn)) ?></div></details>
    <span class="cd-lb">CUSTOMER TYPE</span>
    <div class="cd-rem"><?php $lk = (string)($lead['kind'] ?? ''); foreach (CT_KINDS as $k): ?><label><input type="radio" name="kind" value="<?= h($k) ?>" <?= $lk === $k ? 'checked' : '' ?>><span><?= h($k) ?></span></label><?php endforeach; ?></div>
    <span class="cd-lb">HOW DID THE CALL GO? (PICK ONE)</span>
    <div class="cd-rem"><?php foreach (array_keys(CT_REMARKS) as $r): ?><label><input type="radio" name="remark" value="<?= h($r) ?>" required><span><?= h($r) ?></span></label><?php endforeach; ?></div>
    <span class="cd-lb">NOTE</span><textarea class="cd-in" name="note" rows="2" maxlength="300" placeholder="What did they say?"></textarea>
    <span class="cd-lb">NEXT FOLLOW-UP</span>
    <div class="cd-rem" id="nx"><label><input type="radio" name="due_pick" value="" checked><span>Auto (from remark)</span></label>
     <?php foreach (['Tomorrow' => 1, 'In 2 days' => 2, 'In 3 days' => 3, 'Next week' => 7] as $l2 => $n): ?><label><input type="radio" name="due_pick" value="<?= h(add_days($today, $n)) ?>"><span><?= h($l2) ?></span></label><?php endforeach; ?>
     <label><input type="radio" name="due_pick" value="date"><span>Pick a date</span></label><input type="date" id="duedate" min="<?= h($today) ?>" style="display:none"></div>
    <input type="hidden" name="due" id="due" value="">
   </div>
   <div class="cd-foot"><a class="cd-btn" style="border-color:transparent" href="<?= h(url('mycalls', array_filter(['tab' => 'call', 'lead' => $all[array_search($lead['phone'], array_column($all, 'phone')) + 1]['phone'] ?? null, 'who' => $who]))) ?>">Skip</a><button class="cd-btn p" style="height:38px;padding:0 18px" type="submit">Log call &amp; next</button></div>
  </form>
  <form method="post" action="<?= h(url('mycalls', array_filter(['tab' => 'call', 'who' => $who]))) ?>" style="padding:0 24px 14px" onsubmit="return confirm('Never call this number again?')"><?= csrf_field() ?><input type="hidden" name="action" value="dnc"><input type="hidden" name="phone" value="<?= h($ph) ?>"><button class="cd-btn" style="height:28px;color:var(--bd)">Mark do-not-call</button></form>
  <script>(function(){var f=document.getElementById('cm'),due=document.getElementById('due'),dd=document.getElementById('duedate');
   f.addEventListener('change',function(e){if(e.target.name==='due_pick'){if(e.target.value==='date'){dd.style.display='';due.value=dd.value;}else{dd.style.display='none';due.value=e.target.value;}}if(e.target===dd){due.value=dd.value;}});})();</script>
 <?php endif; ?></div>
</div>
