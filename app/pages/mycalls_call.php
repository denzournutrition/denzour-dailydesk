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
<?php
$groups = [
 ['Won', '#12A15F', ['deal']], ['Interested', '#2D5BC4', ['hot', 'connected']], ['Follow up', '#E08A12', ['callback']],
 ['No luck', '#8A94A6', ['noanswer', 'off']], ['Closed', '#E5484D', ['notint', 'wrong']],
];
$mn = trim(preg_replace('/^(md|mr|ms)\.?\s+/i', '', (string)$me['name'])); $tpl = ct_wa_templates();
$nextHref = $lead ? url('mycalls', array_filter(['tab' => 'call', 'lead' => $all[array_search($lead['phone'], array_column($all, 'phone')) + 1]['phone'] ?? null, 'who' => $who])) : '';
?>
<div class="cd-cm">
 <div class="cd-q"><div class="cd-qh"><b>Queue</b><small><?= count($queue) ?> due, <?= count($fresh) ?> new to call</small></div><div class="cd-qlist">
  <?php if (!$all): ?><div class="cd-row muted">Nothing in the queue. <a href="<?= h(url('mycalls', array_filter(['tab' => 'sheet', 'who' => $who]))) ?>">Add new numbers in the Daily call sheet</a> to keep calling.</div><?php endif; ?>
  <?php foreach ($all as $r): ?><a class="cd-qi <?= $lead && $r['phone'] === $lead['phone'] ? 'sel' : '' ?>" href="<?= h($leadUrl($r)) ?>"><b><span style="overflow:hidden;text-overflow:ellipsis"><?= h($r['name'] !== '' ? $r['name'] : $r['phone']) ?></span>
    <?php if ($r['cat'] === 'todo'): ?><span class="cd-ch">New</span><?php elseif ($r['due'] < $today): ?><span class="cd-ch bad"><?= (int)round((strtotime($today) - strtotime($r['due'])) / 86400) ?>d</span><?php else: ?><span class="cd-ch warn">Today</span><?php endif; ?></b><small><?= h(($r['city'] !== '' ? $r['city'] . ', ' : '') . $r['phone']) ?></small></a><?php endforeach; ?></div></div>

 <?php if (!$lead): ?><div class="cd-card" style="grid-column:2/-1;padding:40px;text-align:center;color:var(--mu)">No lead selected. Pick one from the queue.</div>
 <?php else: $ph = $lead['phone']; $lk = (string)($lead['kind'] ?? ''); $isNew = $lead['cat'] === 'todo'; $od = (!$isNew && $lead['due'] !== '' && $lead['due'] < $today) ? (int)round((strtotime($today) - strtotime($lead['due'])) / 86400) : 0; ?>
 <form method="post" action="<?= h(url('mycalls', array_filter(['tab' => 'call', 'who' => $who]))) ?>" id="cm" style="display:contents"><?= csrf_field() ?><input type="hidden" name="action" value="add"><input type="hidden" name="next" value="1"><input type="hidden" name="day" value="<?= h($today) ?>">
  <input type="hidden" name="name" value="<?= h($lead['name']) ?>"><input type="hidden" name="phone" value="<?= h($ph) ?>"><input type="hidden" name="city" value="<?= h($lead['city']) ?>">
  <div class="cd-card cd-stage" style="margin:0">
    <div class="chips"><?php if ($od): ?><span class="cd-ch bad">Overdue <?= $od ?> day<?= $od === 1 ? '' : 's' ?></span><?php elseif ($isNew): ?><span class="cd-ch">New number</span><?php endif; ?><?php if ($lk !== ''): ?><span class="cd-ch"><?= h($lk) ?></span><?php endif; ?><?php if (!$isNew): ?><span class="cd-ch inf"><?= h($lbl($lead)) ?></span><?php endif; ?></div>
    <div style="display:flex;gap:12px;align-items:flex-start;flex-wrap:wrap"><div style="flex:1;min-width:0"><h2><?= h($lead['name'] !== '' ? $lead['name'] : $ph) ?></h2><div class="ct"><?= h($lead['city'] !== '' ? $lead['city'] : 'City not added') ?></div></div>
      <a class="cd-btn sm" href="<?= h(url('proforma', ['id' => 'new', 'name' => $lead['name'], 'phone' => $ph, 'city' => $lead['city']])) ?>">Make proforma</a></div>
    <div class="cd-big"><?= h($ph) ?></div>
    <div class="cd-callrow"><a class="cd-call" href="tel:+91<?= h($ph) ?>"><?= $IC['call'] ?>Call now</a><a class="cd-wab" href="<?= h($wa($ph)) ?>" target="_blank" rel="noopener" title="Open WhatsApp" aria-label="Open WhatsApp"><?= $IC['wa'] ?></a></div>
    <?php if ($tpl): ?><span class="cd-lb">Send on WhatsApp</span><div class="cd-pills"><?php foreach ($tpl as [$tl, $tt]): ?><a target="_blank" rel="noopener" href="<?= h($wa($ph) . '?text=' . rawurlencode(ct_fill_text($tt, $lead['name'], $mn))) ?>"><?= $IC['wa'] ?><?= h($tl) ?></a><?php endforeach; ?></div><?php endif; ?>
    <span class="cd-lb">Earlier calls</span>
    <?php if (!$touch): ?><div class="muted" style="font-size:13.5px">No calls yet.</div><?php else: ?><div class="cd-tl"><?php foreach ($touch as $t): ?><div><b><?= h($lbl($t)) ?></b><small><?= h(fmt_date($t['day'])) ?><?= $t['remark'] !== '' ? '. ' . h(mb_substr($t['remark'], 0, 90)) : '' ?></small></div><?php endforeach; ?></div><?php endif; ?>
    <details style="margin-top:22px"><summary class="cd-lb" style="cursor:pointer;display:inline-block;margin:0">Call script</summary><div style="white-space:pre-wrap;font-size:13.5px;background:var(--sf2);border-radius:14px;padding:12px 14px;margin-top:10px"><?= h(ct_fill_text(ct_script(), $lead['name'], $mn)) ?></div></details>
    <div style="margin-top:22px"><button class="cd-btn sm" type="submit" name="action" value="dnc" formnovalidate onclick="return confirm('Never call this number again?')" style="color:var(--bad)">Mark do-not-call</button></div>
  </div>

  <div class="cd-card cd-log"><div class="body">
    <div class="cd-og"><small>Customer type</small><div class="cd-rem"><?php foreach (CT_KINDS as $k): ?><label><input type="radio" name="kind" value="<?= h($k) ?>" <?= $lk === $k ? 'checked' : '' ?>><span><?= h($k) ?></span></label><?php endforeach; ?></div></div>
    <?php foreach ($groups as [$gl, $gc, $cats]): $rs = array_keys(array_filter(CT_REMARKS, fn($v) => in_array($v[0], $cats, true))); if (!$rs) { continue; } ?>
    <div class="cd-og" style="--c:<?= h($gc) ?>"><small><i></i><?= h($gl) ?></small><div class="cd-rem"><?php foreach ($rs as $r): ?><label><input type="radio" name="remark" value="<?= h($r) ?>" required><span><?= h($r) ?></span></label><?php endforeach; ?></div></div><?php endforeach; ?>
    <div class="cd-og"><small>Note</small><textarea class="cd-in" name="note" rows="2" maxlength="300" placeholder="What did they say?"></textarea></div>
    <div class="cd-og"><small>Call again</small><div class="cd-rem" id="nx"><label><input type="radio" name="due_pick" value="" checked><span>Automatic</span></label>
     <?php foreach (['Tomorrow' => 1, 'In 2 days' => 2, 'In 3 days' => 3, 'Next week' => 7] as $l2 => $n): ?><label><input type="radio" name="due_pick" value="<?= h(add_days($today, $n)) ?>"><span><?= h($l2) ?></span></label><?php endforeach; ?>
     <label><input type="radio" name="due_pick" value="date"><span>Pick a date</span></label></div><input type="date" class="cd-in" id="duedate" min="<?= h($today) ?>" style="display:none;margin-top:8px"></div>
    <input type="hidden" name="due" id="due" value="">
  </div>
  <div class="cd-foot"><a class="cd-btn" href="<?= h($nextHref) ?>">Skip</a><button class="cd-btn p" type="submit">Save call and next</button></div></div>
 </form>
 <script>(function(){var f=document.getElementById('cm'),due=document.getElementById('due'),dd=document.getElementById('duedate');
   f.addEventListener('change',function(e){if(e.target.name==='due_pick'){if(e.target.value==='date'){dd.style.display='';due.value=dd.value;}else{dd.style.display='none';due.value=e.target.value;}}if(e.target===dd){due.value=dd.value;}});})();</script>
 <?php endif; ?>
</div>
