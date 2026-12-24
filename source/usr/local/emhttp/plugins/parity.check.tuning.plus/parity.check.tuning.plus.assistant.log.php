<?php
// SPDX-License-Identifier: GPL-2.0-only
if (!defined('PARITY_TUNING_PLUS_PLUGIN')) return;
?>
<style>
#pct-assistant-log {width:min(980px,94vw); padding:clamp(14px,3vw,26px); text-align:start; overflow-wrap:anywhere;
  background:var(--pa-card); color:var(--pa-ink); font:14px/1.45 system-ui,sans-serif}
#pct-assistant-log * {box-sizing:border-box; min-width:0}
#pct-assistant-log [hidden] {display:none!important}
#pct-assistant-log .pl-controls {display:flex; flex-wrap:wrap; align-items:end; gap:8px; margin-block:10px}
#pct-assistant-log .pl-controls label {flex:1 1 130px; display:grid; gap:4px}
#pct-assistant-log .pl-controls :is(input,select) {width:100%; height:auto; min-height:40px; padding:6px 9px; margin:0; font:inherit;
  border:1px solid var(--pa-line); border-radius:8px; background:var(--pa-panel); color:inherit}
#pct-assistant-log [data-grid] {max-height:32vh; overflow:auto; overscroll-behavior:contain; border-block:1px solid var(--pa-line)}
#pct-assistant-log .pl-row {display:flex; flex-wrap:wrap; align-items:center; gap:8px; padding:10px}
#pct-assistant-log .pl-row:nth-child(odd) {background:#8091aa14}
#pct-assistant-log .pl-row:has(:checked) {background:var(--pa-tint); box-shadow:inset 0 -2px var(--pa-accent)}
#pct-assistant-log .pl-row label {display:flex; align-items:center; flex:1 1 150px; gap:10px; font-weight:650}
#pct-assistant-log .pl-row input {appearance:auto; width:20px; height:20px; margin:0; flex:none; accent-color:var(--pa-accent)}
#pct-assistant-log .pl-row span {flex:2 1 200px; font-variant-numeric:tabular-nums}
#pct-assistant-log button:disabled {opacity:.5; cursor:default}
#pct-assistant-log button[data-use] {background:var(--pa-action); color:white; border-color:var(--pa-action)}
#pct-assistant-log summary {cursor:pointer; padding-block:8px; font-weight:600}
#pct-assistant-log [data-summary] {font-weight:600; margin-block:8px}
#pct-assistant-log .pct-log-header {display:flex; flex-wrap:wrap; align-items:center; gap:8px}
#pct-assistant-log strong {flex:1 1 210px; font:600 18px/1.3 system-ui,sans-serif}
#pct-assistant-log button {max-width:100%; margin:0; min-height:40px; height:auto}
#pct-assistant-log button[aria-disabled=true] {opacity:.65; cursor:wait}
#pct-assistant-log [role=status] {margin:14px 0 0; font:14px/1.5 system-ui,sans-serif}
#pct-assistant-log [data-lines] {max-height:58vh; overflow:auto; overscroll-behavior:contain; margin-top:12px;
  background:var(--pa-panel); color:var(--pa-ink); border-radius:10px; text-align:left; font:13px/1.6 monospace; white-space:pre-wrap}
#pct-assistant-log [data-lines]:empty {display:none}
#pct-assistant-log [data-lines] div {padding:10px 14px; unicode-bidi:isolate}
#pct-assistant-log [data-lines] div:nth-child(even) {background:#8091aa14}
</style>
<dialog class="pct-assist-dialog" data-pa-theme="<?=$pctTheme?>" id="pct-assistant-log" dir="<?=pctLocaleDefinition()['rtl'] ? 'rtl' : 'ltr'?>"
        aria-modal="true" aria-labelledby="pct-log-title">
  <div class="pct-log-header">
    <strong id="pct-log-title"><?=pctH('Parity check entries from syslog')?></strong>
    <button type="button" data-close><?=pctH('Close')?></button>
    <button type="button" data-refresh><?=pctH('Refresh')?></button>
  </div>
  <div role="status"></div>
  <div data-analysis hidden>
    <div class="pl-controls">
      <label><?=pctH('Search entries')?><input type="search" data-search autocomplete="off"></label>
      <label><?=pctH('Parity disk')?><select data-disk><option value=""><?=pctH('All')?></option><option>P</option><option>Q</option></select></label>
      <label><?=pctH('Status')?><select data-state><option value=""><?=pctH('All')?></option><option value="incorrect"><?=pctH('Incorrect')?></option><option value="corrected"><?=pctH('Corrected')?></option></select></label>
      <label><?=pctH('Sort by')?><select data-order>
        <option value="new"><?=pctH('Newest first')?></option><option value="old"><?=pctH('Oldest first')?></option>
        <option value="asc"><?=pctH('Sectors')?> ↑</option><option value="desc"><?=pctH('Sectors')?> ↓</option>
        <option value="count"><?=pctH('Occurrences')?> ↓</option>
      </select></label>
    </div>
    <div class="pl-controls">
      <button type="button" data-all><?=pctH('Select visible')?></button>
      <button type="button" data-clear><?=pctH('Clear selection')?></button>
      <small><?=pctH('Nearby sectors up to 128 MiB apart are grouped together.')?></small>
    </div>
    <div data-grid role="group" aria-label="<?=pctH('Sectors')?>"></div>
    <div class="pl-controls">
      <label><?=pctH('Margin on each side')?><select data-margin>
        <option value="128">±128 MiB</option><option value="1024">±1 GiB</option>
        <option value="5120">±5 GiB</option><option value="10240">±10 GiB</option>
        <option value="custom"><?=pctH('Custom')?></option>
      </select></label>
      <label hidden><?=pctH('Custom')?> (MiB)<input type="text" dir="ltr" data-custom inputmode="numeric" value="128"></label>
      <button type="button" data-use disabled><?=pctH('Prepare range')?> · <?=pctH('Non-Correcting')?></button>
    </div>
    <div data-summary aria-live="polite"></div>
    <details><summary><?=pctH('Raw entries')?></summary>
      <div data-lines dir="ltr" tabindex="0" role="region" aria-labelledby="pct-log-title"></div>
    </details>
  </div>
</dialog>
<script>
(function(){
  const trigger = document.getElementById('showErrorSector');
  const panel = document.getElementById('pct-assistant-log');
  const lines = panel.querySelector('[data-lines]');
  const status = panel.querySelector('[role=status]');
  const refresh = panel.querySelector('[data-refresh]');
  const unavailable = <?=pctJ('Syslog is unavailable')?>;
  const find = key => panel.querySelector('[data-'+key+']');
  const selected = new Set();
  const grid = find('grid'), margin = find('margin'), custom = find('custom');
  const sectorMiB = 1024*1024/512;
  let current = null, records = [], visible = [], close;
  function resetResults() {
    records=[];
    visible=[];
    selected.clear();
    find('analysis').hidden=true;
    grid.replaceChildren();
    panel.querySelector('details').open=false;
    for (const select of panel.querySelectorAll('select')) select.selectedIndex=0;
    find('search').value='';
    custom.value='128';
    lines.replaceChildren();
    updateRange();
  }
  function parse(entry,index) {
    const match = entry.match(/\bkernel:\s+md:\s+recovery thread:\s+([PQ])\s+(incorrect|corrected),\s*sector=(\d+)(?=$|[\s,])/);
    const date = entry.match(/^(?:[A-Z][a-z]{2}\s+\d{1,2}(?:\s+\d\d:\d\d:\d\d)?|\d{4}-\d\d-\d\d(?:[T ]\d\d:\d\d:\d\d(?:\.\d+)?(?:Z|[+-]\d\d:\d\d)?)?)/);
    const sector = match && Number(match[3]);
    return {entry,index,date:date ? date[0] : '',sector:Number.isSafeInteger(sector) ? sector : null,
            disk:match && match[1],state:match && match[2]};
  }
  function inBounds(n) {
    return Number.isSafeInteger(totalSectors) && n >= 0 && n < totalSectors;
  }
  function eligible(n) {
    return pctProblemReady && !pctProblemActive && !noParity && inBounds(n)
        && !document.getElementById('parityProblemPlusPage').parityProblemPlusType.disabled;
  }
  function updateRange() {
    const manual = margin.value==='custom';
    custom.parentElement.hidden=!manual;
    const text = manual ? custom.value : margin.value;
    const pad = Number(text)*sectorMiB;
    const valid = /^\d+$/.test(text) && Number.isSafeInteger(pad) && pad>0;
    custom.setAttribute('aria-invalid',String(!valid));
    const enabled = valid && selected.size>0 && [...selected].every(eligible);
    find('use').disabled=!enabled;
    find('clear').disabled=!selected.size;
    let info = <?=pctJ('Selected sectors')?>+' · '+selected.size;
    if (!valid) info+=' · '+<?=pctJ('Invalid check range')?>;
    let range=null;
    if (enabled) {
      const unit = <?=PCT_PARTIAL_SECTOR_ALIGNMENT?>;
      const first = Math.max(0,Math.min(...selected)-pad);
      const last = Math.min(totalSectors,Math.max(...selected)+pad);
      range=[first-first%unit,Math.min(totalSectors,Math.ceil(last/unit)*unit)];
      info+=' · '+<?=pctJ('Range')?>+' · '+range[0]+' – '+range[1];
    }
    find('summary').textContent=info;
    return range;
  }
  function selectGroup(group) {
    for (const n of group) if (eligible(n)) selected.add(n);
    for (const box of grid.querySelectorAll('input')) box.checked=selected.has(Number(box.value));
    updateRange();
  }
  function draw(resetSelection) {
    if (resetSelection) selected.clear();
    const query=find('search').value.trim().toLowerCase();
    const disk=find('disk').value, state=find('state').value;
    const groups=new Map();
    lines.replaceChildren();
    for (const item of records) {
      if ((disk && disk!==item.disk) || (state && state!==item.state) || !item.entry.toLowerCase().includes(query)) continue;
      const raw=document.createElement('div');
      raw.textContent=item.entry;
      lines.append(raw);
      if (item.sector===null) continue;
      if (!groups.has(item.sector)) groups.set(item.sector,[]);
      groups.get(item.sector).push(item);
    }
    visible=[...groups.keys()].sort((a,b)=>a-b);
    const clusters=new Map();
    let cluster=[];
    for (const n of visible) {
      // Old drive sizes must not disable an otherwise selectable group.
      if (!inBounds(n)) continue;
      if (cluster.length && n-cluster[cluster.length-1]>128*sectorMiB) cluster=[];
      cluster.push(n);
      clusters.set(n,cluster);
    }
    const order=find('order').value;
    visible.sort((a,b)=>{
      const left=groups.get(a), right=groups.get(b);
      if (order==='asc' || order==='desc') return order==='asc' ? a-b : b-a;
      if (order==='count') return right.length-left.length;
      if (order==='old') return left[0].index-right[0].index;
      return right[right.length-1].index-left[left.length-1].index;
    });
    grid.replaceChildren();
    if (!visible.length) grid.textContent=<?=pctJ('No matching sectors')?>;
    for (const n of visible) {
      const hits=groups.get(n), latest=hits[hits.length-1], group=clusters.get(n);
      const row=document.createElement('div');
      row.className='pl-row';
      const label=document.createElement('label');
      const box=document.createElement('input');
      box.type='checkbox';
      box.value=String(n);
      box.disabled=!eligible(n);
      box.checked=selected.has(n);
      box.onchange=()=>{if (box.checked) selected.add(n); else selected.delete(n); updateRange();};
      const number=document.createElement('bdi');
      number.textContent=String(n);
      label.append(box,<?=pctJ('sector')?>+' ',number);
      const detail=document.createElement('span');
      const states=hits.map(hit=>hit.disk+' '+(hit.state==='corrected' ? <?=pctJ('Corrected')?> : <?=pctJ('Incorrect')?>));
      detail.textContent=[...new Set(states),latest.date,<?=pctJ('Occurrences')?>+' ×'+hits.length,
        inBounds(n) ? '' : <?=pctJ('Unavailable')?>].filter(Boolean).join(' · ');
      row.append(label,detail);
      if (group && group.length>1) {
        const choose=document.createElement('button');
        choose.type='button';
        choose.dataset.group=String(n);
        choose.textContent=<?=pctJ('Select group')?>+' ('+group.length+')';
        choose.title=group[0]+' – '+group[group.length-1];
        choose.disabled=box.disabled;
        choose.onclick=()=>selectGroup(group);
        row.append(choose);
      }
      const copy=document.createElement('button');
      copy.type='button';
      copy.dataset.copy=String(n);
      copy.textContent=<?=pctJ('Copy sector')?>;
      copy.setAttribute('aria-label',copy.textContent+' '+n);
      copy.onclick=async()=>{
        try {
          await navigator.clipboard.writeText(String(n));
          copy.textContent=<?=pctJ('Copied')?>;
        } catch (_) {
          const range=document.createRange();
          if (!row.isConnected) return;
          range.selectNodeContents(number);
          window.getSelection().removeAllRanges();
          window.getSelection().addRange(range);
          if (document.execCommand && document.execCommand('copy')) copy.textContent=<?=pctJ('Copied')?>;
        }
      };
      row.append(copy);
      grid.append(row);
    }
    find('all').disabled=!visible.some(eligible);
    grid.scrollTop=0;
    updateRange();
  }
  find('search').oninput=()=>draw(true);
  for (const key of ['disk','state']) find(key).onchange=()=>draw(true);
  find('order').onchange=()=>draw(false);
  find('clear').onclick=()=>{selected.clear(); selectGroup([]);};
  find('all').onclick=()=>selectGroup(visible);
  margin.onchange=custom.oninput=updateRange;
  find('use').onclick=()=>{
    const range=updateRange();
    if (!range) return;
    close();
    if (!window.pctPrepareRange(...range)) document.getElementById('pct-request').textContent=<?=pctJ('Invalid check range')?>;
  };
  function clearLog() {
    if (current) current.abort();
    current = null;
    resetResults();
    status.textContent = '';
    refresh.removeAttribute('aria-disabled');
  }
  // Both the native and fallback dialog remove "open" on dismissal.
  new MutationObserver(() => {
    if (!panel.hasAttribute('open')) clearLog();
  }).observe(panel,{attributeFilter:['open']});
  async function loadLog() {
    if (current || !panel.hasAttribute('open')) return;
    const controller = new AbortController();
    current = controller;
    const timeout = setTimeout(() => controller.abort(),10000);
    refresh.setAttribute('aria-disabled','true');
    resetResults();
    status.textContent = <?=pctJ('Waiting')?> + '…';
    try {
      const response = await fetch('/plugins/parity.check.tuning.plus/parity.check.tuning.plus.entries.php?format=json',
          {credentials:'same-origin',cache:'no-store',redirect:'error',signal:controller.signal});
      if (!response.ok) throw new Error();
      const data = await response.json();
      if (current !== controller || !panel.hasAttribute('open')) return;
      if (controller.signal.aborted || data.available !== true || !Array.isArray(data.entries)
          || !data.entries.every(entry => typeof entry === 'string')) throw new Error();
      const summary = data.entries.length ? String(data.entries.length) : <?=pctJ('No parity check entries found in syslog')?>;
      status.textContent = data.limited ? summary + ' · ' + <?=pctJ('Only recent entries are shown')?> : summary;
      records=data.entries.map(parse);
      // Retain only parsed sector, parity slot and message type after the dialog closes.
      document.getElementById('parityProblemPlusPage').pctMap.logs(records,data.limited);
      find('analysis').hidden=!records.length;
      draw(true);
      document.dispatchEvent(new CustomEvent('pct-sectors',{detail:visible.filter(inBounds).sort((a,b)=>a-b)}));
    } catch (_) {
      if (current === controller) {
        status.textContent = unavailable;
        document.getElementById('parityProblemPlusPage').pctMap.logs(null);
        document.dispatchEvent(new CustomEvent('pct-sectors',{detail:[]}));
      }
    } finally {
      clearTimeout(timeout);
      if (current === controller) {
        refresh.removeAttribute('aria-disabled');
        current = null;
      }
    }
  }
  trigger.onclick = () => {
    if (panel.hasAttribute('open')) return;
    clearLog();
    close=window.pctAssistantDialog(panel,trigger);
    loadLog();
  };
  refresh.onclick = loadLog;
})();
</script>
