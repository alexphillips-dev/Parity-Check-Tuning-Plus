<?php
// SPDX-License-Identifier: GPL-2.0-only
// Copyright 2026 alexphillips-dev.
if (!defined('PCT_PLUS_READ_ONLY') || !defined('PARITY_TUNING_PLUS_FILE_PREFIX')) exit;
require_once __DIR__.'/parity.check.tuning.plus.mail.php';
$pctMail = pctMailSettings($pctMailRevision);
$pctConfigured = (bool)$pctMail;
$pctHasSecret = ($pctMail['password'] ?? '') !== '';
$pctMail = $pctMail ?: pctMailDefaults();
unset($pctMail['password']);
require_once __DIR__.'/parity.check.tuning.plus.report.history.php';
$pctDefaults = pctMailOptionDefaults();
$pctMail += $pctDefaults;
$pctReports = pctReportChoices();
$pctLast = '';
foreach ($pctReports as $key=>$choice) {
    if ($choice['data']['status'] === 0) { $pctLast = $key; break; }
}
$pctToggle = ['1'=>pctT('Yes'),'0'=>pctT('No')];
$pctFormats = ['detailed'=>pctT('Detailed'),'summary'=>pctT('Summary')];
$pctOptions = [
    'format'=>[pctT('Email format'),$pctFormats],
    'pdf'=>[pctT('PDF attachment'),$pctFormats + ['off'=>pctT('Off')]],
    'compare'=>[pctT('Compare similar checks'),$pctToggle],
    'depth'=>[pctT('Previous checks'),[3=>'3',5=>'5',10=>'10']],
    'segments'=>[pctT('Increment details'),$pctToggle],
    'waits'=>[pctT('Wait durations'),$pctToggle],
    'eta'=>[pctT('Finish estimates'),$pctToggle],
    'thermal'=>[pctT('Temperature summary'),$pctToggle],
    'drives'=>[pctT('PDF temperatures by drive slot'),$pctToggle],
    'appendix'=>[pctT('PDF technical notes'),$pctToggle]
];
$pctAssistantOptions = [
    'partialFinished'=>pctT('Partial checks completed'),
    'partialErrors'=>pctT('Partial checks with errors'),
    'partialInterrupted'=>pctT('Interrupted or canceled checks'),
    'partialFailed'=>pctT('Partial check not started'),
    'partialStop'=>pctT('Automatic stop unconfirmed'),
    'partialPdf'=>pctT('Attach Assistant PDF')
];
$pctAssistantActive = false;
foreach ($pctAssistantOptions as $key=>$label) {
    if ($key !== 'partialPdf' && $pctMail[$key] === '1') $pctAssistantActive = true;
}
$pctMailEvents = ['off'=>pctT('Off'),'completion'=>pctT('On completion'),'increment'=>pctT('At each increment pause'),
                  'both'=>pctT('On completion and at each increment pause')];
?>
<style>
#pct-mail {overflow-wrap:anywhere}
#pct-mail summary {cursor:pointer; text-align:start; list-style-position:inside; padding-block:1rem; font-weight:600}
/* Match the native History row's label column and gap without indenting the expanded form. */
@media (min-width:769px) {
  #pct-mail {--pct-mail-field:400px}
  #pct-mail summary {margin-inline-start:calc(35% + 2rem)}
}
.content--non-responsive #pct-mail {--pct-mail-field:400px}
.content--non-responsive #pct-mail summary {margin-inline-start:calc(35% + 2rem)}
#pct-mail-options summary {margin-block-start:1rem}
#pct-mail [hidden] {display:none}
#pct-mail summary small {margin-inline-start:.5rem; font-weight:400}
#pct-mail :is(dt,dd) {min-width:0}
#pct-mail input {direction:ltr}
#pct-mail :is(input,select,button) {min-height:32px}
#pct-mail .input-instructions {max-width:65ch}
/* Center the footer on the native 400px field. Allow up to 100px on either side for long labels. */
#pct-mail .pct-mail-footer {
  --field-width:var(--pct-mail-field,100%);
  width:min(100%,var(--field-width) + 200px);
  margin-inline-start:clamp(-100px,(var(--field-width) - 100%) / 2,0px);
}
#pct-mail .buttons-spaced {display:flex; flex-wrap:wrap; justify-content:center; gap:1.2rem; margin-block-start:1.5rem}
#pct-mail [role=status] {text-align:center; margin-block-start:.75rem}
#pct-mail button {margin:0; white-space:normal; max-width:100%; overflow-wrap:anywhere}
#pct-mail :is(button,input,select,summary):focus-visible {outline:2px solid var(--brand-orange,#eb681f); outline-offset:2px}
/* The popup sits outside the native settings grid. Keep the toolbar visible
   while the message or the selected sheet scrolls independently. */
html.pct-report-open, html.pct-report-open body {overflow:hidden}
#pct-report-dialog {
  position:fixed; inset:0; width:100%; height:100%; height:100dvh; max-width:none; max-height:none;
  margin:0; padding:clamp(12px,4vh,48px) 20px; border:0; background:transparent;
  color:#15253a; font:14px/1.4 system-ui,sans-serif; text-align:start; z-index:2147483646;
  overflow:hidden; color-scheme:light; display:none;
}
#pct-report-dialog, #pct-report-dialog * {box-sizing:border-box}
#pct-report-dialog[open] {display:grid; place-items:center; grid-template:100% / 100%}
#pct-report-dialog::backdrop {background:#06101fc2; backdrop-filter:blur(5px)}
#pct-report-dialog.pct-legacy {background:#06101fd9}
#pct-report-dialog [hidden] {display:none !important}
#pct-report-dialog .pct-report-card {
  width:min(100%,880px); height:min(100%,1050px); min-width:0; min-height:0;
  display:grid; grid-template: auto auto minmax(0,1fr) / minmax(0,1fr);
  background:#edf1f6; border-radius:20px; overflow:hidden;
  box-shadow:0 25px 90px #0007,0 0 0 1px #ffffff29;
}
#pct-report-dialog .pct-report-head, #pct-report-dialog .pct-report-tools,
#pct-report-dialog [role=tablist], #pct-report-dialog .pct-page-tools {display:flex; align-items:center; gap:6px}
#pct-report-dialog .pct-report-head {
  gap:14px; padding:17px 22px; color:white;
  background:radial-gradient(ellipse at 85% 0,#284362,transparent 65%),#101e32;
}
#pct-report-dialog .pct-report-info {min-width:0; flex:1}
#pct-report-dialog .pct-report-mark {width:38px; height:38px; flex:none}
#pct-report-title {font-size:19px; font-weight:650; letter-spacing:-.3px; line-height:1.25}
#pct-report-source {color:#b6c8de; font-size:13px; margin-top:3px}
#pct-report-title, #pct-report-source {display:block; overflow:hidden; text-overflow:ellipsis; white-space:nowrap}
#pct-report-dialog :is(button,a) {
  appearance:none; display:inline-flex; align-items:center; justify-content:center; gap:7px;
  min-width:38px; width:auto; min-height:38px; height:auto; max-width:100%; padding:6px 9px; margin:0;
  border:1px solid transparent; border-radius:10px; color:inherit; background:transparent; cursor:pointer;
  font:600 13px/1.25 system-ui,sans-serif; text-transform:none; letter-spacing:normal; white-space:normal;
  text-decoration:none; text-shadow:none; box-shadow:none; overflow-wrap:anywhere;
}
#pct-report-dialog :is(button,a) svg {width:18px; height:18px; flex:none; fill:none; stroke:currentColor; stroke-width:1.8; stroke-linecap:round; stroke-linejoin:round}
#pct-report-dialog #pct-mail-download {background:#ffab78; color:#15253a; padding-inline:14px; max-width:40%}
#pct-report-dialog #pct-mail-download:hover {background:#ffc099}
#pct-report-dialog [data-close] {background:#ffffff12; border-color:#ffffff30}
#pct-report-dialog [data-close]:hover {background:#ffffff30}
#pct-report-dialog .pct-report-tools {justify-content:space-between; padding:9px 22px; background:white; border-bottom:1px solid #d5deea; flex-wrap:wrap}
#pct-report-dialog [role=tablist] {gap:2px; border-radius:12px; background:#edf1f6; padding:3px}
#pct-report-dialog [role=tab] {padding-inline:16px; min-height:34px; color:#485d75}
#pct-report-dialog [role=tab][aria-selected=true] {background:white; color:#0c635e; box-shadow:0 1px 5px #26384f33}
#pct-report-dialog .pct-report-note {font-size:12px; color:#52657c; max-width:55%}
#pct-report-dialog .pct-page-tools {font-variant-numeric:tabular-nums; font-size:13px; font-weight:600}
#pct-report-dialog .pct-page-tools button {border-color:#dbe2eb}
#pct-report-dialog .pct-report-tools button:enabled:hover {background:#dce7f1; color:#142137}
#pct-report-dialog button:disabled {opacity:.4; cursor:default}
#pct-report-dialog[dir=rtl] [data-step] svg {transform:scaleX(-1)}
#pct-report-dialog :focus-visible {outline:3px solid #119a98; outline-offset:1px}
#pct-report-dialog [role=tabpanel] {min-height:0; min-width:0; overflow:hidden}
#pct-report-dialog #pct-mail-preview {display:block; border:0; width:100%; height:100%; margin:0; background:#edf1f6}
#pct-report-dialog #pct-pdf-panel {overflow:auto; padding:20px; direction:ltr; overscroll-behavior:contain; outline-offset:-3px; background:#dce4ee}
#pct-report-dialog #pct-pdf-panel img {display:block; margin:auto; width:min(100%,680px); height:auto; max-width:none; background:white; box-shadow:0 4px 18px #213b5a30}
#pct-report-dialog #pct-pdf-panel.pct-zoomed img {width:1100px}
@media (prefers-reduced-motion:no-preference) {
  #pct-report-dialog[open] .pct-report-card {animation:pct-report-in .18s ease-out}
  @keyframes pct-report-in {from {opacity:0; transform:translateY(10px) scale(.985)}}
}
@media (max-width:640px), (max-height:500px) {
  #pct-report-dialog {padding:0}
  #pct-report-dialog .pct-report-card {border-radius:0}
  #pct-report-dialog .pct-report-head {padding:10px 12px; gap:8px}
  #pct-report-dialog .pct-report-tools {padding:6px 10px}
  #pct-report-dialog .pct-report-note, #pct-report-dialog #pct-mail-download span {display:none}
  #pct-report-dialog #pct-mail-download, #pct-report-dialog [role=tab] {padding-inline:9px}
  #pct-report-dialog #pct-pdf-panel {padding:8px}
  #pct-report-title {font-size:16px}
}
@media (max-width:465px) {
  #pct-report-dialog .pct-report-mark, #pct-report-dialog [role=tab] svg {display:none}
  #pct-report-dialog .pct-page-tools {gap:3px; font-size:12px}
  #pct-report-dialog [role=tab] {padding-inline:6px}
}
</style>
<details id="pct-mail" class="pct-plus" dir="<?=pctLocaleDefinition()['rtl'] ? 'rtl' : 'ltr'?>">
<summary><?=pctH('Email reports')?> · SMTP <small><?=$pctConfigured ? pctH('Configured').' · '.pctEscape($pctMailEvents[$pctMail['events']]) . ($pctAssistantActive ? ' · '.pctH('Partial check') : '') : pctH('Off')?></small></summary>
<form id="pct-mail-settings" data-revision="<?=pctEscape($pctMailRevision)?>" method="post" action="/plugins/parity.check.tuning.plus/parity.check.tuning.plus.smtp.php" autocomplete="off">
  <dl>
    <dt><label for="pct-mail-events"><?=pctH('Send reports')?>:</label></dt>
    <dd>
      <select aria-describedby="pct-mail-events-hint" id="pct-mail-events" name="events">
        <?php foreach ($pctMailEvents as $value=>$label): ?>
        <option value="<?=$value?>" <?=$pctMail['events']===$value ? 'selected' : ''?>><?=pctEscape($label)?></option>
        <?php endforeach; ?>
      </select>
      <p class="input-instructions" id="pct-mail-events-hint"><?=pctH('Save email settings before sending a test. The PDF attachment is optional.')?></p>
    </dd>
    <dt><label for="pct-mail-security"><?=pctH('Connection security')?>:</label></dt>
    <dd>
      <select id="pct-mail-security" name="security" dir="ltr">
        <option value="starttls" <?=$pctMail['security']==='starttls' ? 'selected' : ''?>>STARTTLS · 587</option>
        <option value="tls" <?=$pctMail['security']==='tls' ? 'selected' : ''?>>TLS · 465</option>
      </select>
    </dd>
    <dt><label for="pct-mail-host"><?=pctH('SMTP server')?>:</label></dt>
    <dd>
      <input type="text" id="pct-mail-host" name="host" value="<?=pctEscape($pctMail['host'])?>" required maxlength="253" placeholder="smtp.example.com" spellcheck="false">
    </dd>
    <dt><label for="pct-mail-port"><?=pctH('Port')?>:</label></dt>
    <dd>
      <input class="narrow" id="pct-mail-port" name="port" type="number" value="<?=pctEscape($pctMail['port'])?>" min="1" max="65535" required>
    </dd>
    <dt><label for="pct-mail-username"><?=pctH('Username')?>:</label></dt>
    <dd>
      <input type="text" id="pct-mail-username" name="username" value="<?=pctEscape($pctMail['username'])?>" maxlength="512" spellcheck="false">
    </dd>
    <dt><label for="pct-mail-password"><?=pctH('Password or app password')?>:</label></dt>
    <dd>
      <input aria-describedby="pct-mail-password-hint" id="pct-mail-password" name="password" type="password" autocomplete="new-password" maxlength="512"
      placeholder="<?=$pctHasSecret ? pctH('Leave blank to keep the saved password') : ''?>">
      <p class="input-instructions" id="pct-mail-password-hint"><?=pctH('Use an app password when available. Credentials are stored on the boot device. Protect your flash backups.')?>
        <?=pctH('Re-enter the password if the server, port, security or username changes. Leave both login fields empty for a relay without authentication.')?></p>
    </dd>
    <dt><label for="pct-mail-from"><?=pctH('Sender email')?>:</label></dt>
    <dd>
      <input id="pct-mail-from" name="from" type="email" value="<?=pctEscape($pctMail['from'])?>" maxlength="254" required>
    </dd>
    <dt><label for="pct-mail-to"><?=pctH('Recipient email')?>:</label></dt>
    <dd>
      <input id="pct-mail-to" name="to" type="email" value="<?=pctEscape($pctMail['to'])?>" maxlength="254" required>
    </dd>
  </dl>
  <details id="pct-mail-options">
    <summary><?=pctH('Report options')?></summary>
    <dl>
    <dt><label for="pct-mail-identity"><?=pctH('Report identification')?>:</label></dt>
    <dd><select id="pct-mail-identity" name="identity">
      <?php foreach (['off'=>pctT('Off'),'alias'=>pctT('Custom alias'),'server'=>pctT('Unraid server name')] as $value=>$label): ?>
        <option value="<?=$value?>" <?=($pctMail['identity'] ?? 'off')===$value ? 'selected' : ''?>><?=pctEscape($label)?></option>
      <?php endforeach; ?>
    </select></dd>
    <dt><label for="pct-mail-alias"><?=pctH('Custom alias')?>:</label></dt>
    <dd><input id="pct-mail-alias" name="alias" type="text" maxlength="40" value="<?=pctEscape($pctMail['alias'] ?? '')?>" placeholder="Array-01"></dd>
    <?php foreach ($pctOptions as $field=>[$label,$choices]): ?>
    <dt><label for="pct-mail-<?=$field?>"><?=pctEscape($label)?>:</label></dt>
    <dd><select id="pct-mail-<?=$field?>" name="<?=$field?>">
      <?php foreach ($choices as $value=>$choice): ?>
      <option value="<?=$value?>" <?=$pctMail[$field]===(string)$value ? 'selected' : ''?>><?=pctEscape($choice)?></option>
      <?php endforeach; ?>
    </select></dd>
    <?php endforeach; ?>
    <dt><label for="pct-mail-link"><?=pctH('Unraid HTTPS address')?>:</label></dt>
    <dd><input id="pct-mail-link" type="url" name="link" maxlength="270" value="<?=pctEscape($pctMail['link'])?>" placeholder="https://array.example.com">
      <p class="input-instructions"><?=pctH('Optional. A hostname and optional port add a Scheduler link to outgoing email. Leave blank to keep the address private.')?></p>
    </dd>
    </dl>
    <strong><?=pctH('Parity Check Tuning Plus Assistant')?></strong>
    <p class="input-instructions"><?=pctH('Assistant email events are independent of regular reports. All are off by default.')?></p>
    <dl>
    <?php foreach ($pctAssistantOptions as $field=>$label): ?>
    <dt><label for="pct-mail-<?=$field?>"><?=pctEscape($label)?>:</label></dt>
    <dd><select id="pct-mail-<?=$field?>" name="<?=$field?>">
      <?php foreach ($pctToggle as $value=>$choice): ?>
      <option value="<?=$value?>" <?=$pctMail[$field]===(string)$value ? 'selected' : ''?>><?=pctEscape($choice)?></option>
      <?php endforeach; ?>
    </select></dd>
    <?php endforeach; ?>
    </dl>
  </details>
  <dl>
    <dt><label for="pct-mail-record"><?=pctH('Preview report')?>:</label></dt>
    <dd>
      <select name="record" id="pct-mail-record">
        <option value="sample"><?=pctH('Sample data')?></option>
        <?php foreach ($pctReports as $id=>$choice): ?>
        <option value="<?=$id?>"><?=pctEscape(pctScheduleNow($choice['end'])->format('Y-m-d H:i P').' · '.$choice['action'].' · '.pctT('Errors').' '.$choice['data']['errors'])?></option>
        <?php endforeach; ?>
      </select>
      <p class="input-instructions"><?=pctH('Preview uses the current options without sending or saving. Sending uses the saved recipient and latest completed operation.')?></p>
      <div class="pct-mail-footer">
        <span class="buttons-spaced">
          <button type="submit"><?=pctH('Save email settings')?></button>
          <button type="button" data-test-mail <?=$pctConfigured ? '' : 'disabled'?>><?=pctH('Send test email')?></button>
          <button type="button" data-remove-mail <?=is_file(PARITY_TUNING_PLUS_FILE_PREFIX.'smtp.json') ? '' : 'disabled'?>><?=pctH('Remove email settings')?></button>
        </span>
        <span class="buttons-spaced">
          <button type="button" data-preview aria-haspopup="dialog" aria-controls="pct-report-dialog"><?=pctH('Preview email and PDF')?></button>
          <button type="button" data-last="<?=$pctLast?>" <?=$pctConfigured && $pctLast ? '' : 'disabled'?>><?=pctH('Send last completed report')?></button>
        </span>
        <div role="status" aria-live="polite"></div>
      </div>
    </dd>
  </dl>
</form>
</details>
<dialog id="pct-report-dialog" aria-modal="true" aria-labelledby="pct-report-title" aria-describedby="pct-report-source"
        dir="<?=pctLocaleDefinition()['rtl'] ? 'rtl' : 'ltr'?>">
  <div class="pct-report-card">
    <div class="pct-report-head">
      <svg class="pct-report-mark" aria-hidden="true" viewBox="0 0 36 36">
        <rect width="36" height="36" rx="10" fill="#ff9659"/>
        <path d="M8 25l6-14m1 14 6-14m1 14 6-14" stroke="#142137" stroke-width="3.5"/>
      </svg>
      <div class="pct-report-info">
        <strong id="pct-report-title"><?=pctH('Report preview')?></strong>
        <div id="pct-report-source"></div>
      </div>
      <a id="pct-mail-download" download="parity-report.pdf" aria-label="<?=pctH('Download PDF')?>" title="<?=pctH('Download PDF')?>">
        <svg viewBox="0 0 24 24" aria-hidden="true"><path d="M12 3v12m-5-5 5 5 5-5M4 16v4h16v-4"/></svg>
        <span><?=pctH('Download PDF')?></span>
      </a>
      <button type="button" data-close aria-label="<?=pctH('Close')?>" title="<?=pctH('Close')?>">
        <svg viewBox="0 0 24 24" aria-hidden="true"><path d="m6 6 12 12M6 18 18 6"/></svg>
      </button>
    </div>
    <div class="pct-report-tools">
      <div role="tablist" aria-label="<?=pctH('Report preview')?>">
        <button type="button" role="tab" id="pct-tab-email" aria-controls="pct-email-panel">
          <svg viewBox="0 0 24 24" aria-hidden="true"><rect x="3" y="5" width="18" height="14" rx="2"/><path d="m4 7 8 6 8-6"/></svg>
          <?=pctH('Email')?>
        </button>
        <button type="button" role="tab" id="pct-tab-pdf" aria-controls="pct-pdf-panel">
          <svg viewBox="0 0 24 24" aria-hidden="true"><path d="M5 3h9l5 5v13H5zM14 3v6h5m-10 4h6m-6 4h4"/></svg>
          PDF
        </button>
      </div>
      <div class="pct-report-note"><?=pctH('Preview ready. No email was sent.')?></div>
      <div class="pct-page-tools" hidden>
        <button type="button" data-step="-1" aria-label="<?=pctH('Previous')?>"><svg viewBox="0 0 24 24" aria-hidden="true"><path d="m15 5-7 7 7 7"/></svg></button>
        <span dir="ltr" aria-live="polite"></span>
        <button type="button" data-step="1" aria-label="<?=pctH('Next')?>"><svg viewBox="0 0 24 24" aria-hidden="true"><path d="m9 5 7 7-7 7"/></svg></button>
        <button type="button" data-zoom aria-label="<?=pctH('Zoom in')?>">
          <svg viewBox="0 0 24 24" aria-hidden="true"><circle cx="10" cy="10" r="7"/><path d="m15 15 6 6M7 10h6"/><path class="pct-plus-sign" d="M10 7v6"/></svg>
        </button>
      </div>
    </div>
    <div role="tabpanel" id="pct-email-panel" aria-labelledby="pct-tab-email">
      <iframe sandbox id="pct-mail-preview" title="<?=pctH('Preview report')?>"></iframe>
    </div>
    <div role="tabpanel" id="pct-pdf-panel" aria-labelledby="pct-tab-pdf" tabindex="0" hidden>
      <img alt="<?=pctH('PDF attachment')?>">
    </div>
  </div>
</dialog>
<script>
(function () {
  const form = document.getElementById('pct-mail-settings');
  const panel = document.getElementById('pct-mail');
  const status = form.querySelector('[role=status]');
  const test = form.querySelector('[data-test-mail]');
  const remove = form.querySelector('[data-remove-mail]');
  const fields = form.elements;
  const last = form.querySelector('[data-last]');
  const zoomLabels = [<?=pctJ('Zoom in')?>,<?=pctJ('Zoom out')?>];
  const preview = document.getElementById('pct-mail-preview');
  const defaults = <?=json_encode($pctDefaults)?>;
  const trigger = form.querySelector('[data-preview]');
  const dialog = document.getElementById('pct-report-dialog');
  const download = dialog.querySelector('#pct-mail-download');
  const close = dialog.querySelector('[data-close]');
  const tabs = Array.from(dialog.querySelectorAll('[role=tab]'));
  const sheets = dialog.querySelector('#pct-pdf-panel');
  const image = sheets.querySelector('img');
  const pager = dialog.querySelector('.pct-page-tools');
  const note = dialog.querySelector('.pct-report-note');
  const steps = pager.querySelectorAll('[data-step]');
  const zoom = pager.querySelector('[data-zoom]');
  let pages=[], current=0;
  function releaseUrl(element,attr) {
    if (element.hasAttribute(attr)) URL.revokeObjectURL(element.getAttribute(attr));
    element.removeAttribute(attr);
  }
  function clearPreview() {
    releaseUrl(download,'href');
    releaseUrl(image,'src');
    preview.removeAttribute('srcdoc');
    pages=[];
    current=0;
  }
  function zoomPage(enabled) {
    sheets.classList.toggle('pct-zoomed',enabled);
    zoom.title=zoomLabels[Number(enabled)];
    zoom.setAttribute('aria-label',zoom.title);
    zoom.querySelector('.pct-plus-sign').style.display=enabled ? 'none' : '';
  }
  function showPage(index) {
    if (!pages[index]) return;
    current=index;
    releaseUrl(image,'src');
    // Load a single sheet as an isolated image, never insert SVG as page markup.
    image.src=URL.createObjectURL(new Blob([pages[index]],{type:'image/svg+xml'}));
    pager.querySelector('span').textContent=(index+1)+' / '+pages.length;
    steps[0].disabled=index===0;
    steps[1].disabled=index===pages.length-1;
    sheets.scrollTop=sheets.scrollLeft=0;
  }
  function selectTab(index) {
    tabs.forEach((tab,i)=>{
      tab.setAttribute('aria-selected',String(i===index));
      tab.tabIndex=i===index ? 0 : -1;
      document.getElementById(tab.getAttribute('aria-controls')).hidden=i!==index;
    });
    note.hidden=index===1;
    pager.hidden=index!==1;
    if (index===1 && !image.hasAttribute('src')) showPage(current);
  }
  function containFocus(event) {
    if (!dialog.contains(event.target)) tabs[sheets.hidden ? 0 : 1].focus();
  }
  // An opaque sandbox cannot forward Escape. Return pointer focus to the
  // toolbar after the browser finishes transferring it into the frame.
  // Explicit keyboard entry still lets users scroll and Shift+Tab back.
  let enteringByTab=false;
  function retainPreviewKeys() {
    if (enteringByTab) return;
    setTimeout(()=>{
      if (dialog.hasAttribute('open') && document.activeElement===preview) tabs[0].focus({preventScroll:true});
    },0);
  }
  function openPreview(reply) {
    if (typeof reply.html!=='string' || !reply.html) throw new Error();
    pages=Array.isArray(reply.pages) ? reply.pages : [];
    if (reply.pdf) {
      const bytes=Uint8Array.from(atob(reply.pdf),c=>c.charCodeAt(0));
      download.href=URL.createObjectURL(new Blob([bytes],{type:'application/pdf'}));
    }
    download.hidden=!reply.pdf;
    tabs[1].hidden=!reply.pdf || !pages.length;
    const source=dialog.querySelector('#pct-report-source');
    source.textContent=source.title=fields.record.selectedOptions[0].textContent;
    preview.srcdoc=reply.html;
    zoomPage(false);
    selectTab(0);
    if (typeof dialog.showModal==='function') dialog.showModal();
    else {
      document.body.appendChild(dialog);
      dialog.classList.add('pct-legacy');
      dialog.setAttribute('open','');
      document.addEventListener('focusin',containFocus);
    }
    document.documentElement.classList.add('pct-report-open');
    window.addEventListener('blur',retainPreviewKeys);
    tabs[0].focus({preventScroll:true});
  }
  function dismissPreview() {
    if (!dialog.hasAttribute('open')) return;
    if (typeof dialog.close==='function' && !dialog.classList.contains('pct-legacy')) dialog.close();
    else {
      dialog.removeAttribute('open');
      document.removeEventListener('focusin',containFocus);
    }
    document.documentElement.classList.remove('pct-report-open');
    window.removeEventListener('blur',retainPreviewKeys);
    clearPreview();
    (panel.open ? trigger : panel.querySelector('summary')).focus({preventScroll:true});
  }
  close.onclick=dismissPreview;
  dialog.oncancel=event=>{event.preventDefault(); dismissPreview();};
  dialog.onclick=event=>{if (event.target===dialog) dismissPreview();};
  tabs.forEach((tab,index)=>{tab.onclick=()=>selectTab(index);});
  steps.forEach(button=>{button.onclick=()=>{
    showPage(current+Number(button.dataset.step));
    if (button.disabled) steps[button===steps[0] ? 1 : 0].focus();
  };});
  zoom.onclick=()=>zoomPage(!sheets.classList.contains('pct-zoomed'));
  dialog.addEventListener('keydown',event=>{
    if (event.key==='Tab') {
      enteringByTab=true;
      setTimeout(()=>{enteringByTab=false;},0);
    }
    if (event.key==='Escape') {
      event.preventDefault();
      dismissPreview();
    } else if (tabs.includes(event.target) && !tabs[1].hidden &&
               ['ArrowRight','ArrowLeft','Home','End'].includes(event.key)) {
      event.preventDefault();
      const next=event.key==='Home' ? 0 : event.key==='End' ? 1 : 1-tabs.indexOf(event.target);
      selectTab(next);
      tabs[next].focus();
    } else if (event.key==='Tab' && dialog.classList.contains('pct-legacy')) {
      const focusable=Array.from(dialog.querySelectorAll('a[href],button,iframe,[tabindex]'))
        .filter(el=>el.tabIndex>=0 && !el.disabled && el.getClientRects().length);
      const first=focusable[0], final=focusable[focusable.length-1];
      if (event.target===(event.shiftKey ? first : final)) {
        event.preventDefault();
        (event.shiftKey ? final : first).focus();
      }
    }
  });
  const badge = panel.querySelector('summary small');
  const messages = {
    preview: <?=pctJ('Preview ready. No email was sent.')?>,
    missing: <?=pctJ('This report is unavailable or changed. Reload History and try again.')?>,
    options: <?=pctJ('Check the report options, alias and HTTPS address.')?>,
    delivered: <?=pctJ('SMTP server accepted the report.')?>,
    sent: <?=pctJ('SMTP server accepted the test email. Check your inbox and PDF attachment.')?>,
    saved: <?=pctJ('Email settings saved.')?>,
    removed: <?=pctJ('Email settings removed.')?>,
    busy: <?=pctJ('Email settings are busy. Try again shortly.')?>,
    storage: <?=pctJ('Unable to save email settings. Check the boot device.')?>,
    stale: <?=pctJ('Email settings changed. Reload the page before continuing.')?>,
    transport: <?=pctJ('Mail delivery is unavailable. Check PHP and curl on the server.')?>,
    tooLong: <?=pctJ('Each login field is limited to 512 UTF-8 bytes.')?>,
    auth: <?=pctJ('SMTP authentication failed. Check the username and app password.')?>,
    tls: <?=pctJ('TLS verification failed. Check the server name, certificate and port.')?>,
    invalid: <?=pctJ('Check the server, port, email addresses and login details.')?>,
    failed: <?=pctJ('Email request failed. Check the SMTP settings and your web session.')?>
  };
  let busy=false;
  function dirty(event) {
    clearPreview();
    if (event.target === fields.record) {
      status.textContent='';
      return;
    }
    test.disabled=last.disabled=true;
    status.textContent=<?=pctJ('Save changes before testing.')?>;
  }
  form.addEventListener('input',dirty);
  form.addEventListener('change',dirty);
  function syncAlias() {
    fields.alias.disabled=fields.identity.value!=='alias';
    fields.alias.required=!fields.alias.disabled;
    fields.alias.pattern='[A-Za-z0-9][A-Za-z0-9 _\\-]{0,39}';
  }
  form.addEventListener('invalid',event=>{
    const options=event.target.closest('#pct-mail-options');
    if (options) options.open=true;
  },true);
  function syncOptions() {
    fields.depth.disabled=fields.compare.value==='0';
    fields.appendix.disabled=fields.pdf.value!=='detailed';
    fields.drives.disabled=fields.appendix.disabled || fields.thermal.value==='0';
    syncAlias();
  }
  for (const key of ['identity','pdf','thermal','compare']) fields[key].onchange=syncOptions;
  syncOptions();
  fields.security.onchange=()=>{
    if (['465','587'].includes(fields.port.value)) fields.port.value=fields.security.value==='tls' ? '465' : '587';
  };
  async function submitMail(action) {
    if (busy) return;
    const token=window.csrf_token || '';
    const data=new URLSearchParams({action,csrf_token:token,revision:form.dataset.revision});
    if (action==='preview' || action==='save') {
      for (const key of Object.keys(defaults)) data.set(key,fields[key].value);
    }
    if (action==='preview') data.set('record',fields.record.value);
    if (action==='last') data.set('record',last.dataset.last);
    if (action==='save') {
      for (const field of [fields.username,fields.password]) {
        if (new Blob([field.value]).size > 512) {
          test.disabled=true;
          status.textContent=messages.tooLong;
          field.focus();
          return;
        }
      }
      for (const key of ['host','port','security','username','password','from','to','events']) data.set(key,fields[key].value);
    }
    clearPreview();
    const controls=Array.from(fields);
    const disabled=controls.map(el=>el.disabled);
    busy=true;
    controls.forEach(el=>el.disabled=true);
    status.textContent=<?=pctJ('Waiting')?>+'…';
    let result='failed', httpError='';
    const request=action==='preview' ? new AbortController() : null;
    const cancelPreview=()=>{if (!panel.open) request.abort();};
    if (request) panel.addEventListener('toggle',cancelPreview);
    try {
      const response=await fetch(form.getAttribute('action'),{method:'POST',body:data,headers:{'X-PCT-Token':token},
        credentials:'same-origin',cache:'no-store',redirect:'error',signal:request?.signal});
      if (response.ok) {
        const reply=await response.json();
        result=reply.result;
        if (result==='sent' && (action==='last' || fields.pdf.value==='off')) result='delivered';
        if (request && !request.signal.aborted && panel.open && result==='preview') openPreview(reply);
        if (result==='saved' || result==='removed') form.dataset.revision=reply.revision;
      } else httpError=' (HTTP '+response.status+')';
    } catch (_) {
      if (action==='preview') clearPreview();
      result='failed';
    } finally {
      if (request) panel.removeEventListener('toggle',cancelPreview);
      controls.forEach((el,i)=>el.disabled=disabled[i]);
      busy=false;
    }
    if (request && (request.signal.aborted || !panel.open)) {
      status.textContent='';
      return;
    }
    if (result==='stale') {
      controls.forEach(el=>el.disabled=true);
      fields.password.value='';
    }
    if (result==='saved' || result==='removed') {
      const saved=result==='saved';
      if (!saved) {
        for (const key of ['host','username','from','to']) fields[key].value='';
        fields.port.value='587';
        fields.security.value='starttls';
        fields.events.value='off';
        for (const [key,value] of Object.entries(defaults)) fields[key].value=value;
        fields.record.value='sample';
        syncOptions();
      }
      fields.password.value='';
      fields.password.placeholder=saved && fields.username.value ? <?=pctJ('Leave blank to keep the saved password')?> : '';
      const partial=Object.keys(defaults).some(k=>k.startsWith('partial') && k!=='partialPdf' && fields[k].value==='1');
      badge.textContent=saved ? <?=pctJ('Configured')?>+' · '+fields.events.selectedOptions[0].textContent+
        (partial ? ' · '+<?=pctJ('Partial check')?> : '') : <?=pctJ('Off')?>;
      test.disabled=remove.disabled=!saved;
      last.disabled=!saved || !last.dataset.last;
    }
    status.textContent=(messages[result] || messages.failed)+httpError;
  }
  form.addEventListener('submit',event=>{event.preventDefault(); submitMail('save');});
  trigger.onclick=()=>submitMail('preview');
  last.onclick=()=>{
    if (window.confirm(<?=pctJ('Send the last completed report to the saved recipient?')?>)) submitMail('last');
  };
  test.onclick=()=>submitMail('test');
  remove.onclick=()=>{if (window.confirm(<?=pctJ('Remove the SMTP configuration and saved password?')?>)) submitMail('remove');};
})();
</script>
