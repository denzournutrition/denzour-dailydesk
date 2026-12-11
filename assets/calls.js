/* Calling desk: Call mode 'call again' picker and Daily call sheet rows/paste. Runs only where the elements exist. */
try{
(function(){var f=document.getElementById('cm'),due=document.getElementById('due'),dd=document.getElementById('duedate');
   f.addEventListener('change',function(e){if(e.target.name==='due_pick'){if(e.target.value==='date'){dd.style.display='';due.value=dd.value;}else{dd.style.display='none';due.value=e.target.value;}}if(e.target===dd){due.value=dd.value;}});})();
}catch(e){}
try{
(function(){var gb=document.getElementById('gb');
 document.getElementById('more').onclick=function(){for(var k=0;k<10;k++){var t=gb.rows[0].cloneNode(true);t.cells[0].textContent=gb.rows.length+1;[].forEach.call(t.querySelectorAll('input,select'),function(e){e.value='';});gb.appendChild(t);}};
 gb.addEventListener('paste',function(e){var t=(e.clipboardData||window.clipboardData).getData('text');if(t.indexOf('\t')<0&&t.indexOf('\n')<0)return;e.preventDefault();
  var tr=e.target.closest('tr'),ci=e.target.closest('td').cellIndex,ri=tr.rowIndex-1,lines=t.replace(/\r/g,'').split('\n').filter(function(l){return l!=='';});
  lines.forEach(function(l,li){while(gb.rows.length<=ri+li){document.getElementById('more').click();}var r=gb.rows[ri+li];l.split('\t').forEach(function(v,vi){var c=r.cells[ci+vi];if(!c)return;var el=c.querySelector('input,select');if(!el)return;if(el.tagName==='SELECT'){[].forEach.call(el.options,function(o){if(o.text.trim().toLowerCase()===v.trim().toLowerCase())el.value=o.value;});}else el.value=v.trim();});});});})();
}catch(e){}
