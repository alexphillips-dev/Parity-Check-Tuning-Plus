<?php
// SPDX-License-Identifier: GPL-2.0-only
if (!defined('PARITY_TUNING_PLUS_PLUGIN')) return;
require_once __DIR__ . '/parity.check.tuning.plus.temperature.php';
require_once __DIR__ . '/parity.check.tuning.plus.insights.php';
require_once __DIR__ . '/parity.check.tuning.plus.report.history.php';
$pctLegacyRange = ($parityTuningPlusCfg['parityProblemPlusType'] ?? '') === 'sector'
    && (string)($parityTuningPlusCfg['parityProblemPlusStartSector'] ?? '') === '0'
    && (string)($parityTuningPlusCfg['parityProblemPlusEndSector'] ?? '') === '100'
    && (string)($parityTuningPlusCfg['parityProblemPlusCorrect'] ?? '') === '0';
$pctLayout = pctReportLayout();
[$pctRates, $pctSources] = pctAssistantRateSamples($parityTuningPlusSize, $pctLayout['key']);
?>
<style>
/* Current webGUI applies Theme--* on html. Older hosts expose only display.theme. */
[data-pa-theme] {
  --pa-panel:var(--mild-background-color,#f7f9f9); --pa-card:var(--background-color,#fff);
  --pa-ink:var(--text-color,#21252b); --pa-muted:#49535f; --pa-line:#ccd3da; --pa-track:#dbe2e7;
  --pa-accent:#057165; --pa-action:#05695f; --pa-note:#92400e; --pa-past:#6046a5;
  --pa-tint:#00867a13; --pa-pin:#aa4100; color-scheme:light;
}
html.Theme--azure [data-pa-theme], html:not([class*="Theme--"]) [data-pa-theme="azure"] {
  --pa-panel:#f3f6fa; --pa-card:#fff; --pa-ink:#183349; --pa-muted:#43576b; --pa-line:#bdcddc;
  --pa-track:#d6e2ed; --pa-accent:#00588f; --pa-action:#004e86; --pa-tint:#0072c616;
}
html.Theme--black [data-pa-theme], html.Theme--gray [data-pa-theme],
html:not([class*="Theme--"]) :is([data-pa-theme="black"],[data-pa-theme="gray"]) {
  --pa-panel:var(--mild-background-color,#252525); --pa-card:var(--background-color,#151515);
  --pa-ink:#f5f5f5; --pa-muted:#c6cbd1; --pa-line:#52575d; --pa-track:#484e54;
  --pa-accent:#66dac7; --pa-note:#ffc691; --pa-past:#c7b6ff; --pa-tint:#54d7bf1f;
  --pa-pin:#ffac64; color-scheme:dark;
}
html.Theme--gray [data-pa-theme], html:not([class*="Theme--"]) [data-pa-theme="gray"] {
  --pa-panel:#212f3d; --pa-card:#18232e; --pa-ink:#f1f6fa; --pa-muted:#c0d0df; --pa-line:#536577;
  --pa-track:#41576c; --pa-accent:#80caff; --pa-action:#075d93; --pa-tint:#80caff21;
}
#pct-workbench {max-width:980px; margin:0 auto; padding:10px 14px; box-sizing:border-box; text-align:start; line-height:1.5; overflow-wrap:anywhere; color:var(--pa-ink)}
#pct-workbench .pa-title, #pct-workbench .pa-log, #pct-workbench .pa-actions {display:flex; align-items:center; gap:10px 18px; flex-wrap:wrap; margin-block:16px}
#pct-workbench .pa-title {justify-content:space-between; margin-block:0 6px}
#pct-workbench .pa-title strong {font-size:1.24em; border-inline-start:4px solid var(--brand-orange,#e96120); padding-inline-start:12px}
#pct-workbench small {opacity:.78}
#pct-workbench :is(input,select) {max-width:100%; box-sizing:border-box}
#pct-workbench input[type=button], #pct-workbench input[type=submit] {white-space:normal; height:auto; min-height:34px; overflow-wrap:anywhere}
#pct-workbench .pa-facts {display:grid; grid-template-columns:repeat(4,minmax(0,1fr)); gap:14px; padding:16px; border-radius:12px; background:var(--pa-panel); color:var(--pa-muted); font-size:.94em}
#pct-workbench .pa-facts bdi {display:block; color:var(--pa-ink); font-size:1.18em; font-weight:600; font-variant-numeric:tabular-nums; margin-top:4px}
#pct-workbench .pa-preview {margin-block:18px 10px; padding:18px; border-radius:14px; background:var(--pa-panel); border:1px solid var(--pa-line); color:var(--pa-ink); text-align:start}
#pct-workbench .pa-preview p {color:inherit; text-align:start; margin:8px 0 12px; line-height:1.55}
#pct-workbench .pa-preview .pa-facts {background:var(--pa-card); color:var(--pa-muted); margin-top:12px}
#pct-workbench .pa-scale {color:var(--pa-muted); font-size:.9em; font-weight:600; margin-block:10px 6px}
#pct-workbench #pa-source {color:var(--pa-muted); margin:10px 0 0; font-size:.92em}
#pct-workbench :is(input[type=text],select):enabled, #pct-workbench select option {
  color:var(--pa-ink); background-color:var(--pa-card); border-color:var(--pa-line)
}
#pct-workbench :is(input[type=button],input[type=submit]):enabled {
  background:var(--pa-card); color:var(--pa-ink); border:1px solid var(--pa-line)
}
#pct-workbench #Apply:enabled {color:white; background:var(--pa-action); border-color:var(--pa-action)}
#pct-workbench :is(input[type=button],input[type=submit]):enabled:hover {box-shadow:0 0 0 2px var(--pa-accent)}
#pct-workbench .pa-preview .pa-caution {color:var(--pa-note); margin:14px 0 0}
#pct-workbench .pa-bar {height:10px; background:var(--pa-track); border-radius:8px; position:relative; overflow:hidden}
#pct-workbench .pa-bar i {display:block; position:absolute; height:100%; background:var(--pa-accent); border-radius:6px}
#pa-live progress {width:100%; height:12px; accent-color:var(--pa-accent); margin-bottom:12px}
#pa-live a {color:var(--pa-accent); text-decoration:underline}
#pa-live .pa-log {margin-bottom:0}
#pct-workbench .pa-bar .pa-prior {position:absolute; bottom:0; height:3px; min-width:3px; background:var(--pa-past)}
#pa-previous {color:var(--pa-past)}
#pa-pins b {position:absolute; width:2px; height:100%; background:var(--pa-pin)}
#pct-workbench .pa-axis {display:flex; justify-content:space-between; margin:4px 0 12px; font-size:.9em; color:var(--pa-muted)}
#pct-workbench .pa-actions {justify-content:center}
#pct-workbench .pa-presets {display:flex; flex-wrap:wrap; align-items:center; justify-content:center; gap:8px; margin-block:18px}
#pct-workbench .pa-presets small {text-align:center; flex-basis:100%}
#pct-workbench .pa-presets button {margin:0; min-height:36px; padding:6px 14px; cursor:pointer; border-radius:18px;
  color:var(--pa-ink); background:var(--pa-panel); border:1px solid var(--pa-line)}
#pct-workbench .pa-presets button:enabled:hover {border-color:var(--pa-accent)}
#pct-workbench .pa-presets button:disabled {opacity:.5; cursor:default}
#pct-workbench input[data-capacity] {width:24em; max-width:calc(100% - 4em); font-variant-numeric:tabular-nums}
#pct-workbench .pa-head, #pct-workbench #pa-advice {display:flex; align-items:center; flex-wrap:wrap; gap:10px; justify-content:space-between}
#pct-workbench #pa-mode, #pct-workbench #pa-precise {font-weight:400; color:var(--pa-muted)}
#pct-workbench #pa-grade {font-size:.92em; color:var(--pa-accent); border-radius:18px; padding:4px 12px; background:var(--pa-tint)}
#pct-workbench #pa-grade[data-short=true] {color:var(--pa-note); background:var(--pa-card)}
#pct-workbench #pa-advice {margin-top:12px; padding:12px 14px; color:var(--pa-note); border-inline-start:3px solid currentColor; background:var(--pa-card); border-radius:4px 10px 10px 4px}
#pct-workbench #pa-advice div[role=status] {flex:1 1 290px}
#pct-workbench #pa-advice small {color:var(--pa-muted); opacity:1}
#pct-workbench #pa-advice button {margin:0; max-width:100%; height:auto; min-height:36px; white-space:normal; overflow-wrap:anywhere;
  font:inherit; font-weight:600; letter-spacing:normal; text-transform:none;
  background:var(--pa-action); border:1px solid transparent; border-radius:18px; color:#fff; padding:8px 14px; cursor:pointer}
#pct-workbench #pa-advice button:hover {box-shadow:0 0 0 2px var(--pa-accent)}
#pct-workbench #pa-technical {margin-top:16px; padding-block:14px; border-top:1px solid var(--pa-line)}
#pct-workbench #pa-technical .pa-head {gap:4px 12px; margin-bottom:10px}
#pct-workbench .pct-range-preview {font-size:.92em; color:var(--pa-muted); font-variant-numeric:tabular-nums}
#pct-workbench #pa-samples {max-height:16em; overflow:auto}
#pct-workbench #pa-timing {margin:12px 0}
#pct-workbench .pa-primary {border-radius:12px; background:var(--pa-tint); padding:12px 16px; color:var(--pa-accent); margin-bottom:6px}
#pct-workbench .pa-timing-row, #pct-workbench #pa-samples div {display:grid; gap:6px 16px;
  grid-template-columns:repeat(3,minmax(0,1fr)); padding-top:8px; font-variant-numeric:tabular-nums; color:var(--pa-muted)}
#pct-workbench .pa-timing-row bdi {display:block; font-weight:600; color:var(--pa-ink); font-size:1.05em}
#pct-workbench #pa-samples div {grid-template-columns:1.5fr 1fr 1fr 1fr; padding-bottom:8px}
#pct-workbench #pa-samples div+div {border-top:1px solid var(--pa-line)}
#pct-workbench .pa-preview details p, #pct-workbench #pa-timing small {font-size:.92em; color:var(--pa-muted); opacity:1}
#pct-workbench .pa-preview details:last-of-type {padding-bottom:0}
@media(max-width:768px) {
  #pct-workbench #pa-samples div, #pct-workbench .pa-timing-row {grid-template-columns:repeat(2,minmax(0,1fr))}
  #pct-workbench .pa-timing-row div:first-child {grid-column:1/-1}
  #pct-workbench #pa-advice button {width:100%}
}
#pct-workbench details {padding:12px 0; border-top:1px solid var(--pa-line)}
#pct-workbench summary {cursor:pointer; font-weight:600}
#pct-workbench [hidden] {display:none !important}
#pct-workbench :focus-visible {outline:2px solid var(--brand-orange,#eb681f); outline-offset:3px}
@media(max-width:768px){
  #pct-workbench {padding:8px}
  #pct-workbench .pa-preview {padding:12px}
  #pct-workbench .pa-facts {grid-template-columns:repeat(2,minmax(0,1fr)); padding:12px}
}

.pct-assist-dialog {box-sizing:border-box; width:min(520px,94vw); max-height:90vh; border:0; border-radius:14px; padding:24px; background:var(--pa-card); color:var(--pa-ink); box-shadow:0 20px 65px #06142955; overflow:auto}
.pct-assist-dialog:not([open]) {display:none}
.pct-assist-dialog::backdrop {background:#06101fc2; backdrop-filter:blur(5px)}
.pct-assist-dialog.pct-legacy {position:fixed; inset:0; margin:auto; height:fit-content; z-index:100000; box-shadow:0 0 0 100vmax #06101fc2}
.pct-assist-dialog :is(strong,p,label,summary), #pct-workbench :is(strong,summary,dt,dd) {color:inherit}
.pct-assist-dialog button {border:1px solid var(--pa-line); background:var(--pa-panel); color:var(--pa-ink); border-radius:20px; padding:10px 16px; cursor:pointer; margin-block:4px; white-space:normal}
.pct-assist-dialog button[data-confirm] {background:#ac330e; color:white; border:1px solid #ac330e}
.pct-assist-dialog :focus-visible {outline:3px solid var(--pa-accent); outline-offset:2px}
#pct-confirm-text {white-space:pre-line; overflow-wrap:anywhere; line-height:1.65}
#pct-range-error:not(:empty) {border-inline-start:4px solid #eb681f; padding-inline:10px}
</style>
<dialog id="pct-confirm" class="pct-assist-dialog" data-pa-theme="<?=$pctTheme?>" aria-modal="true" aria-labelledby="pct-c-title" aria-describedby="pct-confirm-text"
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
  const sources = <?=json_encode($pctSources)?>;
  const basis = {
    matched:<?=pctJ('Full checks with matching size, layout and correction mode')?>,
    mode:<?=pctJ('Full checks with matching size and correction mode. Layout unknown.')?>,
    native:<?=pctJ('Approximate estimate from same-size Unraid checks. Correction mode unknown.')?>
  };
  const missing = <?=pctJ('Unavailable')?>;
  const bytes = n => {
    if (!n) return '0 B';
    const index = Math.min(5,Math.max(0,Math.floor(Math.log10(n)/3)));
    return Number((n/1000**index).toPrecision(4))+' '+['B','kB','MB','GB','TB','PB'][index];
  };
  const put = (key,text) => {form.querySelector('#pa-'+key).textContent = text;};
  const capacity = totalSectors > 0 && Number.isSafeInteger(totalSectors) ? bytes(totalSectors*512) : missing;
  put('size',capacity);
  const earlier = <?=json_encode(($pctLastAssistant['size'] ?? null) === $parityTuningPlusSize ?
    [$pctLastAssistant['startSector'], $pctLastAssistant['endSector']] : null)?>;
  form.pctShowPrevious=earlier=>{
    form.querySelector('.pa-prior')?.remove();
    put('previous','');
    form.pctPrevious=earlier;
    form.pctMap?.redraw();
    if (!earlier || totalSectors<=0) return;
    const marker = document.createElement('span');
    marker.className = 'pa-prior';
    marker.style.left = (100*earlier[0]/totalSectors)+'%';
    marker.style.width = (100*(earlier[1]-earlier[0])/totalSectors)+'%';
    marker.title = <?=pctJ('Last Assistant result')?>+' · '+earlier.join(' – ');
    form.querySelector('.pa-bar').append(marker);
    form.querySelector('#pa-previous').textContent = '▰ '+marker.title;
  };
  form.pctShowPrevious(earlier);
  let sectors = [];
  const duration = seconds => [Math.floor(seconds/3600),Math.floor(seconds/60)%60,seconds%60].map(n=>String(n).padStart(2,'0')).join(':');
  function plot(range) {
    const hits = form.querySelector('#pa-hits');
    const pins = form.querySelector('#pa-pins');
    pins.replaceChildren();
    hits.hidden = !sectors.length || !range;
    form.pctMap.preview(range);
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
  window.pctPrepareRange = (first,last,focus=true) => {
    if (pending || !pctProblemReady || pctProblemActive || !Number.isSafeInteger(first) ||
        !Number.isSafeInteger(last) || first<0 || last<=first || last>totalSectors) return false;
    delete form.pctRangeState;
    form.parityProblemPlusType.value = 'sector';
    form.parityProblemPlusStartSector.value = first;
    form.parityProblemPlusEndSector.value = last;
    form.parityProblemPlusCorrect.value = '0';
    const valid = setProblemType(form);
    if (focus) form.parityProblemPlusStartSector.focus();
    return valid;
  };
  const presets = [...form.querySelectorAll('button[data-gib]')];
  function presetStart() {
    const edge = form.pctRangeState?.edges[0];
    return !pending && pctProblemReady && !pctProblemActive && edge && !edge.invalid ? Number(edge.sector) : NaN;
  }
  const gibBytes = 1024**3;
  function preparePreset(preset) {
    if (!preset || preset.disabled) return;
    const first = presetStart();
    const end = first+Number(preset.dataset.gib)*2097152;
    if (!window.pctPrepareRange(first,end)) return;
    form.parityProblemPlusType.value = 'GiB';
    setProblemType(form);
    form.querySelector('#pa-EndCapacity').focus();
  }
  for (const preset of presets) preset.onclick = () => preparePreset(preset);

  const locale = <?=json_encode(str_replace('_','-',pctLocaleDefinition()['locale']))?>;
  const units = ['hour','minute','second'].map(unit=>
    new Intl.NumberFormat(locale,{style:'unit',unit,unitDisplay:'short'}));
  function scanTime(seconds) {
    if (seconds < 1) return <?=pctJ('Under 1 second')?>;
    const n = Math.ceil(seconds);
    return [Math.floor(n/3600),Math.floor(n/60)%60,n%60]
      .map((value,i)=>value ? units[i].format(value) : '').filter(Boolean).join(' ');
  }
  const fallback = interval*60;
  const recommendedLimit = 5*fallback;
  const legacy = <?=json_encode($pctLegacyRange)?>;
  const recommend = form.querySelector('#pa-recommend');
  const ten = presets.find(p=>p.dataset.gib === '10');
  const previousDefault = form.querySelector('#pa-default');
  previousDefault.onclick = () => preparePreset(ten);
  let suggestion = null;
  recommend.onclick = () => preparePreset(suggestion);
  function guidance(range,rate,seconds) {
    const old = legacy && range && !range.correct && range.start === 0 && range.end === 100;
    const short = rate && seconds < fallback && range.end < totalSectors;
    const grade = form.querySelector('#pa-grade');
    grade.hidden = !rate;
    if (rate) {
      grade.dataset.short = String(seconds < fallback);
      grade.textContent = seconds < 1 ? <?=pctJ('Very small range')?> :
        seconds < fallback ? <?=pctJ('Short range')?> :
        seconds <= recommendedLimit ? <?=pctJ('Recommended range')?> : <?=pctJ('Extended range')?>;
    }
    // Advice prepares a non-correcting run. Its estimate must use that mode's history.
    const target = speed.noncorrecting;
    suggestion = short && target && presets.find(p=>{
      const gib = Number(p.dataset.gib);
      const estimate = (gib*gibBytes+(range.start-range.aligned)*512)/target;
      return !p.disabled && (!old || gib >= 10) && gib*2097152 > range.end-range.start
        && estimate >= fallback && estimate <= recommendedLimit;
    });

    previousDefault.hidden = !old || ten.disabled || suggestion === ten;
    recommend.hidden = !suggestion;
    if (suggestion) recommend.querySelector('bdi').textContent = suggestion.textContent;
    form.querySelector('#pa-legacy').hidden = !old;
    form.querySelector('#pa-short').hidden = !short;
    if (short) put('short',seconds < 1 ?
      <?=pctJ('This range may finish between one-second observations. The check may continue past your target.')?> :
      <?=pctJ('This range is shorter than the fallback monitor interval. Check the live monitoring status.')?>);
    form.querySelector('#pa-advice-note').hidden = !suggestion && previousDefault.hidden;
    form.querySelector('#pa-advice').hidden = !short && !old;
  }
  let lastSource = null;
  function timing(range,rate,seconds,source,size) {
    form.querySelector('#pa-timing').hidden = form.querySelector('#pa-calculation').hidden =
      form.querySelector('#pa-advanced').hidden = !rate;
    const precise = form.querySelector('#pa-precise');
    precise.hidden = !rate || seconds >= 1;
    if (!precise.hidden) {
      const ms = seconds*1000;
      precise.textContent = (ms < .001 ? '<0.001' : Number(ms.toPrecision(3)))+' ms';
    }
    if (lastSource !== source) {
      lastSource = source;
      const rows = form.querySelector('#pa-samples');
      rows.replaceChildren();
      for (const check of source?.checks || []) {
        const row = document.createElement('div');
        for (const label of [check.date,duration(check.runtime),bytes(check.speed)+'/s',<?=pctJ('Errors')?>+' '+check.errors]) {
          const cell = document.createElement('bdi');
          cell.textContent = label;
          row.append(cell);
        }
        rows.append(row);
      }
    }
    form.querySelector('#pa-monitor-note').hidden = !!rate;
    if (!rate) return;
    const remaining = (totalSectors-range.end)*512;
    for (const [name,delay] of [['fast',1],['slow',fallback]]) {
      const extra = Math.min(remaining,rate*delay);
      const first = scanTime(seconds);
      const last = seconds+extra/rate;
      const end = scanTime(seconds < 1 && last >= 1 ? Math.round(last) : last);
      put(name+'-time',first === end || seconds < 1 ? '≈ '+end : first+' – '+end);
      put(name+'-extra','+ '+bytes(extra));
      put(name+'-total',size%gibBytes === 0 ? Number(((size+extra)/gibBytes).toPrecision(4))+' GiB' : bytes(size+extra));
    }
  }
  form.pctPreview = range => {
    for (const preset of presets) preset.disabled = !(presetStart()+Number(preset.dataset.gib)*2097152 <= totalSectors);
    form.querySelector('#pa-technical').hidden = !range;
    plot(range);
    const bar = form.querySelector('.pa-bar i');
    const width = range ? (range.end-range.aligned)*100/totalSectors : 0;
    const start = range ? range.aligned*100/totalSectors : 0;
    bar.style.width = width ? 'max(3px,'+width+'%)' : '0';
    bar.style.left = 'min('+start+'%,calc(100% - 3px))';
    const size = range && (range.end-range.aligned)*512;
    const mode = range && (range.correct ? 'correcting' : 'noncorrecting');
    const rate = range && speed[mode];
    const seconds = rate ? size/rate : 0;
    const coverage = width < 0.001 ? '<0.001%' : width > 99.999 && range.end-range.aligned < totalSectors ? '>99.999%' :
      Number(width.toFixed(3))+'%';
    const source = sources[mode];
    const alignment = form.querySelector('#pa-alignment');
    alignment.hidden = !range || range.start === range.aligned;
    if (!alignment.hidden) alignment.textContent = <?=pctJ('Start point for check')?>+' · '+range.start+
      ' → '+<?=pctJ('Aligned start sector')?>+' · '+range.aligned;
    put('mode',range ? ' · '+(range.correct ? <?=pctJ('Correcting')?> : <?=pctJ('Non-Correcting')?>) : '');
    guidance(range,rate,seconds);
    const note = form.querySelector('#pa-source');
    note.hidden = !range;
    note.textContent = source ? <?=pctJ('Checks used')?>+' · '+source.count+' · '+basis[source.group] :
      <?=pctJ('No compatible full parity checks found. History needs a successful check with matching size and recorded runtime.')?>;
    const selected = size && size%gibBytes === 0 ? (size/gibBytes)+' GiB' : bytes(size);
    put('span',range ? selected+' / '+bytes(totalSectors*512) : '—');
    put('coverage',width ? coverage : '—');
    put('speed',rate ? bytes(rate)+'/s' : missing);
    put('estimate',seconds ? scanTime(seconds) : missing);
    timing(range,rate,seconds,source,size);
    button.value = range && range.correct ? <?=pctJ('Start correcting check')?> : <?=pctJ('Start partial check')?>;
  };
  let pending = false, approved = null, proposal = null;

  function openDialog(panel, trigger, dismiss) {
    const first = panel.querySelector('[data-close]');
    const contain = event => { if (!panel.contains(event.target)) first.focus(); };
    let backdrop;
    const close = () => {
      backdrop?.remove();
      document.removeEventListener('focusin', contain);
      if (typeof panel.close === 'function' && !panel.classList.contains('pct-legacy')) panel.close();
      else panel.removeAttribute('open');
      if (dismiss) dismiss();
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
      backdrop=document.createElement('div');
      backdrop.style.cssText='position:fixed;inset:0;z-index:99999;touch-action:none';
      backdrop.setAttribute('aria-hidden','true');
      document.body.append(backdrop,panel);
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
    const sameSize = Number.isSafeInteger(state.size) && state.size > 0 && state.size === totalSectors;
    const tracking = ['running','paused','reached','stopping','retry'].includes(state.state);
    const sample = state.details;
    const d = sameSize && tracking && sample && [sample.id,sample.start,sample.end,sample.position].every(Number.isSafeInteger)
      && sample.id > 0 && typeof sample.correct === 'boolean' && sample.start >= 0
      && sample.start % <?=PCT_PARTIAL_SECTOR_ALIGNMENT?> === 0 && sample.start < sample.end && sample.end <= totalSectors
      && sample.position > 0 && sample.position >= sample.start && sample.position <= totalSectors ? sample : null;
    const label = tracking && !d ? labels.unknown : labels[state.state] || labels.unknown;
    put('size',sameSize ? capacity : missing);
    put('stage', label);
    put('state',label);
    put('updated',<?=pctJ('Server time')?>+' · '+(state.checked || missing));
    form.pctMap.live(d);
    form.querySelector('#pa-metrics').hidden = !d;
    const progress = form.querySelector('#pa-progress');
    if (!d) {
      previous = null;
      progress.removeAttribute('value');
      for (const key of ['position','watch','observed','elapsed','errors','rate']) put(key,'');
      return;
    }
    put('watch',state.state === 'running' ? (d.fast === true ? <?=pctJ('Endpoint watch')?>+' · 1 s' :
      <?=pctJ('Fallback monitor')?>+' · '+interval+' '+<?=pctJ('min')?>) : '');
    const done = d.position-d.start;
    const percent = d.position >= d.end ? 100 : Math.min(99.9,done*100/(d.end-d.start));
    progress.value = percent;
    put('position',(d.correct ? <?=pctJ('Correcting')?> : <?=pctJ('Non-Correcting')?>)+' · '+
      <?=pctJ('Sectors')?>+' '+d.start+' – '+d.end+' · '+<?=pctJ('Last observed sector')?>+' '+d.position+' · '+percent.toFixed(1)+'%');
    put('observed',bytes(done*512));
    put('elapsed',Number.isSafeInteger(d.elapsed) && d.elapsed >= 0 ? duration(d.elapsed) : missing);
    put('errors',Number.isSafeInteger(d.errors) && d.errors >= 0 ? d.errors : missing);
    const now = performance.now();
    const rate = state.state === 'running' && previous && previous.id === d.id && previous.start === d.start
        && previous.end === d.end && previous.correct === d.correct && now-previous.at>=1000 &&
        d.position >= previous.position ? (d.position-previous.position)*512000/(now-previous.at) : null;
    put('rate',rate === null ? missing : bytes(rate)+'/s');
    previous = state.state === 'running' ? {at:now,id:d.id,start:d.start,end:d.end,correct:d.correct,position:d.position} : null;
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
      notice.textContent = state.status === 1 ? (state.state === 'uncertain' ? labels.uncertain : <?=pctJ('Partial check not started')?>) :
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
    if (pending || document.querySelector('.pct-assist-dialog[open]') || !checkStartEnd(form,true)) return false;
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
        <?=pctJ('Monitor interval')?>+' · '+interval+' '+<?=pctJ('min')?>;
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
    for (const preset of [...presets,recommend,previousDefault]) preset.disabled = true;
    pctProblemReady = false;
    notice.textContent = <?=pctJ('Awaiting operation confirmation')?>;
    setTimeout(()=>{
      for (const control of form.querySelectorAll('select,input[type=text],#Apply')) {
        if (!control.closest('#pm-map')) control.disabled = true;
      }
      id = request.requestId;
      monitor();
    },0);
    return true;
  };
})();
</script>
