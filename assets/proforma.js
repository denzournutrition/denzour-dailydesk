/* Proforma form: totals, add rows, product autofill, payment screenshot reader. Data comes from the #pf-data JSON block. */
(function(){
  var D=JSON.parse(document.getElementById('pf-data').textContent),prod=D.prod,cust=D.cust,CFEE=D.fee,TODAY=D.today,BASE=D.base;
  var f=document.getElementById('pf'), tb=document.querySelector('#pf-items tbody');
  var n=function(v){v=parseFloat(String(v).replace(/,/g,''));return isNaN(v)?0:v;}, fm=function(v){return v.toLocaleString('en-IN',{minimumFractionDigits:2,maximumFractionDigits:2});};
  function calc(){var t=0,m=0;tb.querySelectorAll('tr').forEach(function(r){var i=r.querySelectorAll('input'),q=Math.max(0,n(i[6].value)),l=n(i[5].value)*q;r.querySelector('.pf-line').textContent=fm(l);t+=l;m+=n(i[4].value)*q;});
    var a=0;f.querySelectorAll('.pf-pay').forEach(function(x){a+=n(x.value);});
    document.getElementById('pf-t').textContent=fm(t);document.getElementById('pf-d').textContent=fm(m-t);document.getElementById('pf-a').textContent=fm(a);var cd=document.getElementById('pf-mode').value==='card',fe=cd?Math.round(t*CFEE)/100:0;document.getElementById('pf-feebox').style.display=cd?'':'none';document.getElementById('pf-f').textContent=fm(fe);document.getElementById('pf-b').textContent=fm(t+fe-a);}
  document.getElementById('pf-mode').addEventListener('change',calc);
  var SC=D.schemes||[],sel=document.getElementById('pf-scheme');
  function applyScheme(){if(!sel||!sel.value)return;var s=SC.filter(function(x){return x.n===sel.value;})[0];if(!s)return;
    tb.querySelectorAll('tr').forEach(function(r){var i=r.querySelectorAll('input');if(!i[0].value||(s.p&&s.p!==i[0].value))return;if(n(i[6].value)<s.m)return;
      var mrp=n(i[4].value);i[5].value=s.k==='rate'?s.v:Math.round(mrp*(100-s.v))/100;});calc();}
  if(sel){sel.addEventListener('change',applyScheme);}
  f.addEventListener('input',function(e){var r=e.target.closest('#pf-items tr');
    if(r&&e.target.name==='item[]'&&prod[e.target.value]){var p=prod[e.target.value],i=r.querySelectorAll('input');i[1].value=p.flavours.length===1?p.flavours[0]:'';i[2].value=p.hsn;i[3].value=p.gst;i[4].value=p.mrp;if(sel&&sel.value){applyScheme();}}
    if(r&&e.target.name==='qty[]'&&sel&&sel.value){applyScheme();}
    calc();});
  document.getElementById('pf-add').onclick=function(){var c=tb.lastElementChild.cloneNode(true);c.querySelectorAll('input').forEach(function(i){i.value='';});var q=c.querySelectorAll('input');q[3].value=5;q[4].value=0;q[5].value=0;q[6].value=1;tb.appendChild(c);calc();};
  tb.addEventListener('click',function(e){if(e.target.classList.contains('pf-del')&&tb.children.length>1){e.target.closest('tr').remove();calc();}});
  f.addEventListener('focusin',function(e){if(e.target.name==='flavour[]'){var p=prod[e.target.closest('tr').querySelector('input[name="item[]"]').value],d=document.getElementById('pf-fl');d.innerHTML='';(p?p.flavours:[]).forEach(function(x){var o=document.createElement('option');o.value=x;d.appendChild(o);});}});
  var pn=document.querySelectorAll('#pf-pays tbody tr').length;
  document.getElementById('pf-addpay').onclick=function(){var b=document.querySelector('#pf-pays tbody'),t=document.createElement('tr');
    t.innerHTML='<td><input type="date" name="pay['+pn+'][day]" value="'+TODAY+'"><input type="hidden" name="pay['+pn+'][id]" value="0"></td><td><input name="pay['+pn+'][ref]"></td><td><input name="pay['+pn+'][amount]" inputmode="decimal" class="pf-pay" style="width:100px"></td><td><input type="file" name="pay_shot['+pn+']" accept="image/*" style="max-width:190px"></td><td><span class="chip">New</span></td>';b.appendChild(t);pn++;};
  document.getElementById('pf-phone').addEventListener('change',function(){var c=cust[this.value.replace(/\D/g,'')];if(!c)return;['cust_name','email','gstin','address','pin','city','district','state'].forEach(function(k){var i=f.elements[k];if(i&&!i.value)i.value=c[k]||'';});});

  /* Payment screenshot: read the date, UPI reference and amount from the picture (in the browser, nothing is sent anywhere) and fill the row. The caller can still correct them. */
  var ocrLoad=null;function loadOcr(){if(window.Tesseract)return Promise.resolve();if(!ocrLoad)ocrLoad=new Promise(function(ok,no){var sc=document.createElement('script');sc.src=BASE+'tesseract.min.js';sc.onload=ok;sc.onerror=no;document.head.appendChild(sc);});return ocrLoad;}
  var MON={jan:1,feb:2,mar:3,apr:4,may:5,jun:6,jul:7,aug:8,sep:9,oct:10,nov:11,dec:12};
  function pad(n){return (n<10?'0':'')+n;}
  function readPay(t){var o={};t=t.replace(/₹/g,'Rs ').replace(/[|]/g,' ');
    var m=t.match(/(?:UPI\s*Ref(?:erence)?(?:\s*(?:No|ID|Number)\.?)?|UTR(?:\s*(?:No|Number)\.?)?|Transaction\s*ID|Ref(?:erence)?\s*(?:No|ID|Number)\.?)\s*[:#\-]?\s*([A-Za-z0-9]{8,30})/i);
    if(m){o.ref=m[1];}else{var d=t.match(/\b\d{12}\b/);if(d)o.ref=d[0];}
    var am=t.match(/(?:Rs\.?|INR|₹|₹)\s*([0-9][0-9,]*(?:\.\d{1,2})?)/i);
    if(!am){var all=(t.match(/\b\d{1,3}(?:,\d{2,3})+(?:\.\d{1,2})?\b|\b\d{2,7}\.\d{2}\b/g)||[]).map(function(x){return parseFloat(x.replace(/,/g,''));}).filter(function(x){return x>0&&x<10000000;});if(all.length)o.amount=Math.max.apply(null,all);}
    else{o.amount=parseFloat(am[1].replace(/,/g,''));}
    var ds=t.match(/\b(\d{1,2})\s*(?:st|nd|rd|th)?[\s\-\/,]+(jan|feb|mar|apr|may|jun|jul|aug|sep|oct|nov|dec)[a-z]*[\s\-\/,]+(\d{4})\b/i),y,mo,da;
    if(ds){da=+ds[1];mo=MON[ds[2].toLowerCase()];y=+ds[3];}
    else{ds=t.match(/\b(jan|feb|mar|apr|may|jun|jul|aug|sep|oct|nov|dec)[a-z]*\s+(\d{1,2})(?:st|nd|rd|th)?,?\s+(\d{4})\b/i);
      if(ds){mo=MON[ds[1].toLowerCase()];da=+ds[2];y=+ds[3];}
      else{ds=t.match(/\b(\d{1,2})[\/\-.](\d{1,2})[\/\-.](\d{4})\b/);if(ds){da=+ds[1];mo=+ds[2];y=+ds[3];}}}
    if(y&&mo&&da&&mo<=12&&da<=31){var iso=y+'-'+pad(mo)+'-'+pad(da);if(iso<=TODAY)o.day=iso;}
    return o;}
  f.addEventListener('change',function(e){var inp=e.target;if(!inp||inp.type!=='file'||inp.name.indexOf('pay_shot')!==0||!inp.files[0])return;
    var tr=inp.closest('tr'),note=tr.querySelector('.pf-ocr');if(!note){note=document.createElement('div');note.className='pf-ocr muted tiny';inp.parentNode.appendChild(note);}
    note.textContent='Reading the screenshot…';
    loadOcr().then(function(){return Tesseract.recognize(inp.files[0],'eng',{workerPath:BASE+'worker.min.js',corePath:BASE,langPath:BASE,workerBlobURL:false});}).then(function(r){var o=readPay(r.data.text||'');
      var day=tr.querySelector('input[type=date]'),ref=tr.querySelector('input[name$="[ref]"]'),amt=tr.querySelector('input[name$="[amount]"]'),got=[];
      if(o.day&&day){day.value=o.day;got.push('date');}if(o.ref&&ref){ref.value=o.ref;got.push('UPI reference');}if(o.amount&&amt){amt.value=o.amount;got.push('amount');}
      note.textContent=got.length?'Filled from the screenshot: '+got.join(', ')+'. Please check them.':'Could not read this screenshot. Please type the amount, date and reference.';calc();})
    .catch(function(){note.textContent='Could not read the screenshot here. Please type the amount, date and reference.';});});
  calc();
})();
