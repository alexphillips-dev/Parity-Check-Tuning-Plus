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
#pct-mail-preview {border:0; width:100%; height:65vh; margin-top:1rem; background:white}
#pct-mail-download {display:block; text-align:center; margin-top:1rem}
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
</style>
<details id="pct-mail" class="pct-plus" dir="<?=pctLocaleDefinition()['rtl'] ? 'rtl' : 'ltr'?>">
<summary><?=pctH('Email reports')?> · SMTP <small><?=$pctConfigured ? pctH('Configured').' · '.pctEscape($pctMailEvents[$pctMail['events']]) : pctH('Off')?></small></summary>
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
  </details>
  <dl>
    <dt><label for="pct-mail-record"><?=pctH('Preview report')?>:</label></dt>
    <dd>
      <select name="record" id="pct-mail-record">
        <option value="sample"><?=pctH('Sample data')?></option>
        <?php foreach ($pctReports as $id=>$choice): ?>
        <option value="<?=$id?>"><?=pctEscape(pctScheduleNow($choice['end'])->format('Y-m-d H:i').' · '.$choice['action'].' · '.pctT('Errors').' '.$choice['data']['errors'])?></option>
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
          <button type="button" data-preview><?=pctH('Preview email and PDF')?></button>
          <button type="button" data-last="<?=$pctLast?>" <?=$pctConfigured && $pctLast ? '' : 'disabled'?>><?=pctH('Send last completed report')?></button>
        </span>
        <div role="status" aria-live="polite"></div>
        <a hidden id="pct-mail-download" download="parity-report.pdf"><?=pctH('Download PDF')?></a>
        <iframe hidden sandbox id="pct-mail-preview" title="<?=pctH('Preview report')?>"></iframe>
      </div>
    </dd>
  </dl>
</form>
<script>
(function () {
  const form = document.getElementById('pct-mail-settings');
  const status = form.querySelector('[role=status]');
  const test = form.querySelector('[data-test-mail]');
  const remove = form.querySelector('[data-remove-mail]');
  const fields = form.elements;
  const last = form.querySelector('[data-last]');
  const preview = form.querySelector('#pct-mail-preview');
  const download = form.querySelector('#pct-mail-download');
  const defaults = <?=json_encode($pctDefaults)?>;
  function clearPreview() {
    if (download.hasAttribute('href')) URL.revokeObjectURL(download.href);
    download.removeAttribute('href');
    preview.removeAttribute('srcdoc');
    preview.hidden=download.hidden=true;
  }
  const badge = document.querySelector('#pct-mail summary small');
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
    try {
      const response=await fetch(form.getAttribute('action'),{method:'POST',body:data,headers:{'X-PCT-Token':token},
        credentials:'same-origin',cache:'no-store',redirect:'error'});
      if (response.ok) {
        const reply=await response.json();
        result=reply.result;
        if (result==='sent' && (action==='last' || fields.pdf.value==='off')) result='delivered';
        if (action==='preview' && result==='preview') {
          if (reply.pdf) {
            const bytes=Uint8Array.from(atob(reply.pdf),c=>c.charCodeAt(0));
            download.href=URL.createObjectURL(new Blob([bytes],{type:'application/pdf'}));
            download.hidden=false;
          }
          preview.srcdoc=reply.html;
          preview.hidden=false;
        }
        if (result==='saved' || result==='removed') form.dataset.revision=reply.revision;
      } else httpError=' (HTTP '+response.status+')';
    } catch (_) {
      result='failed';
    } finally {
      controls.forEach((el,i)=>el.disabled=disabled[i]);
      busy=false;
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
      badge.textContent=saved ? <?=pctJ('Configured')?>+' · '+fields.events.selectedOptions[0].textContent : <?=pctJ('Off')?>;
      test.disabled=remove.disabled=!saved;
      last.disabled=!saved || !last.dataset.last;
    }
    status.textContent=(messages[result] || messages.failed)+httpError;
  }
  form.addEventListener('submit',event=>{event.preventDefault(); submitMail('save');});
  form.querySelector('[data-preview]').onclick=()=>submitMail('preview');
  last.onclick=()=>{
    if (window.confirm(<?=pctJ('Send the last completed report to the saved recipient?')?>)) submitMail('last');
  };
  test.onclick=()=>submitMail('test');
  remove.onclick=()=>{if (window.confirm(<?=pctJ('Remove the SMTP configuration and saved password?')?>)) submitMail('remove');};
})();
</script>
</details>
