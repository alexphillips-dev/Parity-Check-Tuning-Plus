<?php
// SPDX-License-Identifier: GPL-2.0-only
// Copyright 2026 alexphillips-dev.
if (!defined('PCT_PLUS_READ_ONLY') || !isset($records, $columns)) exit;
?>
<section class="pct-parity-history" dir="<?=$locale['rtl']?'rtl':'ltr'?>" lang="<?=pctEscape($locale['tag'])?>" aria-label="<?=pctH('Parity Operation History')?>">
<style>
/* Unraid reuses this dialog. Widen only History and honor the native resize grip. */
@media (min-width:768px) {
  .sweet-alert.nchan:has(#swalbody > .pct-parity-history) {
    width:min(var(--nchan-sheet-width,1440px),90vw);
    max-width:90vw;
  }
}
.pct-parity-history {
  --ph-rule:var(--border-color,#8886); --ph-tint:var(--shade-bg-color,#86868612);
  --ph-accent:var(--brand-orange,#eb681f);
  width:100%; min-width:0; container:pcthistory / inline-size; white-space:normal;
  text-align:start; overflow-wrap:anywhere; font:14px/1.4 system-ui,sans-serif; font-variant-numeric:tabular-nums;
}
.pct-parity-history * {box-sizing:border-box; min-width:0}
.pct-parity-history [hidden] {display:none!important}
.pct-parity-history :is(button,input,select) {
  display:inline-block; min-height:34px; height:auto; max-width:100%; width:auto; float:none; margin:0;
  padding:6px 9px; border:1px solid var(--ph-rule); border-radius:5px; box-shadow:none;
  background:var(--background-color,Canvas); color:inherit; font:inherit; letter-spacing:normal;
  text-transform:none; white-space:normal; vertical-align:middle; cursor:pointer
}
.pct-parity-history input {cursor:text}
.pct-parity-history :is(button,summary):hover {background:var(--ph-tint); border-color:var(--ph-accent)}
.pct-parity-history button:disabled {opacity:.5; cursor:default}
.pct-parity-history :focus-visible {outline:2px solid var(--ph-accent); outline-offset:-2px}
.pct-parity-history :is(.ph-between,.ph-nav,.ph-flex) {display:flex; flex-wrap:wrap; gap:8px; align-items:center}
.pct-parity-history .ph-between {justify-content:space-between}
.pct-parity-history .ph-flex {margin-block:10px; align-items:end}
.pct-parity-history .ph-flex label {flex:1 1 135px; display:grid; gap:4px; font-size:13px}
.pct-parity-history .ph-flex :is(input,select) {width:100%; min-width:0; font-size:14px}
.pct-parity-history .ph-flex .ph-markers {display:flex; align-items:center; gap:6px; min-height:34px}
.pct-parity-history .ph-markers input[type=checkbox] {width:18px; min-height:18px; height:18px; padding:0; appearance:auto}
.pct-parity-history .ph-summary {display:grid; grid-template-columns:repeat(5,1fr); gap:6px}
.pct-parity-history .ph-summary>div {display:flex; flex-direction:column; justify-content:space-between;
  padding:9px 12px; background:var(--ph-tint); border-radius:6px; font-size:13px}
.pct-parity-history .ph-summary strong {font-size:1.35em; font-weight:600}
.pct-parity-history .ph-summary strong::before {display:inline-block; width:7px; height:7px; border-radius:50%;
  background:var(--ph-dot); vertical-align:middle; margin-inline-end:6px}
.pct-parity-history [data-stat=success] {--ph-dot:#228557}
.pct-parity-history [data-stat=errors] {--ph-dot:#c53b3c}
.pct-parity-history [data-stat=canceled] {--ph-dot:#a76512}
.pct-parity-history :is([data-stat=success],[data-stat=errors],[data-stat=canceled])::before {content:""}
.pct-parity-history [data-stat=average] {font-size:1.12em}
.pct-parity-history summary {cursor:pointer; padding:9px 4px; font-weight:600}
.pct-parity-history .ph-sub {font-size:13px; font-weight:400; margin-inline-start:12px}
.pct-parity-history .ph-trends {border-bottom:1px solid var(--ph-rule)}
.pct-parity-history .ph-plot {max-width:760px; margin:auto}
.pct-parity-history .ph-plot svg {display:block; width:100%; color:var(--ph-accent)}
.pct-parity-history .ph-sort {display:none}
.pct-parity-history table {width:100%; min-width:0; table-layout:fixed; border-collapse:separate; border-spacing:0; background:transparent}
.pct-parity-history table :is(td,th) {height:auto; white-space:normal; line-height:1.4; text-align:start; padding:10px 5px;
  border-bottom:1px solid var(--ph-rule); vertical-align:middle}
.pct-parity-history table th {position:sticky; top:0; z-index:1; padding:0; background:var(--background-color,Canvas)}
.pct-parity-history th:first-child {width:14%}
.pct-parity-history th:nth-child(2) {width:22%}
.pct-parity-history th:nth-child(6) {width:8%}
.pct-parity-history th:last-child {width:16%}
@container pcthistory (min-width: 1050px) {
  .pct-parity-history th:first-child {width:12%}
  .pct-parity-history th:nth-child(2) {width:21%}
  .pct-parity-history th:nth-child(3) {width:15%}
  .pct-parity-history th:nth-child(4) {width:18%}
}
.pct-parity-history :is([data-sort],.ph-open) {background:transparent; padding:6px 4px; border:none;
  text-align:start; font-weight:600; font-size:inherit; width:100%}
.pct-parity-history [data-sort] {font-size:13px}
.pct-parity-history [data-sort] span {color:var(--ph-accent)}
.pct-parity-history .ph-open {display:flex; gap:6px; align-items:center}
.pct-parity-history .ph-open>span:first-child {flex:none; font-size:20px; color:var(--ph-accent); line-height:1}
.pct-parity-history .ph-open[aria-expanded=true] {background:var(--ph-tint)}
.pct-parity-history[dir=rtl] .ph-open>span:first-child {transform:rotate(180deg)}
.pct-parity-history .ph-open[aria-expanded=true]>span:first-child {transform:rotate(90deg)}
.pct-parity-history small {display:block; font-size:12px; font-weight:400; opacity:.82}
.pct-parity-history .ph-legacy {display:inline-block; border:1px solid var(--ph-rule); border-radius:4px;
  background:var(--ph-tint); padding:1px 5px; font-size:12px; font-weight:400}
.pct-parity-history .ph-import {font-size:13px; margin-block-end:8px}
.pct-parity-history .ph-import summary {cursor:pointer}
.pct-parity-history [data-record] {cursor:pointer; --result:#818896}
.pct-parity-history [data-record]:hover,.pct-parity-history .ph-detail {background:var(--ph-tint)}
.pct-parity-history :is([data-pct-outcome=passed],[data-pct-outcome=completed]) {--result:#228557}
.pct-parity-history :is([data-pct-outcome=errors],[data-pct-outcome=failed]) {--result:#c53b3c}
.pct-parity-history [data-pct-outcome=canceled] {--result:#a76512}
.pct-parity-history .ph-result {display:inline-flex; gap:5px; align-items:center; font-size:13px; font-weight:600}
.pct-parity-history .ph-result b {display:grid; place-items:center; flex:none; border-radius:50%;
  width:18px; height:18px; background:var(--result); color:white; font:700 14px/1 system-ui}
.pct-parity-history .ph-detail td {padding:14px}
.pct-parity-history .ph-facts {display:grid; grid-template-columns:repeat(auto-fit,minmax(min(145px,100%),1fr)); gap:12px}
.pct-parity-history .ph-detail button {margin-top:10px}
.pct-parity-history .ph-bar {background:#8884; border-radius:4px; overflow:hidden; margin:10px 0 4px}
.pct-parity-history .ph-bar span {display:block; height:7px; background:var(--ph-accent)}
.pct-parity-history .ph-wait {display:grid; grid-template-columns:1fr 1fr; gap:10px}
.pct-parity-history .ph-foot {padding-top:10px; font-size:13px}
.pct-parity-history [data-count] {font-weight:600}
.pct-parity-history [data-pct-history-no-results] {text-align:center; padding:18px}
@container pcthistory (max-width: 760px) {
  .pct-parity-history .ph-summary {grid-template-columns:repeat(4,1fr)}
  .pct-parity-history .ph-summary>div:last-child {grid-column:1/-1; flex-direction:row; align-items:center}
  .pct-parity-history .ph-summary>div {padding:6px}
  .pct-parity-history .ph-sub {display:block; margin:3px 0 0}
  .pct-parity-history [data-extra]:not([hidden]) + .ph-sort {display:flex}
  .pct-parity-history .ph-toolbar button {flex:1 1 120px}
  .pct-parity-history :is(input,button,select,summary) {min-height:42px}
  .pct-parity-history table thead {display:none}
  .pct-parity-history :is(table,tbody,.ph-detail,.ph-detail td) {display:block; width:100%}
  .pct-parity-history [data-record] {display:grid; grid-template-columns:1fr 1fr; border:1px solid var(--ph-rule);
    border-radius:7px; margin-top:9px; padding:6px 10px}
  .pct-parity-history [data-record] td {display:block; border:0; padding:5px 0}
  .pct-parity-history [data-record] td:first-child {align-self:center}
  .pct-parity-history [data-record] td:nth-child(2) {grid-row:1; grid-column:1/-1}
  .pct-parity-history [data-record] td:last-child {grid-row:2; grid-column:2; text-align:end; align-self:center}
  .pct-parity-history [data-record] td[data-label]::before {content:attr(data-label); display:block; font-size:12px; opacity:.82}
  .pct-parity-history .ph-nav {width:100%; justify-content:space-between}
}
@container pcthistory (max-width: 425px) {
  .pct-parity-history .ph-summary {grid-template-columns:1fr 1fr}
  .pct-parity-history .ph-flex label {flex-basis:120px}
  .pct-parity-history .ph-toolbar label:first-child {flex-basis:100%}
}
</style>
<?php if ($legacyCount || array_sum($skipped)): ?>
<div class="ph-between ph-import">
  <span><?=pctH('Records loaded')?> · <?=count($records)?>
    <?php if ($legacyCount): ?> · <?=pctH('Legacy records included')?> · <?=$legacyCount?><?php endif; ?>
  </span>
  <?php if (array_sum($skipped)): ?>
  <details>
    <summary><?=pctH('Records skipped')?> · <?=array_sum($skipped)?></summary>
    <?php foreach (['format'=>pctT('Unsupported format'), 'date'=>pctT('Invalid timestamp'),
                    'malformed'=>pctT('Malformed record')] as $key=>$label): ?>
      <?php if ($skipped[$key]): ?><div><?=pctEscape($label)?> · <?=$skipped[$key]?></div><?php endif; ?>
    <?php endforeach; ?>
  </details>
  <?php endif; ?>
</div>
<?php endif; ?>
<?php if (!$records): ?>
<p role="status"><?=pctH('No parity check history present')?></p>
<?php else: ?>
<div class="ph-tools" hidden>
  <div class="ph-summary">
  <?php foreach (['total'=>pctT('Operations'),'success'=>pctT('Successful'),'errors'=>pctT('Completed with errors'),
      'canceled'=>pctT('Canceled'),'average'=>pctT('Average parity check speed')] as $key=>$title): ?>
    <div><span><?=pctEscape($title)?></span><strong data-stat="<?=$key?>">—</strong></div>
  <?php endforeach; ?>
  </div>
  <details class="ph-trends">
    <summary><?=pctH('Parity check trends')?> <span class="ph-sub"><?=pctH('Last passed parity check')?> · <bdi data-stat="last"></bdi></span></summary>
    <p><?=pctH('Completed full parity checks only. Missing values are excluded from averages.')?></p>
    <div class="ph-flex">
      <span><?=pctH('Average runtime')?> <strong data-stat="runtime"></strong></span>
      <span><?=pctH('Average increments')?> <strong data-stat="increments"></strong></span>
    </div>
    <div class="ph-flex">
      <label><?=pctH('Chart metric')?><select data-metric><?php pctHistoryOptions($metrics); ?></select></label>
      <label class="ph-markers"><input type="checkbox" data-markers checked><?=pctH('Mark Unraid version changes')?></label>
    </div>
    <div class="ph-plot" dir="ltr"></div>
    <div class="ph-flex"><label><?=pctH('Measurements')?><select data-point></select></label>
      <span role="status" data-change></span>
    </div>
  </details>
  <div class="ph-flex ph-toolbar">
    <label><?=pctH('Search operations')?><input type="search" data-filter="search" autocomplete="off"></label>
    <label><?=pctH('Outcome')?><select data-filter="result" data-pct-history-filter><option value=""><?=pctH('All')?></option><?php pctHistoryOptions($results); ?></select></label>
    <label><?=pctH('Period')?><select data-filter="period"><option value=""><?=pctH('All')?></option><?php pctHistoryOptions($periods); ?></select></label>
    <label><?=pctH('Size')?><select data-size data-filter="size"><option value=""><?=pctH('All sizes')?></option></select></label>
    <label><?=pctH('Unraid version')?><select data-filter="version"><option value=""><?=pctH('All')?></option></select></label>
    <button type="button" data-filters aria-expanded="false"><?=pctH('Filters')?> <span aria-hidden="true">＋</span></button>
    <button type="button" data-reset><?=pctH('Reset filters')?></button>
  </div>
  <div class="ph-flex" data-dates hidden>
    <label><?=pctH('Start date')?><input type="date" data-filter="from"></label>
    <label><?=pctH('End date')?><input type="date" data-filter="to"></label>
    <span role="alert" hidden><?=pctH('End date must be on or after the start date.')?></span>
  </div>
  <div class="ph-flex" data-extra hidden>
  <?php foreach (['operation'=>[pctT('Action'),$operations],'trigger'=>[pctT('Trigger'),$triggers],
      'mode'=>[pctT('Correction mode'),$modes],'increments'=>[pctT('Increments'),
          ['single'=>pctT('Single run'),'multiple'=>pctT('Multiple increments'),'unknown'=>pctT('Not recorded')]]] as $key=>[$title,$choices]): ?>
    <label><?=pctEscape($title)?><select data-filter="<?=$key?>"><option value=""><?=pctH('All')?></option><?php pctHistoryOptions($choices); ?></select></label>
  <?php endforeach; ?>
  </div>
  <div class="ph-flex ph-sort"><label><?=pctH('Sort by')?><select data-order><?php pctHistoryOptions($columns); ?></select></label>
    <label><?=pctH('Sort order')?><select data-direction><option value="desc"><?=pctH('Descending')?></option><option value="asc"><?=pctH('Ascending')?></option></select></label>
  </div>
</div>
<div class="ph-scroll" tabindex="0" role="region" aria-label="<?=pctH('History')?>">
<table>
  <thead><tr>
  <?php foreach ($columns as $key=>$title): ?>
    <th scope="col"><button type="button" data-sort="<?=$key?>"><?=pctEscape($title)?><span aria-hidden="true"></span></button></th>
  <?php endforeach; ?>
  </tr></thead>
  <tbody>
  <?php foreach ($records as $index=>$record):
    $data = $record['data'];
    $outcome = $data['result'];
    $sub = [];
    if ($data['trigger'] !== 'unknown' && $data['trigger'] !== 'partial') $sub[] = $triggers[$data['trigger']];
    if ($data['mode'] !== 'unknown') $sub[] = $modes[$data['mode']];
    $duration = $data['runtimeSeconds'];
    $elapsed = $data['elapsedSeconds'];
    $inactive = $data['inactiveSeconds'];
    $waits = (array)$data['waitSeconds'];
    $title = $operations[$data['operation']];
    $detailId = 'pct-history-'.$index;
  ?>
    <tr data-pct-outcome='<?=$outcome?>' data-record="<?=pctEscape(json_encode($data))?>">
      <td><time dir="ltr"><?=substr($data['date'],0,10)?><small><?=substr($data['date'],11)?></small></time></td>
      <td><button type="button" class="ph-open" aria-expanded="false" aria-controls="<?=$detailId?>">
        <span aria-hidden="true">›</span><span><?=pctEscape($title)?>
          <?php if ($record['legacy']): ?><span class="ph-legacy"><?=pctH('Legacy')?></span><?php endif; ?>
          <small><?=pctEscape(implode(' · ', $sub))?></small></span>
      </button></td>
      <td data-label="<?=pctH('Runtime')?>"><?=$duration ? pctEscape(this_duration($duration)) : '—'?></td>
      <td data-label="<?=pctH('Elapsed Time')?>"><?=$elapsed ? pctEscape(this_duration($elapsed)) : '—'?></td>
      <td data-label="<?=pctH('Speed')?>"><?=pctEscape($record['speedText'])?></td>
      <td data-label="<?=pctH('Errors')?>"><?=$data['errors'] ?? '—'?></td>
      <td><span class="ph-result"><b aria-hidden="true"><?=$icons[$outcome]?></b><?=pctEscape($results[$outcome])?></span></td>
    </tr>
    <tr class="ph-detail" id="<?=$detailId?>" hidden><td colspan="7">
      <?php if ($data['trigger'] === 'unknown' || $data['mode'] === 'unknown'): ?>
        <p><?=pctH('Only recorded details are shown. The current schedule cannot tell us how an earlier operation started.')?></p>
      <?php endif; ?>
      <div class="ph-facts">
        <?php foreach ([
            [pctT('Date'),$data['date'].' · '.$record['weekday']],
            [pctT('Size'),$record['sizeText']], [pctT('Increments'),$data['increments'] ?? '—'],
            [pctT('Unraid version'),$data['unraidVersions'] ? implode(' → ', $data['unraidVersions']) : pctT('Not recorded')],
            [pctT('Trigger'),$triggers[$data['trigger']]], [pctT('Correction mode'),$modes[$data['mode']]],
            [pctT('Native status'),$record['statusText'] === '' ? '—' : $record['statusText']],
            [pctT('Errors'),$data['errors'] ?? '—'], [pctT('Inactive time'),$inactive === null ? '—' : ($inactive ? this_duration($inactive) : '0 '.pctT('sec'))]
        ] as [$label,$value]): ?>
        <div><small><?=pctEscape($label)?></small><bdi><?=pctEscape($value)?></bdi></div>
        <?php endforeach; ?>
      </div>
      <?php if ($inactive !== null): ?>
      <div class="ph-bar"><span style="width:<?=round(100*$duration/$elapsed,2)?>%"></span></div>
      <div class="ph-between"><span><?=pctH('Active')?> · <?=round(100*$duration/$elapsed,1)?>%</span>
        <span><?=pctH('Inactive time')?> · <?=round(100*$inactive/$elapsed,1)?>%</span></div>
      <?php endif; ?>
      <?php if ($waits): ?>
      <details><summary><?=pctH('Observed wait times')?></summary>
        <p><?=pctH('Wait times are estimates and can overlap.')?></p>
        <?php foreach ($waits as $reason=>$seconds): ?>
        <div class="ph-wait"><span><?=pctEscape(pctBlockerLabel($reason))?>: <?=pctEscape(this_duration($seconds))?></span>
          <div class="ph-bar"><span style="width:<?=round(100*$seconds/max($waits),2)?>%"></span></div>
        </div>
        <?php endforeach; ?>
      </details>
      <?php endif; ?>
      <button type="button" data-json><?=pctH('Export record as JSON')?></button>
    </td></tr>
  <?php endforeach; ?>
  </tbody>
</table>
<p data-pct-history-no-results hidden role="status"><?=pctH('No matching history rows')?></p>
</div>
<div class="ph-foot" hidden>
  <div class="ph-between">
    <span role="status" data-count></span>
    <div class="ph-nav">
      <label><?=pctH('Rows per page')?> <select data-limit><?php pctHistoryOptions([10=>10,25=>25,50=>50,100=>100]); ?></select></label>
      <button type="button" data-prev><?=pctH('Previous')?></button>
      <button type="button" data-next><?=pctH('Next')?></button>
    </div>
  </div>
  <div class="ph-flex">
    <button type="button" data-csv="matches"><?=pctH('Export matches as CSV')?></button>
    <button type="button" data-csv="all"><?=pctH('Export all as CSV')?></button>
  </div>
</div>
<script>
(() => {
  // Both jQuery's dialog injector and the legacy document can run this fragment.
  for (const view of document.querySelectorAll('.pct-parity-history:not([data-ready])')) {
    const one = selector => view.querySelector(selector);
    const all = selector => Array.from(view.querySelectorAll(selector));
    if (!one('tbody')) continue;
    const rows = all('[data-record]').map(node => ({
      node, detail:node.nextElementSibling, data:JSON.parse(node.dataset.record),
      search:Array.from(node.cells,cell=>cell.innerText).join(' ').toLowerCase().replace(/\s+/g,' ').trim()
    }));
    const controls = {};
    for (const input of all('[data-filter]')) controls[input.dataset.filter] = input;
    const order = one('[data-order]'), direction = one('[data-direction]'), limit = one('[data-limit]');
    const limitKey = 'parity.check.tuning.plus.history.rows';
    try {
      const saved = localStorage.getItem(limitKey);
      if (Array.from(limit.options).some(option => option.value === saved)) limit.value = saved;
    } catch (_) { /* Storage may be unavailable in embedded or private windows. */ }
    const periodStarts = <?=json_encode($cutoffs)?>;
    const today = '<?=$today->format("Y-m-d")?>';
    const locale = view.lang;
    const number = value => value.toLocaleString(locale, {maximumFractionDigits:2});
    const duration = seconds => {
      const hours = Math.floor(seconds / 3600);
      const minutes = Math.floor(seconds / 60) % 60;
      const rest = Math.floor(seconds % 60);
      return [hours && number(hours)+' '+<?=pctJ('hr')?>, minutes && number(minutes)+' '+<?=pctJ('min')?>,
        rest && number(rest)+' '+<?=pctJ('sec')?>].filter(Boolean).join(' ') || '0 '+<?=pctJ('sec')?>;
    };
    const format = (key, value) => value == null ? '—' : key === 'bytesPerSecond' ? number(value/1e6)+' MB/s'
      : key.endsWith('Seconds') ? duration(Math.round(value)) : number(value);
    const stat = (key, value) => { one('[data-stat="'+key+'"]').textContent = value; };
    const average = (items,key) => {
      const values = items.map(item => item[key]).filter(Number.isFinite);
      return values.length ? values.reduce((sum,x) => sum+x,0)/values.length : null;
    };
    let matches = [], history = [], page = 0;
    const metric = one('[data-metric]'), sizes = one('[data-size]'), points = one('[data-point]');
    const plot = one('.ph-plot'), change = one('[data-change]');

    // Keep all choices available even when the current combination has no matches.
    const markers = one('[data-markers]');
    const sizeLabel = size => size == null ? <?=pctJ('Unknown size')?> :
      (size >= 1e8 ? number(size*1024/1e12)+' TB · ' : '')+number(size)+' KiB';
    const versionLabel = item => 'Unraid '+(item.unraidVersions?.join(' → ') || <?=pctJ('Not recorded')?>);
    for (const size of new Set(rows.map(row => row.data.sizeKiB))) {
      sizes.add(new Option(sizeLabel(size),String(size)));
    }
    for (const version of new Set(rows.flatMap(row => row.data.unraidVersions || [null]))) {
      controls.version.add(new Option(version || <?=pctJ('Not recorded')?>,String(version)));
    }

    let selectedMeasurement = null;
    function chart() {
      const key = metric.value;
      const sample = history.filter(item => item[key] != null).reverse();
      points.replaceChildren();
      plot.replaceChildren();
      change.textContent = '';
      points.disabled = !sample.length;
      if (!sample.length) {
        selectedMeasurement = null;
        change.textContent = <?=pctJ('No comparable checks')?>;
        return;
      }
      const svg = document.createElementNS('http://www.w3.org/2000/svg','svg');
      svg.setAttribute('role','img');
      svg.setAttribute('aria-label',metric.selectedOptions[0].text+' · '+sizes.selectedOptions[0].text);
      svg.setAttribute('viewBox','0 0 500 118');
      function draw(tag, attributes) {
        const elem = document.createElementNS(svg.namespaceURI,tag);
        for (const [name,value] of Object.entries(attributes)) elem.setAttribute(name,value);
        svg.append(elem);
        return elem;
      }
      const ceiling = sample.reduce((max,item) => Math.max(max,item[key]),0) || 1;
      const path = [], segments = [];
      for (const y of [10,58,106]) draw('line',{x1:10,x2:490,y1:y,y2:y,stroke:'currentColor',opacity:.24});
      sample.forEach((item,i) => {
        const x = sample.length === 1 ? 250 : 10+480*i/(sample.length-1);
        const y = 106-96*item[key]/ceiling;
        const previous = sample[i-1];
        if (item.sizeKiB != null && previous && previous.sizeKiB === item.sizeKiB) {
          segments.push('M'+path[i-1].join(',')+' L'+x+','+y);
        }
        const versions = item.unraidVersions;
        const priorVersions = previous?.unraidVersions;
        const changed = versions && (versions.length > 1 ||
          (priorVersions && priorVersions[priorVersions.length-1] !== versions[0]));
        if (markers.checked && changed) {
          draw('line',{x1:x,x2:x,y1:6,y2:110,stroke:'currentColor','stroke-dasharray':'3 3','data-version-change':''});
        }
        path.push([x,y]);
        points.add(new Option([item.date,format(key,item[key]),sizeLabel(item.sizeKiB),versionLabel(item)].join(' · '),String(i)));
      });
      if (segments.length) draw('path',{d:segments.join(' '),fill:'none',stroke:'currentColor','stroke-width':2});
      const dots = path.map(([cx,cy],i) => {
        const dot = draw('circle',{cx,cy,r:4,fill:'currentColor'});
        const tip = document.createElementNS(svg.namespaceURI,'title');
        tip.textContent = points.options[i].text;
        dot.append(tip);
        dot.style.cursor = 'pointer';
        dot.onclick = () => {points.selectedIndex=i; highlight();};
        return dot;
      });
      function highlight() {
        selectedMeasurement = sample[points.selectedIndex];
        dots.forEach((dot,i) => {
          dot.setAttribute('r',i===points.selectedIndex ? 6 : 3);
          dot.setAttribute('stroke',i===points.selectedIndex ? 'currentColor' : 'none');
        });
      }
      const retained = sample.indexOf(selectedMeasurement);
      points.selectedIndex = retained < 0 ? sample.length-1 : retained;
      points.onchange = highlight;
      highlight();
      const caption = document.createElement('div');
      caption.className='ph-between';
      for (const text of [sample[0].date.slice(0,10), '0 – '+format(key,ceiling), sample[sample.length-1].date.slice(0,10)]) {
        const label=document.createElement('small');
        label.textContent=text;
        caption.append(label);
      }
      plot.append(svg,caption);
      if (sample.length >= 2 && sample[sample.length-1].sizeKiB != null
          && sample[sample.length-1].sizeKiB === sample[sample.length-2].sizeKiB) {
        const delta = sample[sample.length-1][key] - sample[sample.length-2][key];
        const relative = sample[sample.length-2][key] ? ' ('+number(100*delta/sample[sample.length-2][key])+'%)' : '';
        change.textContent = <?=pctJ('Latest change')?>+' '+(delta < 0 ? '−' : delta > 0 ? '+' : '')+format(key,Math.abs(delta))+relative;
      }
    }

    function summarize() {
      const records = matches.map(row => row.data);
      stat('total',number(records.length));
      stat('success',number(records.filter(item => ['passed','completed'].includes(item.result)).length));
      for (const key of ['errors','canceled']) stat(key,number(records.filter(item => item.result === key).length));
      history = records.filter(item => item.fullCheck);
      const last = history.find(item => item.result === 'passed');
      stat('last',last ? last.date.slice(0,10) : '—');
      stat('average',format('bytesPerSecond',average(history,'bytesPerSecond')));
      stat('runtime',format('runtimeSeconds',average(history,'runtimeSeconds')));
      stat('increments',format('increments',average(history,'increments')));
      if (one('.ph-trends').open) chart();
    }

    function paginate() {
      const count = Number(limit.value);
      const start = page * count;
      const visible = matches.slice(start,start+count);
      const body = one('tbody');
      body.replaceChildren();
      for (const row of visible) body.append(row.node,row.detail);
      one('[data-count]').textContent = (visible.length ? number(start+1)+'–'+number(start+visible.length) : '0')+' / '+number(matches.length);
      one('[data-prev]').disabled = page === 0;
      one('[data-next]').disabled = start+count >= matches.length;
      one('[data-pct-history-no-results]').hidden = !!visible.length;
      one('[data-csv=matches]').disabled = !matches.length;
    }

    function sort() {
      const key = order.value;
      const sign = direction.value === 'asc' ? 1 : -1;
      for (const button of all('[data-sort]')) {
        const active = button.dataset.sort === key;
        button.parentElement.setAttribute('aria-sort',active ? (sign===1 ? 'ascending' : 'descending') : 'none');
        button.querySelector('span').textContent = active ? (sign===1 ? ' ↑' : ' ↓') : '';
      }
      matches.sort((a,b) => {
        const x=a.data[key], y=b.data[key];
        if (x == null || y == null) return Number(x == null)-Number(y == null);
        if (key === 'operation' || key === 'result') {
          const index = key==='operation' ? 1 : 6;
          return sign*a.node.cells[index].textContent.localeCompare(b.node.cells[index].textContent,locale);
        }
        return sign*(x < y ? -1 : x > y ? 1 : 0);
      });
      page=0;
      paginate();
    }

    function filter() {
      const values = {};
      for (const [name,control] of Object.entries(controls)) values[name]=control.value;
      const custom = values.period === 'custom';
      one('[data-dates]').hidden = !custom;
      const from = custom ? values.from : periodStarts[values.period];
      const to = custom ? values.to : (values.period ? today : '');
      const invalid = Boolean(from && to && from > to);
      one('[data-dates] [role=alert]').hidden = !invalid;
      const query = values.search.toLowerCase().trim();
      matches = rows.filter(row => {
        const d=row.data, date=d.date.slice(0,10);
        if (invalid || (from && date < from) || (to && date > to)) return false;
        if (query && !row.search.includes(query) && !d.date.includes(query)) return false;
        if (['result','operation','trigger','mode'].some(k => values[k] && d[k] !== values[k])) return false;
        if (values.size && String(d.sizeKiB) !== values.size) return false;
        if (values.version && !(d.unraidVersions || ['null']).includes(values.version)) return false;
        return !values.increments || values.increments === (d.increments == null ? 'unknown' : d.increments===1 ? 'single' : 'multiple');
      });
      const extras = all('[data-extra] select').filter(input=>input.value).length;
      one('[data-filters] span').textContent = extras || (one('[data-extra]').hidden ? '＋' : '−');
      summarize();
      sort();
    }
    function download(filename, mime, content) {
      const url = URL.createObjectURL(new Blob([content],{type:mime}));
      const link = document.createElement('a');
      link.href=url;
      link.download=filename;
      view.append(link);
      link.click();
      link.remove();
      setTimeout(()=>URL.revokeObjectURL(url),30000);
    }

    function exportCsv(items) {
      const fields = ['date','operation','trigger','mode','result','status','errors','sizeKiB',
        'runtimeSeconds','elapsedSeconds','inactiveSeconds','increments','bytesPerSecond'];
      const reasons = <?=json_encode(pctWaitReasons())?>;
      const quote = value => {
        let text = value == null ? '' : String(value);
        if (typeof value === 'string' && /^[\s]*[=+@-]/.test(text)) text = "'"+text;
        return '"'+text.replace(/"/g,'""')+'"';
      };
      const lines = [[...fields,...reasons.map(key=>key+'WaitSeconds'),'unraidVersions']];
      for (const {data} of items) {
        lines.push([...fields.map(k=>data[k]),...reasons.map(k=>data.waitSeconds[k]),data.unraidVersions?.join(' -> ')]);
      }
      download('parity-history.csv','text/csv;charset=utf-8',lines.map(line=>line.map(quote).join(',')).join('\r\n')+'\r\n');
    }

    one('[data-csv=matches]').onclick = () => exportCsv(matches);
    one('[data-csv=all]').onclick = () => exportCsv(rows);
    one('tbody').addEventListener('click',event => {
      const button = event.target.closest('[data-json]');
      if (button) {
        const data = JSON.parse(button.closest('tr').previousElementSibling.dataset.record);
        download('parity-operation.json','application/json',JSON.stringify(data,null,2));
        return;
      }
      const row = event.target.closest('[data-record]');
      if (!row || (event.detail && !window.getSelection().isCollapsed)) return;
      const detail = row.nextElementSibling;
      detail.hidden = !detail.hidden;
      row.querySelector('.ph-open').setAttribute('aria-expanded',String(!detail.hidden));
    });
    for (const input of Object.values(controls)) {
      input.addEventListener(input.type==='search' ? 'input' : 'change',filter);
    }
    one('[data-filters]').onclick = event => {
      const extra = one('[data-extra]');
      extra.hidden = !extra.hidden;
      event.currentTarget.setAttribute('aria-expanded',String(!extra.hidden));
      filter();
    };
    one('[data-reset]').onclick = () => {
      for (const input of Object.values(controls)) input.value='';
      order.value='date';
      direction.value='desc';
      selectedMeasurement=null;
      markers.checked=true;
      metric.selectedIndex=0;
      filter();
    };
    for (const button of all('[data-sort]')) button.onclick = () => {
      direction.value = order.value === button.dataset.sort && direction.value === 'asc' ? 'desc' : 'asc';
      order.value = button.dataset.sort;
      sort();
    };
    order.onchange = direction.onchange = sort;
    one('.ph-trends').ontoggle = event => {if (event.target.open) chart();};
    metric.onchange = markers.onchange = chart;
    limit.onchange = () => {
      try { localStorage.setItem(limitKey,limit.value); } catch (_) { /* Keep the in-memory selection. */ }
      page=0;
      paginate();
    };
    for (const [key,step] of [['prev',-1],['next',1]]) one('[data-'+key+']').onclick = () => {
      page+=step;
      paginate();
      const table = one('.ph-scroll');
      table.focus({preventScroll:true});
      // Scroll only the injected content. The native header and close control belong to the outer dialog.
      const body = view.closest('#swalbody') || document.scrollingElement;
      if (body) {
        const top = body === document.scrollingElement ? 0 : body.getBoundingClientRect().top + body.clientTop;
        body.scrollTop += table.getBoundingClientRect().top - top;
      }
    };
    filter();
    one('.ph-tools').hidden = false;
    one('.ph-foot').hidden = false;
    view.dataset.ready='true';
  }
})();
</script>
<?php endif; ?>
</section>
