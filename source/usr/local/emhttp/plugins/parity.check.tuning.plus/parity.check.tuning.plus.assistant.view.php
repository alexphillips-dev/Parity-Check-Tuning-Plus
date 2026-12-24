<?php
// SPDX-License-Identifier: GPL-2.0-only
if (!defined('PARITY_TUNING_PLUS_PLUGIN')) return;
require_once __DIR__ . '/parity.check.tuning.plus.temperature.php';
require_once __DIR__ . '/parity.check.tuning.plus.insights.php';
require_once __DIR__ . '/parity.check.tuning.plus.report.history.php';
$pctLayout = pctReportLayout();
$pctRates = ['noncorrecting'=>[], 'correcting'=>[]];
foreach (pctReportChoices() as $pctChoice) {
    $pctData = $pctChoice['data'];
    if (!$pctData['fullCheck'] || !$pctLayout['key'] || ($pctChoice['entry']['layout'] ?? '') !== $pctLayout['key']
        || $pctChoice['size'] !== $parityTuningPlusSize || $pctChoice['end'] >= time()) continue;
    $pctRates[$pctData['mode']][] = $pctChoice['size'] * 1024 / $pctData['runtimeSeconds'];
}
?>
<style>
#pct-workbench {max-width:980px; margin:0 auto; padding:10px 14px; box-sizing:border-box; text-align:start; line-height:1.5; overflow-wrap:anywhere}
#pct-workbench .pa-title, #pct-workbench .pa-log, #pct-workbench .pa-actions {display:flex; align-items:center; gap:10px 18px; flex-wrap:wrap; margin-block:16px}
#pct-workbench .pa-title {justify-content:space-between; margin-block:0 6px}
#pct-workbench .pa-title strong {font-size:1.24em; border-inline-start:4px solid var(--brand-orange,#e96120); padding-inline-start:12px}
#pct-workbench small {opacity:.78}
#pct-workbench :is(input,select) {max-width:100%; box-sizing:border-box}
#pct-workbench input[type=button], #pct-workbench input[type=submit] {white-space:normal; height:auto; min-height:34px; overflow-wrap:anywhere}
#pct-workbench .pa-facts {display:grid; grid-template-columns:repeat(4,minmax(0,1fr)); gap:14px; padding:16px; border-radius:12px; background:rgba(126,140,158,.1); font-size:.94em}
#pct-workbench .pa-facts bdi {display:block; font-size:1.18em; font-weight:600; font-variant-numeric:tabular-nums; margin-top:4px}
#pct-workbench .pa-preview {margin-block:18px 10px; padding:18px; border-radius:14px; background:#14273e; color:#f3f8ff; text-align:start}
#pct-workbench .pa-preview p {color:inherit; text-align:start; margin:8px 0 12px; line-height:1.55}
#pct-workbench .pa-preview .pa-facts {background:#ffffff0d; color:#c8d8eb}
#pct-workbench .pa-preview bdi {color:white}
#pct-workbench .pa-preview .pa-caution {color:#ffd1ab; margin:14px 0 0}
#pct-workbench .pa-bar {height:10px; background:#40536b; border-radius:8px; position:relative; overflow:hidden}
#pct-workbench .pa-bar i {display:block; position:absolute; height:100%; background:#54d7bf; border-radius:6px}
#pa-live progress {width:100%; height:12px; accent-color:#54d7bf; margin-bottom:12px}
#pa-live a {color:#9ce5d7; text-decoration:underline}
#pa-live .pa-log {margin-bottom:0}
.pa-bar .pa-prior {position:absolute; bottom:0; height:3px; min-width:3px; background:#c3b7ff}
#pa-previous {color:#c3b7ff}
#pa-pins b {position:absolute; width:2px; height:100%; background:#ffac64}
#pct-workbench .pa-axis {display:flex; justify-content:space-between; margin:4px 0 12px; font-size:.9em; color:#c8d8eb}
#pct-workbench .pa-actions {justify-content:center}
#pct-workbench details {padding:12px 0; border-top:1px solid #8293aa55}
#pct-workbench summary {cursor:pointer; font-weight:600}
#pct-workbench [hidden] {display:none !important}
#pct-workbench :focus-visible {outline:2px solid var(--brand-orange,#eb681f); outline-offset:3px}
@media(max-width:768px){
  #pct-workbench {padding:8px}
  #pct-workbench .pa-preview {padding:12px}
  #pct-workbench .pa-facts {grid-template-columns:repeat(2,minmax(0,1fr)); padding:12px}
}

.pct-assist-dialog {box-sizing:border-box; width:min(520px,94vw); max-height:90vh; border:0; border-radius:14px; padding:24px; background:#fcfdff; color:#202c40; box-shadow:0 20px 65px #06142955; overflow:auto}
.pct-assist-dialog:not([open]) {display:none}
.pct-assist-dialog::backdrop {background:#06101fc2; backdrop-filter:blur(5px)}
.pct-assist-dialog.pct-legacy {position:fixed; inset:0; margin:auto; height:fit-content; z-index:100000; box-shadow:0 0 0 100vmax #06101fc2}
.pct-assist-dialog button {border:1px solid #c6cfdb; background:white; color:#223451; border-radius:20px; padding:10px 16px; cursor:pointer; margin-block:4px; white-space:normal}
.pct-assist-dialog button[data-confirm] {background:#ac330e; color:white; border:1px solid #ac330e}
.pct-assist-dialog :focus-visible {outline:3px solid #00867a; outline-offset:2px}
#pct-confirm-text {white-space:pre-line; overflow-wrap:anywhere; line-height:1.65}
#pct-range-error:not(:empty) {border-inline-start:4px solid #eb681f; padding-inline:10px}
</style>
<dialog id="pct-confirm" class="pct-assist-dialog" aria-modal="true" aria-labelledby="pct-c-title" aria-describedby="pct-confirm-text"
        dir="<?=pctLocaleDefinition()['rtl'] ? 'rtl' : 'ltr'?>">
  <strong id="pct-c-title"><?=pctH('Write Corrections to Parity')?></strong>
  <p><?=pctH('Unraid server name')?> · <bdi><?=pctEscape($parityTuningPlusServer)?></bdi></p>
  <p id="pct-confirm-text"></p>
  <p><?=pctH('This check writes parity corrections and may continue past the requested end.')?></p>
  <button type="button" data-close><?=pctH('Cancel')?></button>
  <button type="button" data-confirm><?=pctH('Start correcting check')?></button>
</dialog>
<script>
(function(){
  const form = document.getElementById('parityProblemPlusPage');
  const notice = form.querySelector('#pct-request');
  const dialog = document.getElementById('pct-confirm');
  const button = form.elements['#apply'];
  const interval = <?=(int)$parityTuningPlusCfg['parityTuningPlusMonitorPartial']?>;
  const speed = <?=json_encode(array_map('pctReportMedian',$pctRates))?>;
  const missing = <?=pctJ('Unavailable')?>;
  const bytes = n => {
    if (!n) return '0 B';
    const index = Math.min(5,Math.max(0,Math.floor(Math.log10(n)/3)));
    return Number((n/1000**index).toPrecision(4))+' '+['B','kB','MB','GB','TB','PB'][index];
  };
  const put = (key,text) => {form.querySelector('#pa-'+key).textContent = text;};
  put('size',totalSectors > 0 && Number.isSafeInteger(totalSectors) ? bytes(totalSectors*512) : missing);
  const earlier = <?=json_encode(($pctLastAssistant['size'] ?? null) === $parityTuningPlusSize ?
    [$pctLastAssistant['startSector'], $pctLastAssistant['endSector']] : null)?>;
  if (earlier && totalSectors>0) {
    const marker = document.createElement('span');
    marker.className = 'pa-prior';
    marker.style.left = (100*earlier[0]/totalSectors)+'%';
    marker.style.width = (100*(earlier[1]-earlier[0])/totalSectors)+'%';
    marker.title = <?=pctJ('Last Assistant result')?>+' · '+earlier.join(' – ');
    form.querySelector('.pa-bar').append(marker);
    form.querySelector('#pa-previous').textContent = '▰ '+marker.title;
  }
  let sectors = [];
  const duration = seconds => [Math.floor(seconds/3600),Math.floor(seconds/60)%60,seconds%60].map(n=>String(n).padStart(2,'0')).join(':');
  function plot(range) {
    const hits = form.querySelector('#pa-hits');
    const pins = form.querySelector('#pa-pins');
    pins.replaceChildren();
    hits.hidden = !sectors.length || !range;
    const zoom = form.querySelector('#pa-zoom');
    zoom.hidden = !range || (range.end-range.aligned)*100 >= totalSectors;
    if (range && !zoom.hidden) {
      const pad = range.end-range.aligned;
      const left = Math.max(0,range.aligned-pad), right = Math.min(totalSectors,range.end+pad);
      put('left',left);
      put('right',right);
      zoom.querySelector('i').style.left = ((range.aligned-left)*100/(right-left))+'%';
      zoom.querySelector('i').style.width = (pad*100/(right-left))+'%';
    }
    if (hits.hidden) return;
    let count = 0;
    for (const n of sectors) {
      if (n >= range.start && n < range.end) count++;
      const pin = document.createElement('b');
      pin.style.left = 'min('+(100*n/totalSectors)+'%,calc(100% - 2px))';
      pins.append(pin);
    }
    hits.textContent = <?=pctJ('Reported sectors in range')?>+' · '+count+' / '+sectors.length;
  }
  document.addEventListener('pct-sectors',event=>{
    sectors = [...new Set(event.detail)].filter(n=>Number.isSafeInteger(n) && n>=0 && n<totalSectors);
    plot(pctRangeValues(form));
  });
  window.pctPrepareRange = (first,last) => {
    if (pending || !pctProblemReady || pctProblemActive || !Number.isSafeInteger(first) ||
        !Number.isSafeInteger(last) || first<0 || last<=first || last>totalSectors) return false;
    delete form.pctRangeState;
    form.parityProblemPlusType.value = 'sector';
    form.parityProblemPlusStartSector.value = first;
    form.parityProblemPlusEndSector.value = last;
    form.parityProblemPlusCorrect.value = '0';
    const valid = setProblemType(form);
    form.parityProblemPlusStartSector.focus();
    return valid;
  };
  form.pctPreview = range => {
    plot(range);
    const bar = form.querySelector('.pa-bar i');
    const width = range ? (range.end-range.aligned)*100/totalSectors : 0;
    const start = range ? range.aligned*100/totalSectors : 0;
    bar.style.width = width ? 'max(3px,'+width+'%)' : '0';
    bar.style.left = 'min('+start+'%,calc(100% - 3px))';
    const size = range && (range.end-range.aligned)*512;
    const rate = range && speed[range.correct ? 'correcting' : 'noncorrecting'];
    const seconds = rate ? Math.ceil(size/rate) : 0;
    put('span',range ? bytes(size) : '—');
    put('coverage',width ? Number(width.toPrecision(5))+'%' : '—');
    put('speed',rate ? bytes(rate)+'/s' : missing);
    put('estimate',seconds ? duration(seconds) : missing);
    button.value = range && range.correct ? <?=pctJ('Start correcting check')?> : <?=pctJ('Start partial check')?>;
  };
  let pending = false, approved = null, proposal = null;

  function openDialog(panel, trigger) {
    const first = panel.querySelector('[data-close]');
    const contain = event => { if (!panel.contains(event.target)) first.focus(); };
    const close = () => {
      document.removeEventListener('focusin', contain);
      if (typeof panel.close === 'function' && !panel.classList.contains('pct-legacy')) panel.close();
      else panel.removeAttribute('open');
      trigger.focus({preventScroll:true});
    };
    panel.querySelector('[data-close]').onclick = close;
    panel.oncancel = event => {event.preventDefault();close();};
    panel.onkeydown = event => {
      if (event.key === 'Escape') {event.preventDefault(); close();}
      if (event.key !== 'Tab' || !panel.classList.contains('pct-legacy')) return;
      const all = [...panel.querySelectorAll('button,input,select,a[href],[tabindex="0"]')].filter(e=>!e.disabled && e.getClientRects().length);
      const last = all[all.length-1];
      if (event.target === (event.shiftKey ? first : last)) {event.preventDefault(); (event.shiftKey ? last : first).focus();}
    };
    if (typeof panel.showModal === 'function') panel.showModal();
    else {
      document.body.appendChild(panel);
      panel.classList.add('pct-legacy');
      panel.setAttribute('open','');
      document.addEventListener('focusin', contain);
    }
    first.focus();
    return close;
  }

  window.pctAssistantDialog = openDialog;

  const live = form.querySelector('#pa-live');
  const refresh = form.querySelector('#pa-refresh');
  const labels = {
    unknown:<?=pctJ('Array state unavailable')?>, stopped:<?=pctJ('Array must be started to use this assistant')?>,
    running:<?=pctJ('Running · Automatic stop armed')?>, paused:<?=pctJ('Paused')?>,
    reached:<?=pctJ('Target reached. Waiting for the monitor.')?>,
    retry:<?=pctJ('Stop failed. Plus will retry while ownership is verified.')?>,
    stopping:<?=pctJ('Stop requested. Waiting for native confirmation.')?>,
    saving:<?=pctJ('Saving results')?>, pending:<?=pctJ('Awaiting operation confirmation')?>,
    historyUnavailable:<?=pctJ('Assistant history is unavailable')?>,
    noParity:<?=pctJ('No Parity disk present')?>,
    arrayStopping:<?=pctJ('Array stopping')?>,
    restart:<?=pctJ('Restart pending')?>, blocked:<?=pctJ('Array size is not available')?>,
    other:<?=pctJ('Another array operation is running')?>, otherPaused:<?=pctJ('Paused')?>,
    uncertain:<?=pctJ('Automatic stop unconfirmed. Check the operation on Main.')?>,
    idle:<?=pctJ('Ready')?>
  };
  let awaitingStart = false, previous = null, timer = null, controller = null, id = '', attempts = 0;
  function paint(state) {
    const d = state.details;
    const label = labels[state.state] || labels.unknown;
    put('stage', label);
    put('state',label);
    put('updated',<?=pctJ('Server time')?>+' · '+(state.checked || missing));
    form.querySelector('#pa-metrics').hidden = !d;
    if (!d) {previous = null;return;}
    const done = Math.max(0,d.position-d.start);
    const percent = Math.min(100,done*100/(d.end-d.start));
    form.querySelector('#pa-progress').value = percent;
    put('position',(d.correct ? <?=pctJ('Correcting')?> : <?=pctJ('Non-Correcting')?>)+' · '+
      <?=pctJ('Sectors')?>+' '+d.start+' – '+d.end+' · '+<?=pctJ('Last observed sector')?>+' '+d.position+' · '+percent.toFixed(1)+'%');
    put('observed',bytes(done*512));
    put('elapsed',d.elapsed === null ? missing : duration(d.elapsed));
    put('errors',d.errors ?? missing);
    const now = performance.now();
    const rate = state.state === 'running' && previous && previous.id === d.id && now-previous.at>=1000 &&
        d.position >= previous.position ? (d.position-previous.position)*512000/(now-previous.at) : null;
    put('rate',rate === null ? missing : bytes(rate)+'/s');
    previous = state.state === 'running' ? {at:now,id:d.id,position:d.position} : null;
  }
  async function monitor() {
    clearTimeout(timer);
    if (controller || !form.isConnected) return;
    live.hidden = false;
    form.querySelector('#pa-draft').hidden = true;
    controller = new AbortController();
    const timeout = setTimeout(()=>controller.abort(),5000);
    let state;
    try {
      const response = await fetch('/plugins/parity.check.tuning.plus/parity.check.tuning.plus.assistant.status.php?requestId='+id,
          {cache:'no-store',signal:controller.signal,redirect:'error'});
      if (response.ok) state = await response.json();
    } catch (_) { /* Retry without changing the operation. */ }
    finally {clearTimeout(timeout);controller = null;}
    if (!form.isConnected) return;
    if (id && state && [0,1,3].includes(state.status)) {
      awaitingStart = state.status === 3;
      notice.textContent = state.status === 1 ? (state.active ? labels.uncertain : <?=pctJ('Partial check not started')?>) :
        (state.status === 3 ? <?=pctJ('Native start accepted, awaiting confirmation')?> : <?=pctJ('Start confirmed')?>);
      id = '';
    } else if (id && ++attempts>=12) {
      notice.textContent = <?=pctJ('Start unconfirmed. Check array status before retrying.')?>;
      id = '';
    }
    if (!state || !Object.prototype.hasOwnProperty.call(labels,state.state)) {
      paint({state:'unknown'});
    } else if (state.state === 'idle' && id) {
      paint({state:'pending',checked:state.checked});
    } else {
      if (awaitingStart && !['unknown','pending'].includes(state.state)) {
        notice.textContent = '';
        awaitingStart = false;
      }
      paint(state);
      if (state.state === 'idle' && !document.querySelector('.pct-assist-dialog[open]')) {
        timer = setTimeout(()=>{if (form.isConnected && !document.querySelector('.pct-assist-dialog[open]')) location.reload(); else monitor();},2500);
        return;
      }
    }
    timer = setTimeout(monitor,id ? 1500 : 10000);
  }
  form.pctMonitor = monitor;
  refresh.onclick = monitor;
  window.addEventListener('pagehide',()=>{clearTimeout(timer); if (controller) controller.abort();},{once:true});
  window.addEventListener('pageshow',e=>{if (e.persisted) location.reload();});

  window.submitPartialCheck = function(form) {
    if (pending || !checkStartEnd(form,true)) return false;
    const request = pctRangeRequest(form);
    const range = pctRangeValues(form);
    if (!request || !range) return false;
    const snapshot = JSON.stringify(request);
    if (range.correct && approved !== snapshot) {
      if (dialog.hasAttribute('open')) return false;
      proposal = snapshot;
      dialog.querySelector('#pct-confirm-text').textContent =
        <?=pctJ('Start point for check')?>+' · '+range.start+'\n'+form.querySelector('.pct-range-preview').textContent+
        '\n'+<?=pctJ('Requested size')?>+' · '+((range.end-range.aligned)*512).toLocaleString()+' B\n'+
        <?=pctJ('Monitor interval')?>+' · '+interval+' min';
      const close = openDialog(dialog,button);
      dialog.querySelector('[data-confirm]').onclick = () => {
        close();
        approved = proposal;
        try { button.click(); } finally { approved = null; }
      };
      return false;
    }
    request.expectedSectors = totalSectors;
    request.requestId = Array.from(crypto.getRandomValues(new Uint8Array(16)), v=>v.toString(16).padStart(2,'0')).join('');
    form.elements['#arg[2]'].value = JSON.stringify(request);
    pending = true;
    pctProblemReady = false;
    notice.textContent = <?=pctJ('Awaiting operation confirmation')?>;
    setTimeout(()=>{
      for (const control of form.querySelectorAll('select,input[type=text],#Apply')) control.disabled = true;
      id = request.requestId;
      monitor();
    },0);
    return true;
  };
})();
</script>
