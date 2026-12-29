const fs = require('node:fs');
const path = require('node:path');
const assert = require('node:assert/strict');
const {chromium} = require('playwright');
const validation = require('./fixtures/validation-cases.json');

async function main() {
  const root = path.resolve(__dirname, '..');
  const dir = path.join(root, 'build/ui-cases');
  const cases = JSON.parse(fs.readFileSync(path.join(dir, 'cases.json'), 'utf8'));
  const jquery = fs.readFileSync(require.resolve('jquery/dist/jquery.min.js'), 'utf8');
  const browser = await chromium.launch({headless:true});
  const page = await browser.newPage({viewport:{width:1280,height:900}});
  const failures = [];
  page.on('pageerror', error => failures.push(error.message));
  let checked = 0;
  try {
    for (const item of cases) {
      failures.length = 0;
      const html = fs.readFileSync(path.join(dir,item.file),'utf8').replace('<head>', '<head><script>'+jquery+'</script><script>window.swal=(options)=>{window.pctLastDialog=options;};window.done=()=>{};window.caPluginUpdateCheck=()=>{};window.openChanges=()=>{};window.openBox=()=>{};</script>');
      await page.setContent(html,{waitUntil:'domcontentloaded'});
      await page.evaluate(() => new Promise(resolve => $(resolve)));
      assert.deepEqual(failures, [], `${item.locale}/${item.kind}: initial JS errors`);
      if (item.kind==='settings' || item.kind==='plugins') {
        assert.equal(await page.locator('#pct-mail').getAttribute('dir'),item.rtl?'rtl':'ltr');
        assert.equal(await page.locator('#parityTuningPlusPage').getAttribute('dir'),item.rtl?'rtl':'ltr');
        assert.ok((await page.locator('body').innerText()).includes(item.expected['Increment frequency']));
        assert.ok(await page.locator('[data-pct-help]').count() >= 20);
        for (const [help,route] of [['background','Notifications'],['notify','Notifications'],
          ['temp_notify','Notifications'],['shutdown','DisplaySettings']]) {
          const link=page.locator('[data-pct-help="parity_tuning_plus_'+help+'_plug"] a');
          assert.equal(await link.getAttribute('href'),'/Settings/'+route);
        }
        const logTarget=page.locator('select[name=parityTuningPlusLogTarget]');
        assert.ok(await logTarget.isVisible());
        assert.equal(await logTarget.inputValue(),'2');
        await page.locator('select[name="parityTuningPlusLogging"]').selectOption('1');
        assert.ok(await logTarget.isVisible());
        assert.equal(await logTarget.evaluate(el=>parityTuningPlusSettings(el.form).parityTuningPlusLogTarget),'2');
        assert.equal(await page.evaluate(()=>pctLastDialog.title),item.expected['Do you really want Debug logging mode?']);
        assert.equal(await page.locator('select[name="parityTuningPlusBackground"]').inputValue(),'0');
        if (item.locale==='en_US') {
          const form = page.locator('#parityTuningPlusPage');
          await form.locator('[name=parityTuningPlusMover]').selectOption('0');
          await form.locator('[name=parityTuningPlusBackup]').selectOption('0');
          assert.ok(await form.locator('[name=parityTuningPlusBackground]').isVisible());
          const heat = await form.evaluate(el => {
            el.parityTuningPlusHeat.value = '1';
            el.parityTuningPlusHeatLow.value = '45';
            const blocked = !submitParityTuningPlus(el, null);
            const message = window.pctLastDialog.text;
            el.parityTuningPlusHeatLow.value = '8';
            const allowed = submitParityTuningPlus(el, null);
            el.parityTuningPlusHeat.value = '0';
            presetParityTuningPlus(el);
            return {blocked,message,allowed};
          });
          assert.ok(heat.blocked && heat.allowed);
          assert.match(heat.message,/45 °C/);
        }
        assert.equal(await page.locator('[name="parityTuningPlusDocker"],[name="parityTuningPlusContainers"]').count(),0,'Retired Docker controls must not be rendered');
        assert.equal(await page.locator('[data-pct-help="parity_tuning_plus_docker_plug"],[data-pct-help="parity_tuning_plus_dockerlist_plug"]').count(),0,'Retired Docker help must not be rendered');
        assert.equal(await page.evaluate(()=>typeof DockerListSet),'undefined');
        if (item.kind==='settings') {
          const historyCalls=await page.evaluate(()=>{
            const calls=[];
            window.openChanges=(...args)=>calls.push(['changes',...args]);
            parityTuningPlusHistory();
            delete window.openChanges;
            window.openBox=(...args)=>calls.push(['box',...args]);
            parityTuningPlusHistory();
            return calls;
          });
          assert.equal(historyCalls[0][0],'changes');
          assert.equal(historyCalls[0][1],'parity_history');
          assert.equal(historyCalls[1][0],'box');
          assert.equal(historyCalls[1][1],'/webGui/include/ParityHistory.php');
          for (const call of historyCalls) assert.equal(call[2],item.expected['Parity Operation History']);
          const rendered=await page.evaluate(async()=>{
            const old=window.fetch;
            const form=document.getElementById('parityTuningPlusPage');
            try {
              window.fetch=async()=>({ok:true,json:async()=>({state:'enabled',types:['Scheduled'],events:[{edge:'resume',display:'03:00'}]})});
              await previewParityTuningPlus(form);
              return form.querySelector('.pct-schedule-result').textContent;
            } finally {window.fetch=old;}
          });
          assert.ok(rendered.includes(item.expected.Resume + ': 03:00'));
          assert.equal(await page.locator('#parityTuningPlusPage #Apply').inputValue(),item.expected.Apply);
          for (const [value,key] of [['0','No'],['1','Yes']]) {
            const option=page.locator('select[name="parityTuningPlusShutdown"] option[value="'+value+'"]');
            assert.equal((await option.textContent()).trim(),item.expected[key]);
          }
        }
        if (item.locale==='en_US' && item.kind==='settings') {
          const cronResults = await page.evaluate(values => values.map(value => normalizedCron(value)), validation.cron.map(row => row[0]));
          assert.deepEqual(cronResults, validation.cron.map(row => row[1]), 'Browser cron syntax matches the server fixture');
          const submissions=await page.evaluate(()=>{
            const form=document.getElementById('parityTuningPlusPage');
            const attempts=[];
            const capture=event=>{
              attempts.push({blocked:event.defaultPrevented,command:form.elements['#arg[1]'].value});
              // Observe actual browser submit ordering without posting to a host.
              event.preventDefault();
            };
            form.addEventListener('submit',capture);
            form.parityTuningPlusFrequency.value='1';
            form.parityTuningPlusResumeCustom.value='60 * * * *';
            form.querySelector('#Defaults').click();
            form.elements['#apply'].disabled=false;
            form.elements['#apply'].click();
            form.parityTuningPlusResumeCustom.value='0 1 * * *';
            form.parityTuningPlusPauseCustom.value='0 2 * * *';
            checkCustomOptions(form);
            // Canceling a Defaults submission must not turn the next Apply into a reset.
            form.querySelector('#Defaults').click();
            form.elements['#apply'].click();
            form.removeEventListener('submit',capture);
            return attempts;
          });
          assert.deepEqual(submissions,[
            {blocked:false,command:'defaults'},
            {blocked:true,command:'apply-settings'},
            {blocked:false,command:'defaults'},
            {blocked:false,command:'apply-settings'},
          ],'Defaults must recover invalid settings and canceled resets must not change Apply');
          const mail = page.locator('#pct-mail-settings');
          await page.locator('#pct-mail > summary').click();
          await mail.locator('#pct-mail-options summary').click();
          assert.equal(await mail.locator('[name=drives]').inputValue(),'0');
          await mail.locator('[name=pdf]').selectOption('off');
          assert.ok(await mail.locator('[name=appendix]').isDisabled());
          await mail.locator('[name=pdf]').selectOption('detailed');
          assert.ok(await mail.locator('[name=appendix]').isEnabled());
          const testButton = mail.locator('[data-test-mail]');
          assert.ok(await testButton.isDisabled());
          assert.equal(await mail.locator('[name=events]').inputValue(),'off');
          await page.evaluate(()=>{
            window.csrf_token='fixture';
            window.requests=[];
            window.fetch=async (url,options)=>{
              const data=Object.fromEntries(options.body);
              window.requests.push({url,data,token:options.headers['X-PCT-Token'],method:options.method});
              return {ok:true,json:async()=>({result:{save:'saved',test:'sent',remove:'removed'}[data.action],
                revision:data.action==='save'?'new-revision':'none'})};
            };
          });
          await mail.locator('[name=security]').selectOption('tls');
          assert.equal(await mail.locator('[name=port]').inputValue(),'465');
          await mail.locator('[name=events]').selectOption('both');
          const alerts=mail.locator('#pct-mail-options select[name^=partial]');
          assert.deepEqual(await alerts.evaluateAll(nodes=>nodes.map(node=>node.value)),Array(6).fill('0'));
          await mail.locator('#pct-mail-options').evaluate(el=>el.open=true);
          await mail.locator('[name=partialErrors]').selectOption('1');
          await mail.locator('#pct-mail-options').evaluate(el=>el.open=false);
          for (const [key,value] of Object.entries({host:'smtp.example.com',username:'fixture',password:'sample',
            from:'array@example.com',to:'recipient@example.com'})) await mail.locator('[name='+key+']').fill(value);
          for (const name of ['username','password']) {
            const field=mail.locator('[name='+name+']');
            const previous=await field.inputValue();
            await field.fill('\u00fc'.repeat(257));
            await mail.locator('[type=submit]').click();
            assert.match(await mail.locator('[role=status]').innerText(),/512 UTF-8 bytes/);
            assert.equal(await page.evaluate(()=>window.requests.length),0);
            await field.fill(previous);
          }
          await mail.locator('[name=password]').fill('\u00fc'.repeat(256));
          await mail.locator('[type=submit]').click();
          assert.equal(await mail.locator('[name=password]').inputValue(),'');
          assert.ok(await testButton.isEnabled());
          assert.match(await page.locator('#pct-mail > summary').innerText(),/Configured .* On completion and at each increment pause/);
          await testButton.click();
          assert.match(await mail.locator('[role=status]').innerText(),/accepted the test email/);
          await mail.locator('[name=host]').fill('other.example.com');
          assert.ok(await testButton.isDisabled());
          page.once('dialog',dialog=>dialog.accept());
          await mail.locator('[data-remove-mail]').click();
          assert.equal(await mail.locator('[name=host]').inputValue(),'');
          assert.ok(await testButton.isDisabled());
          const requests=await page.evaluate(()=>window.requests);
          assert.equal(requests.length,3);
          for (const request of requests) {
            assert.equal(request.token,'fixture');
            assert.equal(request.method,'POST');
            assert.match(request.url,/parity\.check\.tuning\.plus\.smtp\.php$/);
          }
          assert.equal(requests[0].data.events,'both');
          assert.equal(requests[0].data.partialErrors,'1');
          assert.equal(requests[0].data.revision,'none');
          assert.deepEqual(requests[1].data,{action:'test',csrf_token:'fixture',revision:'new-revision'});
          assert.deepEqual(requests[2].data,{action:'remove',csrf_token:'fixture',revision:'new-revision'});
          assert.equal(await mail.getAttribute('data-revision'),'none');
          await page.evaluate(()=>{window.fetch=async()=>({ok:false,status:403});});
          await mail.locator('[name=host]').fill('smtp.example.com');
          await mail.locator('[name=from]').fill('array@example.com');
          await mail.locator('[name=to]').fill('recipient@example.com');
          await mail.locator('[type=submit]').click();
          assert.match(await mail.locator('[role=status]').innerText(),/HTTP 403/);
          assert.ok(await testButton.isDisabled());
          assert.ok(await mail.locator('[type=submit]').isEnabled());
          for (const [result,message] of [['transport',/PHP and curl/],['busy',/busy/],['storage',/boot device/],['stale',/Reload the page/]]) {
            await page.evaluate(result=>{window.fetch=async()=>({ok:true,json:async()=>({result})});},result);
            await mail.locator('[type=submit]').click();
            assert.match(await mail.locator('[role=status]').innerText(),message);
          }
          assert.ok(await mail.locator('[type=submit]').isDisabled());
          await page.locator('#pct-mail > summary').click();
          const form = page.locator('#parityTuningPlusPage');
          assert.equal(await form.locator('[name="#file"]').count(),0,'Scheduler must delegate persistence to its backend command');
          await page.getByText('Parity Check Tuning Plus status',{exact:true}).click();
          await page.getByText('Preview support data',{exact:true}).click();
          const support = JSON.parse(await page.locator('.pct-support-preview').inputValue());
          assert.equal(support.state,'idle');
          assert.deepEqual(Object.keys(support.hooks),['mdcmd','history','notify']);
          await page.evaluate(()=>{
            window.fetch = async (url) => {
              window.previewDraft = JSON.parse(new URL(url, 'http://fixture.invalid').searchParams.get('settings'));
              return {ok:true,json:async() => ({state:'enabled',timezone:'America/New_York',native_start:'2026-12-06 00:00 EST',
                types:['Scheduled'],events:[{edge:'resume',display:'2026-12-06 01:00 EST'}]})};
            };
          });
          await form.getByRole('button',{name:'Preview schedule'}).click();
          assert.equal(await page.evaluate(()=>'password' in window.previewDraft),false);
          assert.equal(await page.evaluate(()=>window.previewDraft.parityTuningPlusResumeCustom),'0 1 * * *');
          assert.match(await form.locator('.pct-schedule-result').innerText(),/2026-12-06 00:00 EST/);
          assert.match(await form.locator('.pct-schedule-result').innerText(),/2026-12-06 01:00 EST/);
          const frequency = form.locator('[name="parityTuningPlusFrequency"]');
          const customResume = form.locator('[name="parityTuningPlusResumeCustom"]');
          const customPause = form.locator('[name="parityTuningPlusPauseCustom"]');
          const apply = form.getByRole('button',{name:'Apply',exact:true});
          await frequency.selectOption('1');
          await customPause.fill('61 * * * *');
          await customResume.fill('60 * * * *');
          await customResume.press('Tab');
          assert.equal(await apply.isDisabled(),true);
          await customResume.fill('0 1 * * *');
          await customResume.press('Tab');
          assert.equal(await apply.isDisabled(),true,'Fixing one field must not hide an invalid second field');
          for (const mode of ['0','2']) {
            await frequency.selectOption(mode);
            assert.equal(await customPause.isHidden(),true);
            assert.equal(await apply.isEnabled(),true,'A valid non-Custom mode must recover Apply without resetting');
            await frequency.selectOption('1');
            assert.equal(await apply.isDisabled(),true,'Returning to invalid Custom mode must block Apply');
          }
          const scheduled = form.locator('[name="parityTuningPlusScheduled"]');
          await scheduled.selectOption('0');
          assert.equal(await apply.isEnabled(),true,'Disabling increments must recover Apply');
          const submitted = await form.evaluate(el => {
            if (!submitParityTuningPlus(el, null)) throw Error('Apply unexpectedly blocked');
            return JSON.parse(el.elements['#arg[2]'].value);
          });
          assert.equal(submitted.parityTuningPlusScheduled, '0');
          assert.equal('parityTuningPlusPauseCustom' in submitted, false);
          await scheduled.selectOption('1');
          assert.equal(await apply.isDisabled(),true,'Re-enabling must revalidate hidden edits');
        }
        await page.evaluate(()=>{form=document.getElementById('parityTuningPlusPage');form.parityTuningPlusFrequency.value='1';form.parityTuningPlusPauseCustom.value='0 1 * * *';form.parityTuningPlusResumeCustom.value='0 1 * * *';window.pctCustomResult=checkCustomOptions(form);});
        assert.equal(await page.evaluate(()=>pctCustomResult),false,`${item.locale}: identical custom schedules must block Apply`);
        assert.equal(await page.locator('#native-scheduler input').isDisabled(),true,'Plugin validation must preserve native Scheduler controls');
        await page.evaluate(()=>{
          const form=document.getElementById('parityTuningPlusPage');
          for (const bad of ['0 2 31 feb *','0,15 1 * * *','60 * * * *','*/0 * * * *','* * * * *\n* * * * * echo bad']) {
            form.parityTuningPlusResumeCustom.value=bad;
            if (checkCustomOptions(form)!==false) throw Error('Invalid cron accepted: '+bad);
          }
          if (normalizedCron('*/5 2-5 * JAN mon-fri')!=='*/5 2-5 * 1 1-5') throw Error('Valid cron rejected');
          for (const good of ['0 2 29 feb *','0 2 31 feb mon']) {
            form.parityTuningPlusResumeCustom.value=good;
            if (!checkCustomOptions(form,false)) throw Error('Valid custom schedule rejected');
          }
          form.parityTuningPlusFrequency.value='0';
          form.parityTuningPlusResumeHour.value=form.parityTuningPlusPauseHour.value='1';
          form.parityTuningPlusResumeMinute.value=form.parityTuningPlusPauseMinute.value='0';
          if (checkCustomOptions(form)!==false) throw Error('Identical daily times accepted');
          form.parityTuningPlusFrequency.value='2';
          form.parityTuningPlusResumeDay.value='0';form.parityTuningPlusPauseDay.value='1';
          if (checkCustomOptions(form)!==true || form.elements['#apply'].disabled) throw Error('Valid weekly window blocked');
        });
        assert.equal(await page.locator('#native-scheduler input').isDisabled(),true);
      } else if (item.kind==='preferences') {
        const error=page.locator('#parityTuningPlusPage .pct-settings-error[role=alert]');
        assert.equal(await error.count(),item.cumulative?1:0);
        if (item.cumulative) {
          assert.ok(await error.isVisible());
          assert.match(await error.textContent(),/Settings could not be activated/);
        }
        assert.equal(await page.locator('#native-scheduler .pct-settings-error').count(),0);
        for (const kind of ['Recon','Clear']) {
          const field=page.locator('[name=parityTuningPlus'+kind+']');
          assert.ok(await field.isDisabled());
          assert.ok(await field.isHidden());
          assert.equal(await field.inputValue(),'1');
        }
        const increments=page.locator('#parityTuningPlusIncrementDisplay');
        assert.equal(await increments.isVisible(),!item.cumulative);
        if (!item.cumulative) {
          const scheduled=page.locator('[name=parityTuningPlusScheduled]');
          await scheduled.selectOption('0');
          assert.ok(await increments.isHidden());
          await scheduled.selectOption('1');
        }
        await page.locator('[name=parityTuningPlusMover]').selectOption('0');
        assert.ok(await page.locator('[name=parityTuningPlusBackground]').isVisible(),
          'Mover notices remain editable with missing backup support and automatic pauses off');
        const draft=await page.evaluate(()=>{
          const form=document.getElementById('parityTuningPlusPage');
          form.parityTuningPlusHeatCritical.value='';
          form.parityTuningPlusHeatShutdown.value='0';
          presetParityTuningPlus(form);
          let submitted;
          form.addEventListener('submit',event=>{
            if (!event.defaultPrevented) submitted=JSON.parse(form.elements['#arg[2]'].value);
            event.preventDefault();
          });
          form.elements['#apply'].click();
          return submitted;
        });
        assert.equal(draft.parityTuningPlusResumeMinute,'17');
        assert.equal(draft.parityTuningPlusHeatShutdown,'0');
        assert.equal(draft.parityTuningPlusHeatCritical,undefined);
        assert.equal(draft.parityTuningPlusBackup,undefined);
        assert.equal(draft.parityTuningPlusRecon,undefined);
        assert.equal(draft.parityTuningPlusClear,undefined);
        assert.equal(draft.parityTuningPlusLogTarget,'0');
        assert.equal(draft.parityTuningPlusScheduled,item.cumulative?undefined:'1');
      } else if (item.kind==='assistant') {
        assert.ok((await page.locator('#pa-monitor-note').textContent()).includes(item.expected.min));
        assert.equal((await page.locator('#pct-confirm [data-confirm]').textContent()).trim(),item.expected['Start correcting check']);
        assert.equal(await page.locator('form').getAttribute('dir'),item.rtl?'rtl':'ltr');
        assert.equal(await page.locator('[data-pct-help]').count(),7);
        assert.equal(await page.locator('select[name="parityProblemPlusType"]').inputValue(),'sector');
        assert.equal(await page.locator('#Apply').inputValue(),item.expected['Start partial check']);
        assert.equal(await page.locator('#Apply').isEnabled(),true);
        await page.locator('select[name="parityProblemPlusType"]').selectOption('percent');
        assert.equal(await page.locator('#parityProblemPlusPercentStart').isVisible(),true);
        assert.equal(await page.locator('#parityProblemPlusSectorStart').isVisible(),false);
        await page.locator('[name="parityProblemPlusStartPercent"]').fill('10');
        await page.locator('[name="parityProblemPlusEndPercent"]').fill('20');
        await page.locator('[name="parityProblemPlusEndPercent"]').dispatchEvent('change');
        assert.equal(await page.locator('#Apply').isEnabled(),true);
        assert.ok(await page.locator('#pa-technical #pm-map').isVisible(),item.locale);
        if (item.locale==='en_US') {
          assert.match(await page.locator('.pct-range-preview').innerText(),/Aligned start sector: 200/);
          assert.match(await page.locator('#pa-coverage').innerText(),/10%/);
          assert.equal(await page.locator('#pa-span').innerText(),'102.4 kB / 1.024 MB');
          assert.equal(await page.locator('#pa-estimate').innerText(),'6 min');
          assert.ok(await page.locator('#pa-recommend').isHidden());
          assert.ok(await page.locator('#pa-default').isHidden());
          assert.match(await page.locator('#pa-source').innerText(),/Checks used · 2 .*Layout unknown/);
          await page.locator('[name="parityProblemPlusCorrect"]').selectOption('1');
          assert.equal(await page.locator('#pa-estimate').innerText(),'Unavailable');
          for (const id of ['grade','advanced','timing','precise','calculation','advice']) {
            assert.ok(await page.locator('#pa-'+id).isHidden(),id);
          }
          assert.match(await page.locator('#pa-source').innerText(),/No compatible full parity checks/);
          await page.locator('#pa-history [data-heading]').first().click();
          assert.match(await page.locator('details[open]').innerText(),/Last observed sector:\s*104/);
          assert.match(await page.locator('details[open]').innerText(),/Plus stop confirmed/);
          await page.setContent(html,{waitUntil:'domcontentloaded'});
          await page.evaluate(()=>new Promise(resolve=>$(resolve)));
          assert.deepEqual(await page.evaluate(()=>{
            const f = document.forms[0];
            f.parityProblemPlusCorrect.value='1';
            document.dispatchEvent(new CustomEvent('pct-sectors',{detail:[75,80,83,83,400,401]}));
            return [pctPrepareRange(83,400),pctRangeValues(f),pctPrepareRange(2000,2010)];
          }),[true,{start:83,end:400,aligned:80,correct:false},false]);
          assert.match(await page.locator('#pa-hits').innerText(),/1 \/ 5/);
          await require('./assistant-log.cjs')(page);
          const native = fs.readFileSync(path.join(dir,'en_US-assistant-native.html'),'utf8')
            .replace('<head>',()=>'<head><script>'+jquery+'</script>');
          await page.setContent(native,{waitUntil:'domcontentloaded'});
          await page.evaluate(()=>new Promise(resolve=>$(resolve)));
          await require('./assistant-preview.cjs')(page);
          for (const variant of ['no-rate','custom']) {
            const fixture = fs.readFileSync(path.join(dir,'en_US-assistant-'+variant+'.html'),'utf8')
              .replace('<head>',()=>'<head><script>'+jquery+'</script>');
            await page.setContent(fixture,{waitUntil:'domcontentloaded'});
            await page.evaluate(()=>new Promise(resolve=>$(resolve)));
            if (variant==='no-rate') {
              assert.ok(await page.locator('#pa-legacy').isVisible());
              assert.ok(await page.locator('#pa-timing').isHidden());
              assert.ok(await page.locator('#pa-recommend').isHidden());
              await page.locator('#pa-default').click();
              assert.equal(await page.locator('#pa-EndCapacity').inputValue(),'10');
              assert.ok(await page.locator('#pa-advice').isHidden());
            } else {
              await page.locator('[name="parityProblemPlusEndSector"]').fill('100');
              assert.ok(await page.locator('#pa-legacy').isHidden());
              assert.equal(await page.locator('#pa-recommend bdi').innerText(),'50 GiB');
              await page.locator('[name="parityProblemPlusStartSector"]').fill('83');
              await page.locator('[name="parityProblemPlusCorrect"]').selectOption('1');
              await page.locator('#pa-recommend').click();
              const prepared = await page.evaluate(()=>pctRangeValues(document.forms[0]));
              assert.deepEqual(prepared,{start:83,end:83+50*2097152,aligned:80,correct:false});
              assert.ok(await page.locator('#pa-alignment').isVisible());
              assert.match(await page.locator('#pa-alignment').innerText(),/83 .*Aligned start sector · 80/);
            }
            assert.equal(await page.locator('[name="#arg[2]"]').inputValue(),'');
          }
          await page.setContent(html,{waitUntil:'domcontentloaded'});
          await page.evaluate(()=>new Promise(resolve=>$(resolve)));
          await require('./assistant-history.cjs')(page,dir);
          await page.setContent(html,{waitUntil:'domcontentloaded'});
          await page.evaluate(()=>new Promise(resolve=>$(resolve)));
          await require('./assistant-range.cjs')(page);
          await page.locator('select[name="parityProblemPlusType"]').selectOption('percent');
          await page.locator('[name="parityProblemPlusStartPercent"]').fill('10');
          await page.locator('[name="parityProblemPlusEndPercent"]').fill('20');
          // A second client's rejected request must not describe the first
          // client's confirmed operation as an unconfirmed automatic stop.
          await page.evaluate(()=>{window.fetch = async () => ({ok:true,json:async()=>({
            status:1,active:true,state:'running',size:totalSectors,
            details:{id:1,start:80,end:400,position:88,correct:true,elapsed:10,errors:0,fast:true}
          })});});
          const request = await page.evaluate(() => {
            const form = document.getElementById('parityProblemPlusPage');
            let request;
            form.addEventListener('submit', event => {
              assertSubmitState(event);
              request = JSON.parse(form.elements['#arg[2]'].value);
              event.preventDefault();
            }, {once:true});
            function assertSubmitState(event) {
              if (event.defaultPrevented) throw Error('Valid Assistant submission was blocked');
            }
            form.requestSubmit();
            return request;
          });
          assert.equal(request.parityProblemPlusType,'percent');
          assert.equal(request.parityProblemPlusStartPercent,'10');
          assert.equal(request.parityProblemPlusEndPercent,'20');
          assert.equal(request.parityProblemPlusCorrect,'0');
          assert.equal(request.expectedSectors,2000);
          assert.match(request.requestId,/^[0-9a-f]{32}$/);
          await page.waitForFunction(()=>document.querySelector('#pct-request').textContent.includes('not started'));
          assert.match(await page.locator('#pa-stage').innerText(),/Automatic stop armed/);
          await page.goto('about:blank');
          await page.setContent(html,{waitUntil:'domcontentloaded'});
          await page.evaluate(()=>new Promise(resolve=>$(resolve)));
          for (const legacy of [false,true]) {
            if (legacy) await page.evaluate(()=>{document.querySelector('#pct-confirm').showModal=undefined;});
            await page.locator('[name="parityProblemPlusCorrect"]').selectOption('1');
            await page.locator('#Apply').click();
            assert.ok(await page.locator('#pct-confirm[open]').isVisible());
            assert.match(await page.locator('#pct-confirm').innerText(), /writes parity corrections/);
            assert.equal(await page.locator('[name="#arg[2]"]').inputValue(),'');
            await page.keyboard.press('Escape');
            assert.equal(await page.evaluate(()=>document.activeElement.id),'Apply');
          }
          await page.evaluate(()=>{
            window.requests=[];
            window.fetch=async()=>({ok:true,json:async()=>({status:1,active:true,state:'uncertain',size:totalSectors})});
            document.forms[0].addEventListener('submit',e=>{
              if (!e.defaultPrevented) requests.push(JSON.parse(e.target.elements['#arg[2]'].value));
              e.preventDefault();
            });
          });
          await page.locator('#Apply').click();
          await page.locator('#pct-confirm [data-confirm]').click();
          await page.evaluate(()=>document.forms[0].requestSubmit());
          assert.deepEqual(await page.evaluate(()=>requests.map(r=>r.parityProblemPlusCorrect)),['1']);
          await page.waitForFunction(()=>document.querySelector('#pct-request').textContent.includes('stop unconfirmed'));
          await page.goto('about:blank');
          await page.setContent(html,{waitUntil:'domcontentloaded'});
          await page.evaluate(()=>new Promise(resolve=>$(resolve)));
          const rangeResults = await page.evaluate(cases => {
            const form = document.getElementById('parityProblemPlusPage');
            return cases.map(([type,first,last,correct]) => {
              const suffix = type === 'sector' ? 'Sector' : 'Percent';
              form.parityProblemPlusType.value = type;
              form['parityProblemPlusStart' + suffix].value = first;
              form['parityProblemPlusEnd' + suffix].value = last;
              form.parityProblemPlusCorrect.value = correct;
              if (!checkStartEnd(form)) return false;
              return form.querySelector('.pct-range-preview').textContent.match(/\d+/g).map(Number);
            });
          }, validation.partial);
          assert.deepEqual(rangeResults, validation.partial.map(row => row[4]), 'Browser Assistant bounds match the server fixture');
          await page.locator('select[name="parityProblemPlusType"]').selectOption('percent');
          await page.locator('select[name="parityProblemPlusCorrect"]').selectOption('0');
        }
        await page.locator('[name="parityProblemPlusEndPercent"]').fill('101');
        assert.equal(await page.evaluate(()=>checkStartEnd(document.getElementById('parityProblemPlusPage'),true)),false);
        assert.equal(await page.locator('#Apply').isDisabled(),true);
        if (item.locale==='en_US') {
          const activeHtml=html.replace('var pctProblemActive = false;', 'var pctProblemActive = true;')
            .replace('<head>','<head><script>window.liveState={state:"running",size:2000,details:{id:1,start:80,requested:83,sectors:[101],end:400,position:240,elapsed:30,correct:false,errors:7}};window.fetch=async()=>({ok:true,json:async()=>window.liveState});</script>');
          await page.setContent(activeHtml,{waitUntil:'domcontentloaded'});
          await page.evaluate(() => new Promise(resolve => $(resolve)));
          assert.equal(await page.evaluate(()=>pctProblemActive),true);
          for (const name of ['Type','StartSector','StartPercent','EndSector','EndPercent','Correct']) {
            assert.equal(await page.locator(`[name="parityProblemPlus${name}"]`).isDisabled(),true,'Active assistant must disable '+name);
          }
          assert.equal(await page.locator('#Apply').isDisabled(),true,'Active assistant cannot start another check');
          assert.equal(await page.locator('#pa-progress').evaluate(el=>el.value),50);
          assert.equal(await page.locator('#pa-errors').innerText(),'7');
          assert.match(await page.locator('#pa-stage').innerText(),/Automatic stop armed/);
          assert.match(await page.locator('#pa-watch').innerText(),/Fallback monitor/);
          assert.ok(await page.locator('#pa-live #pm-map').isVisible());
          assert.ok(await page.locator('#pm-edit').isHidden());
          assert.equal(await page.locator('#pm-grid .pm-done').count(),40);
          assert.equal(await page.locator('#pm-grid .pm-extra').count(),0);
          assert.equal(await page.locator('#pm-grid .pm-sample').count(),1);
          assert.equal(await page.locator('#pm-grid .pm-now').count(),1);
          assert.equal(await page.locator('#pm-grid .pm-target').count(),1);
          await page.locator('#pm-next').click();
          assert.match(await page.locator('#pm-info').innerText(),/Sector number 101/);
          await page.locator('#pm-reset').click();
          await page.evaluate(()=>{liveState.details.fast=true;});
          await page.locator('#pa-refresh').click();
          assert.match(await page.locator('#pa-watch').innerText(),/Endpoint watch/);
          await page.evaluate(()=>{liveState.state='paused';});
          await page.locator('#pa-refresh').click();
          assert.equal(await page.locator('#pa-stage').innerText(),'Paused');
          await page.evaluate(()=>{liveState.state='reached';liveState.details.position=440;});
          await page.locator('#pa-refresh').click();
          assert.match(await page.locator('#pm-progress').innerText(),/Observed overrun 40 Sectors/);
          assert.equal(await page.locator('#pm-grid .pm-extra').count(),10);
          await page.evaluate(()=>{liveState.details.position=2000;document.dispatchEvent(new CustomEvent('pct-sectors',{detail:[101]}));});
          await page.locator('#pa-refresh').click();
          assert.equal(await page.locator('#pm-grid .pm-now').count(),1);
          assert.equal(await page.locator('#pm-window').innerText(),'0 – 1,999');
          await require('./assistant-map.cjs').live(page);
          await page.evaluate(()=>{window.liveState={state:'uncertain'};});
          await page.locator('#pa-refresh').click();
          assert.equal(await page.locator('#pa-metrics').isVisible(),false);
          assert.match(await page.locator('#pa-stage').innerText(),/stop unconfirmed/);
          await page.goto('about:blank');
        }
      } else if (item.kind==='assistant-stopped') {
        assert.ok(await page.evaluate(()=>totalSectors>0));
        assert.equal(await page.locator('#Apply').isDisabled(),true);
        const attempts=await page.evaluate(()=>{
          const form=document.getElementById('parityProblemPlusPage');
          const attempts=[];
          form.addEventListener('submit',event=>{
            attempts.push(event.defaultPrevented);
            event.preventDefault();
          });
          form.elements['#apply'].click();
          form.requestSubmit();
          return attempts;
        });
        assert.deepEqual(attempts,[true],'A stopped array blocks both the button and a direct form submission');
      } else if (item.kind==='popup') {
        assert.equal(await page.locator('html').getAttribute('dir'),item.rtl?'rtl':'ltr');
        assert.ok((await page.locator('body').innerText()).includes('<script>bad()</script>'));
        assert.equal(await page.evaluate(()=>typeof bad),'undefined');
      } else if (item.kind==='history') {
        const body=await page.locator('body').innerText();
        assert.ok(body.includes(item.expected.Action));
        assert.ok(body.includes(item.expected.Scheduled));
        assert.ok(body.includes(item.expected['Non-Correcting']));
        if (['en_US','ja_JA'].includes(item.locale)) {
          const action = await page.locator('tr').filter({hasText:item.expected['Read-Check']}).innerText();
          assert.equal(action.split(item.expected['Read-Check']).length-1,1);
        }
        if (item.locale==='en_US') {
          const filter = page.locator('[data-pct-history-filter]');
          await filter.selectOption('errors');
          assert.equal(await page.locator('[data-pct-outcome]:visible').count(),1);
          await filter.selectOption('canceled');
          assert.equal(await page.locator('[data-pct-outcome]:visible').count(),1);
          await filter.selectOption('passed');
          assert.equal(await page.locator('[data-pct-outcome]:visible').count(),2);
          await page.locator('[data-pct-outcome]').filter({hasText:'Parity-Check'}).locator('.ph-open').click();
          await page.getByText('Observed wait times',{exact:true}).click();
          assert.match(await page.locator('details[open]').innerText(),/mover: 30 sec/);
        }
      }
      assert.deepEqual(failures, [], `${item.locale}/${item.kind}: interaction JS errors`);
      if (['settings','assistant','history'].includes(item.kind)) {
        await page.setViewportSize({width:390,height:844});
        assert.ok(await page.evaluate(()=>document.documentElement.scrollWidth <= window.innerWidth+2),`${item.locale}/${item.kind}: mobile horizontal overflow`);
        await page.setViewportSize({width:1280,height:900});
      }
      checked++;
    }
    await require('./history.cjs')(page,dir,jquery);
    assert.deepEqual(failures, [], 'History dialog JS errors');
    console.log(`PASS: ${checked} real-browser page/route cases, dialogs, help, controls, validation, aliases, RTL, and mobile layout.`);
  } finally {await browser.close();}
}
main().catch(error=>{console.error(error);process.exitCode=1;});
