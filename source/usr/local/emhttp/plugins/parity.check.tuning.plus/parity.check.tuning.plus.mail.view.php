<?php
// SPDX-License-Identifier: GPL-2.0-only
// Copyright 2026 alexphillips-dev.
if (!defined('PCT_PLUS_READ_ONLY') || !defined('PARITY_TUNING_PLUS_FILE_PREFIX')) exit;
require_once __DIR__.'/parity.check.tuning.plus.mail.php';
$pctMail = pctMailSettings();
$pctConfigured = (bool)$pctMail;
$pctHasSecret = ($pctMail['password'] ?? '') !== '';
$pctMail = $pctMail ?: pctMailDefaults();
unset($pctMail['password']);
$pctMailEvents = ['off'=>pctT('Off'),'completion'=>pctT('On completion'),'increment'=>pctT('At each increment pause'),
                  'both'=>pctT('On completion and at each increment pause')];
?>
<details id="pct-mail" dir="<?=pctLocaleDefinition()['rtl'] ? 'rtl' : 'ltr'?>">
<style>
#pct-mail {max-width:760px; margin-block:12px 18px; border:1px solid var(--border-color,#8886);
  border-radius:7px; text-align:start; overflow-wrap:anywhere; font:14px/1.45 system-ui,sans-serif}
#pct-mail * {box-sizing:border-box; min-width:0}
#pct-mail summary {cursor:pointer; padding:12px 15px; font-weight:600; border-inline-start:4px solid var(--brand-orange,#eb681f)}
#pct-mail summary small {margin-inline-start:8px; font-weight:400}
#pct-mail form {margin:0; padding:0 16px 14px; display:block; width:auto}
#pct-mail .pct-fields {display:grid; gap:12px; grid-template-columns:repeat(auto-fit,minmax(min(100%,270px),1fr))}
#pct-mail label {display:grid; gap:4px; align-content:end; width:auto; margin:0; text-align:start; font:inherit}
#pct-mail :is(input,select,button) {float:none; border:1px solid var(--border-color,#8888); border-radius:5px;
  font:inherit; text-transform:none; letter-spacing:normal; color:inherit; background:var(--mild-background-color,transparent);
  margin:0; width:100%; min-height:36px; height:auto; padding:6px 9px; max-width:100%; box-shadow:none}
#pct-mail input {direction:ltr}
#pct-mail select {appearance:auto}
#pct-mail .pct-actions {display:flex; gap:8px; flex-wrap:wrap; align-items:center}
#pct-mail button {cursor:pointer; width:auto; white-space:normal; font-weight:600}
#pct-mail button[type=submit] {background:#a74113; border-color:#a74113; color:white}
#pct-mail button:disabled {cursor:default; opacity:.5}
#pct-mail :is(button,input,select,summary):focus-visible {outline:2px solid var(--brand-orange,#eb681f); outline-offset:2px}
#pct-mail p {margin:8px 0 14px; font:inherit; white-space:normal}
#pct-mail [role=status]:not(:empty) {display:block; margin-block-start:12px; font-weight:600}
</style>
<summary><?=pctH('Email reports')?> · SMTP <small><?=$pctConfigured ? pctH('Configured').' · '.pctEscape($pctMailEvents[$pctMail['events']]) : pctH('Off')?></small></summary>
<form id="pct-mail-settings" method="post" action="/plugins/parity.check.tuning.plus/parity.check.tuning.plus.smtp.php" autocomplete="off">
  <p><?=pctH('Send an HTML email with a PDF report. Save these settings separately before sending a test.')?></p>
  <div class="pct-fields">
    <label><?=pctH('Send reports')?>
      <select name="events">
        <?php foreach ($pctMailEvents as $value=>$label): ?>
        <option value="<?=$value?>" <?=$pctMail['events']===$value ? 'selected' : ''?>><?=pctEscape($label)?></option>
        <?php endforeach; ?>
      </select>
    </label>
    <label><?=pctH('Connection security')?>
      <select name="security" dir="ltr">
        <option value="starttls" <?=$pctMail['security']==='starttls' ? 'selected' : ''?>>STARTTLS · 587</option>
        <option value="tls" <?=$pctMail['security']==='tls' ? 'selected' : ''?>>TLS · 465</option>
      </select>
    </label>
    <label><?=pctH('SMTP server')?><input name="host" value="<?=pctEscape($pctMail['host'])?>" required maxlength="253" placeholder="smtp.example.com" spellcheck="false"></label>
    <label><?=pctH('Port')?><input name="port" type="number" value="<?=pctEscape($pctMail['port'])?>" min="1" max="65535" required></label>
    <label><?=pctH('Username')?><input name="username" value="<?=pctEscape($pctMail['username'])?>" maxlength="512" spellcheck="false"></label>
    <label><?=pctH('Password or app password')?><input name="password" type="password" autocomplete="new-password" maxlength="512"
      placeholder="<?=$pctHasSecret ? pctH('Leave blank to keep the saved password') : ''?>"></label>
    <label><?=pctH('Sender email')?><input name="from" type="email" value="<?=pctEscape($pctMail['from'])?>" maxlength="254" required></label>
    <label><?=pctH('Recipient email')?><input name="to" type="email" value="<?=pctEscape($pctMail['to'])?>" maxlength="254" required></label>
  </div>
  <p><?=pctH('Use an app password when available. Credentials are stored on the boot device. Protect your flash backups.')?>
  <?=pctH('Re-enter the password if the server, port, security or username changes. Leave both login fields empty for a relay without authentication.')?></p>
  <div class="pct-actions">
    <button type="submit"><?=pctH('Save email settings')?></button>
    <button type="button" data-test-mail <?=$pctConfigured ? '' : 'disabled'?>><?=pctH('Send test email')?></button>
    <button type="button" data-remove-mail <?=is_file(PARITY_TUNING_PLUS_FILE_PREFIX.'smtp.json') ? '' : 'disabled'?>><?=pctH('Remove email settings')?></button>
  </div>
  <div role="status" aria-live="polite"></div>
</form>
<script>
(function () {
  const form = document.getElementById('pct-mail-settings');
  const status = form.querySelector('[role=status]');
  const test = form.querySelector('[data-test-mail]');
  const remove = form.querySelector('[data-remove-mail]');
  const fields = form.elements;
  const badge = document.querySelector('#pct-mail summary small');
  const messages = {
    sent: <?=pctJ('SMTP server accepted the test email. Check your inbox and PDF attachment.')?>,
    saved: <?=pctJ('Email settings saved.')?>,
    removed: <?=pctJ('Email settings removed.')?>,
    busy: <?=pctJ('Email settings are busy. Try again shortly.')?>,
    storage: <?=pctJ('Unable to save email settings. Check the boot device.')?>,
    auth: <?=pctJ('SMTP authentication failed. Check the username and app password.')?>,
    tls: <?=pctJ('TLS verification failed. Check the server name, certificate and port.')?>,
    invalid: <?=pctJ('Check the server, port, email addresses and login details.')?>,
    failed: <?=pctJ('Email request failed. Check the SMTP settings and your web session.')?>
  };
  let busy=false;
  function dirty() {
    test.disabled=true;
    status.textContent=<?=pctJ('Save changes before testing.')?>;
  }
  form.addEventListener('input',dirty);
  form.addEventListener('change',dirty);
  fields.security.onchange=()=>{
    if (['465','587'].includes(fields.port.value)) fields.port.value=fields.security.value==='tls' ? '465' : '587';
  };
  async function submitMail(action) {
    if (busy) return;
    const token=window.csrf_token || '';
    const data=new URLSearchParams({action,csrf_token:token});
    if (action==='save') {
      for (const key of ['host','port','security','username','password','from','to','events']) data.set(key,fields[key].value);
    }
    const controls=Array.from(fields);
    const disabled=controls.map(el=>el.disabled);
    busy=true;
    controls.forEach(el=>el.disabled=true);
    status.textContent=<?=pctJ('Waiting')?>+'…';
    let result='failed';
    try {
      const response=await fetch(form.getAttribute('action'),{method:'POST',body:data,headers:{'X-PCT-Token':token},
        credentials:'same-origin',cache:'no-store',redirect:'error'});
      if (response.ok) result=(await response.json()).result;
    } catch (_) {
      result='failed';
    } finally {
      controls.forEach((el,i)=>el.disabled=disabled[i]);
      busy=false;
    }
    if (result==='saved' || result==='removed') {
      const saved=result==='saved';
      if (!saved) {
        for (const key of ['host','username','from','to']) fields[key].value='';
        fields.port.value='587';
        fields.security.value='starttls';
        fields.events.value='off';
      }
      fields.password.value='';
      fields.password.placeholder=saved && fields.username.value ? <?=pctJ('Leave blank to keep the saved password')?> : '';
      badge.textContent=saved ? <?=pctJ('Configured')?>+' · '+fields.events.selectedOptions[0].textContent : <?=pctJ('Off')?>;
      test.disabled=remove.disabled=!saved;
    }
    status.textContent=messages[result] || messages.failed;
  }
  form.addEventListener('submit',event=>{event.preventDefault(); submitMail('save');});
  test.onclick=()=>submitMail('test');
  remove.onclick=()=>{if (window.confirm(<?=pctJ('Remove the SMTP configuration and saved password?')?>)) submitMail('remove');};
})();
</script>
</details>
