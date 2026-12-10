<?php
defined('DD') or exit;
/* Daily call sheet: the old Google Sheet, inside DailyDesk. Fill one row per call; paste from Excel works too. */
$rowsN = 15; $sd = valid_date($_GET['d'] ?? '') && $_GET['d'] <= $today && $_GET['d'] >= add_days($today, -14) ? (string)$_GET['d'] : $today;
?>
<form method="post" action="<?= h(url('mycalls', array_filter(['tab' => 'sheet', 'who' => $who]))) ?>" id="sheetf"><?= csrf_field() ?><input type="hidden" name="action" value="sheet">
  <div class="cd-p" style="margin-bottom:0">
  <div class="cd-tools"><label style="display:flex;align-items:center;gap:8px;color:var(--ink);font-weight:550">Date <input type="date" name="day" value="<?= h($sd) ?>" max="<?= h($today) ?>" min="<?= h(add_days($today, -14)) ?>" class="cd-in" style="width:auto;padding:7px 10px"></label>
    <span class="cd-ch ok">You can paste rows copied from Excel</span><span style="flex:1;min-width:220px">A row with a phone number but no "How it went" is saved as a number to call later.</span></div>
  <div style="overflow-x:auto"><table class="cd-sheet"><colgroup><col style="width:52px"><col style="width:210px"><col style="width:140px"><col style="width:130px"><col style="width:170px"><col style="width:190px"><col><col style="width:160px"></colgroup>
   <thead><tr><th style="text-align:center">#</th><th>Shop or customer</th><th>Phone</th><th>City</th><th>Customer type</th><th>How it went</th><th>Note</th><th>Call again on</th></tr></thead><tbody id="gb">
  <?php for ($i = 0; $i < $rowsN; $i++): ?><tr><td class="n"><?= $i + 1 ?></td>
    <td><input name="name[]" maxlength="120" aria-label="Shop or customer"></td><td><input name="phone[]" inputmode="tel" aria-label="Phone"></td><td><input name="city[]" maxlength="80" aria-label="City"></td>
    <td><select name="kind[]" aria-label="Customer type"><option value="">Same as before</option><?php foreach (CT_KINDS as $k): ?><option><?= h($k) ?></option><?php endforeach; ?></select></td>
    <td><select name="remark[]" aria-label="How it went"><option value="">Number for later</option><?php foreach (array_keys(CT_REMARKS) as $r): ?><option><?= h($r) ?></option><?php endforeach; ?></select></td>
    <td><input name="note[]" maxlength="300" aria-label="Note"></td><td><input type="date" name="due[]" aria-label="Call again on"></td></tr><?php endfor; ?></tbody></table></div></div>
  <div class="cd-p cd-sheetbar"><button type="button" class="cd-btn" id="more">Add 10 more rows</button><span class="muted" style="font-size:13px;flex:1">Scroll sideways on a phone to see all columns.</span><button class="cd-btn p" type="submit">Save all</button></div></form>
<script>(function(){var gb=document.getElementById('gb');
 document.getElementById('more').onclick=function(){for(var k=0;k<10;k++){var t=gb.rows[0].cloneNode(true);t.cells[0].textContent=gb.rows.length+1;[].forEach.call(t.querySelectorAll('input,select'),function(e){e.value='';});gb.appendChild(t);}};
 gb.addEventListener('paste',function(e){var t=(e.clipboardData||window.clipboardData).getData('text');if(t.indexOf('\t')<0&&t.indexOf('\n')<0)return;e.preventDefault();
  var tr=e.target.closest('tr'),ci=e.target.closest('td').cellIndex,ri=tr.rowIndex-1,lines=t.replace(/\r/g,'').split('\n').filter(function(l){return l!=='';});
  lines.forEach(function(l,li){while(gb.rows.length<=ri+li){document.getElementById('more').click();}var r=gb.rows[ri+li];l.split('\t').forEach(function(v,vi){var c=r.cells[ci+vi];if(!c)return;var el=c.querySelector('input,select');if(!el)return;if(el.tagName==='SELECT'){[].forEach.call(el.options,function(o){if(o.text.trim().toLowerCase()===v.trim().toLowerCase())el.value=o.value;});}else el.value=v.trim();});});});})();</script>
