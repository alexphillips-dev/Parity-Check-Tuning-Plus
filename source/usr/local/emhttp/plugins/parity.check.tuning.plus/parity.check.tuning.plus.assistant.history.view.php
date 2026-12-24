<?php
// SPDX-License-Identifier: GPL-2.0-only
if (!defined('PARITY_TUNING_PLUS_PLUGIN') || !defined('PCT_PLUS_READ_ONLY')) return;
require_once __DIR__.'/parity.check.tuning.plus.assistant.history.php';
$pctChecks = pctAssistantHistory($pctHistoryAvailable);
$pctOutcome = ['finished'=>pctT('finished'), 'error'=>pctT('Error'),
               'canceled'=>pctT('Canceled'), 'interrupted'=>pctT('Interrupted')];
$pctClock = static function ($seconds) {
    return $seconds === null ? '—' : sprintf('%02d:%02d:%02d', intdiv($seconds,3600), intdiv($seconds,60)%60, $seconds%60);
};
$pctDate = static function ($stamp) {
    return $stamp === null ? '—' : pctScheduleNow($stamp)->format('Y-m-d H:i:s T');
};
?>
<style>
#pa-history {margin-block:20px; font-variant-numeric:tabular-nums}
#pa-history :is(summary,button) {overflow-wrap:anywhere; white-space:normal; text-align:start}
#pa-history details[data-record] {margin-block:10px; padding:12px 16px; border:1px solid var(--pa-line);
  border-inline-start:4px solid var(--result,#8091aa); border-radius:12px; background:var(--pa-card)}
#pa-history [data-record] summary {line-height:1.7}
#pa-history .pa-meta {font-weight:400; margin-inline-start:8px}
#pa-history .pa-label {font-weight:600; display:inline-block; padding:1px 10px; border-radius:18px; background:#8091aa21}
#pa-history .pa-facts {margin-block:12px}
#pa-history .pa-observed {line-height:1.7; margin-block:10px}
#pa-history .pa-comparison {display:flex; gap:6px 16px; flex-wrap:wrap; padding:10px 14px;
  background:var(--pa-tint); border-radius:9px; margin-block:12px}
#pa-history .pa-buttons {display:flex; gap:8px; flex-wrap:wrap; align-items:center; margin-top:14px}
#pa-history button {max-width:100%; height:auto; min-height:40px; margin:0; padding:8px 14px; cursor:pointer;
  font:inherit; border-radius:20px; border:1px solid var(--pa-line); background:transparent; color:inherit}
#pa-history button:enabled:hover {border-color:var(--brand-orange,#e96120)}
#pa-history button[data-action=repeat] {background:var(--pa-action); color:white; border-color:var(--pa-action)}
#pa-history button:disabled {opacity:.55; cursor:default}
#pa-history [role=status]:not(:empty) {margin-top:12px; padding:8px 12px; border-inline-start:3px solid #e96120}
#pa-history-confirm {text-align:start; overflow-wrap:anywhere; background:var(--pa-card); color:var(--pa-ink)}
#pa-history-confirm p {color:inherit; text-align:start}
#pa-history-confirm button {max-width:100%}
#pa-history-confirm [data-confirm] {background:#ac330e; color:white}
@media(max-width:520px) {
  #pa-history .pa-meta {display:block; margin:4px 0 0}
  #pa-history .pa-buttons button {flex:1 1 130px; text-align:center}
  #pa-history details[data-record] {padding:10px}
}
</style>
<section id="pa-history" aria-label="<?=pctH('History')?>">
<?php foreach ($pctChecks as $index=>$item):
    $start = $item['requestedStart'] ?? $item['startSector'];
    $date = $pctDate($item['startedAt']);
    $tone = $item['outcome'] === 'error' || $item['errors'] > 0 ? '#df763a'
        : ($item['outcome'] === 'finished' && $item['errors'] === 0 ? 'var(--pa-accent)' : '#8091aa');
    if ($index === 1): ?>
  <details data-earlier>
    <summary><?=pctH('Previous Assistant checks')?> · <bdi data-count><?=count($pctChecks)-1?></bdi></summary>
    <?php endif; ?>
    <details data-record="<?=pctEscape($item['id'])?>" style="--result:<?=$tone?>"
             data-aligned="<?=$item['startSector']?>" data-start="<?=$start?>" data-end="<?=$item['endSector']?>" data-size="<?=$item['size']?>">
      <summary>
        <span data-heading><?=$index===0 ? pctH('Last Assistant result') : pctH('Range')?></span>
        <span class="pa-meta"><bdi dir="ltr"><?=$item['startSector']?> – <?=$item['endSector']?></bdi>
          · <bdi dir="ltr"><?=pctEscape($date)?></bdi> · <span class="pa-label"><?=pctEscape($pctOutcome[$item['outcome']])?></span>
          · <?=pctH('Errors')?> <bdi><?=$item['errors'] ?? '—'?></bdi></span>
      </summary>
      <div class="pa-facts">
        <div><?=pctH('Requested start sector')?><bdi><?=$item['requestedStart'] ?? '—'?></bdi></div>
        <div><?=pctH('Aligned start sector')?><bdi><?=$item['startSector']?></bdi></div>
        <div><?=pctH('Requested end sector')?><bdi><?=$item['endSector']?></bdi></div>
        <div><?=pctH('Correction mode')?><bdi><?=$item['correct'] ? pctH('Correcting') : pctH('Non-Correcting')?></bdi></div>
        <div><?=pctH('Start date')?><bdi dir="ltr"><?=pctEscape($date)?></bdi></div>
        <div><?=pctH('End date')?><bdi dir="ltr"><?=pctEscape($pctDate($item['completedAt']))?></bdi></div>
        <div><?=pctH('Elapsed Time')?><bdi dir="ltr"><?=$pctClock($item['duration'])?></bdi></div>
        <div><?=pctH('Monitor interval')?><bdi><?=$item['monitor'] === null ? '—' : $item['monitor'].' '.pctH('min')?></bdi></div>
      </div>
      <div class="pa-observed">
        <?=pctH('Last observed sector')?>: <bdi><?=$item['lastSector'] ?? pctH('Unavailable')?></bdi> ·
        <?=$item['stopConfirmed'] ? pctH('Plus stop confirmed') : pctH('No confirmed Plus stop')?>
        <?php if ($item['sectors']): ?><br><?=pctH('Reported sectors in range')?> · <bdi dir="ltr"><?=pctEscape(implode(', ', $item['sectors']))?></bdi><?php endif; ?>
        <?php if ($item['size'] !== null): ?><br><?=pctH('Checkable capacity')?> · <bdi dir="ltr"><?=$item['size']?> KiB</bdi><?php endif; ?>
        <?php if ($item['version'] !== null): ?> · <?=pctH('Unraid version')?> <bdi dir="ltr"><?=pctEscape($item['version'])?></bdi><?php endif; ?>
      </div>
      <?php if ($prior = $item['previous']): ?>
      <div class="pa-comparison">
        <strong><?=pctH('Previous comparable check')?></strong>
        <span><?=pctH('Errors')?> <bdi dir="ltr"><?=$prior['errors'] ?? '—'?> → <?=$item['errors'] ?? '—'?></bdi></span>
        <span><?=pctH('Elapsed Time')?> <bdi dir="ltr"><?=$pctClock($prior['duration'])?> → <?=$pctClock($item['duration'])?></bdi></span>
      </div>
      <?php endif; ?>
      <div class="pa-buttons">
        <button type="button" data-action="repeat" disabled><?=pctH('Repeat range')?> · <?=pctH('Non-Correcting')?></button>
        <button type="button" data-action="pdf"><?=pctH('Download PDF')?></button>
        <button type="button" data-action="delete" aria-haspopup="dialog"><?=pctH('Delete result')?></button>
      </div>
    </details>
<?php endforeach; ?>
<?php if (count($pctChecks)>1): ?></details><?php endif; ?>
  <button type="button" data-action="clear" aria-haspopup="dialog" <?=$pctChecks ? '' : 'hidden'?>><?=pctH('Clear Assistant history')?></button>
  <div role="status" tabindex="-1"><?=$pctChecks ? '' : ($pctHistoryAvailable ? pctH('No saved Assistant checks') : pctH('Assistant history is unavailable'))?></div>
</section>
<dialog id="pa-history-confirm" class="pct-assist-dialog" data-pa-theme="<?=$pctTheme?>" dir="<?=pctLocaleDefinition()['rtl'] ? 'rtl' : 'ltr'?>"
        aria-modal="true" aria-labelledby="pa-remove-title" aria-describedby="pa-remove-detail">
  <strong id="pa-remove-title"></strong>
  <p id="pa-remove-detail"></p>
  <button type="button" data-close><?=pctH('Cancel')?></button>
  <button type="button" data-confirm></button>
</dialog>
<script>
(function(){
  const history = document.getElementById('pa-history');
  const panel = document.getElementById('pa-history-confirm');
  const status = history.querySelector('[role=status]');
  const clear = history.querySelector('[data-action=clear]');
  const earlier = history.querySelector('[data-earlier]');
  const first = () => history.querySelector('[data-record]');
  const failed = <?=pctJ('Request failed. Reload the page and try again.')?>;
  let busy=false;

  function allowRepeat(row) {
    const {start,end,size}=row.dataset;
    return pctProblemReady && !pctProblemActive && !noParity && (!size || Number(size)*2===totalSectors)
      && Number.isSafeInteger(totalSectors) && Number(start)>=0 && Number(end)>Number(start) && Number(end)<=totalSectors;
  }
  for (const row of history.querySelectorAll('[data-record]')) {
    row.querySelector('[data-action=repeat]').disabled=!allowRepeat(row);
  }
  function removeRows(action, row) {
    const latest = row===first();
    if (action==='clear') history.querySelectorAll('[data-record]').forEach(el=>el.remove());
    else row.remove();
    if (latest) {
      const promoted=first()?.dataset;
      document.getElementById('parityProblemPlusPage').pctShowPrevious(
        promoted && Number(promoted.size)*2===totalSectors ? [Number(promoted.aligned),Number(promoted.end)] : null);
    }
    // The comparison may refer to a removed result. Rebuild it on reload.
    if (!latest) history.querySelectorAll('.pa-comparison').forEach(el=>el.remove());
    const next=first();
    if (next && latest) {
      next.querySelector('[data-heading]').textContent=<?=pctJ('Last Assistant result')?>;
      history.prepend(next);
    }
    if (earlier) {
      const count=earlier.querySelectorAll('[data-record]').length;
      earlier.querySelector('[data-count]').textContent=count;
      earlier.hidden=!count;
    }
    clear.hidden=!next;
    status.textContent=next ? '' : <?=pctJ('No saved Assistant checks')?>;
    (next ? next.querySelector('summary') : status).focus();
  }
  async function send(action,row) {
    if (busy) return;
    busy=true;
    const controls=Array.from(history.querySelectorAll('button:enabled'));
    controls.forEach(button=>button.disabled=true);
    status.textContent=<?=pctJ('Waiting')?>+'…';
    const controller=new AbortController();
    const timeout=setTimeout(()=>controller.abort(),15000);
    try {
      const token=window.csrf_token || '';
      if (!token) throw new Error();
      const response=await fetch('/plugins/parity.check.tuning.plus/parity.check.tuning.plus.assistant.export.php',{
        method:'POST',credentials:'same-origin',cache:'no-store',redirect:'error',signal:controller.signal,
        headers:{'X-PCT-Token':token},body:new URLSearchParams({action,id:row.dataset.record,csrf_token:token})
      });
      if (!response.ok) throw new Error();
      if (action==='pdf') {
        const blob=await response.blob();
        if (blob.type.split(';')[0]!=='application/pdf' || await blob.slice(0,5).text()!=='%PDF-') throw new Error();
        const link=document.createElement('a');
        link.download='assistant-'+row.dataset.start+'-'+row.dataset.end+'.pdf';
        link.href=URL.createObjectURL(blob);
        history.append(link);
        link.click();
        link.remove();
        setTimeout(()=>URL.revokeObjectURL(link.href),30000);
        status.textContent='';
      } else {
        if ((await response.json()).ok!==true) throw new Error();
        removeRows(action,row);
      }
    } catch (_) {
      status.textContent=failed;
    } finally {
      clearTimeout(timeout);
      controls.forEach(button=>button.disabled=false);
      busy=false;
    }
  }
  history.addEventListener('click',event=>{
    const button=event.target.closest('button[data-action]');
    if (!button || button.disabled || busy || panel.hasAttribute('open')) return;
    const action=button.dataset.action;
    const row=action==='clear' ? first() : button.closest('[data-record]');
    if (!row) return;
    if (action==='repeat') {
      const ready=allowRepeat(row) && window.pctPrepareRange(Number(row.dataset.start),Number(row.dataset.end));
      status.textContent=ready ? '' : <?=pctJ('Invalid check range')?>;
    } else if (action==='pdf') send(action,row);
    else {
      const all=action==='clear';
      panel.querySelector('#pa-remove-title').textContent=all ? <?=pctJ('Delete all saved Assistant results?')?> : <?=pctJ('Delete this Assistant result?')?>;
      panel.querySelector('#pa-remove-detail').textContent=all ? String(history.querySelectorAll('[data-record]').length)
          : row.querySelector('summary').innerText;
      const confirm=panel.querySelector('[data-confirm]');
      confirm.textContent=button.textContent;
      const close=window.pctAssistantDialog(panel,button);
      confirm.onclick=()=>{close();send(action,row);};
    }
  });
})();
</script>
