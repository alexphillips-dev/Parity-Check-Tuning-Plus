<?php
// SPDX-License-Identifier: GPL-2.0-only
if (!defined('PARITY_TUNING_PLUS_PLUGIN')) return;
?>
<style>
#pm-map {
  --pm-on:var(--pa-accent); --pm-off:var(--pa-track); --pm-ring:var(--pa-ink);
  color:var(--pa-ink); background:var(--pa-card); padding:14px; border:1px solid var(--pa-line);
  border-radius:12px; box-sizing:border-box; min-width:0; text-align:start; line-height:1.5;
  overflow-wrap:anywhere; font-variant-numeric:tabular-nums;
}
#pm-dialog {width:min(1440px,96vw); max-width:96vw; padding:12px; box-sizing:border-box}
#pm-dialog #pm-grid {max-height:55vh}
#pm-map .pm-tools {display:flex; flex-wrap:wrap; align-items:center; gap:6px; margin:10px 0}
#pm-map .pm-tools :is(button,input,select) {font:inherit; letter-spacing:normal; text-transform:none; padding:6px 10px;
  margin:0; min-width:0; max-width:100%; min-height:34px; height:auto; box-sizing:border-box;
  color:var(--pa-ink); border:1px solid var(--pa-line); background:var(--pa-panel); border-radius:9px; white-space:normal}
#pm-map .pm-tools button {cursor:pointer}
#pm-map .pm-tools button:enabled:hover {border-color:var(--pa-accent)}
#pm-map .pm-tools button:disabled {opacity:.55; cursor:default}
#pm-map #pm-expand {margin-inline-start:auto}
#pm-map #pm-prepare:enabled {background:var(--pa-action); color:white}
#pm-map #pm-jump {width:12em}
#pm-map #pm-error {color:var(--pa-note)}
#pm-grid {user-select:none; touch-action:pan-y}
#pm-map .pm-tile.pm-brush {box-shadow:0 0 0 2px var(--pa-pin)}
#pm-map .pm-tile .pm-handle {position:absolute; top:0; bottom:0; width:35%; cursor:ew-resize; touch-action:none; border-radius:3px}
#pm-map .pm-tile [data-edge=start] {left:0; border-left:4px solid var(--pm-ring)}
#pm-map .pm-tile [data-edge=end] {right:0; border-right:4px solid var(--pm-ring)}
#pm-map [hidden] {display:none!important}
#pm-map :focus-visible {outline:2px solid var(--pm-ring); outline-offset:2px}
#pm-map .pm-line {display:flex; flex-wrap:wrap; gap:6px 14px; align-items:center; justify-content:space-between}
#pm-title {font-size:1.08em; font-weight:700}
#pm-map .pm-sub {color:var(--pa-muted); font-size:.93em; margin:6px 0}
#pm-map .pm-key {display:flex; align-items:center; flex-wrap:wrap; gap:5px 14px; font-size:.91em; margin:10px 0; color:var(--pa-muted)}
#pm-map .pm-key span {display:inline-flex; gap:6px; align-items:center}
#pm-map :where(.pm-tile,.pm-key i) {background:var(--pm-off)}
#pm-map .pm-tile, #pm-map .pm-key i {
  display:block; position:relative; box-sizing:border-box; border:0;
  border-radius:4px; box-shadow:none; margin:0; padding:0; min-width:0; min-height:0;
}
#pm-map .pm-key i {width:14px; height:14px; flex:none}
#pm-map .pm-tile {width:100%; height:clamp(24px,2.2vw,28px); cursor:crosshair}
#pm-map .pm-on {background:var(--pm-on)}
/* Keep the native mobile button hover fill from changing the sector meaning. */
#pm-map .pm-tile:is(:hover,:active) {background-color:var(--pm-off)!important; outline:2px solid var(--pm-ring)}
#pm-map .pm-tile.pm-on:is(:hover,:active) {background-color:var(--pm-on)!important}
#pm-map .pm-edge {background:repeating-linear-gradient(135deg,var(--pm-on) 0 4px,var(--pm-off) 4px 8px)}
#pm-map .pm-aligned {background:repeating-linear-gradient(45deg,#337aca 0 4px,#9dcdfc 4px 7px)}
#pm-map .pm-aligned-edge {border-top:4px solid #458be6}
#pm-map .pm-past::before {content:''; position:absolute; inset:auto 1px 1px; height:4px; background:var(--pa-past); border-radius:3px; box-shadow:0 0 0 1px var(--pa-card)}
#pm-map .pm-tile em, #pm-map .pm-key em {display:grid; place-items:center; width:14px; height:14px; font:bold 11px/1 sans-serif;
  color:#fff; background:#b42b3c; border-radius:50%; box-shadow:0 0 0 1px white}
#pm-map em.pm-corrected {background:#ffac42; color:#322009; border-radius:3px}
#pm-map .pm-tile em {position:absolute; top:48%; left:50%; transform:translate(-50%,-50%); pointer-events:none}
#pm-map .pm-tile em.pm-both {width:20px; border-radius:4px; background:linear-gradient(90deg,#ac2230 50%,#9f5200 50%)}
#pm-map .pm-done {background:repeating-linear-gradient(45deg,#0b8d72 0 5px,#67ddbd 5px 7px)}
#pm-map .pm-extra {background:repeating-linear-gradient(135deg,#a94a14 0 4px,#ffb379 4px 8px)}
#pm-map .pm-tile .pm-boundary {position:absolute; top:0; bottom:0; width:0; pointer-events:none}
#pm-map .pm-key i.pm-target, #pm-map .pm-target {border-right:3px dashed var(--pm-ring)}
#pm-map .pm-key i.pm-now, #pm-map .pm-now {border-left:4px solid #ffcb32; box-shadow:-1px 0 #483908}
#pm-map .pm-tile.pm-sample::after {content:'◆'; position:absolute; left:0; top:0; color:#792891; text-shadow:0 0 2px white; font:12px/1 sans-serif}
#pm-map .pm-tile[tabindex="0"] {outline:2px solid var(--pm-ring); outline-offset:1px}
#pm-grid {display:grid; gap:5px; align-items:center; padding:4px; margin:10px 0; max-height:46vh; overflow:auto; scrollbar-gutter:stable}
#pm-grid .pm-axis {text-align:right; font: .82em monospace; color:var(--pa-muted); padding-right:4px}
#pm-grid.pm-narrow .pm-axis {grid-column:1/-1; text-align:left; padding-top:4px}
#pm-info {padding:10px 12px; border-inline-start:3px solid var(--pa-accent); border-radius:4px; background:var(--pa-panel)}
#pm-info bdi {font-family:monospace; font-weight:600}
@media(max-width:650px) {
  #pm-map {padding:10px}
  #pm-map .pm-tile {height:25px}
  #pm-grid {gap:4px}
  #pm-grid .pm-axis {font-size:.76em}
}
</style>
<dialog id="pm-dialog" class="pct-assist-dialog" data-pa-theme="<?=$pctTheme?>" aria-modal="true" aria-label="<?=pctH('Array sector map')?>" dir="<?=pctLocaleDefinition()['rtl'] ? 'rtl' : 'ltr'?>">
  <button type="button" data-close><?=pctH('Close')?></button>
</dialog>
<section id="pm-map" aria-labelledby="pm-title" hidden>
  <div class="pm-line">
    <span id="pm-title"><?=pctH('Array sector map')?></span>
    <span><?=pctH('Sectors per block')?> · <bdi id="pm-scale"></bdi></span>
  </div>
  <div class="pm-tools">
    <button type="button" id="pm-in" aria-label="<?=pctH('Zoom in')?>">＋</button>
    <button type="button" id="pm-out" aria-label="<?=pctH('Zoom out')?>">−</button>
    <button type="button" id="pm-fit"><?=pctH('Fit selection')?></button>
    <button type="button" id="pm-full"><?=pctH('Full array')?></button>
    <button type="button" id="pm-reset"><?=pctH('Reset view')?></button>
    <button type="button" id="pm-expand" aria-haspopup="dialog"><?=pctH('Expand map')?></button>
  </div>
  <div class="pm-line pm-sub">
    <span><?=pctH('Visible sectors')?> · <bdi id="pm-window" dir="ltr"></bdi></span>
    <span><?=pctH('Selected sectors')?> · <bdi id="pm-count"></bdi></span>
  </div>
  <div class="pm-key">
    <span><i class="pm-on"></i><?=pctH('Selected sectors')?></span>
    <span><i></i><?=pctH('Outside selection')?></span>
    <span id="pm-mixed" hidden><i class="pm-edge"></i><?=pctH('Partly selected')?></span>
    <span id="pm-align-key" hidden><i class="pm-aligned"></i><?=pctH('Start alignment')?></span>
    <span id="pm-past-key" hidden><i class="pm-past"></i><?=pctH('Last Assistant result')?></span>
    <span id="pm-incorrect-key" hidden><em>!</em><?=pctH('Incorrect')?></span>
    <span id="pm-corrected-key" hidden><em class="pm-corrected">✓</em><?=pctH('Corrected')?></span>
  </div>
  <div id="pm-live" hidden>
    <div class="pm-key">
      <span><i class="pm-done"></i><?=pctH('Observed traversal')?></span>
      <span><i class="pm-target"></i><?=pctH('Requested end sector')?></span>
      <span><i class="pm-now"></i><?=pctH('Last observed sector')?></span>
      <span><i class="pm-extra"></i><?=pctH('Observed overrun')?></span>
      <span id="pm-sample-key" hidden>◆ <?=pctH('Historical log entries')?></span>
    </div>
    <div id="pm-progress"></div>
  </div>
  <div class="pm-tools">
    <span id="pm-log" class="pm-sub"></span>
    <button type="button" id="pm-load"><?=pctH('Show Sector Numbers')?></button>
  </div>
  <div class="pm-tools">
    <input id="pm-jump" type="text" inputmode="numeric" dir="ltr" maxlength="16" aria-label="<?=pctH('Sector number')?>" autocomplete="off">
    <button id="pm-go" type="button"><?=pctH('Jump to sector')?></button>
    <button id="pm-prev" type="button"><?=pctH('Previous reported sector')?></button>
    <button id="pm-next" type="button"><?=pctH('Next reported sector')?></button>
  </div>
  <div role="alert" id="pm-error"></div>
  <div id="pm-grid" dir="ltr" role="group" aria-labelledby="pm-title"></div>
  <div id="pm-info" role="status"></div>
  <div id="pm-edit">
    <div class="pm-tools">
      <button type="button" id="pm-start"><?=pctH('Set start')?></button>
      <button type="button" id="pm-end"><?=pctH('Set end')?></button>
      <label><?=pctH('Margin on each side')?> <select id="pm-margin">
        <option value="0">0</option><option value="1">1 MiB</option>
        <option value="128" selected>128 MiB</option><option value="1024">1 GiB</option>
      </select></label>
      <button type="button" id="pm-prepare"><?=pctH('Prepare range')?> · <?=pctH('Non-Correcting')?></button>
    </div>
    <div class="pm-sub"><?=pctH('Drag across blocks, move a boundary or use Shift and arrow keys. Prepare range adds the margin around the inspected block. Map edits turn corrections off.')?></div>
  </div>
  <div class="pm-sub"><?=pctH('Blocks represent logical sectors of 512 bytes. The map cannot determine disk health.')?></div>
</section>
<script>
(function(){
  const form = document.getElementById('parityProblemPlusPage');
  const root = document.getElementById('pm-map');
  const el = id => root.querySelector('#pm-'+id);
  let slot = form.querySelector('#pa-map-slot');
  const liveSlot=form.querySelector('#pa-live-map');
  let live=null, follow=true;
  const technical = form.querySelector('#pa-technical');
  const panel = document.getElementById('pm-dialog');
  let closePanel=null, keepView=false, drag=null, anchor=null;
  slot.append(root);
  const grid = el('grid');
  const unit = <?=PCT_PARTIAL_SECTOR_ALIGNMENT?>;
  const number = new Intl.NumberFormat(<?=json_encode(str_replace('_','-',pctLocaleDefinition()['locale']))?>);
  const fmt = n => number.format(n);
  // All internal ranges use an exclusive end. Cell labels show included sector numbers.
  const span = (a,b) => b===a+1 ? fmt(a) : fmt(a)+' – '+fmt(b-1);
  const selected = <?=pctJ('Selected sectors')?>;
  const outside = <?=pctJ('Outside selection')?>;
  const mixed = <?=pctJ('Partly selected')?>;
  let range=null, left=0, right=0, cursor=0, step=1, columns=1, tiles=[];
  let messages=null, limited=false;
  const alignedLabel=<?=pctJ('Start alignment')?>;
  const previousLabel=<?=pctJ('Last Assistant result')?>;
  const logLabel=<?=pctJ('Historical log entries')?>;
  const logType=hit=>hit.disk+' '+(hit.state==='incorrect' ? <?=pctJ('Incorrect')?> : <?=pctJ('Corrected')?>);
  function updateLogs(records,truncated=false) {
    messages=records && [];
    limited=!!truncated;
    for (const {sector,disk,state} of records || []) {
      if (Number.isSafeInteger(sector) && sector>=0 && sector<totalSectors &&
          (disk==='P' || disk==='Q') && (state==='incorrect' || state==='corrected')) messages.push({sector,disk,state});
    }
    if (messages) messages.sort((a,b)=>a.sector-b.sector);
    draw();
  }
  function fit() {
    const length=range.end-range.aligned;
    left=Math.max(0,range.aligned-length);
    right=Math.min(totalSectors,Math.max(range.end+length,live?.position || 0));
    cursor=range.start;
  }
  function editable() {
    return !live && pctProblemReady && !pctProblemActive && !noParity && !form.parityProblemPlusType.disabled;
  }
  function describe(cell) {
    const group=cell.a-cell.a%unit;
    const details=[
      (cell.b-cell.a===1 ? <?=pctJ('Sector number')?> : <?=pctJ('Sectors')?>)+' '+span(cell.a,cell.b), cell.label,
      <?=pctJ('Byte offset')?>+' '+fmt(BigInt(cell.a)*512n)+' B',
      <?=pctJ('Block size')?>+' '+fmt(BigInt(cell.b-cell.a)*512n)+' B',
      ...(cell.b<=group+unit ? [<?=pctJ('Alignment group')?>+' '+span(group,Math.min(totalSectors,group+unit))] : []),
      range.correct ? <?=pctJ('Correcting')?> : <?=pctJ('Non-Correcting')?>
    ];
    if (cell.align) details.push(alignedLabel+' '+span(range.aligned,range.start));
    if (cell.past) details.push(previousLabel+' '+span(...form.pctPrevious));
    if (live) {
      if (cell.done) details.push(<?=pctJ('Observed traversal')?>+' '+span(Math.max(cell.a,range.aligned),Math.min(cell.b,live.position,range.end)));
      if (cell.extra) details.push(<?=pctJ('Observed overrun')?>+' '+span(Math.max(cell.a,range.end),Math.min(cell.b,live.position)));
      if (cell.sample.length) details.push(logLabel+' · '+cell.sample.map(fmt).join(', '));
    }
    if (messages) {
      details.push(logLabel+' ×'+cell.hits.length);
      details.push(...new Set(cell.hits.map(logType)));
      if (cell.hits.length && cell.b-cell.a>1) {
        const positions=[...new Set(cell.hits.map(hit=>hit.sector))];
        details.push(positions.slice(0,5).map(fmt).join(', ')+(positions.length>5?' …':''));
      }
    }
    return details;
  }
  function inspect(index, focus=false) {
    const cell=tiles[index];
    if (!cell) return;
    const prior=grid.querySelector('[tabindex="0"]');
    if (prior) prior.tabIndex=-1;
    cell.node.tabIndex=0;
    if (cursor<cell.a || cursor>=cell.b) cursor=cell.a;
    el('start').disabled=cell.a>=range.end;
    el('end').disabled=cell.b<=range.start;

    const title=document.createElement('bdi');
    const [label,...detail]=describe(cell);
    title.textContent=label;
    el('info').replaceChildren(title,document.createElement('br'),detail.join(' · '));
    if (focus) cell.node.focus();
  }
  function decorateLive(cell) {
    const {node,a,b}=cell;
    cell.done=a<Math.min(live.position,range.end) && b>range.aligned;
    cell.extra=live.position>range.end && b>range.end && a<live.position;
    cell.sample=live.sectors.filter(n=>n>=a && n<b);
    if (cell.sample.length) node.classList.add('pm-sample');
    // Clip observed spans within grouped blocks, including an overrun shorter than a cell.
    for (const [name,start,end] of [['done',range.aligned,Math.min(live.position,range.end)],['extra',range.end,live.position]]) {
      const from=Math.max(a,start), to=Math.min(b,end);
      if (from>=to) continue;
      const band=document.createElement('span');
      band.className='pm-'+name;
      band.style.cssText='position:absolute;inset:25% auto 25% '+(100*(from-a)/(b-a))+'%;width:'+(100*(to-from)/(b-a))+'%;pointer-events:none';
      node.prepend(band);
    }
    for (const [name,n] of [['target',range.end],['now',live.position]]) {
      if (n<a || n>b || (n===b && b!==right)) continue;
      const edge=document.createElement('span');
      edge.className='pm-boundary pm-'+name;
      edge.style.left='clamp(0px,'+(100*(n-a)/(b-a))+'%,calc(100% - 4px))';
      node.append(edge);
    }
  }
  function updateLive(state) {
    const d=state.details;
    slot=liveSlot;
    if (!d || !['running','paused','reached','stopping','retry'].includes(state.state)
        || state.size!==totalSectors || !Number.isSafeInteger(totalSectors)
        || ![d.id,d.start,d.end,d.position].every(Number.isSafeInteger) || d.id<=0 || typeof d.correct!=='boolean'
        || d.start<0 || d.start%unit || d.start>=d.end || d.end>totalSectors || d.position<d.start || d.position>totalSectors) {
      if (closePanel) closePanel();
      root.hidden=true;
      range=live=null;
      tiles=[];
      return;
    }
    const changed=!live || live.id!==d.id || live.start!==d.start || live.end!==d.end || live.correct!==d.correct;
    const start=Number.isSafeInteger(d.requested) && d.requested>=d.start && d.requested-d.start<unit && d.requested<d.end ? d.requested : d.start;
    const sample=Array.isArray(d.sectors) ? d.sectors.slice(0,32).filter(n=>Number.isSafeInteger(n) && n>=start && n<d.end) : [];
    live={...d,sectors:sample};
    range={start,aligned:d.start,end:d.end,correct:d.correct};
    if (!closePanel && root.parentElement!==slot) slot.append(root);
    if (changed) {follow=true;fit();}
    if (follow && d.position>right) right=d.position;
    root.hidden=false;
    el('live').hidden=false;
    el('sample-key').hidden=!sample.length;
    el('progress').textContent=<?=pctJ('Requested end sector')?>+' '+fmt(d.end)+' · '+
      <?=pctJ('Last observed sector')?>+' '+fmt(d.position)+' · '+<?=pctJ('Observed overrun')?>+' '+
      fmt(Math.max(0,d.position-d.end))+' '+<?=pctJ('Sectors')?>;
    draw();
  }
  function draw() {
    if (!range || !root.getClientRects().length) return;
    const length=right-left;
    clearDrag();
    const limit=320;
    el('in').disabled=length<=1;
    el('out').disabled=length===totalSectors;
    el('edit').hidden=!editable();
    el('prev').disabled=el('next').disabled=!navigation().length;
    step=1;
    while (Math.ceil(length/step)>limit) step*=2;
    const count=Math.ceil(length/step);
    const narrow=grid.clientWidth<520;
    grid.classList.toggle('pm-narrow',narrow);
    const axisWidth=narrow ? 0 : 12+fmt(right-1).length*9;
    columns=Math.max(1,Math.min(count,20,Math.floor((grid.clientWidth-axisWidth-10)/30)));
    grid.style.gridTemplateColumns=(narrow?'':'max-content ')+'repeat('+columns+',minmax(0,1fr))';
    el('scale').textContent=fmt(step);
    el('window').textContent=span(left,right);
    el('count').textContent=fmt(range.end-range.start);
    const frag=document.createDocumentFragment();
    const hadFocus=grid.contains(document.activeElement);
    tiles=[];
    let partial=false, past=false, incorrect=false, corrected=false;
    const prior=form.pctPrevious;
    const byBlock=new Map();
    for (const hit of messages || []) {
      if (hit.sector<left || hit.sector>=right) continue;
      const i=Math.floor((hit.sector-left)/step);
      if (!byBlock.has(i)) byBlock.set(i,[]);
      byBlock.get(i).push(hit);
    }
    for (let i=0;i<count;i++) {
      const a=left+i*step, b=Math.min(right,a+step);
      if (i%columns===0) {
        const axis=document.createElement('span');
        axis.className='pm-axis';
        axis.textContent=fmt(a);
        frag.append(axis);
      }
      const node=document.createElement('button');
      node.type='button';
      node.tabIndex=-1;
      node.dataset.index=i;
      const included=Math.max(0,Math.min(range.end,b)-Math.max(range.start,a));
      const full=included===b-a;
      partial ||= !!included && !full;
      node.className='pm-tile'+(full?' pm-on':included?' pm-edge':'');
      const cell={a,b,node,label:full?selected:included?mixed:outside,hits:byBlock.get(i)||[],
        align:range.aligned<range.start && a<range.start && b>range.aligned,
        past:prior && a<prior[1] && b>prior[0]};
      if (cell.align) {
        const onlyAlignment=a>=range.aligned && b<=range.start;
        node.classList.add(onlyAlignment ? 'pm-aligned' : 'pm-aligned-edge');
        if (onlyAlignment) cell.label=alignedLabel;
      }
      if (cell.past) {node.classList.add('pm-past');past=true;}
      if (cell.hits.length) {
        const marker=document.createElement('em');
        const bad=cell.hits.some(hit=>hit.state==='incorrect');
        const fixed=cell.hits.some(hit=>hit.state==='corrected');
        incorrect ||= bad;
        corrected ||= fixed;
        marker.className=bad ? (fixed?'pm-both':'') : 'pm-corrected';
        marker.textContent=bad ? (fixed?'!✓':'!') : '✓';
        node.append(marker);
      }
      if (live) decorateLive(cell);
      if (editable()) {
        for (const [edge,n] of [['start',range.start],['end',range.end-1]]) {
          if (n<a || n>=b) continue;
          const handle=document.createElement('span');
          handle.className='pm-handle';
          handle.dataset.edge=edge;
          node.append(handle);
        }
      }
      node.title=describe(cell).join(' · ');
      node.setAttribute('aria-label',node.title);
      tiles.push(cell);
      frag.append(node);
    }
    el('mixed').hidden=!partial;
    el('align-key').hidden=!tiles.some(t=>t.align);
    el('past-key').hidden=!past;
    el('incorrect-key').hidden=!incorrect;
    el('corrected-key').hidden=!corrected;
    el('log').textContent=messages ? logLabel+' · '+messages.length+(limited?' · '+<?=pctJ('Only recent entries are shown')?>:'') :
      <?=pctJ('Historical log entries')?>+' · —';
    grid.replaceChildren(frag);
    cursor=Math.max(left,Math.min(right-1,cursor));
    inspect(Math.floor((cursor-left)/step),hadFocus);
  }
  const current = () => Math.floor((cursor-left)/step);
  function showCursor() {
    const cell=tiles[current()];
    if (!cell) return;
    const row=cell.node.getBoundingClientRect(), box=grid.getBoundingClientRect();
    if (row.top<box.top || row.bottom>box.bottom) grid.scrollTop+=row.top-box.top-box.height/2;
  }
  function view(center,length) {
    length=Math.max(1,Math.min(totalSectors,length));
    left=Math.max(0,Math.min(totalSectors-length,center-Math.floor(length/2)));
    right=left+length;
    cursor=center;
    anchor=null;
    follow=false;
    draw();
    showCursor();
  }
  el('load').onclick=()=>{
    if (closePanel) closePanel();
    document.getElementById('showErrorSector').click();
  };
  el('in').onclick=()=>view(cursor,Math.floor((right-left)/4));
  el('out').onclick=()=>view(cursor,(right-left)*4);
  el('full').onclick=()=>view(cursor,totalSectors);
  el('fit').onclick=()=>{
    follow=false; left=range.aligned; right=range.end; cursor=range.start; anchor=null;
    draw(); showCursor();
  };
  el('reset').onclick=()=>{
    follow=true;
    el('jump').value='';
    el('jump').removeAttribute('aria-invalid');
    el('error').textContent='';
    anchor=null;
    fit(); draw(); showCursor();
  };
  el('expand').onclick=()=>{
    if (closePanel) return;
    panel.append(root);
    el('expand').hidden=true;
    closePanel=window.pctAssistantDialog(panel,el('expand'),()=>{
      slot.append(root);
      el('expand').hidden=false;
      closePanel=null;
      draw(); showCursor();
    });
    draw(); showCursor();
  };
  // A jump is for inspection only. Keep Enter and input events out of the native form.
  root.addEventListener('input',e=>e.stopPropagation());
  el('jump').onkeydown=e=>{if (e.key==='Enter') {e.preventDefault();el('go').click();}};
  function jump(n) {
    const valid=Number.isSafeInteger(n) && n>=0 && n<totalSectors;
    el('jump').setAttribute('aria-invalid',String(!valid));
    el('error').textContent=valid?'':<?=pctJ('Sector endpoints must be whole numbers within the disk')?>;
    if (valid) {
      el('jump').value=n;
      view(n,Math.min(160,totalSectors));
    }
  }
  el('go').onclick=()=>{
    const text=el('jump').value.trim();
    jump(/^\d+$/.test(text)?Number(text):NaN);
  };
  function navigation() {
    if (!live?.sectors.length) return messages || [];
    return [...(messages || []),...live.sectors.map(sector=>({sector}))].sort((a,b)=>a.sector-b.sector);
  }
  function navigate(direction) {
    const entries=navigation();
    if (!entries.length) return;
    const ordered=direction===1 ? entries : entries.reverse();
    jump((ordered.find(hit=>(hit.sector-cursor)*direction>0) || ordered[0]).sector);
  }
  el('prev').onclick=()=>navigate(-1);
  el('next').onclick=()=>navigate(1);
  function prepare(a,b,focus=false) {
    if (!editable() || a>=b) return;
    keepView=true;
    try {
      if (window.pctPrepareRange(a,b,false)) {
        el('error').textContent='';
        if (focus) inspect(current(),true);
      }
    } finally {keepView=false;}
  }
  el('start').onclick=()=>prepare(tiles[current()].a,range.end);
  el('end').onclick=()=>prepare(range.start,tiles[current()].b);
  el('prepare').onclick=()=>{
    const margin=Number(el('margin').value)*2048;
    const {a,b}=tiles[current()];
    prepare(Math.max(0,a-margin),Math.min(totalSectors,b+margin));
    anchor=null;
    fit(); draw(); showCursor();
  };
  function sweep(i,j) {
    return [tiles[Math.min(i,j)].a,tiles[Math.max(i,j)].b];
  }
  function point(target) {
    const tile=target?.closest('.pm-tile');
    return tile && grid.contains(tile) ? Number(tile.dataset.index) : -1;
  }
  function clearDrag() {
    drag=null;
    for (const node of grid.querySelectorAll('.pm-brush')) node.classList.remove('pm-brush');
  }
  grid.onpointerdown=e=>{
    const index=point(e.target);
    if (index<0 || !e.isPrimary || e.button!==0 || !editable()) return;
    anchor=null;
    drag={index,id:e.pointerId,edge:e.target.dataset.edge};
    grid.setPointerCapture(e.pointerId);
  };
  function bounds(i) {
    if (drag.edge==='start') return [tiles[i].a,range.end];
    if (drag.edge==='end') return [range.start,tiles[i].b];
    return sweep(drag.index,i);
  }
  grid.onpointermove=e=>{
    if (drag?.id!==e.pointerId) return;
    const i=point(document.elementFromPoint(e.clientX,e.clientY));
    if (i<0) return;
    const [a,b]=bounds(i);
    for (const tile of tiles) tile.node.classList.toggle('pm-brush',a<b && a<tile.b && b>tile.a);
  };
  grid.onpointerup=e=>{
    if (drag?.id!==e.pointerId) return;
    const i=point(document.elementFromPoint(e.clientX,e.clientY));
    const change=i>=0 && i!==drag.index ? bounds(i) : null;
    clearDrag();
    if (i>=0) {
      inspect(i,true);
      if (change) prepare(...change,true);
    }
  };
  grid.onpointercancel=grid.onlostpointercapture=clearDrag;
  // Native titles inspect on hover without moving the selected sector.
  grid.onclick=e=>{
    const i=point(e.target);
    if (i>=0) inspect(i,true);
  };
  grid.onkeydown=e=>{
    const i=point(e.target);
    if (i<0) return;
    const next={ArrowRight:i+1,ArrowLeft:i-1,ArrowDown:i+columns,ArrowUp:i-columns,Home:0,End:tiles.length-1};
    if (!Object.prototype.hasOwnProperty.call(next,e.key)) return;
    e.preventDefault();
    const j=Math.min(tiles.length-1,Math.max(0,next[e.key]));
    if (!e.shiftKey) anchor=null;
    inspect(j,true);
    if (e.shiftKey && editable()) {
      if (anchor===null) anchor=i;
      prepare(...sweep(anchor,j),true);
    }
  };
  technical.addEventListener('toggle',()=>{if (technical.open) draw();});
  let width=0;
  new ResizeObserver(()=>{
    if (width!==grid.clientWidth) {width=grid.clientWidth;draw();}
  }).observe(grid);
  form.pctMap={
    logs:updateLogs, redraw:draw, live:updateLive,
    preview(value) {
      if (slot===liveSlot) return;
      range=value || null;
      root.hidden=!range;
      if (!range) {clearDrag();tiles=[];return;}
      if (!keepView) {fit();anchor=null;}
      draw();
    }
  };
})();
</script>
