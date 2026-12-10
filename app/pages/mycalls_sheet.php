<?php
defined('DD') or exit;
/* Daily call sheet: the old Google Sheet, inside DailyDesk. Fill one row per call; paste from Excel works too. */
$rowsN = 15; $sd = valid_date($_GET['d'] ?? '') && $_GET['d'] <= $today && $_GET['d'] >= add_days($today, -14) ? (string)$_GET['d'] : $today;
?>
<form method="post" action="<?= h(url('mycalls', array_filter(['tab' => 'sheet', 'who' => $who]))) ?>" class="cd-p" id="sheetf"><?= csrf_field() ?><input type="hidden" name="action" value="sheet">
  <div style="padding:14px 16px;display:flex;gap:12px;align-items:center;flex-wrap:wrap;border-bottom:1px solid var(--ln)">
    <label>Date <input type="date" name="day" value="<?= h($sd) ?>" max="<?= h($today) ?>" min="<?= h(add_days($today, -14)) ?>" class="cd-in" style="width:auto"></label>
    <span class="muted" style="font-size:12.5px">One row per call: shop, phone, city, customer type (supplement store, gym, trainer, distributor...), how it went, note and next call date. A row with a phone number but no "How it went" is saved as a number to call later. You can paste rows copied from Excel.</span></div>
  <div style="overflow-x:auto"><table style="width:100%;border-collapse:collapse;min-width:1050px"><thead><tr style="background:var(--hv);font-size:12px;color:var(--mu)"><th style="padding:8px">#</th><th style="text-align:left">Shop / customer</th><th style="text-align:left">Phone</th><th style="text-align:left">City</th><th style="text-align:left">Customer type</th><th style="text-align:left">How it went</th><th style="text-align:left">Note</th><th style="text-align:left">Call again on</th></tr></thead><tbody id="gb">
  <?php for ($i = 0; $i < $rowsN; $i++): ?><tr style="border-bottom:1px solid var(--ln)"><td style="padding:4px 8px;color:var(--mu)"><?= $i + 1 ?></td>
    <td><input class="cd-in" name="name[]" maxlength="120"></td><td><input class="cd-in" name="phone[]" inputmode="tel" style="width:130px"></td><td><input class="cd-in" name="city[]" maxlength="80" style="width:120px"></td>
    <td><select class="cd-in" name="kind[]" style="width:150px"><option value="">(same as before)</option><?php foreach (CT_KINDS as $k): ?><option><?= h($k) ?></option><?php endforeach; ?></select></td>
    <td><select class="cd-in" name="remark[]"><option value="">(number to call later)</option><?php foreach (array_keys(CT_REMARKS) as $r): ?><option><?= h($r) ?></option><?php endforeach; ?></select></td>
    <td><input class="cd-in" name="note[]" maxlength="300"></td><td><input class="cd-in" type="date" name="due[]" style="width:140px"></td></tr><?php endfor; ?></tbody></table></div>
  <div class="cd-foot"><button type="button" class="cd-btn" id="more">+ 10 more rows</button><button class="cd-btn p" style="height:38px;padding:0 18px" type="submit">Save all</button></div></form>
<script>(function(){var gb=document.getElementById('gb');
 document.getElementById('more').onclick=function(){for(var k=0;k<10;k++){var t=gb.rows[0].cloneNode(true);t.cells[0].textContent=gb.rows.length+1;[].forEach.call(t.querySelectorAll('input,select'),function(e){e.value='';});gb.appendChild(t);}};
 gb.addEventListener('paste',function(e){var t=(e.clipboardData||window.clipboardData).getData('text');if(t.indexOf('\t')<0&&t.indexOf('\n')<0)return;e.preventDefault();
  var tr=e.target.closest('tr'),ci=e.target.closest('td').cellIndex,ri=tr.rowIndex-1,lines=t.replace(/\r/g,'').split('\n').filter(function(l){return l!=='';});
  lines.forEach(function(l,li){while(gb.rows.length<=ri+li){document.getElementById('more').click();}var r=gb.rows[ri+li];l.split('\t').forEach(function(v,vi){var c=r.cells[ci+vi];if(!c)return;var el=c.querySelector('input,select');if(!el)return;if(el.tagName==='SELECT'){[].forEach.call(el.options,function(o){if(o.text.trim().toLowerCase()===v.trim().toLowerCase())el.value=o.value;});}else el.value=v.trim();});});});})();</script>
